<?php
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../includes/foag_documentos.php';
$codigoUsuario = $_SESSION['codigo_usuario'] ?? null;
if (!$codigoUsuario) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'NOT_LOGGED']);
    exit;
}
try {
    $caminho = __DIR__ . '/../json/usuarios/' . foag_doc_codigo((string)$codigoUsuario) . '/horario.json';
    $dados = foag_doc_carregar((string)$codigoUsuario, 'horario', $caminho);
    echo json_encode(['ok' => true, 'html' => (string)($dados['html'] ?? '')], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $erro) {
    error_log('FOAG horario API: ' . $erro->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'ERRO_BANCO']);
}
