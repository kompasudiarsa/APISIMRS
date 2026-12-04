<?php
// Jhon | 2026-12-04 11:23 WITA | TAMBAH: kompilasi query asli dengan koneksi dummy; tidak menyentuh database RS.
require dirname(__DIR__,2).'/vendor/autoload.php';
$app=new Illuminate\Container\Container;Illuminate\Container\Container::setInstance($app);Illuminate\Support\Facades\Facade::setFacadeApplication($app);
class ClosingFixtureConnection extends Illuminate\Database\PostgresConnection {
    public $queries=[];
    public function select($query,$bindings=[],$useReadPdo=true){$this->queries[]=[$query,$bindings];return strpos($query,'aggregate')!==false ? [(object)['aggregate'=>1]] : [(object)['nocm'=>'0000123','noregistrasi'=>'DUMMY','tglclosing'=>null]];}
}
$db=new ClosingFixtureConnection(null);Illuminate\Support\Facades\DB::swap(new class($db){private $db;function __construct($db){$this->db=$db;}function connection($name){if($name!=='pgsql')throw new Exception('connection');return $this->db;}});
$r=(new App\Services\ToolsItClosingService)->search('0000123',2);
$sql=$db->queries[1][0];$checks=[strpos($sql,'"pd"."tglclosing" is null')!==false,strpos($sql,'"ps"."nocm" = ?')!==false,in_array('0000123',$db->queries[1][1],true),strpos($sql,'"pd"."statusenabled" = ?')!==false,strpos($sql,'"pd"."tglregistrasi"::date <= ?')!==false,strpos($sql,'limit 50 offset 50')!==false,strpos($sql,'select *')===false,$r['total']===1,$r['data'][0]->nocm==='0000123'];
foreach($checks as $i=>$ok)if(!$ok)throw new Exception('Failed SQL check '.$i.' '.$sql);
echo 'PASS '.count($checks)." closing SQL/contract checks (dummy DB)\n";
