<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../core/repair_time_admin.php';
function rt_check($ok,$message){if(!$ok)throw new RuntimeException($message);}
$rules=dotbright_repair_time_defaults();
function rt_result($name,$family='REPARAÇÕES > Reparações Apple > iPhone > iPhone 17 Pro Max',$rules=null,$id=115852,$paths=array(array(85,86,100))) {
    return dotbright_repair_time_evaluate(dotbright_repair_time_context($name,array($family),$id,$paths),$rules??dotbright_repair_time_defaults());
}
foreach(array(
    array('Reparação Ecrã (Display+Touch) iPhone 17 Pro Max (Peça oficial Apple)',null,'1 hora'),
    array('Reparação câmera traseira iPhone 17 Pro Max',null,'1 hora'),
    array('Reparação bateria iPhone 17 Pro Max',null,'2 horas'),
    array('Reparação conetor de carga iPhone 17 Pro Max',null,'3 horas'),
    array('Reparação conector de carga Samsung Galaxy S24','REPARAÇÕES > Reparações Samsung > Galaxy S24','1 hora'),
    array('Reparação porta estanque do conetor de carga Samsung Galaxy S5 (SM-G900F)','REPARAÇÕES > Reparações Samsung > Galaxy S5','Sob consulta'),
    array('Substituição do conector de carregamento Samsung Galaxy S24','REPARAÇÕES > Reparações Samsung > Galaxy S24','1 hora'),
    array('Reparação conector de carga Xiaomi 14','REPARAÇÕES > Reparações Xiaomi > Xiaomi 14','1 hora'),
    array('Reparação conector de carga Huawei P30','REPARAÇÕES > Reparações Huawei > P30','Sob consulta'),
    array('Reparação Microfone iPhone 17 Pro Max',null,'3 horas'),
    array('Reparação câmera TrueDepth iPhone 17 Pro Max',null,'3 horas'),
    array('Reparação botão multifunções iPhone 17 Pro Max',null,'3 horas'),
    array('Reparação placa iPhone 17 Pro Max',null,'7 dias'),
    array('Reparação IC de áudio iPhone 17 Pro Max',null,'7 dias'),
    array('Reparação rede iPhone 17 Pro Max',null,'7 dias'),
    array('Reparação bateria MacBook Pro','REPARAÇÕES > Computadores > MacBook Pro','48 horas'),
    array('Diagnóstico MacBook Pro','REPARAÇÕES > Computadores > MacBook Pro','Sob consulta'),
    array('Reparação bateria iPad Pro','REPARAÇÕES > Tablets > iPad Pro','Sob consulta'),
    array('Reparação lente da câmera iPhone 17 Pro Max',null,'Sob consulta'),
    array('Reparação touch iPhone 17 Pro Max',null,'Sob consulta'),
    array('Desbloqueio de rede Samsung A5','REPARAÇÕES > Reparações Samsung > A5','Sob consulta'),
    array('Reparação carcaça com vidro traseiro iPhone 14', 'REPARAÇÕES > iPhone > iPhone 14','Sob consulta'),
) as $case){$r=rt_result($case[0],$case[1]??'REPARAÇÕES > Reparações Apple > iPhone > iPhone 17 Pro Max');rt_check($r['label']===$case[2],$case[0].': '.$r['label'].' != '.$case[2]);}
foreach($rules as $rule)if($rule['service']==='back_glass')foreach($rule['models'] as $model)rt_check(rt_result('Reparação vidro traseiro '.$model,'REPARAÇÕES > iPhone > '.$model)['label']===dotbright_repair_time_label($rule),'Wrong exact model: '.$model);
foreach(array('iphone 11 pro','iphone 12 mini','iphone 15 plus','iphone 16 plus','iphone xr','iphone se 2022') as $model)rt_check(rt_result('Reparação vidro traseiro '.$model,'REPARAÇÕES > iPhone > '.$model)['status']==='unmatched','Omitted model inherited a base model: '.$model);
rt_check(rt_result('Reparação LCD completo com bateria Huawei P30','REPARAÇÕES > Reparações Huawei > P30')['status']==='conflict','Mixed screen/battery must conflict.');
rt_check(rt_result('Reparação placa MacBook Pro','REPARAÇÕES > Computadores > MacBook Pro')['status']==='conflict','Board/computer needs an explicit resolution.');
$exception=$rules[0];$exception['id']=20;$exception['scope']='product';$exception['scope_ids']=array(115852);$exception['service']='any';$exception['duration']=4;
rt_check(rt_result('Reparação LCD com bateria iPhone 17 Pro Max',null,array_merge($rules,array($exception)))['label']==='4 horas','Product exception must resolve conflict.');
$family=$exception;$family['id']=21;$family['scope']='family';$family['scope_ids']=array(86);$family['duration']=5;
$child=$family;$child['id']=22;$child['scope_ids']=array(100);$child['duration']=6;
rt_check(rt_result('Reparação ecrã iPhone 17 Pro Max',null,array_merge($rules,array($family,$child)))['label']==='6 horas','Closest family must win.');
rt_check(rt_result('Reparação ecrã iPhone 17 Pro Max',null,array_merge($rules,array($family,$child,$exception)))['label']==='4 horas','Product must win over family.');
$exception['enabled']=false;
rt_check(rt_result('Reparação ecrã iPhone 17 Pro Max',null,array_merge($rules,array($exception)))['label']==='1 hora','Disabled exception matched.');
rt_check(rt_result('Reparação ecrã iPhone 17 Pro Max',null,array($family),999,array(array(85,400)))['status']==='unmatched','Family scope leaked.');
foreach(array(array('duration'=>0),array('duration'=>'1.5'),array('unit'=>'weeks'),array('service'=>'<script>'),array('scope'=>'product','scope_ids'=>'1 OR 1=1'),array('models'=>'iPhone 14.*'),array('label'=>'<script>')) as $bad){try{dotbright_repair_time_rule_validate(array_merge($rules[0],$bad));throw new LogicException('Invalid rule accepted.');}catch(InvalidArgumentException $expected){}}
// Transaction + compare-and-set + audit: SQLite only, no remote access.
$db=new PDO('sqlite::memory:',null,null,array(PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION));
$db->exec('CREATE TABLE repair_time_policy (id INTEGER PRIMARY KEY, revision INTEGER, active INTEGER, rules_json TEXT, updated_at TEXT, updated_by INTEGER)');
$db->exec('CREATE TABLE repair_time_policy_events (id INTEGER PRIMARY KEY, revision INTEGER, actor_id INTEGER, before_json TEXT, after_json TEXT, created_at TEXT)');
$db->exec("INSERT INTO repair_time_policy VALUES (1,1,0,'[]',NULL,NULL)");
$initial=dotbright_repair_time_policy_read($db);$catalog=array('products'=>array(115852=>array()),'families'=>array(85=>'Reparações'),'fingerprint'=>'v1');
$next=dotbright_repair_time_candidate($initial,'defaults',array(),$catalog);
rt_check(count($next['rules'])===11&&$next['active'],'Defaults must activate the 11 client rules.');
$hash=dotbright_repair_time_preview_hash($next,$catalog);$catalog['fingerprint']='v2';rt_check($hash!==dotbright_repair_time_preview_hash($next,$catalog),'Catalog changes must invalidate preview.');
$saved=dotbright_repair_time_policy_save($db,$initial,$next,16);
rt_check($saved['revision']===2&&dotbright_repair_time_policy_read($db)===$saved,'Policy round trip failed.');
try{dotbright_repair_time_policy_save($db,$initial,$next,16);throw new LogicException('Stale save accepted.');}catch(RuntimeException $expected){rt_check(!($expected instanceof LogicException),'Stale save accepted.');}
rt_check((int)$db->query('SELECT COUNT(*) FROM repair_time_policy_events')->fetchColumn()===1,'Stale save wrote audit.');
$db->exec("CREATE TRIGGER reject_time_audit BEFORE INSERT ON repair_time_policy_events BEGIN SELECT RAISE(FAIL, 'audit unavailable'); END");
try{dotbright_repair_time_policy_save($db,$saved,$saved,16);throw new LogicException('Audit failure accepted.');}catch(PDOException $expected){}
rt_check(dotbright_repair_time_policy_read($db)===$saved,'Policy change survived audit rollback.');
$db->exec('DROP TRIGGER reject_time_audit');
$deactivated=dotbright_repair_time_candidate($saved,'activation',array(),$catalog);rt_check(!$deactivated['active'],'Cannot deactivate policy.');
try{dotbright_repair_time_check_scope(array_merge($rules[0],array('scope'=>'product','scope_ids'=>array(9))),$catalog);throw new LogicException('Foreign article accepted.');}catch(InvalidArgumentException $expected){}
// Read the actual catalogue schema, resolve descendant families, and exclude ordinary products.
$db->exec('CREATE TABLE products_families (ID INTEGER PRIMARY KEY, ID_ORG INTEGER)');
$db->exec('CREATE TABLE products_families_lang (ID_PAI INTEGER, Lang TEXT, Cabecalho TEXT)');
$db->exec('CREATE TABLE products (ID INTEGER PRIMARY KEY, Ref TEXT, Aproved INTEGER)');
$db->exec('CREATE TABLE products_lang (ID_PAI INTEGER, Lang TEXT, Cabecalho TEXT)');
$db->exec('CREATE TABLE products_families_obj (ID_PROD INTEGER, ID_ORG INTEGER)');
$db->exec("INSERT INTO products_families VALUES (85,0),(86,85),(100,86),(400,0)");
$db->exec("INSERT INTO products_families_lang VALUES (85,'pt','REPARAÇÕES'),(86,'pt','iPhone'),(100,'pt','iPhone 17 Pro Max'),(400,'pt','Produtos normais')");
$db->exec("INSERT INTO products VALUES (115852,'REPTEST',1),(5,'NORMAL',1)");
$db->exec("INSERT INTO products_lang VALUES (115852,'pt','Reparação Ecrã iPhone 17 Pro Max'),(5,'pt','Reparação ecrã iPhone 17 Pro Max')");
$db->exec('INSERT INTO products_families_obj VALUES (115852,100),(115852,86),(5,400)');
$catalogReal=dotbright_repair_time_catalog($db);
rt_check(count($catalogReal['products'])===1&&$catalogReal['products'][115852]['family_paths'][100]===array(85,86,100),'Catalogue isolation or ancestry failed.');
$report=dotbright_repair_time_report($catalogReal,$saved);rt_check($report['counts']['matched']===1&&$report['rows'][0]['result']['label']==='1 hora','Live catalogue evaluator differs from quote.');
// Actual view rendering: escape rule text, maintain CSRF/version and preview-before-save.
require_once __DIR__.'/../core/repair_orders.php';
$rt_csrf='testcsrf';$rt_policy=$saved;$rt_catalog=$catalogReal;$rt_error=$rt_flash=$rt_token='';$rt_preview=null;$rt_report=$report;$rt_events=$db->query('SELECT * FROM repair_time_policy_events')->fetchAll(PDO::FETCH_ASSOC);$rt_mode='rule';$rt_get=array();$rt_form=$rules[0];$rt_form['label']='Teste & confirmação';
ob_start();include __DIR__.'/../admin/reparacoes/prazos_view.inc.php';$html=ob_get_clean();
rt_check(strpos($html,'Teste &amp; confirmação')!==false&&strpos($html,'name="_csrf"')!==false&&strpos($html,'value="save"')===false,'Initial form escaping or preview gate failed.');
$rt_token='token';$rt_preview=$saved;ob_start();include __DIR__.'/../admin/reparacoes/prazos_view.inc.php';$html=ob_get_clean();rt_check(strpos($html,'value="save"')!==false,'Preview does not allow confirming.');
if(($argv[1]??'')==='--render'&&!empty($argv[2])){
    $base='file:///'.str_replace('\\','/',dirname(__DIR__)).'/admin/reparacoes/';
    file_put_contents($argv[2],'<!doctype html><html lang="pt"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><base href="'.htmlspecialchars($base,ENT_QUOTES,'UTF-8').'"><style>body{font:14px Arial;margin:18px;background:#f4f6f8}</style>'.$html.'</html>');
}
echo "PASS: client rules, exact models, conflicts, priority, validation, CAS, audit, preview and admin rendering. No external effects.\n";
