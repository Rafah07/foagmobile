<?php
/** FOAG 2C.2C: Exclusao de materia e baralhos vinculados em UMA transacao MySQL.
 * Preserva a interface e resposta da versao anterior. Nenhum JSON pessoal e gravado.
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/foag_flashcards_documento.php';
session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function foagExcluirMateriaResponder(int $codigo, array $dados): never {
    http_response_code($codigo);
    echo json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (empty($_SESSION['codigo_usuario'])) {
    foagExcluirMateriaResponder(401, ['sucesso'=>false,'mensagem'=>'Usuário não autenticado.']);
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    foagExcluirMateriaResponder(405, ['sucesso'=>false,'mensagem'=>'Método não permitido.']);
}
$codigoUsuario = (string) $_SESSION['codigo_usuario'];
$entrada = json_decode((string)file_get_contents('php://input'), true);
$idMateria = is_array($entrada) && is_string($entrada['id'] ?? null)
    ? trim($entrada['id']) : '';
if ($idMateria === '') {
    foagExcluirMateriaResponder(400, ['sucesso'=>false,'mensagem'=>'Matéria não informada.']);
}
$arquivoMaterias = __DIR__ . '/../json/usuarios/' . $codigoUsuario . '/materias.json';
$arquivoFlashcards = __DIR__ . '/../json/usuarios/' . $codigoUsuario . '/flashcards.json';
$pdo = null;
try {
    // Faz importacao inicial, caso ainda exista so o registro legado.
    // Essas consultas nao exigem que os arquivos existam.
    foag_est_ler($codigoUsuario, 'materias', $arquivoMaterias);
    foag_flash_ler($codigoUsuario, $arquivoFlashcards);
    $pdo = foag_est_pdo();
    $pdo->beginTransaction();
    $stmt = $pdo->prepare('SELECT tipo, conteudo_json FROM foag_estudos_documentos '
        . 'WHERE codigo_usuario = ? AND tipo IN (?, ?) ORDER BY tipo FOR UPDATE');
    $stmt->execute([$codigoUsuario, 'materias', 'flashcards']);
    $linhas = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $linha) {
        $linhas[(string)$linha['tipo']] = (string)$linha['conteudo_json'];
    }
    if (!isset($linhas['materias'], $linhas['flashcards'])) {
        throw new RuntimeException('Documentos MySQL ausentes.');
    }
    $materiasData = json_decode($linhas['materias'], true, 512, JSON_THROW_ON_ERROR);
    $flashcardsData = json_decode($linhas['flashcards'], true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($materiasData) || !is_array($materiasData['materias'] ?? null) || !is_array($flashcardsData)) {
        throw new RuntimeException('Estrutura invalida no MySQL.');
    }
    foag_flash_validar($flashcardsData);
    $indice = null;
    foreach ($materiasData['materias'] as $posicao => $materia) {
        if ((string)($materia['id'] ?? '') === $idMateria) { $indice = $posicao; break; }
    }
    if ($indice === null) {
        $pdo->rollBack();
        foagExcluirMateriaResponder(404, ['sucesso'=>false,'mensagem'=>'Matéria não encontrada.']);
    }
    $materiaExcluida = $materiasData['materias'][$indice];
    $nome = mb_strtolower(trim((string)($materiaExcluida['nome'] ?? '')), 'UTF-8');
    array_splice($materiasData['materias'], $indice, 1);
    $quantidadeAntes = count($flashcardsData['baralhos']);
    $flashcardsData['baralhos'] = array_values(array_filter(
        $flashcardsData['baralhos'],
        static fn($baralho) => mb_strtolower(trim((string)($baralho['materia'] ?? '')), 'UTF-8') !== $nome
    ));
    $baralhosExcluidos = $quantidadeAntes - count($flashcardsData['baralhos']);
    $up = $pdo->prepare('UPDATE foag_estudos_documentos SET conteudo_json = ?, '
        . 'atualizado_em = CURRENT_TIMESTAMP WHERE codigo_usuario = ? AND tipo = ?');
    $up->execute([foag_est_json($materiasData), $codigoUsuario, 'materias']);
    $up->execute([foag_est_json($flashcardsData), $codigoUsuario, 'flashcards']);
    $pdo->commit();
    foagExcluirMateriaResponder(200, [
        'sucesso'=>true,
        'mensagem'=>'Matéria e flashcards excluídos com sucesso.',
        'materia'=>$materiaExcluida,
        'baralhos_excluidos'=>$baralhosExcluidos
    ]);
} catch (Throwable $erro) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
    error_log('[FOAG excluir materia 2C.2C] '.$erro->getMessage());
    foagExcluirMateriaResponder(503, [
        'sucesso'=>false,
        'mensagem'=>'Não foi possível excluir a matéria. Seus dados foram preservados; tente novamente.'
    ]);
}
