<?php
require_once __DIR__.'/../core/repair_request.php';
$inactive=in_array('--inactive',$argv,true);$missing=in_array('--missing',$argv,true);
$GLOBALS['DB_host']=$GLOBALS['DB_user']=$GLOBALS['DB_pass']=$GLOBALS['DB_name']='test';
function db_opendb_conection($h,$u,$p){return true;}
class DataObj {
    public $db_data;
    function db_open($link,$db,$sql){
        $this->db_data=false;
        if(strpos($sql,'FROM repair_time_policy')!==false&&!$GLOBALS['missing'])$this->db_data=array('revision'=>9,'active'=>$GLOBALS['inactive']?0:1,'rules_json'=>json_encode(dotbright_repair_time_defaults()));
        elseif(strpos($sql,'SHOW TABLES')===0)$this->db_data=array('repair_product_settings');
        elseif(strpos($sql,'FROM repair_product_settings')!==false)$this->db_data=array('time_code'=>'custom','time_custom'=>'1 a 2 dias úteis','part_type'=>'apple','part_label'=>'','part_detail'=>'','part_icon'=>'shield','warranty_months'=>36);
        elseif(strpos($sql,'GROUP_CONCAT')!==false)$this->db_data=array('family_ids'=>'100');
        elseif(preg_match('/WHERE f.ID=(\d+)/',$sql,$m)){$rows=array(100=>array('ID'=>100,'ID_ORG'=>85,'Cabecalho'=>'iPhone 17 Pro Max'),85=>array('ID'=>85,'ID_ORG'=>0,'Cabecalho'=>'REPARAÇÕES'));$this->db_data=$rows[$m[1]]??false;}
        elseif(preg_match('/FROM products_families WHERE ID=(\d+)/',$sql,$m)){$rows=array(100=>array('ID'=>100,'ID_ORG'=>85),85=>array('ID'=>85,'ID_ORG'=>0));$this->db_data=$rows[$m[1]]??false;}
        return true;
    }
    function db_close(){}
}
$p=array('prod_id'=>115852,'fam_id'=>100,'prod_nome'=>'Reparação Ecrã (Display+Touch) iPhone 17 Pro Max','prod_ref'=>'REPTEST','prod_precos'=>array('PVP'=>469.90,'IVA'=>23));
$quote=dotbright_repair_quote($p);
$expected=$inactive||$missing?'1 a 2 dias úteis':'1 hora';
if($quote['service']['time']!==$expected)throw new RuntimeException('Automatic rule not used by shared quote.');
if(!$inactive&&!$missing&&($quote['service']['time_policy_revision']!==9||$quote['service']['time_rule_ids']!==array(1)))throw new RuntimeException('Rule trace missing from snapshot.');
if($quote['total']!==469.90||$quote['service']['part']!=='Peça oficial Apple')throw new RuntimeException('Rule altered price or part.');
if(!$inactive&&!$missing){$p['prod_nome']='Reparação lente da câmera iPhone 17 Pro Max';if(dotbright_repair_quote($p)['service']['time']!=='Sob consulta')throw new RuntimeException('Unmatched article retained arbitrary legacy text.');}
echo "PASS: real quote integration, rule snapshot, legacy fallback when inactive/missing and unchanged price/part.\n";
