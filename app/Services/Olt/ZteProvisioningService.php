<?php

namespace App\Services\Olt;

use App\Models\{Olt, Onu, ServiceProfile};
use Illuminate\Support\Facades\Cache;

class ZteProvisioningService
{
    private const BLOCKED_CUSTOM_REGEX = '/^\h*(?:reload|reboot|erase|delete|format|write|copy|restore|reset|username|enable\h+secret|no\h+interface\h+gpon-olt|interface\h+gpon-olt|no\h+onu\b|no\h+vlan\b(?!\h+port\b))/i';

    public function __construct(private ZteTelnetDriver $driver, private ZteOutputParser $parser) {}

    public function detectVendor(string $sn): string
    {
        $prefix = strtoupper(substr(trim($sn), 0, 4));
        return match ($prefix) {
            'ZTEG', 'ZICG' => 'ZTE',
            'HWTC', 'HWTG' => 'Huawei',
            'FHTT' => 'FiberHome',
            'ALCL' => 'Nokia',
            'VSOL' => 'V-SOL',
            'CDTC' => 'C-DATA',
            'TPLG' => 'TP-Link',
            'GPON' => 'Generic GPON',
            default => $prefix ?: 'ONU',
        };
    }

    public function unconfigured(string $output): array
    {
        if (trim($output) === '' || preg_match('/No related information|No\s+unconfigured|ONU\s+Number\s*:\s*0/i', $output)) {
            return [];
        }
        $rows = [];
        foreach (preg_split('/\r?\n/', $output) as $line) {
            if (preg_match('/(?:gpon-onu_)?(\d+)\/(\d+)\/(\d+):(\d+)\s+([A-Z]{4}[A-F0-9]{8})\s+(\S+)/i', $line, $m)) {
                $sn = strtoupper($m[5]);
                $rows[] = [
                    'frame' => (int) $m[1],
                    'slot' => (int) $m[2],
                    'port' => (int) $m[3],
                    'detected_index' => (int) $m[4],
                    'sn' => $sn,
                    'vendor' => $this->detectVendor($sn),
                    'state' => $m[6],
                ];
            }
        }
        if (! $rows && ! preg_match('/OnuIndex.*Sn.*State/is', $output)) {
            throw new OltConnectionException('Format ONU belum terdaftar belum dikenali. Periksa output Web CLI.', 'parse_failed');
        }

        return $rows;
    }

    public function onuTypes(string $output): array
    {
        $types = [];
        $current = null;
        $flush = function () use (&$types, &$current): void {
            if ($current && ($current['pon_type'] ?? 'gpon') === 'gpon' && ! empty($current['name'])) {
                $types[$current['name']] = [
                    'name' => $current['name'],
                    'description' => $current['description'] ?? '',
                ];
            }
            $current = null;
        };
        foreach (preg_split('/\r?\n/', $output) as $rawLine) {
            $line = trim($rawLine);
            if ($line === '') {
                continue;
            }
            if (preg_match('/^ONU\s+type\s+name\s*:\s*(\S+)/i', $line, $m)) {
                $flush();
                $current = ['name' => $m[1], 'pon_type' => 'gpon', 'description' => ''];
            } elseif ($current && preg_match('/^PON\s+type\s*:\s*(\S+)/i', $line, $m)) {
                $current['pon_type'] = strtolower($m[1]);
            } elseif ($current && preg_match('/^Description\s*:\s*(.*)$/i', $line, $m)) {
                $current['description'] = trim($m[1]);
            }
        }
        $flush();

        return array_values($types);
    }

    public function discover(Olt $olt): array
    {
        return $this->withClient($olt, fn (CliClient $client) => $this->unconfigured($client->command('show gpon onu uncfg')));
    }

    public function discoverAndProfiles(Olt $olt, bool $includeProfiles = true, bool $refreshProfiles = false): array
    {
        $cacheKey = $this->profileCacheKey($olt);
        $cachedProfiles = (! $refreshProfiles && $includeProfiles) ? Cache::get($cacheKey) : null;

        return $this->withClient($olt, function (CliClient $client) use ($includeProfiles, $cachedProfiles, $cacheKey) {
            $onus = $this->unconfigured($client->command('show gpon onu uncfg'));
            $profiles = $cachedProfiles;
            if ($includeProfiles && $profiles === null) {
                $profiles = $this->readProfilesFromClient($client);
                Cache::put($cacheKey, $profiles, 300);
            }

            return ['onus' => $onus, 'profiles' => $profiles ?? $this->emptyProfiles()];
        });
    }

    public function oltProfiles(Olt $olt, bool $refresh = false): array
    {
        $cacheKey = $this->profileCacheKey($olt);
        if (! $refresh && ($cached = Cache::get($cacheKey)) !== null) {
            return $cached;
        }

        return $this->withClient($olt, function (CliClient $client) use ($cacheKey) {
            $profiles = $this->readProfilesFromClient($client);
            Cache::put($cacheKey, $profiles, 300);

            return $profiles;
        });
    }

    public function cloneTemplate(Olt $olt, Onu $sourceOnu): array
    {
        $sourceOnu->loadMissing('port');
        $portIface = $sourceOnu->port?->interface_name;
        if (! $portIface || ! str_starts_with($portIface, 'gpon-olt_')) {
            throw new OltConnectionException('ONU referensi tidak memiliki interface GPON yang valid.', 'configuration');
        }
        $onuIface = str_replace('gpon-olt_', 'gpon-onu_', $portIface).':'.$sourceOnu->onu_index;
        $oldSn = strtoupper((string) $sourceOnu->sn);

        return $this->withClient($olt, function (CliClient $client) use ($sourceOnu, $onuIface, $oldSn) {
            $interfaceRaw = $client->command('show running-config interface '.$onuIface, false, 5, 15, true);
            try {
                $mgmtRaw = $client->command('show onu running config '.$onuIface, false, 5, 15, true);
            } catch (OltConnectionException $e) {
                if ($e->reason !== 'command_rejected') {
                    throw $e;
                }
                $mgmtRaw = $client->command('show running-config pon-onu-mng '.$onuIface, false, 5, 15, true);
            }

            $commands = [];
            $needsPppoe = false;
            $needsMgmtPass = false;

            $extractBlock = function (string $raw, string $headerPrefix) {
                $joined = preg_replace('/(vlan-profile\h+\S+)\r?\n([A-Za-z0-9_.-]+\h+host\b)/', '$1$2', $raw);
                $joined = preg_replace('/(vlan-profile\h+\S+)\r?\n(\h*host\b)/', '$1 $2', $joined);
                $lines = [];
                $inBlock = false;
                foreach (preg_split('/\r?\n/', $joined) as $rawLine) {
                    $line = trim(preg_replace('/\h+/', ' ', $rawLine));
                    if ($line === '' || $line === 'end' || str_starts_with($line, 'Building configuration')) {
                        continue;
                    }
                    if (stripos($line, $headerPrefix) === 0) {
                        $inBlock = true;
                        continue;
                    }
                    if ($inBlock && $line === '!') {
                        break;
                    }
                    if ($inBlock) {
                        $lines[] = $line;
                    }
                }

                return $lines;
            };

            foreach ($extractBlock($interfaceRaw, 'interface '.$onuIface) as $line) {
                if (preg_match('/^(?:name|description)\b/i', $line)) {
                    continue;
                }
                $commands[] = $line;
            }

            $mgmtLines = $extractBlock($mgmtRaw, 'pon-onu-mng '.$onuIface);
            if ($mgmtLines) {
                $commands[] = 'exit';
                $commands[] = 'pon-onu-mng gpon-onu_{{interface}}';
                foreach ($mgmtLines as $line) {
                    if (preg_match('/^name\b/i', $line)) {
                        continue;
                    }
                    $isMgmtWan = preg_match('/^wan-ip\h+\d+\h+mode\h+pppoe\b/i', $line)
                        && (preg_match('/vlan-profile\h+MGMT/i', $line) || ($oldSn !== '' && stripos($line, 'username '.$oldSn) !== false));
                    if ($isMgmtWan) {
                        $line = preg_replace('/\busername\h+\S+/i', 'username {{mgmt_user}}', $line);
                        $line = preg_replace('/\bpassword\h+\S+/i', 'password {{mgmt_password}}', $line);
                        $needsMgmtPass = true;
                    } else {
                        if (preg_match('/\b(username|user)\h+(\S+)/i', $line, $um)) {
                            $uToken = ($oldSn !== '' && strcasecmp($um[2], $oldSn) === 0) ? '{{sn}}' : '{{pppoe_user}}';
                            $line = preg_replace('/\b(username|user)\h+\S+/i', '$1 '.$uToken, $line, 1);
                            if ($uToken === '{{pppoe_user}}') {
                                $needsPppoe = true;
                            }
                        }
                        if (preg_match('/\bpassword\h+\S+/i', $line)) {
                            $line = preg_replace('/\bpassword\h+\S+/i', 'password {{pppoe_password}}', $line);
                            $needsPppoe = true;
                        }
                    }
                    if ($oldSn !== '' && stripos($line, $oldSn) !== false) {
                        $line = str_ireplace($oldSn, '{{sn}}', $line);
                    }
                    $commands[] = $line;
                }
            }

            return [
                'source_onu_id' => $sourceOnu->id,
                'source_name' => $sourceOnu->name ?: $sourceOnu->sn,
                'source_interface' => $onuIface,
                'onu_type' => $sourceOnu->onu_type ?: 'F609',
                'vlan_id' => $sourceOnu->vlan_id,
                'commands' => $commands,
                'needs_pppoe' => $needsPppoe,
                'needs_mgmt_password' => $needsMgmtPass,
            ];
        });
    }

    public function validateCustomCommands(array $commands): void
    {
        $allowedPlaceholders = ['interface', 'port', 'onu_index', 'sn', 'name', 'description', 'pppoe_user', 'pppoe_password', 'mgmt_user', 'mgmt_password'];
        foreach ($commands as $command) {
            if (preg_match(self::BLOCKED_CUSTOM_REGEX, $command)) {
                throw new OltConnectionException('Perintah CLI tidak diizinkan pada template registrasi ONU: '.$command, 'configuration');
            }
            preg_match_all('/\{\{([^}]+)\}\}/', $command, $vars);
            if ($unknown = array_diff($vars[1], $allowedPlaceholders)) {
                throw new OltConnectionException('Placeholder CLI tidak dikenal: '.implode(', ', $unknown), 'configuration');
            }
            if (preg_match('/\b(?:password|passwd|secret|community)\s+(?!\{\{(?:pppoe_password|mgmt_password)\}\})\S+/i', $command)) {
                throw new OltConnectionException('Gunakan placeholder {{pppoe_password}} atau {{mgmt_password}}, jangan tulis password langsung di CLI.', 'configuration');
            }
        }
    }

    public function commands(?ServiceProfile $profile, array $p, ?string $user = null, ?string $password = null, ?string $mgmtPassword = null): array
    {
        $port = $p['frame'].'/'.$p['slot'].'/'.$p['port'];
        $interface = $port.':'.$p['onu_index'];

        // Preserve exact legacy behavior when invoked strictly via ServiceProfile without flexible overrides
        if ($profile && empty($p['_flexible'])) {
            $commands = ['configure terminal', 'interface gpon-olt_'.$port, 'onu '.$p['onu_index'].' type '.$profile->onu_type.' sn '.$p['sn'], 'exit', 'interface gpon-onu_'.$interface, 'name '.$p['name']];
            if (in_array($profile->mode, ['bridge', 'pppoe'], true)) {
                array_push($commands, 'tcont 1 profile '.$profile->upstream_profile, 'gemport 1 tcont 1', 'gemport 1 traffic-limit downstream '.$profile->downstream_profile, 'service-port 1 vport 1 user-vlan '.$profile->vlan_id.' vlan '.$profile->vlan_id, 'exit', 'pon-onu-mng gpon-onu_'.$interface, 'service internet gemport 1 vlan '.$profile->vlan_id);
                if ($profile->mode === 'pppoe') {
                    $commands[] = 'wan-ip 1 mode pppoe username '.($user ?? '{{pppoe_user}}').' password '.($password ?? '{{pppoe_password}}').' vlan-profile '.$profile->wan_profile.' host 1';
                }
            }
            if ($profile->mode === 'custom') {
                $values = ['{{interface}}' => $interface, '{{port}}' => $port, '{{onu_index}}' => (string) $p['onu_index'], '{{sn}}' => $p['sn'], '{{name}}' => $p['name'], '{{pppoe_user}}' => $user ?? '{{pppoe_user}}', '{{pppoe_password}}' => $password ?? '{{pppoe_password}}'];
                foreach ($profile->commands ?? [] as $command) {
                    $commands[] = strtr($command, $values);
                }
            }
            $commands[] = 'end';

            return $commands;
        }

        $mode = $p['mode'] ?? ($profile?->mode ?: 'registration');
        $onuType = $p['onu_type'] ?? ($profile?->onu_type ?: 'F609');
        $desc = trim((string) ($p['description'] ?? ''));
        $mgmtUser = trim((string) ($p['mgmt_user'] ?? '')) ?: $p['sn'];
        $values = [
            '{{interface}}' => $interface,
            '{{port}}' => $port,
            '{{onu_index}}' => (string) $p['onu_index'],
            '{{sn}}' => $p['sn'],
            '{{name}}' => $p['name'],
            '{{description}}' => $desc,
            '{{pppoe_user}}' => $user ?? '{{pppoe_user}}',
            '{{pppoe_password}}' => $password ?? '{{pppoe_password}}',
            '{{mgmt_user}}' => $mgmtUser,
            '{{mgmt_password}}' => $mgmtPassword ?? '{{mgmt_password}}',
        ];

        $commands = [
            'configure terminal',
            'interface gpon-olt_'.$port,
            'onu '.$p['onu_index'].' type '.$onuType.' sn '.$p['sn'],
            'exit',
            'interface gpon-onu_'.$interface,
            'name '.$p['name'],
        ];
        if ($desc !== '') {
            $commands[] = 'description '.$desc;
        }

        // If operator supplied custom CLI lines (custom mode or manually edited preview)
        if (! empty($p['custom_commands']) && is_array($p['custom_commands'])) {
            foreach ($p['custom_commands'] as $line) {
                $line = trim((string) $line);
                if ($line === '') {
                    continue;
                }
                $commands[] = strtr($line, $values);
            }
            $commands[] = 'end';

            return $commands;
        }

        if ($mode === 'custom' && $profile) {
            foreach ($profile->commands ?? [] as $command) {
                $commands[] = strtr($command, $values);
            }
            $commands[] = 'end';

            return $commands;
        }

        if ($mode === 'registration') {
            $commands[] = 'end';

            return $commands;
        }

        $up = $p['upstream_profile'] ?? $profile?->upstream_profile;
        $down = $p['downstream_profile'] ?? $profile?->downstream_profile;
        $vlan = isset($p['vlan_id']) && $p['vlan_id'] !== null ? (int) $p['vlan_id'] : $profile?->vlan_id;
        $svlan = ! empty($p['svlan_id']) ? (int) $p['svlan_id'] : null;
        $wanProfile = $p['wan_profile'] ?? $profile?->wan_profile;
        $enableMgmt = $mode === 'bridge_mgmt' && ! empty($p['enable_mgmt']);

        // Interface gpon-onu block
        $commands[] = 'tcont 1 profile '.$up;
        if ($enableMgmt && ! empty($p['mgmt_upstream_profile'])) {
            $commands[] = 'tcont 2 profile '.$p['mgmt_upstream_profile'];
        }
        $commands[] = 'gemport 1 name internet tcont 1';
        if (! empty($down)) {
            $commands[] = 'gemport 1 traffic-limit downstream '.$down;
        }
        if ($enableMgmt) {
            $commands[] = 'gemport 2 name mgmt tcont 2';
            if (! empty($p['mgmt_downstream_profile'])) {
                $commands[] = 'gemport 2 traffic-limit downstream '.$p['mgmt_downstream_profile'];
            }
        }

        $sp1 = 'service-port 1 vport 1 user-vlan '.$vlan.' vlan '.$vlan;
        if ($svlan) {
            $sp1 .= ' svlan '.$svlan;
        }
        $commands[] = $sp1;

        if ($enableMgmt && ! empty($p['mgmt_vlan_id'])) {
            $mgmtVlan = (int) $p['mgmt_vlan_id'];
            $commands[] = 'service-port 2 vport 2 user-vlan '.$mgmtVlan.' vlan '.$mgmtVlan;
            $commands[] = 'pppoe-intermediate-agent enable vport 2';
        } elseif ($mode === 'pppoe') {
            $commands[] = 'pppoe-intermediate-agent enable vport 1';
        }

        // pon-onu-mng block
        $commands[] = 'exit';
        $commands[] = 'pon-onu-mng gpon-onu_'.$interface;
        $commands[] = 'service '.($mode === 'pppoe' ? 'INTERNET' : 'internet').' gemport 1 vlan '.$vlan;

        if ($enableMgmt && ! empty($p['mgmt_vlan_id'])) {
            $mgmtVlan = (int) $p['mgmt_vlan_id'];
            $commands[] = 'service mgmt gemport 2 vlan '.$mgmtVlan;
            if (! empty($p['mgmt_wan_profile'])) {
                $commands[] = 'wan-ip 1 mode pppoe username '.$mgmtUser.' password '.($mgmtPassword ?? '{{mgmt_password}}').' vlan-profile '.$p['mgmt_wan_profile'].' host 1';
            }
        }

        if ($mode === 'pppoe') {
            $pppoeU = $user ?? '{{pppoe_user}}';
            $pppoeP = $password ?? '{{pppoe_password}}';
            $commands[] = 'wan-ip 1 mode pppoe username '.$pppoeU.' password '.$pppoeP.' vlan-profile '.$wanProfile.' host 1';
            if (! empty($p['enable_ping'])) {
                $commands[] = 'wan-ip 1 ping-response enable traceroute-response enable';
            }
            if (! empty($p['enable_veip_nat'])) {
                $commands[] = 'vlan port veip_1 mode hybrid';
                $commands[] = 'pppoe 1 nat enable user '.$pppoeU.' password '.$pppoeP;
                $commands[] = 'wan 1 service internet host 1';
            }
        }

        // Per-port LAN VLAN configuration (tag / trunk / hybrid / transparent)
        foreach ($p['lan_ports'] ?? [] as $lp) {
            $ethNum = (int) ($lp['port'] ?? 0);
            $lpMode = strtolower((string) ($lp['mode'] ?? 'none'));
            if ($ethNum < 1 || $ethNum > 4 || $lpMode === 'none') {
                continue;
            }
            $eth = 'eth_0/'.$ethNum;
            $lpVlan = ! empty($lp['vlan']) ? (int) $lp['vlan'] : $vlan;
            $lpPri = isset($lp['priority']) && $lp['priority'] !== '' && $lp['priority'] !== null ? (int) $lp['priority'] : null;
            if ($lpMode === 'tag' && $lpVlan) {
                $commands[] = 'vlan port '.$eth.' mode tag vlan '.$lpVlan.($lpPri !== null && $lpPri > 0 ? ' pri '.$lpPri : '');
            } elseif ($lpMode === 'trunk') {
                $vlanList = trim((string) ($lp['vlans'] ?? '')) ?: (string) $lpVlan;
                $commands[] = 'vlan port '.$eth.' mode trunk';
                if ($vlanList !== '') {
                    $commands[] = 'vlan port '.$eth.' vlan '.$vlanList;
                }
            } elseif ($lpMode === 'hybrid') {
                $cmd = 'vlan port '.$eth.' mode hybrid';
                if ($lpVlan) {
                    $cmd .= ' def-vlan '.$lpVlan;
                    if ($lpPri !== null && $lpPri > 0) {
                        $cmd .= ' def-pri '.$lpPri;
                    }
                }
                $commands[] = $cmd;
                $extraVlans = trim((string) ($lp['vlans'] ?? ''));
                if ($extraVlans !== '') {
                    $commands[] = 'vlan port '.$eth.' vlan '.$extraVlans;
                }
            } elseif ($lpMode === 'transparent') {
                $commands[] = 'vlan port '.$eth.' mode transparent';
            }
        }

        if (! empty($p['enable_remote_web'])) {
            $commands[] = 'security-mgmt 211 state enable ingress-type lan protocol web';
            $commands[] = 'security-mgmt 212 state enable mode forward protocol web';
        }

        $commands[] = 'end';

        return $commands;
    }

    public function check(Olt $olt, array $p): void
    {
        $this->withClient($olt, function (CliClient $client) use ($p) {
            $this->preflight($client, $p);
        });
    }

    private function preflight(CliClient $client, array $p): void
    {
        $detected = $this->unconfigured($client->command('show gpon onu uncfg'));
        $match = array_filter($detected, fn ($o) => $o['frame'] === $p['frame'] && $o['slot'] === $p['slot'] && $o['port'] === $p['port'] && $o['sn'] === $p['sn']);
        if (! $match) {
            throw new OltConnectionException('ONU tidak lagi terdeteksi pada PON tujuan. Pindai ulang sebelum mendaftarkan.', 'configuration');
        }
        $port = 'gpon-olt_'.$p['frame'].'/'.$p['slot'].'/'.$p['port'];
        $configured = $this->parser->configuredOnus($client->command('show running-config interface '.$port), $port);
        if (isset($configured[$p['frame'].'/'.$p['slot'].'/'.$p['port'].':'.$p['onu_index']])) {
            throw new OltConnectionException('ID ONU sudah terpakai pada perangkat. Pilih ID lain.', 'configuration');
        }
    }

    public function apply(Olt $olt, ?ServiceProfile $profile, array $p, ?string $user, ?string $password, ?string $mgmtPassword = null): string
    {
        if ($profile && empty($p['_flexible']) && $profile->mode === 'custom' && ! ($profile->verification ?? [])) {
            throw new OltConnectionException('Profil custom memerlukan baris verifikasi hasil sebelum diterapkan.', 'configuration');
        }

        return $this->withClient($olt, function (CliClient $client) use ($profile, $p, $user, $password, $mgmtPassword) {
            $client->addSecrets(array_values(array_filter([$password, $mgmtPassword])));
            $this->preflight($client, $p);
            $writes = false;
            try {
                foreach ($this->commands($profile, $p, $user, $password, $mgmtPassword) as $command) {
                    if (str_starts_with($command, 'onu ')) {
                        $writes = true;
                    }
                    $client->command($command);
                }
                $port = 'gpon-olt_'.$p['frame'].'/'.$p['slot'].'/'.$p['port'];
                $rows = $this->parser->configuredOnus($client->command('show running-config interface '.$port), $port);
                $key = $p['frame'].'/'.$p['slot'].'/'.$p['port'].':'.$p['onu_index'];
                if (($rows[$key]['sn'] ?? null) !== $p['sn']) {
                    throw new OltConnectionException('Pendaftaran belum dapat diverifikasi dari konfigurasi OLT.', 'provision_uncertain');
                }
                $this->verifyServices($client, $profile, $p, $user, $password, $mgmtPassword);

                return 'Pendaftaran ONU terverifikasi di OLT. Inventaris dijadwalkan untuk diperbarui.';
            } catch (OltConnectionException $e) {
                throw new OltConnectionException(($writes ? 'Konfigurasi mungkin sudah diterapkan sebagian. Periksa perangkat sebelum mencoba ulang. ' : '').$e->getMessage(), $writes ? 'provision_uncertain' : $e->reason);
            }
        });
    }

    private function verifyServices(CliClient $client, ?ServiceProfile $profile, array $p, ?string $user, ?string $password, ?string $mgmtPassword = null): void
    {
        $i = 'gpon-onu_'.$p['frame'].'/'.$p['slot'].'/'.$p['port'].':'.$p['onu_index'];
        $interface = $client->command('show running-config interface '.$i, false, 5, 15, true);
        $parser = app(OnuToolParser::class);
        $lines = $parser->lines($interface);
        if (! in_array('interface '.$i, $lines, true) || ! in_array('name '.$p['name'], $lines, true)) {
            throw new OltConnectionException('Nama atau blok interface ONU belum sesuai hasil provisioning.', 'provision_uncertain');
        }

        // Legacy strict ServiceProfile verification
        if ($profile && empty($p['_flexible'])) {
            if ($profile->mode === 'registration') {
                return;
            }
            $read = app(OnuToolService::class)->read($client, $i);
            $state = $read['state'];
            $matches = function (string $section, array $expected) use ($state): bool {
                foreach ($state[$section] ?? [] as $row) {
                    $match = true;
                    foreach ($expected as $key => $value) {
                        if ((string) ($row[$key] ?? '') !== (string) $value) {
                            $match = false;
                            break;
                        }
                    }
                    if ($match) {
                        return true;
                    }
                }

                return false;
            };
            if (in_array($profile->mode, ['bridge', 'pppoe'], true)) {
                $ok = $matches('tcont', ['id' => 1, 'profile' => $profile->upstream_profile])
                    && $matches('gem', ['id' => 1, 'tcont_id' => 1, 'profile' => $profile->downstream_profile])
                    && $matches('service', ['id' => 1, 'gem_id' => 1, 'vlan' => $profile->vlan_id, 'user_vlan' => $profile->vlan_id, 'status' => 'Aktif'])
                    && $matches('onu_service', ['name' => 'internet', 'gem_id' => 1, 'vlan' => $profile->vlan_id]);
                if ($profile->mode === 'pppoe') {
                    $ok = $ok && $matches('wan', ['id' => 1, 'mode' => 'pppoe', 'username' => $user, 'password' => $password, 'vlan_profile' => $profile->wan_profile, 'host' => 1]);
                }
                if (! $ok) {
                    throw new OltConnectionException('Readback T-CONT/GEM/VLAN/service/WAN belum cocok. Hasil provisioning perlu diperiksa; jangan ulangi otomatis.', 'provision_uncertain');
                }
            } else {
                $values = ['{{sn}}' => $p['sn'], '{{name}}' => $p['name'], '{{onu_index}}' => (string) $p['onu_index'], '{{pppoe_user}}' => $user ?? '', '{{pppoe_password}}' => $password ?? ''];
                foreach ($profile->verification as $rule) {
                    $actual = $parser->lines($read['backup'][$rule['scope']]);
                    $expected = strtr($rule['line'], $values);
                    $found = in_array($expected, $actual, true);
                    if ($found === ($rule['absent'] ?? false)) {
                        throw new OltConnectionException('Konfigurasi custom belum memenuhi baris verifikasi. Periksa hasil sebelum mengulang.', 'provision_uncertain');
                    }
                }
            }

            return;
        }

        // Flexible mode verification
        $mode = $p['mode'] ?? 'registration';
        if ($mode === 'registration' || ! empty($p['custom_commands'])) {
            return;
        }
        $read = app(OnuToolService::class)->read($client, $i);
        $state = $read['state'];
        $matches = function (string $section, array $expected) use ($state): bool {
            foreach ($state[$section] ?? [] as $row) {
                $match = true;
                foreach ($expected as $key => $value) {
                    if ($value === null || $value === '') {
                        continue;
                    }
                    if (strcasecmp((string) ($row[$key] ?? ''), (string) $value) !== 0) {
                        $match = false;
                        break;
                    }
                }
                if ($match) {
                    return true;
                }
            }

            return false;
        };
        $ok = $matches('tcont', ['id' => 1, 'profile' => $p['upstream_profile'] ?? ''])
            && $matches('gem', ['id' => 1, 'tcont_id' => 1])
            && $matches('service', ['id' => 1, 'gem_id' => 1, 'vlan' => $p['vlan_id'] ?? '']);
        if ($mode === 'pppoe') {
            $ok = $ok && $matches('wan', ['id' => 1, 'mode' => 'pppoe', 'username' => $user, 'vlan_profile' => $p['wan_profile'] ?? '']);
        }
        if (! $ok) {
            throw new OltConnectionException('Readback layanan T-CONT/GEM/VLAN belum cocok dengan rencana registrasi. Periksa perangkat sebelum mengulang.', 'provision_uncertain');
        }
    }

    private function emptyProfiles(): array
    {
        return ['onu_types' => [], 'tcont' => [], 'traffic' => [], 'vlan' => [], 'ip' => [], 'warnings' => []];
    }

    private function readProfilesFromClient(CliClient $client): array
    {
        $toolParser = app(OnuToolParser::class);
        $profiles = $this->emptyProfiles();
        try {
            $profiles['onu_types'] = $this->onuTypes($client->command('show onu-type', false, 5, 15, true));
        } catch (OltConnectionException $e) {
            if ($e->reason !== 'command_rejected') {
                throw $e;
            }
            $profiles['warnings'][] = 'Daftar onu-type tidak didukung firmware ini.';
        }
        foreach (['tcont' => 'show gpon profile tcont', 'traffic' => 'show gpon profile traffic', 'vlan' => 'show gpon onu profile vlan', 'ip' => 'show gpon onu profile ip'] as $key => $command) {
            try {
                $profiles[$key] = $toolParser->profiles($client->command($command, false, 5, 15, true));
            } catch (OltConnectionException $e) {
                if ($e->reason !== 'command_rejected') {
                    throw $e;
                }
                $profiles['warnings'][] = 'Daftar profil '.$key.' tidak didukung firmware ini.';
            }
        }

        return $profiles;
    }

    private function profileCacheKey(Olt $olt): string
    {
        $sig = hash('sha256', json_encode(array_intersect_key($olt->getRawOriginal(), array_flip(['connection_mode', 'ip_address', 'telnet_port', 'cli_transport', 'telnet_user', 'telnet_pass_enc']))));

        return 'nms:zte-provision-profiles:'.$olt->tenant_id.':'.$olt->id.':'.$sig;
    }

    private function withClient(Olt $olt, callable $callback): mixed
    {
        app(OltCapabilities::class)->requireSupported($olt);
        $client = $this->driver->client($olt);
        try {
            $client->connect($olt);

            return $callback($client);
        } finally {
            $client->close();
        }
    }
}
