<?php
session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
function respond(int $status, array $data): void { http_response_code($status); echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES); exit; }
if (empty($_SESSION['codigo_usuario'])) respond(401,['sucesso'=>false,'mensagem'=>'Faça login para acessar seus mapas.']);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') respond(405,['sucesso'=>false,'mensagem'=>'Método não permitido.']);
$raw = file_get_contents('php://input');
if (!is_string($raw) || strlen($raw)>160000) respond(413,['sucesso'=>false,'mensagem'=>'O mapa excedeu o tamanho permitido.']);
$req = json_decode($raw,true);
if (!is_array($req) || !hash_equals($_SESSION['foag_mm_csrf'] ?? '',(string)($req['csrf'] ?? ''))) respond(403,['sucesso'=>false,'mensagem'=>'Sessão expirada. Recarregue a página.']);
$action = $req['action'] ?? '';
if (!in_array($action,['list','get','save','delete'],true)) respond(422,['sucesso'=>false,'mensagem'=>'Ação desconhecida.']);
$user = (string) $_SESSION['codigo_usuario'];
// Cada usuário acessa exclusivamente o próprio diretório, nunca um diretório enviado pelo navegador.
if (!preg_match('/^[a-zA-Z0-9_-]{1,100}$/', $user)) respond(403,['sucesso'=>false,'mensagem'=>'Identificador de usuário inválido.']);
$dir = __DIR__.'/../../json/usuarios/'.$user;
if (!is_dir($dir)) respond(404,['sucesso'=>false,'mensagem'=>'Pasta do usuário não encontrada.']);
$path = $dir.'/mapas_mentais.json';
$f = fopen($path,'c+');
if (!$f || !flock($f,LOCK_EX)) respond(500,['sucesso'=>false,'mensagem'=>'Não foi possível abrir o arquivo dos mapas.']);
$contents = stream_get_contents($f);
$db = json_decode($contents ?: '{"mapas":[]}',true);
if (!is_array($db) || !is_array($db['mapas'] ?? null)) $db=['mapas'=>[]];
$maps = $db['mapas'];
$saveFile = static function(array $maps) use ($f): void {
 $data = json_encode(['mapas'=>array_values($maps)],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT);
 if ($data === false) respond(500,['sucesso'=>false,'mensagem'=>'Dados inválidos.']);
 rewind($f);
 if (!ftruncate($f,0) || fwrite($f,$data) !== strlen($data) || !fflush($f)) respond(500,['sucesso'=>false,'mensagem'=>'Erro ao salvar arquivo.']);
};
if ($action==='list') {
 $list = array_map(static fn($m)=>['id'=>$m['id'],'title'=>$m['title'],'updated_at'=>$m['updated_at'],'nodes'=>count($m['nodes'] ?? []),'mode'=>($m['mode'] ?? 'ai')],$maps);
 usort($list,static fn($a,$b)=>strcmp($b['updated_at'],$a['updated_at']));
 respond(200,['sucesso'=>true,'maps'=>$list]);
}
$id = (string) ($req['id'] ?? '');
if ($id!=='' && !preg_match('/^[a-f0-9]{24}$/',$id)) respond(422,['sucesso'=>false,'mensagem'=>'Mapa inválido.']);
$index = null;
foreach ($maps as $i=>$map) if (($map['id'] ?? '') === $id) { $index=$i; break; }
if ($action==='get') {
 if ($index===null) respond(404,['sucesso'=>false,'mensagem'=>'Mapa não encontrado.']);
 respond(200,['sucesso'=>true,'map'=>$maps[$index]]);
}
if ($action==='delete') {
 if ($index===null) respond(404,['sucesso'=>false,'mensagem'=>'Mapa não encontrado.']);
 array_splice($maps,$index,1);
 $saveFile($maps);
 respond(200,['sucesso'=>true]);
}
$data = $req['map'] ?? null;
if (!is_array($data)) respond(422,['sucesso'=>false,'mensagem'=>'Dados do mapa inválidos.']);
$title = trim((string)($data['title'] ?? ''));
$knowledge = trim((string)($data['knowledge'] ?? ''));
if (mb_strlen($title)<2 || mb_strlen($title)>120 || mb_strlen($knowledge)>12000) respond(422,['sucesso'=>false,'mensagem'=>'Título ou conteúdo do mapa inválido.']);
if (!in_array(($data['mode'] ?? 'ai'),['ai','manual'],true)) respond(422,['sucesso'=>false,'mensagem'=>'Modo de criação inválido.']);
if (!in_array(($data['layout'] ?? ''),['cascade','radial','horizontal'],true)) respond(422,['sucesso'=>false,'mensagem'=>'Formato inválido.']);
if (!in_array(($data['depth'] ?? ''),['simple','balanced','deep'],true)) respond(422,['sucesso'=>false,'mensagem'=>'Nível de detalhes inválido.']);
if (!in_array(($data['palette'] ?? ''),['blue','multi','pastel'],true)) respond(422,['sucesso'=>false,'mensagem'=>'Paleta inválida.']);
if (!in_array(($data['include'] ?? ''),['only','complement'],true)) respond(422,['sucesso'=>false,'mensagem'=>'Configuração inválida.']);
$branches = (int)($data['branches'] ?? 5);
if ($branches<3 || $branches>8) respond(422,['sucesso'=>false,'mensagem'=>'Quantidade de ramos inválida.']);
$nodes = $data['nodes'] ?? null;
if (!is_array($nodes) || count($nodes)<1 || count($nodes)>75) respond(422,['sucesso'=>false,'mensagem'=>'O mapa deve conter de 1 a 75 tópicos.']);
$ids=[]; $roots=0;
foreach ($nodes as $node) {
 if (!is_array($node) || !is_string($node['id'] ?? null) || !preg_match('/^[a-zA-Z0-9_-]{1,48}$/',$node['id'])) respond(422,['sucesso'=>false,'mensagem'=>'Identificador de tópico inválido.']);
 if (isset($ids[$node['id']])) respond(422,['sucesso'=>false,'mensagem'=>'Há tópicos repetidos no mapa.']);
 $ids[$node['id']]=true;
 $parent = $node['parent'] ?? null;
 if ($parent===null) $roots++;
 elseif (!is_string($parent) || !preg_match('/^[a-zA-Z0-9_-]{1,48}$/',$parent)) respond(422,['sucesso'=>false,'mensagem'=>'Relação de tópico inválida.']);
 if (!is_string($node['title'] ?? null) || mb_strlen(trim($node['title']))<1 || mb_strlen($node['title'])>100 || !is_string($node['detail'] ?? null) || mb_strlen($node['detail'])>350) respond(422,['sucesso'=>false,'mensagem'=>'Há títulos ou descrições inválidos.']);
 foreach (['x','y'] as $p) if (!is_numeric($node[$p] ?? null) || abs((float)$node[$p])>100000) respond(422,['sucesso'=>false,'mensagem'=>'Posição de tópico inválida.']);
}
if ($roots!==1) respond(422,['sucesso'=>false,'mensagem'=>'O mapa precisa ter um único tema central.']);
foreach ($nodes as $node) {
 $p=$node['parent'] ?? null;
 if ($p!==null && (!isset($ids[$p]) || $p===$node['id'])) respond(422,['sucesso'=>false,'mensagem'=>'Conexões inválidas no mapa.']);
}
// Limita ciclos, evitando um mapa impossível de renderizar.
$parents=[];
foreach ($nodes as $node) $parents[$node['id']]=$node['parent'] ?? null;
foreach ($parents as $nodeId=>$parent) {
 $seen=[$nodeId=>true];
 while ($parent!==null) { if (isset($seen[$parent])) respond(422,['sucesso'=>false,'mensagem'=>'Conexões circulares não são permitidas.']); $seen[$parent]=true; $parent=$parents[$parent] ?? null; }
}
if (!$id) { if(count($maps)>=50) respond(422,['sucesso'=>false,'mensagem'=>'Limite de 50 mapas atingido. Exclua um mapa antigo.']); $id=bin2hex(random_bytes(12)); }
elseif ($index===null) respond(404,['sucesso'=>false,'mensagem'=>'Mapa não encontrado.']);
$now=gmdate('c');
$map=[ 'id'=>$id,'title'=>$title,'mode'=>($data['mode'] ?? 'ai'),'knowledge'=>$knowledge,'layout'=>$data['layout'],'depth'=>$data['depth'],'branches'=>$branches,'palette'=>$data['palette'],'include'=>$data['include'],'nodes'=>$nodes,'updated_at'=>$now,'created_at'=>$index!==null ? $maps[$index]['created_at'] : $now ];
if ($index!==null) $maps[$index]=$map; else $maps[]=$map;
$saveFile($maps);
respond(200,['sucesso'=>true,'id'=>$id,'updated_at'=>$now]);
