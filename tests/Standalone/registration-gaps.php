<?php
// Jhon | 2026-11-30 23:34 WITA | TAMBAH: query SQL asli dengan koneksi dummy, tanpa database RS.
if(PHP_SAPI!=='cli')exit;
require dirname(__DIR__,2).'/vendor/autoload.php';
$app=new Illuminate\Container\Container;Illuminate\Container\Container::setInstance($app);Illuminate\Support\Facades\Facade::setFacadeApplication($app);
class GapFixtureConnection extends Illuminate\Database\PostgresConnection {
 public $queries=[];public $empty=false;
 public function select($query,$bindings=[],$useReadPdo=true){
  $this->queries[]=[$query,$bindings];
  if(strpos($query,'settingdatafixed_m')!==false)return [(object)['nilaifield'=>'16']];
  if(strpos($query,'aggregate')!==false)return [(object)['aggregate'=>$this->empty?0:1]];
  if(strpos($query,'antrianpasiendiperiksa_t')!==false)return [(object)['noregistrasifk'=>'reg-1','objectruanganfk'=>10,'iscppt_dokter'=>true,'iskonsul'=>false]];
  if($this->empty)return [];
  return [(object)['norec'=>'reg-1','noregistrasi'=>'DUMMY','tglregistrasi'=>'2026-11-30 08:00:00','isclosing'=>false,'tglclosing'=>null,'isasmed'=>false,'istindakan'=>false,'nocm'=>'DUMMY','namapasien'=>'Fixture','namaruangan'=>'POLI A','objectruanganlastfk'=>10]];
 }
}
$db=new GapFixtureConnection(null);Illuminate\Support\Facades\DB::swap(new class($db){private $db;function __construct($db){$this->db=$db;}function connection($name){return $this->db;}function raw($v){return new Illuminate\Database\Query\Expression($v);}});
$s=new App\Services\MonitoringSuratKontrolService;$n=0;$check=function($c,$m)use(&$n){if(!$c)throw new Exception($m);$n++;};
foreach(['TANPA_RESERVASI','TANPA_SURAT'] as $mode){
 $db->queries=[];$r=$s->registrationGaps(['dari'=>'2026-11-01','sampai'=>'2026-11-30','mode'=>$mode,'page'=>2]);
 $all=json_encode($db->queries);$sql=$db->queries[2][0];
 $check($r['total']===1 && $r['registrasi']->count()===1,'Single registration preserved');
 $check($r['registrasi'][0]->registrasi_status['code']==='SELESAI','Current status enriched');
 $check(strpos($sql,'not exists')!==false && strpos($sql,'gap_apr')!==false,'Anti-exists query');
 $check(strpos($all,'nocmfk')!==false && strpos($all,'CAST(gap_apr.tglinput AS date) = CAST(pd.tglregistrasi AS date)')!==false,'Patient and calendar input date correlation');
 $check(strpos($sql,'objectdepartemenfk')!==false && in_array('16',$db->queries[2][1],true),'Configured outpatient scope');
 $check(strpos($sql,'limit 50 offset 50')!==false,'Bounded page before enrichment');
 $check(strpos($all,'BPJS')!==false && strpos($all,'kdprofile')!==false && strpos($all,'statusenabled')!==false,'Payer profile and active filters');
 $check(($mode==='TANPA_SURAT')===(strpos($sql,'gap_rk')!==false),'Document existence only in without-letter mode');
}
$db->empty=true;$r=$s->registrationGaps(['dari'=>'2026-11-30','sampai'=>'2026-11-30','mode'=>'TANPA_RESERVASI']);$check($r['total']===0 && $r['registrasi']->isEmpty(),'Empty state');
echo "$n registration-gap query/status assertions passed; no live SQL execution\n";
