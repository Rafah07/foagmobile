<?php
session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
require_once __DIR__ . '/../includes/foag_documentos.php';
function responder_tarefa(array $dados, int $codigo = 200): void
{
    http_response_code($codigo);
    echo json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
$codigo = $_SESSION['codigo_usuario'] ?? null;
if (!$codigo) {
    responder_tarefa(['ok' => false, 'mensagem' => 'Usuario nao autenticado.'], 401);
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    responder_tarefa(['ok' => false, 'mensagem' => 'Metodo invalido.'], 405);
}
$dados = json_decode(file_get_contents('php://input') ?: '', true);
if (!is_array($dados)) {
    responder_tarefa(['ok' => false, 'mensagem' => 'JSON invalido.'], 400);
}
$data = trim((string)($dados['data'] ?? ''));
$texto = trim((string)($dados['texto'] ?? ''));
$dataValida = DateTimeImmutable::createFromFormat('!Y-m-d', $data);
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $data) ||
    !$dataValida || $dataValida->format('Y-m-d') !== $data) {
    responder_tarefa(['ok' => false, 'mensagem' => 'Data invalida.'], 400);
}
try {
    $arquivo = __DIR__ . '/../json/usuarios/' . foag_doc_codigo((string)$codigo) . '/agenda.json';
    $agenda = foag_doc_atualizar((string)$codigo, 'agenda', $arquivo,
        static function (array $agenda) use ($data, $texto): array {
            foreach (['notas', 'tarefas', 'nao_esquecer'] as $chave) {
                if (!isset($agenda[$chave]) || !is_array($agenda[$chave])) { $agenda[$chave] = []; }
            }
            $agenda['tarefas'] = array_values(array_filter($agenda['tarefas'],
                static function ($tarefa) use ($data): bool {
                    if (!is_array($tarefa)) { return true; }
                    $dataTarefa = $tarefa['data'] ?? $tarefa['date'] ?? '';
                    $origem = $tarefa['origem'] ?? '';
                    return !($dataTarefa === $data && $origem === 'calendario');
                }));
            if ($texto !== '') {
                $agenda['tarefas'][] = [
                    'id' => 'cal_' . str_replace('-', '', $data),
                    'texto' => $texto, 'data' => $data,
                    'materia_id' => '', 'materia_nome' => '',
                    'concluida' => false, 'origem' => 'calendario'
                ];
            }
            return $agenda;
        });
    responder_tarefa(['ok' => true,
        'mensagem' => $texto !== '' ? 'Tarefa salva com sucesso.' : 'Tarefa removida com sucesso.',
        'tarefas' => $agenda['tarefas']]);
} catch (Throwable $erro) {
    error_log('FOAG salvar tarefa calendario: ' . $erro->getMessage());
    responder_tarefa(['ok' => false, 'mensagem' => 'Nao foi possivel salvar a tarefa.'], 500);
}
