<?php
/** Deterministic catalogue rules. Does not write to the catalogue or existing requests. */
function dotbright_repair_time_normalize($text)
{
    $text=html_entity_decode((string)$text,ENT_QUOTES|ENT_HTML5,'UTF-8');
    $text=strtr($text,array('Á'=>'a','À'=>'a','Â'=>'a','Ã'=>'a','É'=>'e','Ê'=>'e','Í'=>'i','Ó'=>'o','Ô'=>'o','Õ'=>'o','Ú'=>'u','Ç'=>'c','á'=>'a','à'=>'a','â'=>'a','ã'=>'a','é'=>'e','ê'=>'e','í'=>'i','ó'=>'o','ô'=>'o','õ'=>'o','ú'=>'u','ç'=>'c'));
    return trim(preg_replace('/\s+/u',' ',strtolower($text)));
}
function dotbright_repair_time_services()
{
    return array('any'=>'Qualquer serviço','screen'=>'Ecrã completo / LCD / display','rear_camera'=>'Câmara traseira (sem lente/vidro)','battery'=>'Bateria','charging'=>'Conector de carga','small_parts'=>'Microfone / câmara frontal / auscultador / botões / vibrador / TrueDepth','back_glass'=>'Vidro traseiro (sem carcaça)','board'=>'Placa / rede / IC','computer'=>'Reparação de computador');
}
function dotbright_repair_time_context($name,$paths,$productId=0,$familyPaths=array())
{
    $n=dotbright_repair_time_normalize($name);$p=dotbright_repair_time_normalize(implode(' > ',$paths));$all=$n.' '.$p;
    $pc=(bool)preg_match('/macbook|\bimac\b|computador|portateis|surface book|\blaptop\b|\bnotebook\b/',$all);
    $other=(bool)preg_match('/\bipad\b|\bipod\b|\btablets?\b|\btab\b|apple watch|iconia|memopad|zenpad|fonepad|transformer|mediapad|\bnexus (?:7|9|10)\b|\baquaris (?:m10|e10)\b/',$all);
    $uncertain=(bool)preg_match('/\bsurface\b/',$all)&&!$pc;
    $phone=!$pc&&!$other&&!$uncertain&&((bool)preg_match('/\biphone\b|smartphone|telemove|galaxy|samsung|xiaomi|redmi|poco|huawei|honor|oneplus|oppo|realme|nokia|motorola|\bsony\b|\blg\b|\bhtc\b|alcatel|wiko|blackberry|\bbq\b|asus|zte|meizu|lenovo/',$all)||(strpos($p,'reparacoes ')!==false&&strpos($p,'genericos')===false));
    $device=$pc?'computer':($phone?'phone':'other');
    $brand=preg_match('/\biphone\b/',$all)?'iphone':(preg_match('/samsung/',$all)?'samsung':(preg_match('/xiaomi|redmi|poco/',$all)?'xiaomi':'other'));
    // Longest full iPhone model first; omitted variants must never inherit a base model's rule.
    $models=array();
    if(preg_match_all('/\biphone\s+(?:[0-9]{1,2}|xs|xr|x|se)(?:\s+(?:pro\s+max|pro|max|plus|mini))?(?:\s+(?:20[0-9]{2}))?\b/',$all,$m)) $models=array_values(array_unique($m[0]));
    $services=array();$review=array();$diag=(bool)preg_match('/diagnostico|orcamento/',$n);
    $board=(bool)preg_match('/\bplaca\b|\bic\b|\blogic board\b|\brede\b/',$n);
    if($board) {if(strpos($n,'desbloqueio')!==false)$review[]='Desbloqueio de rede: confirmar se a regra de placa se aplica.';else $services[]='board';}
    if($pc) {if($diag)$review[]='Diagnóstico de computador sem prazo confirmado.';else $services[]='computer';}
    if($phone&&!$board&&!$diag) {
        $screen=(bool)preg_match('/^(?:reparacao|substituicao)\s+(?:(?:do|de|da)\s+)?(?:ecra\b|display\b|lcd\b|modulo.*\b(?:lcd|display)\b)/',$n);
        if($screen)$services[]='screen';
        if(preg_match('/\b(?:camara|camera) traseira\b/',$n)&&!preg_match('/lente|vidro|carcaca|tampa|botao/',$n))$services[]='rear_camera';
        if(preg_match('/^(?:reparacao|substituicao)\s+(?:(?:do|de|da)\s+)?bateria\b/',$n)||($screen&&preg_match('/\bbateria\b/',$n)))$services[]='battery';
        // A cover/door mentioning the connector is a separate service, not a connector replacement.
        if(preg_match('/^(?:reparacao|substituicao)\s+(?:(?:do|de|da)\s+)?conec?tor\b.*\b(?:carga|carregamento)\b/',$n))$services[]='charging';
        if(preg_match('/^(?:reparacao|substituicao)\s+(?:(?:do|de|da)\s+)?(?:microfone\b|auscultador\b|botao\b|botoes\b|vibrador\b|(?:camara|camera) (?:frontal|truedepth)\b)/',$n)) {
            if(preg_match('/\basha\b/',$n))$review[]='Confirmar se este modelo é smartphone.';else $services[]='small_parts';
        }
        if(preg_match('/\bvidros? traseiros?\b/',$n)&&!preg_match('/carcaca|tampa|chassis|chassi/',$n))$services[]='back_glass';
    }
    if(!$services&&!$review)$review[]='Sem correspondência inequívoca com um serviço da lista do cliente.';
    return array('id'=>(int)$productId,'name'=>$name,'device'=>$device,'brand'=>$brand,'models'=>$models,'services'=>$services,'review'=>$review,'family_paths'=>$familyPaths);
}
function dotbright_repair_time_rule_validate($input)
{
    if(!is_array($input))throw new InvalidArgumentException('Regra inválida.');
    $out=array();$id=$input['id']??0;
    if(!is_scalar($id)||!preg_match('/^[0-9]{1,10}$/D',(string)$id))throw new InvalidArgumentException('ID de regra inválido.');
    $out['id']=(int)$id;
    $out['label']=dotbright_repair_time_text($input['label']??'');
    if($out['label']==='')throw new InvalidArgumentException('Indique o nome da regra.');
    foreach(array('service'=>array_keys(dotbright_repair_time_services()),'scope'=>array('all','family','product'),'device'=>array('any','phone','computer'),'brand'=>array('any','iphone','samsung','xiaomi'),'unit'=>array('hours','days')) as $key=>$valid) {
        $value=$input[$key]??null;if(!is_string($value)||!in_array($value,$valid,true))throw new InvalidArgumentException('Filtro inválido: '.$key);$out[$key]=$value;
    }
    $ids=$input['scope_ids']??array();
    if(is_string($ids))$ids=trim($ids)===''?array():preg_split('/[\s,;]+/',trim($ids));
    if(!is_array($ids)||count($ids)>500)throw new InvalidArgumentException('Selecione até 500 artigos ou famílias por regra.');
    $out['scope_ids']=array();foreach($ids as $id){if(!is_scalar($id)||!preg_match('/^[1-9][0-9]{0,9}$/D',(string)$id))throw new InvalidArgumentException('ID de artigo/família inválido.');$out['scope_ids'][]=(int)$id;}
    $out['scope_ids']=array_values(array_unique($out['scope_ids']));sort($out['scope_ids']);
    if($out['scope']==='all')$out['scope_ids']=array();elseif(!$out['scope_ids'])throw new InvalidArgumentException('Selecione os artigos ou famílias da regra.');
    $models=$input['models']??array();if(is_string($models))$models=preg_split('/[,;\r\n]+/',$models,-1,PREG_SPLIT_NO_EMPTY);
    if(!is_array($models)||count($models)>100)throw new InvalidArgumentException('Lista de modelos inválida.');
    $out['models']=array();foreach($models as $model){$model=dotbright_repair_time_normalize(dotbright_repair_time_text($model));if($model!=='') {if(!preg_match('/^iphone (?:[0-9]{1,2}|xs|xr|x|se)(?: (?:pro max|pro|max|plus|mini))?(?: 20[0-9]{2})?$/D',$model))throw new InvalidArgumentException('Modelo inválido. Use o nome completo, por exemplo iPhone 14 Pro Max.');$out['models'][]=$model;}}
    $out['models']=array_values(array_unique($out['models']));sort($out['models']);
    if(!is_scalar($input['duration']??null)||!preg_match('/^[1-9][0-9]{0,3}$/D',(string)$input['duration']))throw new InvalidArgumentException('O prazo deve ser um inteiro entre 1 e 9999.');
    $out['duration']=(int)$input['duration'];$out['enabled']=($input['enabled']??false)==='1'||($input['enabled']??false)===true;
    return $out;
}
function dotbright_repair_time_label($rule)
{
    return $rule['duration'].' '.($rule['unit']==='days'?($rule['duration']===1?'dia':'dias'):($rule['duration']===1?'hora':'horas'));
}
function dotbright_repair_time_evaluate($context,$rules)
{
    $matches=array();$top=null;
    foreach($rules as $rule) {
        if(!$rule['enabled']||($rule['device']!=='any'&&$rule['device']!==$context['device'])||($rule['brand']!=='any'&&$rule['brand']!==$context['brand']))continue;
        if($rule['models']&&(!array_intersect($rule['models'],$context['models'])||count($context['models'])!==1))continue;
        if($rule['service']!=='any'&&!in_array($rule['service'],$context['services'],true))continue;
        $rank=array(0,0);
        if($rule['scope']==='product') {if(!in_array($context['id'],$rule['scope_ids'],true))continue;$rank=array(2,0);}
        if($rule['scope']==='family') {
            $depth=-1;foreach($context['family_paths'] as $path)foreach($path as $index=>$id)if(in_array((int)$id,$rule['scope_ids'],true))$depth=max($depth,$index);
            if($depth<0)continue;$rank=array(1,$depth);
        }
        if($top===null||$rank>$top){$top=$rank;$matches=array();}
        if($rank===$top)$matches[]=$rule;
    }
    $times=array();foreach($matches as $r)$times[$r['duration'].'/'.$r['unit']]=true;
    if(count($times)>1)return array('status'=>'conflict','label'=>'Sob consulta','reason'=>'Regras com a mesma prioridade e prazos diferentes.','rules'=>$matches);
    if(!$matches)return array('status'=>'unmatched','label'=>'Sob consulta','reason'=>implode(' ',$context['review'])?:'Nenhuma regra abrange este artigo, marca ou modelo.','rules'=>array());
    return array('status'=>'matched','label'=>dotbright_repair_time_label($matches[0]),'reason'=>'Prazo calculado pelas regras de reparação.','rules'=>$matches);
}
function dotbright_repair_time_defaults()
{
    $definitions=array(
        array('Ecrã de telemóvel','screen','phone','any',1,'hours',array()),
        array('Câmara traseira','rear_camera','phone','any',1,'hours',array()),
        array('Bateria de smartphone','battery','phone','any',2,'hours',array()),
        array('Conector de carga iPhone','charging','phone','iphone',3,'hours',array()),
        array('Conector de carga Samsung','charging','phone','samsung',1,'hours',array()),
        array('Conector de carga Xiaomi','charging','phone','xiaomi',1,'hours',array()),
        array('Microfone, frontal, auscultador, botões, vibrador e TrueDepth','small_parts','phone','any',3,'hours',array()),
        array('Vidro traseiro iPhone — 24 horas','back_glass','phone','iphone',24,'hours',array('8','8 plus','x','xs','xs max','11','11 pro max','12','12 pro','12 pro max','13','13 pro','13 pro max','13 mini','14 pro','14 pro max')),
        array('Vidro traseiro iPhone — 3 horas','back_glass','phone','iphone',3,'hours',array('14','14 plus','15','15 pro','15 pro max','16','16 pro','16 pro max','17','17 pro','17 pro max','18 pro','18 pro max')),
        array('Placa, rede e IC','board','any','any',7,'days',array()),
        array('Reparações de computadores','computer','computer','any',48,'hours',array())
    );
    $rules=array();foreach($definitions as $d)$rules[]=dotbright_repair_time_rule_validate(array('id'=>count($rules)+1,'label'=>$d[0],'service'=>$d[1],'scope'=>'all','scope_ids'=>array(),'device'=>$d[2],'brand'=>$d[3],'duration'=>$d[4],'unit'=>$d[5],'models'=>array_map(function($m){return 'iphone '.$m;},$d[6]),'enabled'=>true));
    return $rules;
}
/** Read through the legacy catalogue connection; failure leaves the existing configuration usable. */
function dotbright_repair_time_policy()
{
    static $loaded=false,$policy=null;if($loaded)return $policy;$loaded=true;
    $row=dotbright_repair_settings_row('SELECT revision, active, rules_json FROM repair_time_policy WHERE id=1');
    if(!$row)return null;
    try{$rules=json_decode($row['rules_json'],true,32,JSON_THROW_ON_ERROR);if(!is_array($rules))return null;$rules=array_map('dotbright_repair_time_rule_validate',$rules);}
    catch(Throwable $e){return null;}
    return $policy=array('revision'=>(int)$row['revision'],'active'=>(int)$row['active']===1,'rules'=>$rules);
}
function dotbright_repair_time_product_context($product)
{
    static $pathsCache=array(),$linksCache=array();$paths=array();$names=array();$id=(int)($product['prod_id']??0);
    if(!isset($linksCache[$id])){
        $links=dotbright_repair_settings_row('SELECT GROUP_CONCAT(ID_ORG) AS family_ids FROM products_families_obj WHERE ID_PROD='.$id);
        $linksCache[$id]=array_filter(array_map('intval',explode(',',(string)($links['family_ids']??''))));
    }
    $families=array_unique(array_merge($linksCache[$id],array((int)($product['fam_id']??0))));
    foreach($families as $family){
        if(!dotbright_is_repair_family($family))continue;
        if(!isset($pathsCache[$family])){
            $ids=array();$labels=array();$seen=array();$next=$family;
            while($next>0&&!isset($seen[$next])&&count($seen)<100){$seen[$next]=true;$r=dotbright_repair_settings_row("SELECT f.ID, f.ID_ORG, l.Cabecalho FROM products_families f LEFT JOIN products_families_lang l ON l.ID_PAI=f.ID AND l.Lang='pt' WHERE f.ID=".$next);if(!$r)break;array_unshift($ids,(int)$r['ID']);array_unshift($labels,$r['Cabecalho']??'');$next=(int)$r['ID_ORG'];}
            $pathsCache[$family]=array($ids,implode(' > ',$labels));
        }
        $paths[]=$pathsCache[$family][0];$names[]=$pathsCache[$family][1];
    }
    return dotbright_repair_time_context($product['prod_nome']??'',$names,$id,$paths);
}
