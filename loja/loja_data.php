<?php
session_start();
header('Content-Type: application/json; charset=utf-8');
if (empty($_SESSION['codigo_usuario'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'mensagem' => 'Nao autenticado']);
    exit;
}
require_once __DIR__ . '/../estrelas/adicionar_estrelas.php';
require_once __DIR__ . '/../includes/foag_loja_mysql.php';
try {
    $codigo = (string)$_SESSION['codigo_usuario'];
    $loja = foagLojaLer($codigo);
    $pontos = carregarPontos($codigo);
    $loja['estrelas'] = (int)($pontos['estrelas'] ?? 0);
    echo json_encode($loja, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
} catch (Throwable $erro) {
    error_log('FOAG 8B leitura da Loja: ' . $erro->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'mensagem' => 'Nao foi possivel carregar sua colecao.']);
}
