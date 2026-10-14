<?php
declare(strict_types=1);
session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
function answer(int $code,array $data): never {http_response_code($code);echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);exit;}
if (empty($_SESSION['codigo_usuario'])) answer(401,['sucesso'=>false,'mensagem'=>'Faça login para acessar seu histórico.']);
if ($_SERVER['REQUEST_METHOD']!=='POST') answer(405,['sucesso'=>false,'mensagem'=>'Método não permitido.']);
$raw=file_get_contents('php://input');
if (!is_string($raw)||strlen($raw)>4000) answer(413,['sucesso'=>false,'mensagem'=>'Dados inválidos.']);
$req=json_decode($raw,true);
if (!is_array($req)||empty($_SESSION['foag_research_csrf'])||!hash_equals((string)$_SESSION['foag_research_csrf'],(string)($req['csrf']??''))) answer(403,['sucesso'=>false,'mensagem'=>'Sessão expirada. Recarregue a página.']);
$action=(string)($req['action']??'');
if (!in_array($action,['list','get','delete'],true)) answer(422,['sucesso'=>false,'mensagem'=>'Ação inválida.']);
$user=(string)$_SESSION['codigo_usuario'];
if (!preg_match('/^[A-Za-z0-9]{5}$/D',$user)) answer(403,['sucesso'=>false,'mensagem'=>'Usuário inválido.']);
require_once __DIR__.'/../../includes/foag_mapa_pesquisa_mysql.php';
try {
    if ($action==='list') {
        $items=foag6e_listar('pesquisas',$user);
        $view=array_map(static fn($item)=>[
            'id'=>$item['id']??'','topic'=>$item['topic']??'',
            'count'=>count($item['results']??[]),'created_at'=>$item['created_at']??''
        ],$items);
        answer(200,['sucesso'=>true,'history'=>array_reverse($view)]);
    }
    $id=(string)($req['id']??'');
    if (!preg_match('/^[a-f0-9]{24}$/D',$id)) answer(422,['sucesso'=>false,'mensagem'=>'Pesquisa inválida.']);
    $entry=foag6e_um('pesquisas',$user,$id);
    if ($entry===null) answer(404,['sucesso'=>false,'mensagem'=>'Pesquisa não encontrada.']);
    if ($action==='get') answer(200,['sucesso'=>true,'search'=>[
        'topic'=>$entry['topic']??'', 'description'=>$entry['description']??'',
        'results'=>$entry['results']??[], 'missing'=>$entry['missing']??[]
    ]]);
    $arquivo=__DIR__.'/../../json/usuarios/'.$user.'/pesquisas.json';
    if (!foag6e_excluir('pesquisas',$user,$arquivo,$id)) answer(404,['sucesso'=>false,'mensagem'=>'Pesquisa não encontrada.']);
    answer(200,['sucesso'=>true]);
} catch(Throwable $e) {
    error_log('FOAG pesquisas historico MySQL: '.$e->getMessage());
    answer(503,['sucesso'=>false,'mensagem'=>'Não foi possível acessar o histórico agora.']);
}
