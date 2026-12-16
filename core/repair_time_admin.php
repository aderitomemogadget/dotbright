<?php
require_once __DIR__.'/repair_product_settings.php';
function dotbright_repair_time_policy_read(PDO $db)
{
    $r=$db->query('SELECT * FROM repair_time_policy WHERE id=1')->fetch(PDO::FETCH_ASSOC);
    if(!$r)throw new RuntimeException('Aplique primeiro o SQL de prazos fornecido no chat.');
    $rules=json_decode($r['rules_json'],true,32,JSON_THROW_ON_ERROR);
    if(!is_array($rules)||count($rules)>500)throw new RuntimeException('Configuração de regras inválida.');
    return array('revision'=>(int)$r['revision'],'active'=>(int)$r['active']===1,'rules'=>array_map('dotbright_repair_time_rule_validate',$rules));
}
function dotbright_repair_time_catalog(PDO $db)
{
    $families=array();
    foreach($db->query("SELECT f.ID, f.ID_ORG, l.Cabecalho FROM products_families f LEFT JOIN products_families_lang l ON l.ID_PAI=f.ID AND l.Lang='pt' ORDER BY f.ID") as $row)$families[(int)$row['ID']]=$row;
    $paths=array();$labels=array();
    foreach($families as $id=>$row){
        $chain=array();$names=array();$seen=array();$next=$id;
        while($next>0&&isset($families[$next])&&!isset($seen[$next])&&count($seen)<100){$seen[$next]=true;array_unshift($chain,$next);array_unshift($names,$families[$next]['Cabecalho']??('#'.$next));$next=(int)$families[$next]['ID_ORG'];}
        if(in_array(85,$chain,true)){$paths[$id]=$chain;$labels[$id]=implode(' > ',$names);}
    }
    if(!$paths)return array('products'=>array(),'families'=>array(),'fingerprint'=>hash('sha256','empty'));
    $sql="SELECT p.ID, p.Ref, p.Aproved, l.Cabecalho, o.ID_ORG FROM products p JOIN products_lang l ON l.ID_PAI=p.ID AND l.Lang='pt' JOIN products_families_obj o ON o.ID_PROD=p.ID WHERE o.ID_ORG IN (".implode(',',array_keys($paths)).') ORDER BY p.ID, o.ID_ORG';
    $products=array();foreach($db->query($sql) as $r){$id=(int)$r['ID'];$family=(int)$r['ID_ORG'];if(!isset($products[$id]))$products[$id]=array('id'=>$id,'name'=>$r['Cabecalho'],'reference'=>$r['Ref'],'approved'=>(int)$r['Aproved']===1,'paths'=>array(),'family_paths'=>array());$products[$id]['paths'][$family]=$labels[$family];$products[$id]['family_paths'][$family]=$paths[$family];}
    foreach($products as &$p)$p['context']=dotbright_repair_time_context($p['name'],array_values($p['paths']),$p['id'],array_values($p['family_paths']));unset($p);
    return array('products'=>$products,'families'=>$labels,'fingerprint'=>hash('sha256',json_encode($products,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)));
}
function dotbright_repair_time_check_scope($rule,$catalog)
{
    if($rule['scope']==='all')return;
    $known=$rule['scope']==='product'?$catalog['products']:$catalog['families'];
    foreach($rule['scope_ids'] as $id)if(!isset($known[$id]))throw new InvalidArgumentException('O ID #'.$id.' não é um artigo/família de reparações no catálogo atual.');
}
function dotbright_repair_time_candidate($policy,$mode,$input,$catalog)
{
    $next=$policy;
    if($mode==='defaults'){
        if($policy['rules'])throw new InvalidArgumentException('As regras iniciais só podem ser carregadas numa configuração vazia.');
        $next['rules']=dotbright_repair_time_defaults();$next['active']=true;
    } elseif($mode==='activation')$next['active']=($input['active']??'')==='1';
    elseif($mode==='rule'){
        $rule=dotbright_repair_time_rule_validate($input);dotbright_repair_time_check_scope($rule,$catalog);$found=false;$max=0;
        foreach($next['rules'] as &$r){$max=max($max,$r['id']);if($rule['id']>0&&$r['id']===$rule['id']){$r=$rule;$found=true;}}unset($r);
        if($rule['id']>0&&!$found)throw new InvalidArgumentException('Regra não encontrada.');
        if(!$found){if(count($next['rules'])>=500)throw new InvalidArgumentException('Limite de 500 regras atingido.');$rule['id']=$max+1;$next['rules'][]=$rule;}
    } else throw new InvalidArgumentException('Operação inválida.');
    return $next;
}
function dotbright_repair_time_preview_hash($candidate,$catalog)
{
    return hash('sha256',json_encode($candidate,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).$catalog['fingerprint']);
}
function dotbright_repair_time_policy_save(PDO $db,$before,$next,$actor)
{
    if((int)$actor<=0)throw new InvalidArgumentException('Operador inválido.');
    $next['rules']=array_map('dotbright_repair_time_rule_validate',$next['rules']);
    $db->beginTransaction();
    try{
        $stmt=$db->prepare('UPDATE repair_time_policy SET rules_json=?, active=?, revision=revision+1, updated_at=?, updated_by=? WHERE id=1 AND revision=?');
        $now=gmdate('Y-m-d H:i:s');
        $stmt->execute(array(json_encode($next['rules'],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$next['active']?1:0,$now,(int)$actor,$before['revision']));
        if($stmt->rowCount()!==1)throw new RuntimeException('As regras foram alteradas por outro operador. Recarregue e pré-visualize novamente.');
        $stmt=$db->prepare('INSERT INTO repair_time_policy_events (revision,actor_id,before_json,after_json,created_at) VALUES (?,?,?,?,?)');
        $next['revision']=$before['revision']+1;
        $stmt->execute(array($next['revision'],(int)$actor,json_encode($before,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),json_encode($next,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$now));
        $db->commit();return $next;
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function dotbright_repair_time_report($catalog,$policy)
{
    $counts=array('matched'=>0,'conflict'=>0,'unmatched'=>0);$rows=array();
    foreach($catalog['products'] as $p){$p['result']=dotbright_repair_time_evaluate($p['context'],$policy['rules']);$counts[$p['result']['status']]++;$rows[]=$p;}
    return array('counts'=>$counts,'rows'=>$rows);
}
