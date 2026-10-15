<?php
// Bootstrap interno das rotas da Comunidade. Nao exponha mensagens de erro internas.
declare(strict_types=1);
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
require_once __DIR__.'/../includes/foag_comunidade_mysql.php';
require_once __DIR__.'/stickers_helper.php';
ini_set('display_errors','0');
ini_set('log_errors','1');
error_reporting(E_ALL);
if (($_SERVER['REQUEST_METHOD']??'')!=='POST') foagComunidadeResponder(['ok'=>false,'mensagem'=>'Metodo invalido.'],405);
$codigoUsuario=(string)($_SESSION['codigo_usuario']??'');
try { foagComunidadeCodigo($codigoUsuario); }
catch(Throwable $e) {foagComunidadeResponder(['ok'=>false,'mensagem'=>'Usuario nao autenticado.'],401);}
$token=(string)($_SERVER['HTTP_X_FOAG_CSRF']??'');
if ($token===''||!isset($_SESSION['foag_comunidade_csrf'])||!hash_equals((string)$_SESSION['foag_comunidade_csrf'],$token)) {
    foagComunidadeResponder(['ok'=>false,'mensagem'=>'Pagina desatualizada. Atualize e tente novamente.'],403);
}
$dados=json_decode((string)file_get_contents('php://input'),true);
if(!is_array($dados)) foagComunidadeResponder(['ok'=>false,'mensagem'=>'Dados invalidos.'],400);
try { $pdo=foagComunidadePDO(); }
catch(Throwable $e) { error_log('FOAG 8D PDO '.$e->getMessage());foagComunidadeResponder(['ok'=>false,'mensagem'=>'Banco indisponivel.'],503); }
$nomeUsuario=(string)($_SESSION['user_nome']??$_SESSION['nome_usuario']??$_SESSION['nome']??'Usuario');
$nomeUsuario=mb_substr($nomeUsuario,0,200);
