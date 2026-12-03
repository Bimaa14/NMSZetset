<?php
namespace App\Services\Olt;

use App\Models\{Olt,Onu,OltPort};
use Illuminate\Support\Facades\{Cache,DB};

class ZteTrafficCollectorService
{
    public function __construct(private ZteSnmpDriver $snmp,private ZteTelnetDriver $driver,private ZteTrafficParser $parser,private OltTrafficService $rates){}
    public function interface(Onu|OltPort $entity):string{
        $name=$entity instanceof Onu?str_replace('gpon-olt_','gpon-onu_',$entity->port->interface_name).':'.$entity->onu_index:$entity->interface_name;
        if(!preg_match('/^gpon-(?:onu_\d+\/\d+\/\d+:\d+|olt_\d+\/\d+\/\d+)$/D',$name))throw new OltConnectionException('Interface traffic tidak valid.','configuration');
        return $name;
    }
    private function connectionKey(Olt $olt):string{return 'traffic:'.hash('sha256',$olt->id.'|'.$olt->ip_address.'|'.$olt->telnet_port.'|'.$olt->snmp_port.'|'.$olt->snmp_community_enc);}
    public function collect(Onu|OltPort $entity):array{
        app(OltCapabilities::class)->requireFeature($entity->olt,'traffic');
        return app(RealOltOperations::class)->readOnly($entity->olt,fn()=>$this->collectUnlocked($entity));
    }
    private function loadIfIndices(Olt $olt, string $key): array
    {
        $cached = Cache::get($key.':if-indices');
        if (is_array($cached) && $cached !== []) {
            return $cached;
        }
        $walkProbe = clone $olt;
        $walkProbe->connection_timeout = max(4, (int) ($olt->connection_timeout ?: 5));
        $map = $this->parseIfIndexWalk($this->snmp->walk($walkProbe, '.1.3.6.1.2.1.31.1.1.1.1'));
        $hasGpon = false;
        foreach (array_keys($map) as $label) {
            if (str_contains($label, 'gpon-')) {
                $hasGpon = true;
                break;
            }
        }
        if (! $hasGpon) {
            try {
                $map += $this->parseIfIndexWalk($this->snmp->walk($walkProbe, '.1.3.6.1.2.1.2.2.1.2'));
            } catch (OltConnectionException) {
                // Keep ifName results if ifDescr is unsupported on this firmware.
            }
        }
        if ($map !== []) {
            Cache::put($key.':if-indices', $map, 1800);
        }

        return $map;
    }

    private function parseIfIndexWalk(array $names): array
    {
        $map = [];
        foreach ($names as $oid => $label) {
            if (preg_match('/\.(\d+)$/', (string) $oid, $m)) {
                $clean = trim((string) $label, " \t\r\n\"");
                if ($clean !== '') {
                    $map[$clean] = $m[1];
                }
            }
        }

        return $map;
    }

    private function parseTimeticks(mixed $raw): ?float
    {
        $value = trim((string) $raw);
        if (is_numeric($value)) {
            return (float) $value;
        }
        if (preg_match('/\((\d+)\)/', $value, $m)) {
            return (float) $m[1];
        }

        return null;
    }

    /** Probe full 64-bit counters first, then fall back to 64-bit without discontinuity or 32-bit counters. */
    private function readSnmpBatch(Olt $probe, string $key, array $indices): array
    {
        $allModes = ['hc_full', 'hc_no_disc', 'if32'];
        $preferred = Cache::get($key.':snmp-mode');
        $modes = is_string($preferred) && in_array($preferred, $allModes, true)
            ? array_values(array_unique([$preferred, ...$allModes]))
            : $allModes;

        $lastError = null;
        foreach ($modes as $mode) {
            $fields = match ($mode) {
                'hc_full' => ['.1.3.6.1.2.1.31.1.1.1.6.', '.1.3.6.1.2.1.31.1.1.1.10.', '.1.3.6.1.2.1.31.1.1.1.19.'],
                'hc_no_disc' => ['.1.3.6.1.2.1.31.1.1.1.6.', '.1.3.6.1.2.1.31.1.1.1.10.'],
                'if32' => ['.1.3.6.1.2.1.2.2.1.10.', '.1.3.6.1.2.1.2.2.1.16.'],
            };
            $perInterface = count($fields);
            $oids = [];
            foreach ($indices as $index) {
                foreach ($fields as $prefix) {
                    $oids[] = $prefix.$index;
                }
            }
            $oids[] = '.1.3.6.1.2.1.1.3.0';
            try {
                $values = $this->snmp->get($probe, $oids);
                $uptime = $this->parseTimeticks(array_pop($values));
                if (count($values) !== count($indices) * $perInterface || $uptime === null) {
                    throw new OltConnectionException('Respons counter SNMP tidak lengkap.', 'snmp_failed');
                }
                $rows = [];
                foreach (array_values($indices) as $i => $index) {
                    $slice = array_slice($values, $i * $perInterface, $perInterface);
                    $in = (string) ($slice[0] ?? '');
                    $out = (string) ($slice[1] ?? '');
                    $reset = $perInterface === 3 ? (string) ($slice[2] ?? '0') : '0';
                    if (! ctype_digit($in) || ! ctype_digit($out)) {
                        throw new OltConnectionException('Counter SNMP tidak valid.', 'snmp_failed');
                    }
                    $rows[] = ['in' => $in, 'out' => $out, 'reset' => $reset, 'uptime' => $uptime];
                }
                Cache::put($key.':snmp-mode', $mode, 1800);

                return $rows;
            } catch (OltConnectionException $e) {
                $lastError = $e;
            }
        }

        throw $lastError ?? new OltConnectionException('Counter SNMP tidak valid.', 'snmp_failed');
    }

    public function collectUnlocked(Onu|OltPort $entity, mixed $client=null):array{
        app(OltCapabilities::class)->requireFeature($entity->olt,'traffic');
        $olt=$entity->olt;$name=$this->interface($entity);
        if($olt->connection_mode!=='real')throw new OltConnectionException('Traffic simulator belum memiliki counter. Tidak ada traffic buatan.','unavailable');
        $key=$this->connectionKey($olt);$recent=Cache::get($key.':recent:'.$entity->getTable().':'.$entity->id.':'.($entity->sn??'').':'.$name);
        if($recent&&microtime(true)-$recent['at']<0.8)return $recent['data'];
        if($olt->snmp_enabled&&!Cache::has($key.':snmp-down')){
            try{
                $indices=$this->loadIfIndices($olt,$key);
                $index=$indices[$name]??null;
                if($index!==null){
                    $probe=clone $olt;$probe->connection_timeout=2;
                    $sample=$this->readSnmpBatch($probe,$key,[$index])[0];
                    return $this->persist($entity,['rx_bps'=>null,'tx_bps'=>null,'rx_bytes'=>$sample['out'],'tx_bytes'=>$sample['in']],'snmp',$sample['uptime'],$sample['reset']);
                }
            }catch(OltConnectionException){Cache::put($key.':snmp-down',true,300);}
        }
        $own=$client===null;$client??=$this->driver->client($olt);
        try{
            if($own)$client->connect($olt);
            $data=$this->parser->parse($client->command('show interface '.$name,false,4,8));
            if(count(array_filter($data,fn($v)=>$v!==null))===0)throw new OltConnectionException('Perintah show interface '.$name.' tidak memberikan rate/counter yang dikenali.','traffic_unavailable');
            return $this->persist($entity,$data,'cli');
        }finally{if($own)$client->close();}
    }
    public function persist(Onu|OltPort $entity,array $data,string $source,float $uptime=0,?string $discontinuity=null):array{
        // Network reads are independent, but a counter baseline must have a single writer.
        $lock=Cache::lock('nms:traffic-sample:'.$entity->olt->tenant_id.':'.$entity->getTable().':'.$entity->id,30);
        if(!$lock->get())throw new OltConnectionException('Sampel traffic sedang disimpan.','read_busy');
        try{return $this->persistSample($entity,$data,$source,$uptime,$discontinuity);}finally{$lock->release();}
    }
    private function persistSample(Onu|OltPort $entity,array $data,string $source,float $uptime,?string $discontinuity):array{
        $name=$this->interface($entity);$key=$this->connectionKey($entity->olt).':'.$source.':'.$name.':'.($entity->sn??'port');$at=microtime(true);
        $sample=['entity'=>$entity->getTable().':'.$entity->id.':'.$name,'at'=>$at,'uptime'=>$uptime,'discontinuity'=>$discontinuity,'in'=>$data['tx_bytes'],'out'=>$data['rx_bytes']];
        $previous=Cache::get($key);$rate=$this->rates->rate($previous,$sample);
        if(($rate['download_bps']??0)>0||$data['rx_bps']===null)$data['rx_bps']=$rate['download_bps']??null;
        if(($rate['upload_bps']??0)>0||$data['tx_bps']===null)$data['tx_bps']=$rate['upload_bps']??null;
        $stamp=now();$row=$data+['tenant_id'=>$entity->olt->tenant_id,'olt_id'=>$entity->olt_id,'source'=>$source,'recorded_at'=>$stamp];
        DB::transaction(function()use($entity,$row,$data,$stamp){
            if($entity instanceof Onu)DB::table('onu_traffic_logs')->insert($row+['onu_id'=>$entity->id,'download_bps'=>$data['rx_bps'],'upload_bps'=>$data['tx_bps'],'observed_at'=>$stamp]);
            else DB::table('port_traffic_logs')->insert($row+['olt_port_id'=>$entity->id]);
            $entity->update(['download_bps'=>$data['rx_bps'],'upload_bps'=>$data['tx_bps'],'traffic_observed_at'=>$stamp]);
        });
        Cache::put($key,$sample,86400);$row['recorded_at']=$stamp->toIso8601String();
        Cache::put($this->connectionKey($entity->olt).':recent:'.$entity->getTable().':'.$entity->id.':'.($entity->sn??'').':'.$name,['at'=>$at,'data'=>$row],5);
        return $row;
    }
    /** Rotate a bounded batch to avoid starving inventory and live requests on large OLTs. */
    public function poll(Olt $olt):array{
        app(OltCapabilities::class)->requireFeature($olt,'traffic');
        $entities=$olt->ports()->current()->get()->concat($olt->onus()->current()->with('port')->where('phase_state','working')->get())->values();
        if($entities->isEmpty())return ['Belum ada interface untuk traffic.'];
        $key='traffic:cursor:'.$olt->id;$cursor=(int)Cache::get($key,0);$start=microtime(true);$warnings=[];$client=null;$count=0;$cliTargets=[];
        $connKey=$this->connectionKey($olt);
        try{
            if($olt->snmp_enabled&&!Cache::has($connKey.':snmp-down')){
                try{
                    $indices=$this->loadIfIndices($olt,$connKey);
                    $probe=clone $olt;$probe->connection_timeout=2;
                    $indexed=[];$missing=[];
                    for($i=0;$i<$entities->count();$i++){
                        $entity=$entities[($cursor+$i)%$entities->count()];
                        $entity->setRelation('olt',$olt);
                        $index=$indices[$this->interface($entity)]??null;
                        if($index!==null)$indexed[]=['entity'=>$entity,'index'=>$index];
                        else $missing[]=$entity;
                    }
                    if($indexed===[])throw new OltConnectionException('Interface tidak tersedia di IF-MIB.','snmp_failed');
                    $offset=0;
                    while($offset<count($indexed)&&microtime(true)-$start<20){
                        $slice=array_slice($indexed,$offset,20);
                        $rows=$this->readSnmpBatch($probe,$connKey,array_column($slice,'index'));
                        foreach($slice as $j=>$item){
                            $sample=$rows[$j];
                            $this->persist($item['entity'],['rx_bps'=>null,'tx_bps'=>null,'rx_bytes'=>$sample['out'],'tx_bytes'=>$sample['in']],'snmp',$sample['uptime'],$sample['reset']);
                            $count++;
                        }
                        $offset+=count($slice);
                    }
                    if($missing===[]){$olt->update(['traffic_observed_at'=>now()]);return [];}
                    $cliTargets=$missing;
                }catch(OltConnectionException){Cache::put($connKey.':snmp-down',true,300);$warnings[]='SNMP batch tidak lengkap; pembacaan dilanjutkan lewat CLI.';}
            }
            // A single CLI session serves the batch when SNMP is disabled, in cooldown, or missing specific interfaces.
            if($cliTargets!==[]||!$olt->snmp_enabled||Cache::has($connKey.':snmp-down')){
                $pool=$cliTargets!==[]?collect($cliTargets):$entities;
                $poolStart=$cliTargets!==[]?0:$cursor;
                $client=$this->driver->client($olt);
                try{$client->connect($olt);}catch(OltConnectionException $e){
                    if(!in_array($e->reason,['connect_failed','timeout','disconnected','socket_error','ssh_connection'],true))throw $e;
                    $client->close();if(!app()->runningUnitTests())usleep(300000);$client->connect($olt);
                }
                $cliDone=0;
                while($cliDone<min(40,$pool->count())&&microtime(true)-$start<20){
                    $entity=$pool[($poolStart+$cliDone)%$pool->count()];$entity->setRelation('olt',$olt);$cliDone++;
                    if($cliTargets===[]){$count++;}
                    try{$this->collectUnlocked($entity,$client);}catch(OltConnectionException $e){$warnings[]=$e->getMessage();if(!in_array($e->reason,['command_rejected','traffic_unavailable']))break;}
                }
            }
        }finally{$client?->close();Cache::put($key,($cursor+$count)%$entities->count(),86400);}
        $olt->update(['traffic_observed_at'=>now()]);return array_values(array_unique($warnings));
    }

    public function coverage(Olt $olt):array {
        $target=max(15,(int)config('olt.traffic_interval',60));
        $cutoff=now()->subSeconds($target);
        $total=0;$fresh=0;$oldest=null;
        foreach([$olt->onus()->current()->where('phase_state','working'),$olt->ports()->current()] as $q){
            $agg=$q->selectRaw('COUNT(*) as total_cnt, SUM(CASE WHEN traffic_observed_at >= ? AND download_bps IS NOT NULL AND upload_bps IS NOT NULL THEN 1 ELSE 0 END) as fresh_cnt, MIN(traffic_observed_at) as min_at',[$cutoff])->first();
            $total+=(int)($agg->total_cnt??0);
            $fresh+=(int)($agg->fresh_cnt??0);
            $at=$agg->min_at??null;
            if($at&&(!$oldest||$at<$oldest))$oldest=$at;
        }
        return ['target_seconds'=>$target,'interfaces'=>$total,'fresh'=>$fresh,'overdue'=>max(0,$total-$fresh),'oldest_sample_at'=>$oldest,'complete'=>$fresh===$total];
    }
}
