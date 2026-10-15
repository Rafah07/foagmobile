<?php
/** FOAG Estudos 6B - Flashcards (inclui integracao com Quiz e materias).
 * Tabela: foag_estudos_documentos, tipo 'flashcards'.
 * MySQL = leitura e gravacao oficiais; JSON legado = somente importacao inicial.
 * Isola variaveis de conexao para impedir colisao de $senha.
 * Apenas chamar depois da validacao de sessao e de codigo de usuario.
 */
declare(strict_types=1);
require_once __DIR__ . '/foag_estudos_documentos.php';

function foag_flash_validar(array $dados): array {
    if (!isset($dados['baralhos']) || !is_array($dados['baralhos'])) {
        throw new RuntimeException('Estrutura de flashcards invalida.');
    }
    return $dados;
}
/**
 * Registra o documento que esta requisicao leu. A versao impede que duas
 * abas ou requisicoes sobrescrevam a revisao/cartao mais recente.
 */
function foag_flash_versao_lida(string $codigo, ?string $nova = null): ?string {
    static $versoes = [];
    if ($nova !== null) $versoes[$codigo] = $nova;
    return $versoes[$codigo] ?? null;
}

function foag_flash_ler(string $codigo, string $arquivo): array {
    foag_est_codigo($codigo);
    $pdo = foag_est_pdo();
    $sql = $pdo->prepare('SELECT conteudo_json FROM foag_estudos_documentos WHERE codigo_usuario=? AND tipo=?');
    $sql->execute([$codigo, 'flashcards']);
    $texto = $sql->fetchColumn();
    if ($texto === false) {
        $dados = ['baralhos'=>[]];
        if (is_file($arquivo)) {
            $raw = file_get_contents($arquivo);
            if ($raw === false) throw new RuntimeException('Nao foi possivel ler JSON legado.');
            $dec = json_decode($raw, true);
            if (!is_array($dec)) throw new RuntimeException('JSON legado invalido (nao sobrescrito).');
            $dados = foag_flash_validar($dec);
        }
        // Insercao idempotente, sem sobrescrever documento previamente criado.
        $pdo->prepare('INSERT IGNORE INTO foag_estudos_documentos(codigo_usuario,tipo,conteudo_json) VALUES(?,?,?)')
            ->execute([$codigo,'flashcards',foag_est_json($dados)]);
        $sql->execute([$codigo,'flashcards']);
        $texto = $sql->fetchColumn();
    }
    if (!is_string($texto)) throw new RuntimeException('Documento de flashcards nao encontrado no banco.');
    $dados = json_decode($texto,true);
    if (!is_array($dados)) throw new RuntimeException('Documento MySQL invalido. Nao foi substituido.');
    $dados = foag_flash_validar($dados);
    foag_flash_versao_lida($codigo, hash('sha256', foag_est_json($dados)));
    return $dados;
}
/**
 * Salva exclusivamente no MySQL.
 * Requisito: chamar foag_flash_ler() nesta requisicao antes de modificar dados.
 * O SELECT FOR UPDATE e a comparacao da versao evitam perda de atualizacoes.
 * Nao apaga, cria ou sobrescreve arquivos JSON.
 */
function foag_flash_salvar(string $codigo, string $arquivo, string $texto): bool {
    $pdo = null;
    try {
        foag_est_codigo($codigo);
        $dados = json_decode($texto, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($dados)) throw new RuntimeException('Formato de flashcards invalido.');
        $dados = foag_flash_validar($dados);
        $novo = foag_est_json($dados);
        $base = foag_flash_versao_lida($codigo);
        if (!is_string($base)) {
            throw new RuntimeException('Salvamento bloqueado: documento nao foi lido previamente.');
        }
        $pdo = foag_est_pdo();
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('SELECT conteudo_json FROM foag_estudos_documentos '
            . 'WHERE codigo_usuario = ? AND tipo = ? FOR UPDATE');
        $stmt->execute([$codigo, 'flashcards']);
        $atual = $stmt->fetchColumn();
        if (!is_string($atual)) throw new RuntimeException('Flashcards nao encontrados no MySQL.');
        $atualDados = json_decode($atual, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($atualDados)) throw new RuntimeException('Flashcards do banco invalidos.');
        $assinatura = hash('sha256', foag_est_json(foag_flash_validar($atualDados)));
        if (!hash_equals($base, $assinatura)) {
            throw new RuntimeException('Flashcards alterados em outra aba. Atualize a pagina e tente novamente.');
        }
        $stmt = $pdo->prepare('UPDATE foag_estudos_documentos SET conteudo_json = ?, '
            . 'atualizado_em = CURRENT_TIMESTAMP WHERE codigo_usuario = ? AND tipo = ?');
        $stmt->execute([$novo, $codigo, 'flashcards']);
        $pdo->commit();
        foag_flash_versao_lida($codigo, hash('sha256', $novo));
        return true;
    } catch (Throwable $erro) {
        if ($pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
        error_log('[FOAG Flashcards 2C.2C] '.$erro->getMessage());
        return false;
    }
}

/** Alias antigo para scripts migrados; o handle nao e mais necessario. */
function foag_flash_salvar_bloqueado(string $codigo, $handle, string $texto): bool {
    return foag_flash_salvar($codigo, '', $texto);
}

/**
 * Desativado: nunca recuperar automaticamente dados a partir de uma copia JSON
 * possivelmente desatualizada depois de gravacoes feitas somente no banco.
 */
function foag_flash_sincronizar_legado(string $codigo, string $arquivo): bool {
    error_log('[FOAG 2C.2C] Sincronizacao legada de Flashcards desativada por seguranca.');
    return false;
}
