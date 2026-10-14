<?php
/** FOAG Estudos 6B - Flashcards (inclui integracao com Quiz e materias).
 * Tabela: foag_estudos_documentos, tipo 'flashcards'.
 * MySQL = fonte principal; JSON legado = espelho temporario.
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
    return foag_flash_validar($dados);
}
/** Escrita de arquivo legado sob o mesmo bloqueio: evita perder atualizacoes simultaneas. */
function foag_flash_escrever_stream($handle, string $conteudo): void {
    if (fseek($handle, 0, SEEK_SET) !== 0 || !ftruncate($handle,0)) {
        throw new RuntimeException('Falha ao preparar espelho JSON.');
    }
    $tamanho=strlen($conteudo); $offset=0;
    while ($offset < $tamanho) {
        $n=fwrite($handle, substr($conteudo,$offset));
        if (!is_int($n) || $n <= 0) throw new RuntimeException('Gravacao incompleta do espelho JSON.');
        $offset += $n;
    }
    if (!fflush($handle)) throw new RuntimeException('Falha ao concluir escrita JSON.');
}
/** Executar apenas quando o $handle estiver sob flock(LOCK_EX). */
function foag_flash_salvar_bloqueado(string $codigo, $handle, string $texto): bool {
    $anterior=null; $pdo=null; $tocouArquivo=false;
    try {
        foag_est_codigo($codigo);
        if (!is_resource($handle)) throw new RuntimeException('Arquivo nao esta aberto.');
        $dados=json_decode($texto,true);
        if (!is_array($dados)) throw new RuntimeException('JSON nao pode ser decodificado.');
        foag_flash_validar($dados);
        $texto=foag_est_json($dados);
        rewind($handle);
        $anterior=stream_get_contents($handle);
        if (!is_string($anterior)) throw new RuntimeException('Espelho anterior indisponivel.');
        $pdo=foag_est_pdo();
        $pdo->beginTransaction();
        $pdo->prepare('INSERT INTO foag_estudos_documentos (codigo_usuario,tipo,conteudo_json) VALUES (?,?,?) '
           .'ON DUPLICATE KEY UPDATE conteudo_json=VALUES(conteudo_json), atualizado_em=CURRENT_TIMESTAMP')
           ->execute([$codigo, 'flashcards', $texto]);
        $tocouArquivo=true;
        foag_flash_escrever_stream($handle,$texto);
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
        if ($tocouArquivo && $anterior !== null) {
            try { foag_flash_escrever_stream($handle, $anterior); }
            catch (Throwable $restauro) { error_log('FOAG Flashcards: falha ao restaurar JSON: '.$restauro->getMessage()); }
        }
        error_log('FOAG Flashcards: falha ao salvar: '.$e->getMessage());
        return false;
    }
}
/** Persistencia completa de endpoints sem fopen/fwrite manual. */
function foag_flash_salvar(string $codigo, string $arquivo, string $texto): bool {
    $dir=dirname($arquivo);
    if (!is_dir($dir)) return false;
    $h=@fopen($arquivo,'c+');
    if (!$h) return false;
    try {
        if (!flock($h,LOCK_EX)) return false;
        return foag_flash_salvar_bloqueado($codigo,$h,$texto);
    } finally {
        flock($h,LOCK_UN);
        fclose($h);
    }
}
/** Sincroniza somente alteracoes feitas por uma rotina legada (exclusao de materia). */
function foag_flash_sincronizar_legado(string $codigo, string $arquivo): bool {
    try {
        foag_est_codigo($codigo);
        $raw=file_get_contents($arquivo);
        if (!is_string($raw)) throw new RuntimeException('JSON espelho ausente.');
        $dados=json_decode($raw,true);
        if (!is_array($dados)) throw new RuntimeException('JSON espelho invalido.');
        foag_flash_validar($dados);
        $pdo=foag_est_pdo();
        $pdo->prepare('INSERT INTO foag_estudos_documentos (codigo_usuario,tipo,conteudo_json) VALUES (?,?,?) '
            .'ON DUPLICATE KEY UPDATE conteudo_json=VALUES(conteudo_json), atualizado_em=CURRENT_TIMESTAMP')
            ->execute([$codigo,'flashcards',foag_est_json($dados)]);
        return true;
    } catch (Throwable $e) {
        error_log('FOAG Flashcards sincronizacao legada: '.$e->getMessage());
        return false;
    }
}
