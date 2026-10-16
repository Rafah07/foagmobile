<?php
/** FOAG | Estudos (etapa 6A): materias + pomodoro.
 * Registros MySQL como armazenamento unico; arquivos JSON individuais desativados.
 * Somente carregar este arquivo DEPOIS da verificacao de sessao.
 * Nenhuma variavel do arquivo de conexao e exportada ao escopo de formulario.
 */
declare(strict_types=1);

function foag_est_tipo(string $tipo): string {
    if (!in_array($tipo, ['materias', 'pomodoro'], true)) {
        throw new InvalidArgumentException('Tipo de documento nao permitido nesta etapa.');
    }
    return $tipo;
}
function foag_est_codigo(string $codigo): string {
    if (!preg_match('/^[A-Za-z0-9]{5}$/D', $codigo)) {
        throw new InvalidArgumentException('Codigo de usuario invalido.');
    }
    return $codigo;
}
function foag_est_pdo(): PDO {
    static $pdoEst = null;
    if ($pdoEst instanceof PDO) return $pdoEst;
    $pdoEst = (static function (): PDO {
        $privado = getenv('FOAG_PRIVATE_DIR');
        if (!is_string($privado) || $privado === '') {
            $privado = dirname(__DIR__, 3) . '/foag-private';
        }
        $arquivo = rtrim($privado, '/\\') . '/conexao.php';
        if (!is_file($arquivo)) throw new RuntimeException('Conexao privada nao encontrada.');
        // Escopo isolado: conexao.php tem $senha do banco, que nao pode
        // sobrescrever a senha ou outras variaveis dos formularios.
        return (static function (string $arquivo): PDO {
            require $arquivo;
            if (!isset($pdo) || !$pdo instanceof PDO) {
                throw new RuntimeException('Arquivo de conexao nao disponibilizou PDO.');
            }
            return $pdo;
        })($arquivo);
    })();
    return $pdoEst;
}
function foag_est_padrao(string $tipo): array {
    return $tipo === 'materias' ? ['materias'=>[]] : ['disciplines'=>['Geral'], 'sessions'=>[], 'goals'=>[]];
}
function foag_est_json(array $dados): string {
    return json_encode($dados, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
}
function foag_est_ler(string $codigo, string $tipo, string $arquivo): array {
    $codigo = foag_est_codigo($codigo);
    $tipo = foag_est_tipo($tipo);
    $pdo = foag_est_pdo();
    $query = $pdo->prepare('SELECT conteudo_json FROM foag_estudos_documentos WHERE codigo_usuario=? AND tipo=?');
    $query->execute([$codigo, $tipo]);
    $conteudo = $query->fetchColumn();
    if ($conteudo === false) {
        // Apos migracao, nao ler mais documentos individuais dos estudantes.
        $dados = foag_est_padrao($tipo);
        $pdo->prepare('INSERT IGNORE INTO foag_estudos_documentos (codigo_usuario, tipo, conteudo_json) VALUES (?,?,?)')
            ->execute([$codigo, $tipo, foag_est_json($dados)]);
        $query->execute([$codigo, $tipo]);
        $conteudo = $query->fetchColumn();
    }
    $dados = json_decode((string)$conteudo, true);
    if (!is_array($dados)) throw new RuntimeException('Documento MySQL invalido, nao sobrescrito.');
    return $dados;
}
function foag_est_ler_texto(string $codigo, string $tipo, string $arquivo): string {
    return foag_est_json(foag_est_ler($codigo,$tipo,$arquivo));
}
/** Grava somente no banco SQL. */
function foag_est_salvar_texto(string $codigo, string $tipo, string $arquivo, $texto, int $flags=0) {
    try {
        if (!is_string($texto)) return false;
        $codigo = foag_est_codigo($codigo);
        $tipo = foag_est_tipo($tipo);
        $dados = json_decode($texto, true);
        if (!is_array($dados)) throw new RuntimeException('Tentativa de salvar JSON invalido.');
        $texto = foag_est_json($dados);
        $pdo = foag_est_pdo();
        // Gravacao SQL exclusiva.
        $pdo->beginTransaction();
        try {
            $sql='INSERT INTO foag_estudos_documentos (codigo_usuario,tipo,conteudo_json) VALUES (?,?,?) '
                .'ON DUPLICATE KEY UPDATE conteudo_json=VALUES(conteudo_json), atualizado_em=CURRENT_TIMESTAMP';
            $pdo->prepare($sql)->execute([$codigo,$tipo,$texto]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
        return strlen($texto);
    } catch (Throwable $e) {
        error_log('FOAG Estudos: '.$e->getMessage());
        return false;
    }
}
/** Endpoint historico desativado para impedir sobrescrita por JSON legado. */
function foag_est_sincronizar_legado(string $codigo, string $tipo, string $arquivo): bool {
    return false;
}
