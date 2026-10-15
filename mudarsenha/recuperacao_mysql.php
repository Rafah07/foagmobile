<?php
/**
 * FOAG - Recuperacao de senha: MySQL como fonte oficial.
 * Este arquivo e incluído apenas pelos arquivos de mudarsenha.
 * Nao possui endpoints HTTP nem devolve configuracoes do banco.
 */
declare(strict_types=1);

function foagRecuperacaoPDO(): PDO
{
    $arquivo = getenv('FOAG_DB_CONFIG');
    if (!is_string($arquivo) || $arquivo === '') {
        $arquivo = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'foag-private'
            . DIRECTORY_SEPARATOR . 'conexao.php';
    }
    if (!is_file($arquivo)) {
        throw new RuntimeException('A configuracao privada do banco nao foi encontrada.');
    }
    // NUNCA incluir no escopo de formularios: conexao.php pode definir $senha.
    return (static function (string $caminho): PDO {
        require $caminho;
        if (!isset($pdo) || !($pdo instanceof PDO)) {
            throw new RuntimeException('A configuracao do banco deve fornecer $pdo (PDO).');
        }
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        return $pdo;
    })($arquivo);
}

function foagRecuperacaoNormalizarResposta(string $resposta): string
{
    $resposta = trim($resposta);
    $resposta = preg_replace('/\s+/u', ' ', $resposta) ?? $resposta;
    return function_exists('mb_strtolower')
        ? mb_strtolower($resposta, 'UTF-8') : strtolower($resposta);
}

function foagRecuperacaoLimpar(): void
{
    foreach ([
        'recuperacao_arquivo', 'recuperacao_email', 'recuperacao_codigo',
        'recuperacao_pergunta', 'recuperacao_inicio', 'recuperacao_tentativas',
        'recuperacao_autorizada', 'recuperacao_erro'
    ] as $chave) {
        unset($_SESSION[$chave]);
    }
}

function foagRecuperacaoToken(): string
{
    if (empty($_SESSION['foag_recuperacao_csrf']) || !is_string($_SESSION['foag_recuperacao_csrf'])) {
        $_SESSION['foag_recuperacao_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['foag_recuperacao_csrf'];
}

function foagRecuperacaoCSRFValido($recebido): bool
{
    $esperado = $_SESSION['foag_recuperacao_csrf'] ?? null;
    return is_string($recebido) && is_string($esperado)
        && $esperado !== '' && hash_equals($esperado, $recebido);
}

function foagRecuperacaoChave(string $tipo, string $valor): string
{
    return hash('sha256', 'foag-recup-2a:' . $tipo . ':' . strtolower(trim($valor)));
}

function foagRecuperacaoBloqueado(PDO $pdo, string $chave): bool
{
    $q = $pdo->prepare('SELECT bloqueado_ate FROM foag_recuperacao_limites WHERE chave=?');
    $q->execute([$chave]);
    $ate = $q->fetchColumn();
    return $ate !== false && (int) $ate > time();
}

/**
 * Registra tentativa com trava SQL, resistente a varias sessoes simultaneas.
 * Retorna false caso o limite seja atingido ou esteja bloqueado.
 */
function foagRecuperacaoConsumir(PDO $pdo, string $chave, int $maximo, int $janelaSeg, int $bloqueioSeg): bool
{
    $agora = time();
    $pdo->beginTransaction();
    try {
        $q = $pdo->prepare('INSERT IGNORE INTO foag_recuperacao_limites
            (chave, tentativas, janela_inicio, bloqueado_ate) VALUES (?, 0, ?, 0)');
        $q->execute([$chave, $agora]);
        $q = $pdo->prepare('SELECT tentativas, janela_inicio, bloqueado_ate
            FROM foag_recuperacao_limites WHERE chave=? FOR UPDATE');
        $q->execute([$chave]);
        $linha = $q->fetch(PDO::FETCH_ASSOC);
        if (!is_array($linha)) {
            throw new RuntimeException('Registro de limite nao localizado.');
        }
        if ((int)$linha['bloqueado_ate'] > $agora) {
            $pdo->commit();
            return false;
        }
        $inicio = (int)$linha['janela_inicio'];
        $tentativas = $inicio <= $agora - $janelaSeg ? 1 : ((int)$linha['tentativas'] + 1);
        if ($inicio <= $agora - $janelaSeg) $inicio = $agora;
        $bloqueado = ($tentativas >= $maximo) ? ($agora + $bloqueioSeg) : 0;
        $q = $pdo->prepare('UPDATE foag_recuperacao_limites
            SET tentativas=?, janela_inicio=?, bloqueado_ate=? WHERE chave=?');
        $q->execute([$tentativas, $inicio, $bloqueado, $chave]);
        $pdo->commit();
        return $bloqueado === 0;
    } catch (Throwable $erro) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $erro;
    }
}

function foagRecuperacaoApagarLimite(PDO $pdo, string $chave): void
{
    $q = $pdo->prepare('DELETE FROM foag_recuperacao_limites WHERE chave=?');
    $q->execute([$chave]);
}

