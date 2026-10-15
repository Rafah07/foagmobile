<?php
// FOAG 2C.3 - cursor equipado por usuario, consultado diretamente no MySQL.
session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$codigo = $_SESSION['codigo_usuario'] ?? null;
if (!is_string($codigo) || !preg_match('/^[A-Za-z0-9]{5}$/D', $codigo)) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'codigo_usuario' => null, 'cursor' => null], JSON_UNESCAPED_UNICODE);
    exit;
}
require_once __DIR__ . '/../includes/foag_loja_mysql.php';
try {
    $loja = foagLojaLer($codigo);
    $cursor = $loja['itens_ativos']['cursor'] ?? null;
    echo json_encode([
        'ok' => true, 'codigo_usuario' => $codigo,
        'cursor' => is_string($cursor) ? $cursor : null
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
} catch (Throwable $erro) {
    error_log('[FOAG 2C3 cursor] ' . $erro->getMessage());
    http_response_code(503);
    echo json_encode(['ok' => false, 'codigo_usuario' => null, 'cursor' => null, 'mensagem' => 'Nao foi possivel consultar o cursor.'], JSON_UNESCAPED_UNICODE);
}
