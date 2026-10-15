<?php
require_once __DIR__ . '/../../includes/foag_flashcards_documento.php';

session_start();
header('Content-Type: application/json; charset=utf-8');
function resposta($codigo, $mensagem, $sucesso = false) {
    http_response_code($codigo);
    echo json_encode(['sucesso' => $sucesso, 'mensagem' => $mensagem], JSON_UNESCAPED_UNICODE);
    exit;
}
if (empty($_SESSION['codigo_usuario'])) resposta(401, 'Usuário não autenticado.');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') resposta(405, 'Método não permitido.');
$dados = json_decode(file_get_contents('php://input'), true);
$id = is_array($dados) && is_string($dados['baralho_id'] ?? null) ? trim($dados['baralho_id']) : '';
if ($id === '') resposta(400, 'Baralho não informado.');
$codigo = (string) $_SESSION['codigo_usuario'];
$arquivo = __DIR__ . '/../../json/usuarios/' . $codigo . '/flashcards.json'; // so para importacao antiga
try {
    $dados = foag_flash_ler($codigo, $arquivo);
    $indice = null;
    foreach ($dados['baralhos'] as $i => $baralho) {
        if ((string) ($baralho['id'] ?? '') === $id) { $indice = $i; break; }
    }
    if ($indice === null) resposta(404, 'Baralho não encontrado.');
    array_splice($dados['baralhos'], $indice, 1);
    $ok = foag_flash_salvar($codigo, $arquivo, foag_est_json($dados));
} catch (Throwable $erro) {
    error_log('[FOAG excluir baralho] '.$erro->getMessage());
    resposta(503, 'Não foi possível acessar os flashcards.');
}
if (!$ok) resposta(409, 'Não foi possível salvar. Atualize a página e tente novamente.');
resposta(200, 'Baralho excluído com sucesso.', true);
