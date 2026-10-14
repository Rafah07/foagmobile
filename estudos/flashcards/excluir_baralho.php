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
$arquivo = __DIR__ . '/../../json/usuarios/' . basename((string) $_SESSION['codigo_usuario']) . '/flashcards.json';
if (!is_file($arquivo)) resposta(404, 'Dados de flashcards não encontrados.');
$handle = fopen($arquivo, 'r+');
if (!$handle) resposta(500, 'Não foi possível abrir os dados.');
if (!flock($handle, LOCK_EX)) { fclose($handle); resposta(500, 'Não foi possível bloquear os dados.'); }
$dados = foag_flash_ler((string) $_SESSION['codigo_usuario'], $arquivo);
if (!is_array($dados) || !isset($dados['baralhos']) || !is_array($dados['baralhos'])) {
    flock($handle, LOCK_UN); fclose($handle); resposta(500, 'Arquivo de flashcards inválido.');
}
$indice = null;
foreach ($dados['baralhos'] as $i => $baralho) {
    if ((string) ($baralho['id'] ?? '') === $id) { $indice = $i; break; }
}
if ($indice === null) { flock($handle, LOCK_UN); fclose($handle); resposta(404, 'Baralho não encontrado.'); }
array_splice($dados['baralhos'], $indice, 1);
$json = json_encode($dados, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
rewind($handle);
$ok = is_string($json) && foag_flash_salvar_bloqueado((string) $_SESSION['codigo_usuario'], $handle, $json);
fflush($handle);
flock($handle, LOCK_UN);
fclose($handle);
if (!$ok) resposta(500, 'Não foi possível salvar a exclusão.');
resposta(200, 'Baralho excluído com sucesso.', true);
