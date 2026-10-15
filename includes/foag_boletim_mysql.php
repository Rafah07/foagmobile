<?php
/**
 * FOAG Etapa 7 - Boletim/Notas: MySQL principal, JSON legado temporario.
 * Nao inclua conexao.php no escopo global: ha variaveis com nomes iguais nos formularios.
 */
declare(strict_types=1);

function foag_boletim_codigo(string $codigo): string
{
    if (!preg_match('/^[A-Za-z0-9]{5}$/D', $codigo)) {
        throw new InvalidArgumentException('Codigo de usuario invalido.');
    }
    return $codigo;
}

function foag_boletim_pdo(): PDO
{
    static $conexao = null;
    if ($conexao instanceof PDO) return $conexao;
    $privado = getenv('FOAG_PRIVATE_DIR');
    if (!is_string($privado) || $privado === '') {
        $privado = dirname(__DIR__, 3) . '/foag-private';
    }
    $arquivo = rtrim($privado, '/\\') . '/conexao.php';
    if (!is_file($arquivo)) throw new RuntimeException('Conexao privada nao encontrada.');
    $conexao = (static function (string $arquivo): PDO {
        require $arquivo;
        if (!isset($pdo) || !$pdo instanceof PDO) {
            throw new RuntimeException('Conexao PHP nao retornou PDO.');
        }
        return $pdo;
    })($arquivo);
    return $conexao;
}

function foag_boletim_json(array $dados): string
{
    return json_encode(
        $dados,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
    );
}

/** Lê do MySQL; se ainda nao houver registro, importa do JSON, sem sobrescrever o banco. */
function foag_boletim_ler(string $codigo, string $arquivo): ?array
{
    $codigo = foag_boletim_codigo($codigo);
    $pdo = foag_boletim_pdo();
    $select = $pdo->prepare('SELECT conteudo_json FROM foag_boletins WHERE codigo_usuario = ?');
    $select->execute([$codigo]);
    $texto = $select->fetchColumn();
    if ($texto === false) {
        if (!is_file($arquivo)) return null;
        $textoLocal = file_get_contents($arquivo);
        if (!is_string($textoLocal)) throw new RuntimeException('Falha ao ler o boletim original.');
        $dados = json_decode($textoLocal, true);
        if (!is_array($dados)) throw new RuntimeException('Boletim JSON invalido: restaure o backup.');
        $pdo->prepare('INSERT IGNORE INTO foag_boletins (codigo_usuario, conteudo_json) VALUES (?, ?)')
            ->execute([$codigo, foag_boletim_json($dados)]);
        $select->execute([$codigo]);
        $texto = $select->fetchColumn();
        if ($texto === false) throw new RuntimeException('Falha ao recuperar boletim do banco.');
    }
    $dados = json_decode((string)$texto, true);
    if (!is_array($dados)) throw new RuntimeException('Boletim MySQL invalido: nenhum dado sobrescrito.');
    return $dados;
}

function foag_boletim_escrever_espelho(string $arquivo, string $texto): void
{
    $pasta = dirname($arquivo);
    if (!is_dir($pasta)) throw new RuntimeException('Pasta de dados do estudante inexistente.');
    $tmp = tempnam($pasta, '.foag_notas_');
    if (!is_string($tmp)) throw new RuntimeException('Nao foi possivel preparar espelho JSON.');
    try {
        $bytes = file_put_contents($tmp, $texto, LOCK_EX);
        if ($bytes !== strlen($texto)) throw new RuntimeException('Falha ao escrever espelho JSON.');
        if (!rename($tmp, $arquivo)) throw new RuntimeException('Falha ao atualizar espelho JSON.');
    } finally {
        if (is_file($tmp)) @unlink($tmp);
    }
}

/**
 * Salva no MySQL e atualiza o JSON legado; se houver erro de I/O, executa rollback.
 * Documento idêntico nao altera atualizado_em. Falhas jamais sao ocultadas.
 */
function foag_boletim_salvar(string $codigo, string $arquivo, array $dados): void
{
    $codigo = foag_boletim_codigo($codigo);
    $texto = foag_boletim_json($dados);
    $pdo = foag_boletim_pdo();
    $anterior = is_file($arquivo) ? file_get_contents($arquivo) : null;
    if ($anterior === false) throw new RuntimeException('Falha ao preservar JSON anterior.');
    $precisaEspelho = ($anterior !== $texto);
    $espelhoAlterado = false;
    try {
        $pdo->beginTransaction();
        $select = $pdo->prepare('SELECT conteudo_json FROM foag_boletins WHERE codigo_usuario = ? FOR UPDATE');
        $select->execute([$codigo]);
        $conteudoAtual = $select->fetchColumn();
        if ($conteudoAtual === false) {
            $pdo->prepare('INSERT INTO foag_boletins (codigo_usuario,conteudo_json) VALUES (?,?)')
                ->execute([$codigo,$texto]);
        } elseif ($conteudoAtual !== $texto) {
            $pdo->prepare('UPDATE foag_boletins SET conteudo_json=?,atualizado_em=CURRENT_TIMESTAMP WHERE codigo_usuario=?')
                ->execute([$texto,$codigo]);
        }
        if ($precisaEspelho) {
            foag_boletim_escrever_espelho($arquivo, $texto);
            $espelhoAlterado = true;
        }
        $pdo->commit();
    } catch (Throwable $erro) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($espelhoAlterado) {
            try {
                if ($anterior === null) @unlink($arquivo);
                else foag_boletim_escrever_espelho($arquivo, $anterior);
            } catch (Throwable $restauracao) {
                error_log('FOAG Boletim: falha ao restaurar JSON: '.$restauracao->getMessage());
            }
        }
        throw $erro;
    }
}

/** Matérias ja foram migradas na etapa 6A. Nunca escrever somente o JSON. */
function foag_boletim_salvar_materias(string $codigo, string $arquivo, array $dados): void
{
    if (!function_exists('foag_est_salvar_texto')) {
        throw new RuntimeException('Integracao de Materias 6A nao instalada.');
    }
    if (foag_est_salvar_texto($codigo, 'materias', $arquivo, foag_boletim_json($dados)) === false) {
        throw new RuntimeException('Falha ao sincronizar materias no MySQL e no JSON.');
    }
}
