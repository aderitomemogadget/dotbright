<?php
define('REPAIR_ADMIN_SCREEN','time_rules');
// Legacy bootstrap extracts request globals. Only restore explicitly allowed values after authentication.
$rt_get=array_intersect_key($_GET,array_flip(array('edit','q','filter','p','lookup')));
$rt_post=array_intersect_key($_POST,array_flip(array('_csrf','action','mode','revision','id','label','service','scope','scope_ids','device','brand','models','duration','unit','enabled','active','preview_token','q','filter','p')));
foreach(array('q','filter','p') as $key)if(isset($rt_post[$key]))$rt_get[$key]=$rt_post[$key];
$_GET=$_POST=$_REQUEST=$_FILES=array();$_COOKIE=array_intersect_key($_COOKIE,array_flip(array(session_name())));
require __DIR__.'/settings.inc.php';
require_once __DIR__.'/../../core/repair_orders.php';
require_once __DIR__.'/../../core/repair_time_admin.php';
if(!dotbright_repair_order_can_manage($admin_id??0,$dados['Permissoes']??array())){http_response_code(403);exit('Sem permissões.');}
header('Cache-Control: no-store, private');header('Referrer-Policy: no-referrer');
$rt_error='';$rt_policy=null;$rt_catalog=null;$rt_preview=null;$rt_report=null;$rt_events=array();$rt_token='';
$rt_mode=is_string($rt_post['mode']??null)?$rt_post['mode']:'rule';
$rt_form=array('id'=>0,'label'=>'','service'=>'any','scope'=>'all','scope_ids'=>'','device'=>'any','brand'=>'any','models'=>'','duration'=>1,'unit'=>'hours','enabled'=>true);
$rt_flash=$_SESSION['repair_time_flash']??'';unset($_SESSION['repair_time_flash']);
try{
    $rt_db=dotbright_repair_orders_db();$rt_policy=dotbright_repair_time_policy_read($rt_db);$rt_catalog=dotbright_repair_time_catalog($rt_db);
    if(isset($rt_get['lookup'])){
        $term=is_string($rt_get['lookup'])?dotbright_repair_time_normalize(substr($rt_get['lookup'],0,150)):'';$hits=array();
        if(strlen($term)>=2)foreach($rt_catalog['products'] as $p){if(strpos(dotbright_repair_time_normalize($p['id'].' '.$p['name'].' '.$p['reference']),$term)!==false){$hits[]=array('id'=>$p['id'],'name'=>$p['name']);if(count($hits)>=20)break;}}
        header('Content-Type: application/json; charset=utf-8');echo json_encode($hits,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);exit;
    }
    if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
        if(!dotbright_repair_order_verify_csrf($rt_post['_csrf']??null))throw new InvalidArgumentException('Sessão expirada. Recarregue a página.');
        if(!is_scalar($rt_post['revision']??null)||(string)$rt_policy['revision']!==(string)$rt_post['revision'])throw new RuntimeException('As regras foram alteradas. Recarregue antes de continuar.');
        if($rt_mode==='rule')$rt_form=dotbright_repair_time_rule_validate($rt_post);
        $rt_preview=dotbright_repair_time_candidate($rt_policy,$rt_mode,$rt_post,$rt_catalog);
        $rt_hash=dotbright_repair_time_preview_hash($rt_preview,$rt_catalog);
        if(($rt_post['action']??'')==='save'){
            $token=$rt_post['preview_token']??null;$entry=is_string($token)?($_SESSION['repair_time_previews'][$token]??null):null;
            if(!$entry||$entry['expires']<time()||!hash_equals($entry['hash'],$rt_hash))throw new InvalidArgumentException('Pré-visualize novamente: a regra ou o catálogo mudou, ou a pré-visualização expirou.');
            dotbright_repair_time_policy_save($rt_db,$rt_policy,$rt_preview,(int)$admin_id);
            unset($_SESSION['repair_time_previews']);$_SESSION['repair_time_flash']='Regras guardadas com histórico. Os pedidos existentes não foram alterados.';
            header('Location: prazos.php',true,303);exit;
        }
        if(($rt_post['action']??'')!=='preview')throw new InvalidArgumentException('Ação inválida.');
        $rt_token=bin2hex(random_bytes(24));$rt_entries=$_SESSION['repair_time_previews']??array();
        $rt_entries=array_filter($rt_entries,function($v){return $v['expires']>=time();});
        if(count($rt_entries)>=10)array_shift($rt_entries);
        $rt_entries[$rt_token]=array('hash'=>$rt_hash,'expires'=>time()+1800);$_SESSION['repair_time_previews']=$rt_entries;
    }else{
        $edit=is_scalar($rt_get['edit']??null)?(int)$rt_get['edit']:0;
        foreach($rt_policy['rules'] as $r)if($r['id']===$edit)$rt_form=$r;
    }
    $rt_report=dotbright_repair_time_report($rt_catalog,$rt_preview??$rt_policy);
    $rt_events=$rt_db->query('SELECT revision, actor_id, before_json, after_json, created_at FROM repair_time_policy_events ORDER BY id DESC LIMIT 20')->fetchAll(PDO::FETCH_ASSOC);
}catch(Throwable $e){$rt_error=$e instanceof PDOException?'Não foi possível carregar as regras. Confirme que aplicou o SQL de prazos fornecido no chat.':($e instanceof InvalidArgumentException||$e instanceof RuntimeException?$e->getMessage():'Não foi possível concluir a operação.');}
$rt_csrf=dotbright_repair_order_csrf();
include __DIR__.'/../layout/header.inc.php';include __DIR__.'/../layout/body.inc.php';
include __DIR__.'/prazos_view.inc.php';
include __DIR__.'/../layout/bottom.inc.php';
