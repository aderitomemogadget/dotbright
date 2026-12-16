<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__.'/repair_orders.php';
// Every operation below uses SQLite memory, including the finance and order fixtures.
function send_email() { throw new LogicException('Notifications are forbidden in BO fixtures.'); }
$bo_db=new PDO('sqlite::memory:',null,null,array(PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION));
$bo_db->exec($db->query("SELECT sql FROM sqlite_master WHERE name='repair_orders'")->fetchColumn());
foreach(array('repair_status'=>"TEXT DEFAULT 'not_recorded'",'product_status'=>"TEXT DEFAULT 'not_recorded'",'rma_id'=>'INTEGER','rma_sent_at'=>'TEXT','rma_sent_by'=>'INTEGER') as $column=>$definition) $bo_db->exec('ALTER TABLE repair_orders ADD '.$column.' '.$definition);
$bo_db->exec('CREATE TABLE repair_order_events (id INTEGER PRIMARY KEY AUTOINCREMENT,repair_order_id INTEGER,event_type TEXT,actor_id INTEGER,before_json TEXT,after_json TEXT,created_at TEXT)');
$bo_db->exec('CREATE TABLE repair_order_billing (repair_order_id INTEGER PRIMARY KEY,order_id INTEGER UNIQUE,expected_cents INTEGER NOT NULL)');
$bo_db->exec('CREATE TABLE repair_order_money (id INTEGER PRIMARY KEY AUTOINCREMENT,repair_order_id INTEGER,kind TEXT,amount_cents INTEGER,reference TEXT,reason TEXT,actor_id INTEGER,created_at TEXT,UNIQUE(repair_order_id,kind,reference))');
$bo_db->exec('CREATE TABLE encomendas (ID INTEGER PRIMARY KEY,Referencia TEXT,Encomenda_Paga INTEGER,Anulada INTEGER,TotalDocComIva TEXT,email TEXT,enc_Email TEXT,Metodo_pagamento TEXT,MOEDA TEXT)');
$bo_db->exec('CREATE TABLE encomendas_produtos (ID_PAI INTEGER,ID_Produto INTEGER,Qtd INTEGER)');
$bo_db->exec("INSERT INTO encomendas VALUES (1,'FIXTURE-1',0,0,'89.90','cliente@example.test','','fixture','EUR'),(2,'FIXTURE-2',1,0,'89.90','outro@example.test','','fixture','EUR')");
$bo_db->exec('INSERT INTO encomendas_produtos VALUES (1,6625,1),(2,6625,1)');
$bo_product=array('prod_id'=>6625,'fam_id'=>86,'prod_nome'=>'Reparação de demonstração','prod_ref'=>'REP-FIXTURE','prod_precos'=>array('PVP'=>89.90,'IVA'=>23));
$bo_input=array('r_form_version'=>'3','r_acesso'=>'remove','r_entrega_tipo'=>'same','r_nome'=>'Cliente de demonstração','r_tel'=>'912000000','r_email'=>'cliente@example.test','r_recolha'=>'Rua de demonstração','r_cp'=>'4000-000','r_cidade'=>'Porto','m_termos'=>'1','m_termos1'=>'1');
$bo_id=dotbright_repair_order_create($bo_product,array(),dotbright_repair_quote($bo_product),$bo_input,$bo_db);
$bo_version=function()use($bo_db,$bo_id){return (int)dotbright_repair_order_find($bo_db,$bo_id)['version'];};
ro_assert(dotbright_repair_workflow_ready($bo_db),'Internal workflow unavailable.');
dotbright_repair_workflow_update($bo_db,$bo_id,$bo_version(),'review','awaiting_approval','under_analysis',7);
ro_assert((int)$bo_db->query('SELECT COUNT(*) FROM repair_order_events')->fetchColumn()===1,'Status change missing audit.');
ro_throws(function()use($bo_db,$bo_id){dotbright_repair_workflow_update($bo_db,$bo_id,1,'closed','completed','delivered',7);},'Stale state change accepted.');
ro_assert(dotbright_repair_orders_search($bo_db,'','',1,'awaiting_approval','under_analysis')['total']===1,'Workflow filters failed.');
$bo_original_time=dotbright_repair_order_time(dotbright_repair_order_find($bo_db,$bo_id));
dotbright_repair_order_time_update($bo_db,$bo_id,$bo_version(),'2 dias úteis',7);
ro_assert(dotbright_repair_order_time(dotbright_repair_order_find($bo_db,$bo_id))['label']==='2 dias úteis','Per-order time update failed.');
dotbright_repair_order_time_update($bo_db,$bo_id,$bo_version(),'',7);
ro_assert(dotbright_repair_order_time(dotbright_repair_order_find($bo_db,$bo_id))===$bo_original_time,'Clearing override did not restore the saved request time.');
dotbright_repair_payment_change($bo_db,$bo_id,$bo_version(),'link_order',array('money_order_id'=>'1','money_reason'=>'Associação de demonstração'),7);
$bo_summary=dotbright_repair_payment_summary($bo_db,dotbright_repair_order_find($bo_db,$bo_id));
ro_assert($bo_summary['order_id']===1 && $bo_summary['paid_cents']===0,'Associating an unpaid order marked it as paid.');
ro_throws(function()use($bo_db,$bo_id,$bo_version){dotbright_repair_payment_change($bo_db,$bo_id,$bo_version(),'sync_payment',array('money_reason'=>'Encomenda por pagar'),7);},'Unpaid order accepted as payment.');
$money=array('money_amount'=>'89.90','money_reference'=>'FIXTURE-RECEIPT','money_reason'=>'Recebimento já efetuado, simulado','money_confirm'=>'1');
dotbright_repair_payment_change($bo_db,$bo_id,$bo_version(),'record_payment',$money,7);
ro_throws(function()use($bo_db,$bo_id,$bo_version,$money){dotbright_repair_payment_change($bo_db,$bo_id,$bo_version(),'record_payment',$money,7);},'Duplicate payment reference accepted.');
dotbright_repair_payment_change($bo_db,$bo_id,$bo_version(),'revise_total',array('money_amount'=>'0','money_reason'=>'Reparação inviável, simulação'),7);
dotbright_repair_payment_change($bo_db,$bo_id,$bo_version(),'record_refund',array_merge($money,array('money_reference'=>'FIXTURE-REFUND')),7);
ro_assert(dotbright_repair_payment_summary($bo_db,dotbright_repair_order_find($bo_db,$bo_id))['net_cents']===0,'Refund balance incorrect.');
ro_throws(function()use($bo_db,$bo_id,$bo_version,$money){dotbright_repair_payment_change($bo_db,$bo_id,$bo_version(),'record_refund',array_merge($money,array('money_reference'=>'EXCESS')),7);},'Excess refund accepted.');
ro_assert((int)$bo_db->query('SELECT Encomenda_Paga FROM encomendas WHERE ID=1')->fetchColumn()===0,'BO accounting changed the shop payment state.');
// No initialized PDO connection: any database access from these entry points would fail.
class RepairBoUnusedPDO extends PDO { public function __construct() {} }
$unused=new RepairBoUnusedPDO;
ro_assert(dotbright_repair_rma_ready($unused)===false,'RMA bridge became available.');
foreach(array('dotbright_repair_send_to_rma','dotbright_repair_rma_fix_origin') as $action){
    try { $action($unused,1,1,array(),7,7); throw new LogicException('RMA write action accepted.'); }
    catch(RuntimeException $e){ro_assert(strpos($e->getMessage(),'desativad')!==false,'RMA guard touched a database connection.');}
}
ro_assert(!isset(dotbright_repair_workflow_statuses()['sent_to_rma'])&&!isset(dotbright_repair_workflow_statuses()['received_from_rma']),'Unavailable RMA states are selectable.');
$_POST=array();$ro_db=$bo_db;$ro_row=dotbright_repair_order_find($bo_db,$bo_id);$ro_csrf='fixture-csrf';$ro_error=$ro_flash='';$ro_id=$bo_id;$ro_access=null;$ro_can_reveal=$ro_workflow=true;
$ro_events=$bo_db->query('SELECT * FROM repair_order_events ORDER BY id DESC')->fetchAll(PDO::FETCH_ASSOC);
ob_start();include __DIR__.'/../admin/reparacoes/view.inc.php';$bo_html=ob_get_clean();
ro_assert(strpos($bo_html,'send_to_rma')===false&&strpos($bo_html,'fix_rma_origin')===false&&strpos($bo_html,'../../rmas/')===false,'BO exposes an RMA action or link.');
ro_assert(strpos($bo_html,'name="_csrf"')!==false&&strpos($bo_html,'name="version"')!==false,'Mutating forms lost CSRF or version.');
if(($argv[1]??'')==='--render'&&!empty($argv[2])){
    file_put_contents($argv[2],'<!doctype html><html lang="pt"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><style>body{font:14px Arial;margin:20px;background:#f4f6f8}#content{max-width:1280px;margin:auto}</style><div id="content">'.$bo_html.'</div></html>');
}
echo "PASS: BO workflow/version/history, saved time overrides, financial records/dedup/refunds, unpaid orders, RMA actions blocked before DB access, forms and views. SQLite memory only.\n";
