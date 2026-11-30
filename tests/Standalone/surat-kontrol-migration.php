<?php
// Jhon | 2026-11-30 11:43 WITA | TAMBAH: integrasi source PHP asli, signature middleware dan HTTP fake; tanpa .env/database/BPJS.
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
$root=dirname(__DIR__,2);$monitor=dirname($root).'/monitoringbpjs';
require $root.'/vendor/autoload.php';
require $monitor.'/app/Services/SimrsApiService.php';
require $monitor.'/app/Services/SuratKontrolSimrsClient.php';
$app=new class extends \Illuminate\Container\Container {public function environment($env=null){return false;}};
\Illuminate\Container\Container::setInstance($app);\Illuminate\Support\Facades\Facade::setFacadeApplication($app);
$config=new \Illuminate\Config\Repository(['services'=>['api_simrs'=>['base_url'=>'https://fixture.invalid/api/service','token'=>'dummy-token','secret'=>'dummy-secret'],'simrs_service'=>[]],'api_service'=>['client_token'=>'dummy-token','client_secret'=>'dummy-secret','timestamp_tolerance'=>300]]);
$app->instance('config',$config);
$app->instance(\Illuminate\Contracts\Routing\ResponseFactory::class,new class {public function json($data=[],$status=200,$headers=[],$options=0){return new \Illuminate\Http\JsonResponse($data,$status,$headers,$options);}});
$translator=new \Illuminate\Translation\Translator(new \Illuminate\Translation\ArrayLoader,'en');
\Illuminate\Support\Facades\Validator::swap(new \Illuminate\Validation\Factory($translator,$app));
\Illuminate\Support\Facades\Cache::swap(new class {private $seen=[];public function add($key,$value,$ttl){if(isset($this->seen[$key]))return false;$this->seen[$key]=$value;return true;}});
\Illuminate\Support\Facades\Log::swap(new class {public function warning($message,$context=[]){}});
class SurkonFakeQuery {
 public $table;public $calls=[];
 public function __construct($table){$this->table=$table;}
 public function __call($name,$args){$this->calls[]=[$name,$args];foreach($args as $arg)if($arg instanceof \Closure)$arg($this);return $this;}
 public function value($field){foreach($this->calls as $c)if($c[0]==='where' && $c[1][0]==='namafield')return $c[1][1]==='kdPsikologDokter'?'1,2':'16';return null;}
 public function get($fields=['*']){
  $this->calls[]=['get',[$fields]];
  if($this->table==='antrianpasienregistrasi_t as apr')return collect([(object)['norec'=>'dummy-control','norec_apr'=>'dummy-reservation','nocmfk'=>'patient-dummy','buatsurkon'=>true,'buatreservasi'=>true,'tglkontrol'=>'2026-11-30','tglinput'=>'2026-11-29 12:00:00','kelompokpasien'=>'BPJS','objectruanganfk'=>10]]);
  if($this->table==='pasiendaftar_t as pd')return collect([(object)['norec'=>'reg-dummy','nocmfk'=>'patient-dummy','antrianpasienregistrasifk'=>'different-reservation','noregistrasi'=>'DUMMY-REG','tglregistrasi'=>'2026-11-29 08:00:00','isclosing'=>false,'tglclosing'=>null,'isasmed'=>false,'istindakan'=>false]]);
  if($this->table==='antrianpasiendiperiksa_t')return collect([(object)['norec'=>'apd-dummy','noregistrasifk'=>'reg-dummy','objectruanganfk'=>10,'iscppt_dokter'=>true,'iskonsul'=>false]]);
  if($this->table==='ruangan_m')return collect([(object)['id'=>10,'namaruangan'=>'POLI A','statusenabled'=>true,'kdspesialisbpjs'=>'INT'],(object)['id'=>11,'namaruangan'=>'POLI B','statusenabled'=>true,'kdspesialisbpjs'=>'INT']]);
  if($this->table==='pegawai_m')return collect([(object)['id'=>20,'namalengkap'=>'DOKTER DUMMY','kddokterbpjs'=>'999']]);
  if($this->table==='jadwaldokter_m as jd')return collect([(object)['id'=>30,'objectpegawaifk'=>20,'objectruanganfk'=>10,'tanggal'=>'30-11-2026','jammulai'=>'08:00','jamakhir'=>'12:00','quota'=>10]]);
  throw new \RuntimeException('Unexpected table');
 }
}
$db=new class {public $queries=[];public $fail=false;public function connection($name){if($name!=='pgsql')throw new \RuntimeException('Unexpected database');return $this;}public function table($table){if($this->fail)throw new \RuntimeException('private SQL not to be exposed');$q=new SurkonFakeQuery($table);$this->queries[]=$q;return $q;}public function raw($value){return new \Illuminate\Database\Query\Expression($value);}};
\Illuminate\Support\Facades\DB::swap($db);
$service=new \App\Services\MonitoringSuratKontrolService;$controller=new \App\Http\Controllers\Api\Service\MonitoringSuratKontrolController;$middleware=new \App\Http\Middleware\VerifyApiSignature;
$invoke=function($url,$headers=[])use($controller,$service,$middleware){$server=[];foreach($headers as $k=>$v)$server['HTTP_'.strtoupper(str_replace('-','_',$k))]=is_array($v)?$v[0]:$v;$r=\Illuminate\Http\Request::create($url,'GET',[],[],[],$server);$resource=basename(parse_url($url,PHP_URL_PATH));return $middleware->handle($r,function($r)use($controller,$service,$resource){return $controller->show($r,$resource,$service);});};
$factory=new \Illuminate\Http\Client\Factory;\Illuminate\Support\Facades\Http::swap($factory);$sent=[];
$factory->fake(function($request)use($invoke,&$sent,$factory){$sent[]=$request;$response=$invoke($request->url(),$request->headers());return $factory->response(json_decode($response->getContent(),true),$response->getStatusCode());});
$n=0;$check=function($condition,$label)use(&$n){if(!$condition)throw new \RuntimeException($label);$n++;};
$client=new \App\Services\SuratKontrolSimrsClient;
$r=$client->getRiwayatKontrol('2026-11-01','2026-11-30','tglentri');
$check(($r['metaData']['code']??0)===200,'Signed history read succeeds');
$check($r['response']['riwayat'][0]['buatsurkon']===true && $r['response']['riwayat'][0]['tglinput']==='2026-11-29 12:00:00','Flags and display timestamp retained');
$check($r['response']['riwayat'][0]['registrasi_status']['code']==='SELESAI' && $r['response']['riwayat'][0]['noregistrasi']==='DUMMY-REG','Registration enrichment reaches signed HTTP response');
// Jhon | 2026-11-30 14:08 WITA | TAMBAH: regresi join pasien/tanggal input dan pembatas rawat jalan.
$check($service->registrationMatchKey('p','2026-11-29 08:00:00')===$service->registrationMatchKey('p','2026-11-29 12:00:00'),'Same calendar date ignores time');
$check($service->registrationMatchKey('p','2026-11-29')!==$service->registrationMatchKey('p','2026-11-30'),'Different dates do not match');
$check($service->registrationMatchKey('p','2026-11-29')!==$service->registrationMatchKey('q','2026-11-29'),'Different patient does not match');
$check($service->registrationMatchKey(null,'2026-11-29')===null && $service->registrationMatchKey('p','2026-02-30')===null,'Missing identity and invalid date rejected');
$registrationQuery=array_values(array_filter($db->queries,function($q){return $q->table==='pasiendaftar_t as pd';}))[0];
$registrationCalls=json_encode($registrationQuery->calls);
$check(strpos($registrationCalls,'pd.nocmfk')!==false && strpos($registrationCalls,'2026-11-29')!==false && strpos($registrationCalls,'whereDate')!==false,'Registration uses patient and input date, not control date');
$check(strpos($registrationCalls,'rj.objectdepartemenfk')!==false && strpos($registrationCalls,'whereIn')!==false && strpos($registrationCalls,'pd.objectruanganlastfk')!==false,'Registration limited to configured outpatient departments');
$check(strpos($registrationCalls,'antrianpasienregistrasifk')===false,'Reservation FK no longer controls matching');
$base=['isclosing'=>false,'tglclosing'=>null,'isasmed'=>false,'istindakan'=>false];
foreach([[null,[],false,'BELUM_REGISTRASI'],[$base,[],false,'BELUM_DIPERIKSA'],[array_merge($base,['isclosing'=>true]),[],false,'CLOSING'],[array_merge($base,['tglclosing'=>'2026-11-30 12:00:00']),[],false,'CLOSING'],[array_merge($base,['isasmed'=>true]),[],false,'SELESAI'],[$base,[['iscppt_dokter'=>true]],false,'SELESAI'],[$base,[['iskonsul'=>true]],false,'SEDANG_DIPERIKSA'],[array_merge($base,['istindakan'=>'t']),[],false,'SEDANG_DIPERIKSA'],[$base,[],true,'AMBIGU']] as $case){$expected=array_pop($case);$check($service->registrationStatus(...$case)['code']===$expected,'Registration state priority '.$expected);}
$history=$db->queries[0];$calls=json_encode($history->calls);
$check(strpos($calls,'rk.tglentry')!==false && strpos($calls,'whereDate')!==false,'Input date source matches old backend');
$check(strpos($calls,'apr.kdprofile')!==false && strpos($calls,'apr.statusenabled')!==false && strpos($calls,'rk.kdprofile')!==false,'Profile and active scope retained');
$check(strpos($calls,'alamatlengkap')===false && strpos($calls,'diagnosaakhir')===false && strpos($calls,'res_surkon_bpjs')===false,'No unnecessary patient data');
$client->getRiwayatKontrol('2026-11-01','2026-11-30','tglreservasi');
$check(strpos(json_encode(array_values(array_filter($db->queries,function($q){return $q->table==='antrianpasienregistrasi_t as apr';}))[1]->calls),'apr.tanggalreservasi')!==false,'Control category retains reservation date source');
$lastQuery=function($table)use($db){foreach(array_reverse($db->queries) as $q)if($q->table===$table)return $q;throw new \RuntimeException('Missing query');};
$polys=$client->poliBpjsOptions('',true);
$check(count($polys)===2 && $polys[0]['id']!==$polys[1]['id'] && $polys[0]['kodepoli']===$polys[1]['kodepoli'],'SIMRS IDs distinct despite same BPJS code');
$check(strpos(json_encode($lastQuery('ruangan_m')->calls),'limit')===false,'All rooms not truncated at 25');
$client->listRuanganRawatJalan('',false);$check(strpos(json_encode($lastQuery('ruangan_m')->calls),'25')!==false,'Default room bound 25');
$doctors=$client->listDokterPaging('DUMMY',1000);$check($doctors['response']['dokter'][0]['kddokterbpjs']==='999','Doctor BPJS mapping retained');
$schedule=$client->kontrolSchedules(10,'2026-11-30');$check($schedule['response']['data'][0]['tanggal']==='30-11-2026','Legacy schedule date format retained');
$check(strpos(json_encode(end($db->queries)->calls),'objectruanganfk')!==false,'Schedule scoped to room');
$check($invoke($sent[0]->url())->getStatusCode()===401,'Unsigned denied');
$check($invoke($sent[0]->url(),$sent[0]->headers())->getStatusCode()===409,'Replay denied');
$check($invoke(str_replace('tglentri','tglreservasi',$sent[0]->url()),$sent[0]->headers())->getStatusCode()===401,'Query tampering denied');
$invalid=$client->getRiwayatKontrol('2026-11-30','2026-11-01','tglentri');$check($invalid['metaData']['code']===503 && strpos($invalid['metaData']['message'],'422')!==false,'Invalid date range fails, not valid empty data');
$db->fail=true;$failed=$client->getRiwayatKontrol('2026-11-01','2026-11-30','tglentri');
$check($failed['metaData']['code']===503 && strpos(json_encode($failed),'private SQL')===false,'Source failure sanitized');$db->fail=false;
$check(count($sent)>=7,'All four resources use signed HTTP client');
// Jhon | 2026-11-30 11:46 WITA | TAMBAH: route terdaftar mewarisi signature, dan HTML/redirect/gagal tidak menjadi data kosong sah.
$router=new \Illuminate\Routing\Router(new \Illuminate\Events\Dispatcher($app),$app);
\Illuminate\Support\Facades\Route::swap($router);
require $root.'/routes/api.php';
$route=null;foreach($router->getRoutes() as $candidate)if($candidate->uri()==='service/monitoring/surat-kontrol/{resource}')$route=$candidate;
$check($route!==null && in_array('api.signature',$route->gatherMiddleware(),true) && in_array('throttle:60,1',$route->gatherMiddleware(),true),'New route registered under signature and throttle');
foreach([[200,'<html>login</html>'],[302,'redirect'],[403,'denied'],[200,['metaData'=>['code'=>200],'response'=>[]]]] as $failure){
    $f=new \Illuminate\Http\Client\Factory;\Illuminate\Support\Facades\Http::swap($f);$f->fake(['*'=>$f->response($failure[1],$failure[0])]);
    $r=$client->getRiwayatKontrol('2026-11-01','2026-11-30','tglentri');
    $check($r['metaData']['code']===503 && $r['response']['riwayat']===[],'Invalid upstream cannot become success');
}
echo $n." migration assertions passed; real middleware/controller/client, HTTP+DB fakes only\n";
