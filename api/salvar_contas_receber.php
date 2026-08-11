<?php
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/ContasReceberQa.php';
$pdo=getDB();
if ($_SERVER['REQUEST_METHOD']==='GET') { $r=$pdo->query('SELECT * FROM nfse_contas_receber_fila'); $out=array(); foreach($r->fetchAll() as $x)$out[$x['id_nfse_emissao']]=$x; jsonResponse(array('ok'=>true,'data'=>$out)); }
$body=json_decode(file_get_contents('php://input'),true); $itens=is_array($body)&&isset($body['itens'])&&is_array($body['itens'])?$body['itens']:array();
if(!$itens) jsonResponse(array('ok'=>false,'mensagem'=>'Nenhuma NFS-e informada.'),400);
try{$st=$pdo->prepare('INSERT INTO nfse_contas_receber_fila (id_nfse_emissao,vencimento,categoria,observacao,acrescimo,desconto) VALUES (?,?,?,?,?,?) ON DUPLICATE KEY UPDATE vencimento=VALUES(vencimento),categoria=VALUES(categoria),observacao=VALUES(observacao),acrescimo=VALUES(acrescimo),desconto=VALUES(desconto)');foreach($itens as $i){$st->execute(array((int)$i['id'],!empty($i['vencimento'])?$i['vencimento']:null,trim($i['categoria']),trim($i['obs']),valorDecimalContas($i['acrescimo']),valorDecimalContas($i['desconto'])));}jsonResponse(array('ok'=>true,'salvos'=>count($itens)));}catch(Exception $e){jsonResponse(array('ok'=>false,'mensagem'=>$e->getMessage()),500);}
