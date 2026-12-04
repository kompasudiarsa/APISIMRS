<?php
// Jhon | 2026-12-04 11:33 WITA | TAMBAH: transaksi dummy, konflik snapshot, tanggal dan audit rollback; tanpa DB RS.
require dirname(__DIR__,2).'/vendor/autoload.php';
$app=new Illuminate\Container\Container;Illuminate\Container\Container::setInstance($app);Illuminate\Support\Facades\Facade::setFacadeApplication($app);
Carbon\Carbon::setTestNow(Carbon\Carbon::parse('2026-12-04 12:00:00','Asia/Makassar'));
$n=0;function verifyClosing($ok){global $n;if(!$ok)throw new Exception('Failed '.$n);$n++;}
foreach ([['2026-12-04 10:00:00','2026-12-04 11:00:00',true],['2026-12-04 08:00:00','2026-12-04 11:00:00',false],['2026-12-04 10:00:00','2026-12-04 09:00:00',false],['2026-12-04 10:00:00','2026-12-04 13:00:00',false]] as $case){try{App\Services\ToolsItClosingDates::validate('2026-12-04 09:00:00',$case[0],$case[1]);verifyClosing($case[2]);}catch(DomainException $e){verifyClosing(!$case[2]);}}
class ClosingUpdateFixture {
 public $row;public $writes=[];public $tableName;public $auditFails=false;public $locked=false;public $affected=1;
 function __construct(){ $this->row=(object)['norec'=>'dummy-id','tglregistrasi'=>'2026-12-04 09:00:00','tglpulang'=>null,'tglclosing'=>null]; }
 function transaction($fn){$before=clone $this->row;$writes=$this->writes;try{return $fn();}catch(Throwable $e){$this->row=$before;$this->writes=$writes;throw $e;}}
 function table($name){$this->tableName=$name;return $this;}
 function where(...$args){return $this;}function whereNull(...$args){return $this;}
 function lockForUpdate(){$this->locked=true;return $this;}function first(){return clone $this->row;}
 function insert($data){if($this->auditFails)throw new RuntimeException('Audit unavailable');$this->writes[]=['audit',$data];return true;}
 function update($data){$this->writes[]=['update',$data];foreach($data as $k=>$v)$this->row->$k=$v;return $this->affected;}
}
$db=new ClosingUpdateFixture;Illuminate\Support\Facades\DB::swap(new class($db){private $db;function __construct($db){$this->db=$db;}function connection($name){return $this->db;}});
$input=['norec'=>'dummy-id','expected_tglregistrasi'=>'2026-12-04 09:00:00','expected_tglpulang'=>null,'tglpulang'=>'2026-12-04 10:00:00','tglclosing'=>'2026-12-04 11:00:00','actor_id'=>'dummy-it','reason'=>'  Koreksi sesuai dokumen dummy  '];
$service=new App\Services\ToolsItClosingService;
$result=$service->update($input);verifyClosing($result['updated'] && $db->locked);verifyClosing(array_keys($db->writes[1][1])===['tglpulang','tglclosing']);verifyClosing($db->writes[0][0]==='audit' && $db->writes[0][1]['actor_id']==='dummy-it' && $db->writes[0][1]['reason']==='Koreksi sesuai dokumen dummy');
try{$service->update($input);throw new Exception('Replay accepted');}catch(DomainException $e){verifyClosing($e->getCode()===409 && count($db->writes)===2);}
$db->row->tglclosing=null;$db->row->tglpulang='2026-12-04 09:30:00';try{$service->update($input);throw new Exception('Stale accepted');}catch(DomainException $e){verifyClosing($e->getCode()===409);}
$db->row->tglpulang=null;$db->auditFails=true;$db->writes=[];try{$service->update($input);throw new Exception('Audit failure accepted');}catch(RuntimeException $e){verifyClosing($db->writes===[] && $db->row->tglclosing===null);}
$db->auditFails=false;$db->affected=0;try{$service->update($input);throw new Exception('Lost update accepted');}catch(DomainException $e){verifyClosing($db->writes===[] && $db->row->tglclosing===null);}
echo "PASS $n closing date/transaction/audit checks (dummy DB)\n";
