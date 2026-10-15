<?php
/** FOAG | Estudos (etapa 6A): materias + pomodoro.
 * Registros MySQL como fonte principal; JSON legado como espelho temporario.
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
        $dados = foag_est_padrao($tipo);
        if (is_file($arquivo)) {
            $texto = file_get_contents($arquivo);
            if ($texto === false) throw new RuntimeException('Falha ao ler documento legado.');
            $json = json_decode($texto, true);
            if (!is_array($json)) throw new RuntimeException('Documento legado invalido. Backup necessario.');
            $dados = $json;
        }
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
function foag_est_escrever_espelho(string $arquivo, string $texto): void {
    $dir = dirname($arquivo);
    if (!is_dir($dir)) throw new RuntimeException('Pasta do estudante ausente.');
    $tmp = tempnam($dir, '.foag_est_');
    if ($tmp === false) throw new RuntimeException('Nao foi possivel criar arquivo temporario.');
    try {
        $bytes = file_put_contents($tmp, $texto, LOCK_EX);
        if ($bytes !== strlen($texto)) throw new RuntimeException('Espelho JSON nao gravado.');
        if (!rename($tmp, $arquivo)) throw new RuntimeException('Falha ao publicar espelho JSON.');
    } finally {
        if (is_file($tmp)) @unlink($tmp);
    }
}
/** Grava banco e espelho. Se falhar, restaura o JSON anterior quando possivel. */
function foag_est_salvar_texto(string $codigo, string $tipo, string $arquivo, $texto, int $flags=0) {
    try {
        if (!is_string($texto)) return false;
        $codigo = foag_est_codigo($codigo);
        $tipo = foag_est_tipo($tipo);
        $dados = json_decode($texto, true);
        if (!is_array($dados)) throw new RuntimeException('Tentativa de salvar JSON invalido.');
        $texto = foag_est_json($dados);
        $pdo = foag_est_pdo();
        // Sem pasta JSON, o salvamento segue apenas pelo MySQL.
        $manterEspelho = is_dir(dirname($arquivo));
        $anterior = ($manterEspelho && is_file($arquivo)) ? file_get_contents($arquivo) : null;
        if ($anterior === false) throw new RuntimeException('Falha ao preservar JSON antigo.');
        $alterado = false;
        try {
            $pdo->beginTransaction();
            $sql='INSERT INTO foag_estudos_documentos (codigo_usuario,tipo,conteudo_json) VALUES (?,?,?) '
                .'ON DUPLICATE KEY UPDATE conteudo_json=VALUES(conteudo_json), atualizado_em=CURRENT_TIMESTAMP';
            $pdo->prepare($sql)->execute([$codigo,$tipo,$texto]);
            if ($manterEspelho) {
                foag_est_escrever_espelho($arquivo, $texto);
                $alterado = true;
            }
            $pdo->commit();
            return strlen($texto);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ($alterado) {
                try {
                    if ($anterior === null) @unlink($arquivo);
                    else foag_est_escrever_espelho($arquivo, $anterior);
                } catch (Throwable $rollbackError) {
                    error_log('FOAG: Falha ao restaurar espelho: '.$rollbackError->getMessage());
                }
            }
            throw $e;
        }
    } catch (Throwable $e) {
        error_log('FOAG Estudos: '.$e->getMessage());
        return false;
    }
}
/** Endpoints legados que usam fopen/flock: sincroniza o JSON ao banco depois da escrita. */
function foag_est_sincronizar_legado(string $codigo, string $tipo, string $arquivo): bool {
    try {
        foag_est_codigo($codigo); foag_est_tipo($tipo);
        if (!is_file($arquivo)) throw new RuntimeException('Arquivo original ausente.');
        $texto = file_get_contents($arquivo);
        if (!is_string($texto)) throw new RuntimeException('Falha na leitura de arquivo legado.');
        $dados = json_decode($texto, true);
        if (!is_array($dados)) throw new RuntimeException('JSON legado invalido.');
        $pdo = foag_est_pdo();
        $sql='INSERT INTO foag_estudos_documentos (codigo_usuario,tipo,conteudo_json) VALUES (?,?,?) '
            .'ON DUPLICATE KEY UPDATE conteudo_json=VALUES(conteudo_json), atualizado_em=CURRENT_TIMESTAMP';
        $pdo->prepare($sql)->execute([$codigo,$tipo,foag_est_json($dados)]);
        return true;
    } catch (Throwable $e) {
        error_log('FOAG Estudos sincronizacao: '.$e->getMessage());
        return false;
    }
}
