<?php
declare(strict_types=1);
session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
function answer(int $code,array $data): never{http_response_code($code);echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);exit;}
if(empty($_SESSION['codigo_usuario']))answer(401,['sucesso'=>false,'mensagem'=>'Faça login para acessar seu histórico.']);
if($_SERVER['REQUEST_METHOD']!=='POST')answer(405,['sucesso'=>false,'mensagem'=>'Método não permitido.']);
$raw=file_get_contents('php://input');if(!is_string($raw)||strlen($raw)>4000)answer(413,['sucesso'=>false,'mensagem'=>'Dados inválidos.']);
$req=json_decode($raw,true);
if(!is_array($req)||empty($_SESSION['foag_research_csrf'])||!hash_equals((string)$_SESSION['foag_research_csrf'],(string)($req['csrf']??'')))answer(403,['sucesso'=>false,'mensagem'=>'Sessão expirada. Recarregue a página.']);
$action=(string)($req['action']??'');if(!in_array($action,['list','get','delete'],true))answer(422,['sucesso'=>false,'mensagem'=>'Ação inválida.']);
$user=(string)$_SESSION['codigo_usuario'];if(!preg_match('/^[a-zA-Z0-9_-]{1,100}$/',$user))answer(403,['sucesso'=>false,'mensagem'=>'Usuário inválido.']);
$dir=__DIR__.'/../../json/usuarios/'.$user;if(!is_dir($dir))answer(404,['sucesso'=>false,'mensagem'=>'Pasta do usuário não encontrada.']);
$fp=@fopen($dir.'/pesquisas.json','c+');if(!$fp||!flock($fp,LOCK_EX))answer(500,['sucesso'=>false,'mensagem'=>'Histórico indisponível.']);
$data=json_decode(stream_get_contents($fp)?:'{}',true);$items=is_array($data['pesquisas']??null)?$data['pesquisas']:[];
if($action==='list'){
 $view=array_map(static fn($item)=>['id'=>$item['id']??'','topic'=>$item['topic']??'','count'=>count($item['results']??[]),'created_at'=>$item['created_at']??''],$items);
 $view=array_reverse($view);answer(200,['sucesso'=>true,'history'=>$view]);
}
$id=(string)($req['id']??'');if(!preg_match('/^[a-f0-9]{24}$/',$id))answer(422,['sucesso'=>false,'mensagem'=>'Pesquisa inválida.']);
$idx=null;foreach($items as $k=>$item)if(($item['id']??'')===$id){$idx=$k;break;}
if($idx===null)answer(404,['sucesso'=>false,'mensagem'=>'Pesquisa não encontrada.']);
if($action==='get') {
 $entry=$items[$idx];answer(200,['sucesso'=>true,'search'=>['topic'=>$entry['topic'],'description'=>$entry['description']??'','results'=>$entry['results']??[],'missing'=>$entry['missing']??[]]]);
}
array_splice($items,$idx,1);
$json=json_encode(['pesquisas'=>array_values($items)],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT);
if(!is_string($json))answer(500,['sucesso'=>false,'mensagem'=>'Falha ao preparar histórico.']);
rewind($fp);if(!ftruncate($fp,0)||fwrite($fp,$json)!==strlen($json)||!fflush($fp))answer(500,['sucesso'=>false,'mensagem'=>'Falha ao excluir.']);
answer(200,['sucesso'=>true]);
