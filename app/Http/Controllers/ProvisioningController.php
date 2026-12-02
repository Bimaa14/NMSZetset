<?php

namespace App\Http\Controllers;

use App\Models\{Olt, Onu, ProvisionPlan, ServiceProfile};
use App\Services\{AuditRecorder, DemoOltOperations};
use App\Services\Olt\{OltConnectionException, OltOperationService, RealOltOperations, ZteProvisioningService};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Gate};
use Illuminate\Validation\Rule;

class ProvisioningController extends Controller
{
    private function olt(Request $r, int $id): Olt
    {
        $olt = Olt::where('tenant_id', $r->user()->tenant_id)->findOrFail($id);
        Gate::authorize('sync', $olt);
        app(\App\Services\Olt\OltCapabilities::class)->requireFeature($olt, 'provision');

        return $olt;
    }

    private function connection(Olt $o): string
    {
        return hash('sha256', json_encode(array_intersect_key($o->getRawOriginal(), array_flip(['connection_mode', 'ip_address', 'telnet_port', 'cli_transport', 'telnet_user', 'telnet_pass_enc', 'ssh_host_key_sha256']))));
    }

    private function signature(?ServiceProfile $p, array $params = []): string
    {
        if ($p) {
            return hash('sha256', json_encode($p->only(['name', 'onu_type', 'mode', 'upstream_profile', 'downstream_profile', 'vlan_id', 'wan_profile', 'commands', 'verification'])));
        }

        return hash('sha256', json_encode($params));
    }

    public function profiles(Request $r)
    {
        abort_unless($r->user()->allows('operate'), 403);

        return response()->json(['profiles' => ServiceProfile::where('tenant_id', $r->user()->tenant_id)->where('is_active', true)->get()]);
    }

    public function saveProfile(Request $r, AuditRecorder $audit, ?int $id = null)
    {
        abort_unless($r->user()->allows('manage'), 403);
        $p = $id ? ServiceProfile::where('tenant_id', $r->user()->tenant_id)->findOrFail($id) : new ServiceProfile(['tenant_id' => $r->user()->tenant_id]);
        $token = ['nullable', 'string', 'max:80', 'regex:/^[A-Za-z0-9_.-]+$/'];
        $d = $r->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('service_profiles')->where('tenant_id', $r->user()->tenant_id)->ignore($id)],
            'onu_type' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9_.-]+$/'],
            'mode' => 'required|in:registration,bridge,pppoe,custom',
            'upstream_profile' => array_merge(['required_if:mode,bridge,pppoe'], $token),
            'downstream_profile' => array_merge(['required_if:mode,bridge,pppoe'], $token),
            'vlan_id' => 'nullable|required_if:mode,bridge,pppoe|integer|min:1|max:4094',
            'wan_profile' => array_merge(['required_if:mode,pppoe'], $token),
            'commands' => 'nullable|required_if:mode,custom|array|max:80',
            'commands.*' => 'required|string|max:512|regex:/^[\x20-\x7e]+$/',
        ]);
        $d += $r->validate([
            'verification' => 'nullable|required_if:mode,custom|array|min:1|max:80',
            'verification.*.scope' => 'required|in:interface,management',
            'verification.*.line' => 'required|string|max:512|regex:/^[\x20-\x7e]+$/',
            'verification.*.absent' => 'sometimes|boolean',
        ]);
        foreach (array_merge($d['commands'] ?? [], array_column($d['verification'] ?? [], 'line')) as $command) {
            preg_match_all('/\{\{([^}]+)\}\}/', $command, $vars);
            abort_if(array_diff($vars[1], ['interface', 'port', 'onu_index', 'sn', 'name', 'description', 'pppoe_user', 'pppoe_password', 'mgmt_user', 'mgmt_password']), 422, 'Placeholder template tidak dikenal.');
            abort_if(preg_match('/\b(?:password|passwd|secret|community)\s+(?!\{\{(?:pppoe_password|mgmt_password)\}\})\S+/i', $command), 422, 'Gunakan placeholder password, jangan simpan rahasia di template.');
        }
        $p->fill($d)->save();
        $audit->record($r, 'service_profile.save', $p->name);

        return response()->json(['message' => 'Profil layanan disimpan.', 'profile' => $p], $id ? 200 : 201);
    }

    public function deleteProfile(Request $r, int $id, AuditRecorder $audit)
    {
        abort_unless($r->user()->allows('manage'), 403);
        $p = ServiceProfile::where('tenant_id', $r->user()->tenant_id)->findOrFail($id);
        $p->update(['is_active' => false]);
        $audit->record($r, 'service_profile.archive', $p->name);

        return response()->json(['message' => 'Profil layanan diarsipkan.']);
    }

    public function discover(Request $r, int $id, ZteProvisioningService $service, RealOltOperations $real)
    {
        $olt = $this->olt($r, $id);
        $cachedOnly = $r->boolean('cached');
        $withProfiles = $r->boolean('with_profiles');
        $refreshProfiles = $r->boolean('refresh_profiles');
        $oltProfiles = null;

        if ($olt->connection_mode === 'real') {
            if ($cachedOnly && $olt->unconfigured_scanned_at !== null) {
                $rows = $olt->unconfigured_onus ?? [];
            } else {
                $result = $real->readOnly($olt, fn () => $withProfiles
                    ? $service->discoverAndProfiles($olt, true, $refreshProfiles)
                    : ['onus' => $service->discover($olt), 'profiles' => null]);
                $rows = $result['onus'];
                $oltProfiles = $result['profiles'];
                $olt->update(['unconfigured_onus' => $rows, 'unconfigured_scanned_at' => now()]);
            }
        } else {
            $rows = $olt->unconfigured_onus ?? [];
        }

        return response()->json([
            'source' => $olt->connection_mode,
            'onus' => $rows,
            'scanned_at' => $olt->unconfigured_scanned_at?->toIso8601String(),
            'olt_profiles' => $oltProfiles,
            'ports' => $olt->ports()->current()->get(),
            'registered' => $olt->onus()->current()->get(['id', 'olt_port_id', 'onu_index', 'sn', 'name', 'onu_type', 'vlan_id', 'phase_state']),
        ]);
    }

    public function oltProfiles(Request $r, int $id, ZteProvisioningService $service, RealOltOperations $real)
    {
        $olt = $this->olt($r, $id);
        if ($olt->connection_mode !== 'real') {
            return response()->json([
                'source' => $olt->connection_mode,
                'profiles' => [
                    'onu_types' => [['name' => 'F609', 'description' => '4ETH,2POTS,WIFI'], ['name' => 'F660', 'description' => '4ETH,2POTS,WIFI'], ['name' => 'ALL', 'description' => 'Generic GPON']],
                    'tcont' => [['name' => 'UP-10M'], ['name' => 'UP-100M'], ['name' => '1GB']],
                    'traffic' => [['name' => 'DOWN-10M'], ['name' => 'DOWN-100M']],
                    'vlan' => [['name' => 'MGMT-ONU'], ['name' => 'INTERNET']],
                    'ip' => [],
                    'warnings' => [],
                ],
            ]);
        }
        $profiles = $real->readOnly($olt, fn () => $service->oltProfiles($olt, $r->boolean('refresh')));

        return response()->json(['source' => 'real', 'profiles' => $profiles]);
    }

    public function cloneTemplate(Request $r, int $id, int $onuId, ZteProvisioningService $service, RealOltOperations $real)
    {
        $olt = $this->olt($r, $id);
        $sourceOnu = $olt->onus()->current()->with('port')->findOrFail($onuId);
        if ($olt->connection_mode !== 'real') {
            return response()->json([
                'source_onu_id' => $sourceOnu->id,
                'source_name' => $sourceOnu->name ?: $sourceOnu->sn,
                'onu_type' => $sourceOnu->onu_type ?: 'F609',
                'vlan_id' => $sourceOnu->vlan_id,
                'commands' => ['tcont 1 profile UP-100M', 'gemport 1 tcont 1', 'service-port 1 vport 1 user-vlan '.($sourceOnu->vlan_id ?: 100).' vlan '.($sourceOnu->vlan_id ?: 100)],
                'needs_pppoe' => false,
                'needs_mgmt_password' => false,
            ]);
        }
        $template = $real->readOnly($olt, fn () => $service->cloneTemplate($olt, $sourceOnu));

        return response()->json($template)->header('Cache-Control', 'no-store');
    }

    public function preview(Request $r, int $id, ZteProvisioningService $service, RealOltOperations $real)
    {
        $olt = $this->olt($r, $id);
        $token = ['nullable', 'string', 'max:80', 'regex:/^[A-Za-z0-9_.\/-]+$/'];
        $flexibleKeys = ['mode', 'onu_type', 'description', 'upstream_profile', 'downstream_profile', 'vlan_id', 'svlan_id', 'wan_profile', 'enable_mgmt', 'mgmt_upstream_profile', 'mgmt_downstream_profile', 'mgmt_vlan_id', 'mgmt_wan_profile', 'mgmt_user', 'lan_ports', 'enable_remote_web', 'enable_veip_nat', 'enable_ping', 'custom_commands'];
        $isFlexible = ! $r->filled('profile_id') || count(array_intersect(array_keys($r->all()), $flexibleKeys)) > 0;

        $rules = [
            'profile_id' => [$isFlexible ? 'nullable' : 'required', 'integer'],
            'frame' => 'required|integer|min:1|max:255',
            'slot' => 'required|integer|min:1|max:255',
            'port' => 'required|integer|min:1|max:32',
            'onu_index' => 'required|integer|min:1|max:256',
            'sn' => 'required|string|regex:/^[A-Za-z]{4}[A-Fa-f0-9]{8}$/',
            'name' => ['required', 'string', 'max:80', $isFlexible ? 'regex:/^[A-Za-z0-9_.() -]+$/' : 'regex:/^[A-Za-z0-9_.()-]+$/'],
        ];

        if ($isFlexible) {
            $rules += [
                'mode' => 'nullable|in:registration,bridge,bridge_mgmt,pppoe,custom',
                'onu_type' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9_.-]+$/'],
                'description' => ['nullable', 'string', 'max:80', 'regex:/^[A-Za-z0-9_.() \/-]+$/'],
                'upstream_profile' => $token,
                'downstream_profile' => $token,
                'vlan_id' => 'nullable|integer|min:1|max:4094',
                'svlan_id' => 'nullable|integer|min:1|max:4094',
                'wan_profile' => $token,
                'enable_mgmt' => 'sometimes|boolean',
                'mgmt_upstream_profile' => $token,
                'mgmt_downstream_profile' => $token,
                'mgmt_vlan_id' => 'nullable|integer|min:1|max:4094',
                'mgmt_wan_profile' => $token,
                'mgmt_user' => ['nullable', 'string', 'max:80', 'regex:/^[A-Za-z0-9_.@+-]+$/'],
                'enable_remote_web' => 'sometimes|boolean',
                'enable_veip_nat' => 'sometimes|boolean',
                'enable_ping' => 'sometimes|boolean',
                'lan_ports' => 'nullable|array|max:4',
                'lan_ports.*.port' => 'required|integer|min:1|max:4',
                'lan_ports.*.mode' => 'required|in:none,tag,trunk,hybrid,transparent',
                'lan_ports.*.vlan' => 'nullable|integer|min:1|max:4094',
                'lan_ports.*.vlans' => ['nullable', 'string', 'max:80', 'regex:/^[0-9,\-]+$/'],
                'lan_ports.*.priority' => 'nullable|integer|min:0|max:7',
                'custom_commands' => 'nullable|array|max:80',
                'custom_commands.*' => 'required|string|max:512|regex:/^[\x20-\x7e]+$/',
            ];
        }

        $d = $r->validate($rules);
        foreach (['frame', 'slot', 'port', 'onu_index'] as $key) {
            $d[$key] = (int) $d[$key];
        }
        $d['sn'] = strtoupper($d['sn']);
        $d['name'] = trim(preg_replace('/\h+/', ' ', $d['name']));

        $profile = ! empty($d['profile_id'])
            ? ServiceProfile::where('tenant_id', $olt->tenant_id)->where('is_active', true)->findOrFail($d['profile_id'])
            : null;
        unset($d['profile_id']);

        if ($isFlexible) {
            $d['_flexible'] = true;
            $d['mode'] = $d['mode'] ?? ($profile?->mode ?: 'registration');
            $d['onu_type'] = $d['onu_type'] ?? ($profile?->onu_type ?: 'F609');
            $d['upstream_profile'] = $d['upstream_profile'] ?? $profile?->upstream_profile;
            $d['downstream_profile'] = array_key_exists('downstream_profile', $d) ? $d['downstream_profile'] : $profile?->downstream_profile;
            $d['vlan_id'] = isset($d['vlan_id']) ? (int) $d['vlan_id'] : $profile?->vlan_id;
            $d['wan_profile'] = $d['wan_profile'] ?? $profile?->wan_profile;

            if (! empty($d['custom_commands'])) {
                $service->validateCustomCommands($d['custom_commands']);
            } elseif ($d['mode'] === 'custom') {
                abort_if(! $profile || ! ($profile->commands ?? []), 422, 'Mode CLI custom membutuhkan minimal 1 baris perintah.');
                $service->validateCustomCommands($profile->commands);
            } elseif (in_array($d['mode'], ['bridge', 'bridge_mgmt', 'pppoe'], true)) {
                abort_if(empty($d['upstream_profile']), 422, 'Profil T-CONT upstream wajib diisi.');
                abort_if(empty($d['vlan_id']), 422, 'VLAN layanan wajib diisi.');
                if ($d['mode'] === 'pppoe') {
                    abort_if(empty($d['wan_profile']), 422, 'WAN VLAN profile wajib diisi untuk mode PPPoE.');
                }
                if ($d['mode'] === 'bridge_mgmt' && ! empty($d['enable_mgmt'])) {
                    abort_if(empty($d['mgmt_upstream_profile']), 422, 'Profil T-CONT MGMT wajib diisi saat layanan MGMT aktif.');
                    abort_if(empty($d['mgmt_vlan_id']), 422, 'VLAN MGMT wajib diisi saat layanan MGMT aktif.');
                }
            }
        }

        $d['_connection'] = $this->connection($olt);
        if ($olt->connection_mode === 'real') {
            $real->readOnly($olt, fn () => $service->check($olt, $d));
        } else {
            app(DemoOltOperations::class)->requireAvailable();
        }

        $commands = $service->commands($profile, $d);
        $joined = implode("\n", $commands);
        $nonce = bin2hex(random_bytes(32));
        $plan = ProvisionPlan::create([
            'tenant_id' => $olt->tenant_id,
            'olt_id' => $olt->id,
            'created_by' => $r->user()->id,
            'service_profile_id' => $profile?->id,
            'confirmation_hash' => hash('sha256', $nonce),
            'profile_signature' => $this->signature($profile, $d),
            'parameters' => $d,
            'expires_at' => now()->addMinutes(10),
        ]);

        return response()->json([
            'plan' => $plan,
            'confirmation_token' => $nonce,
            'commands' => $commands,
            'needs_pppoe' => str_contains($joined, '{{pppoe_user}}') || str_contains($joined, '{{pppoe_password}}'),
            'needs_mgmt_password' => str_contains($joined, '{{mgmt_password}}'),
            'source' => $olt->connection_mode,
        ])->header('Cache-Control', 'no-store');
    }

    public function apply(Request $r, int $id, ZteProvisioningService $service, RealOltOperations $real, AuditRecorder $audit, OltOperationService $operations)
    {
        $olt = $this->olt($r, $id);
        $r->validate([
            'plan_id' => 'required|integer',
            'confirmation_token' => 'required|string|size:64',
            'pppoe_user' => 'nullable|string|max:100|regex:/^[A-Za-z0-9_.@+-]+$/',
            'pppoe_password' => 'nullable|string|max:100|regex:/^[A-Za-z0-9_.@!#$%&*+\/:=^~-]+$/',
            'mgmt_password' => 'nullable|string|max:100|regex:/^[A-Za-z0-9_.@!#$%&*+\/:=^~-]+$/',
        ]);
        ProvisionPlan::where('tenant_id', $olt->tenant_id)->where('olt_id', $olt->id)->where('created_by', $r->user()->id)->findOrFail($r->input('plan_id'));

        return $real->locked($olt, function () use ($r, $olt, $service, $audit, $operations) {
            $plan = DB::transaction(function () use ($r, $olt, $service) {
                $p = ProvisionPlan::where('tenant_id', $olt->tenant_id)->where('olt_id', $olt->id)->where('created_by', $r->user()->id)->lockForUpdate()->findOrFail($r->input('plan_id'));
                abort_unless($p->status === 'planned' && ! $p->expires_at->isPast() && hash_equals($p->confirmation_hash, hash('sha256', $r->input('confirmation_token'))), 409, 'Rencana sudah dipakai atau kedaluwarsa. Buat pratinjau baru.');
                abort_unless(($p->parameters['_connection'] ?? null) === $this->connection($olt), 409, 'Koneksi OLT berubah. Buat pratinjau ulang.');

                $profile = $p->service_profile_id
                    ? ServiceProfile::where('tenant_id', $olt->tenant_id)->where('is_active', true)->findOrFail($p->service_profile_id)
                    : null;
                abort_unless(hash_equals($p->profile_signature, $this->signature($profile, $p->parameters)), 409, 'Profil berubah. Buat pratinjau ulang.');

                $previewLines = implode("\n", $service->commands($profile, $p->parameters));
                if (str_contains($previewLines, '{{pppoe_user}}') || str_contains($previewLines, '{{pppoe_password}}')) {
                    $r->validate(['pppoe_user' => 'required', 'pppoe_password' => 'required']);
                }
                if (str_contains($previewLines, '{{mgmt_password}}')) {
                    $r->validate(['mgmt_password' => 'required']);
                }

                $p->update(['status' => 'running']);

                return $p;
            });

            $profile = $plan->service_profile_id ? ServiceProfile::findOrFail($plan->service_profile_id) : null;
            abort_unless(hash_equals($plan->profile_signature, $this->signature($profile, $plan->parameters)), 409, 'Profil berubah. Buat pratinjau baru.');

            try {
                $message = (function () use ($r, $olt, $plan, $profile, $service) {
                    if ($olt->connection_mode === 'real') {
                        return $service->apply($olt, $profile, $plan->parameters, $r->input('pppoe_user'), $r->input('pppoe_password'), $r->input('mgmt_password'));
                    }
                    app(DemoOltOperations::class)->requireAvailable();
                    $p = $plan->parameters;
                    $port = $olt->ports()->current()->where('interface_name', 'gpon-olt_'.$p['frame'].'/'.$p['slot'].'/'.$p['port'])->firstOrFail();
                    abort_if($port->onus()->current()->where('onu_index', $p['onu_index'])->exists(), 409, 'ID ONU sudah terpakai.');
                    Onu::create([
                        'tenant_id' => $olt->tenant_id,
                        'olt_id' => $olt->id,
                        'olt_port_id' => $port->id,
                        'onu_index' => $p['onu_index'],
                        'sn' => $p['sn'],
                        'name' => $p['name'],
                        'device_name' => $p['name'],
                        'description' => $p['description'] ?? null,
                        'onu_type' => $p['onu_type'] ?? ($profile?->onu_type ?: 'F609'),
                        'vlan_id' => $p['vlan_id'] ?? $profile?->vlan_id,
                        'pppoe_user' => $r->input('pppoe_user'),
                        'phase_state' => 'offline',
                        'observation_source' => 'simulator',
                        'is_present' => true,
                    ]);
                    app(DemoOltOperations::class)->refreshPortCounts($olt);

                    return 'ONU simulator didaftarkan. Tidak ada perintah ke perangkat fisik.';
                })();
            } catch (\Throwable $e) {
                $message = $e instanceof OltConnectionException ? $e->getMessage() : 'Pendaftaran tidak selesai. Periksa inventaris sebelum mencoba ulang.';
                $plan->update(['status' => $e instanceof OltConnectionException && $e->reason === 'provision_uncertain' ? 'uncertain' : 'failed', 'result' => $message]);
                $audit->record($r, 'onu.provision.failed', $plan->parameters['sn'], $olt->id);

                return response()->json(['message' => $message, 'plan' => $plan], 502);
            }

            // Device outcome must not be rewritten by a later audit/queue failure.
            $plan->update(['status' => 'applied', 'result' => $message]);

            // Remove newly registered SN from cached unconfigured_onus list immediately
            try {
                $sn = strtoupper((string) ($plan->parameters['sn'] ?? ''));
                if ($sn !== '' && is_array($olt->unconfigured_onus)) {
                    $remaining = array_values(array_filter($olt->unconfigured_onus, fn ($row) => strtoupper((string) ($row['sn'] ?? '')) !== $sn));
                    $olt->update(['unconfigured_onus' => $remaining]);
                }
            } catch (\Throwable) {
            }

            $warnings = [];
            foreach ([
                'audit' => fn () => $audit->record($r, 'onu.provision.applied', $plan->parameters['sn'], $olt->id),
                'inventory' => fn () => $operations->enqueue($olt, 'inventory', $r->user(), $r->ip()),
            ] as $step => $followUp) {
                try {
                    $followUp();
                } catch (\Throwable $e) {
                    $warnings[] = $step === 'audit' ? 'Pendaftaran berhasil; pencatatan audit gagal.' : 'Pendaftaran berhasil; pembaruan inventaris belum dijadwalkan. Jalankan Sync.';
                    \Illuminate\Support\Facades\Log::warning('Provisioning follow-up failed', ['plan_id' => $plan->id, 'step' => $step, 'exception' => get_class($e)]);
                }
            }

            return response()->json(['message' => $message.($warnings ? ' '.implode(' ', $warnings) : ''), 'plan' => $plan, 'warnings' => $warnings]);
        });
    }
}
