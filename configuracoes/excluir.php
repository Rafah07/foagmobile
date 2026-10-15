<?php
/**
 * FOAG - Etapa 2B: exclusao de conta com MySQL como fonte oficial.
 * API consumida pelo formulario existente em configuracoes.php.
 * NUNCA usar em producao sem backup e teste com conta ficticia.
 */
declare(strict_types=1);
session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function foagExcluirResponder(int $status, bool $ok, string $mensagem, array $outros = []): void
{
    http_response_code($status);
    echo json_encode(array_merge(['success' => $ok, 'message' => $mensagem], $outros),
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
function foagExcluirPDO(): PDO
{
    $caminho = getenv('FOAG_DB_CONFIG');
    if (!is_string($caminho) || $caminho === '') {
        $caminho = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'foag-private'
            . DIRECTORY_SEPARATOR . 'conexao.php';
    }
    if (!is_file($caminho)) throw new RuntimeException('Configuracao privada do banco nao encontrada.');
    // O arquivo privado pode declarar $senha: isolar seu escopo, como no login FOAG.
    return (static function (string $arquivo): PDO {
        require $arquivo;
        if (!isset($pdo) || !($pdo instanceof PDO)) {
            throw new RuntimeException('A conexao privada deve fornecer $pdo (PDO).');
        }
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        return $pdo;
    })($caminho);
}
function foagExcluirTabelasComUsuario(PDO $pdo): array
{
    $stmt = $pdo->query("SELECT TABLE_NAME FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME = 'codigo_usuario'");
    return array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}
/** Testa se a pasta alvo esta confinada a uma pasta-base real, sem links simbolicos. */
function foagExcluirDentroDaBase(string $base, string $alvo): bool
{
    $raiz = realpath($base);
    $real = realpath($alvo);
    if ($raiz === false || $real === false || is_link($alvo)) return false;
    $raiz = rtrim($raiz, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    return strncmp($real, $raiz, strlen($raiz)) === 0;
}
function foagExcluirPastaSegura(string $pasta): void
{
    if (!is_dir($pasta) || is_link($pasta)) throw new RuntimeException('Pasta insegura.');
    $iterador = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($pasta, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($iterador as $item) {
        $caminho = $item->getPathname();
        if ($item->isDir() && !$item->isLink()) {
            if (!@rmdir($caminho)) throw new RuntimeException('Nao foi possivel excluir uma subpasta.');
        } else {
            if (!@unlink($caminho)) throw new RuntimeException('Nao foi possivel excluir um arquivo.');
        }
    }
    if (!@rmdir($pasta)) throw new RuntimeException('Nao foi possivel excluir a pasta.');
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    foagExcluirResponder(405, false, 'Método não permitido.');
}
$codigo = (string) ($_SESSION['codigo_usuario'] ?? '');
if (!preg_match('/^[A-Z0-9]{5}$/D', $codigo)) {
    foagExcluirResponder(401, false, 'Faça login novamente.');
}
$token = $_SERVER['HTTP_X_FOAG_CSRF'] ?? '';
$esperado = $_SESSION['foag_exclusao_csrf'] ?? '';
if (!is_string($token) || !is_string($esperado) || $token === '' ||
    $esperado === '' || !hash_equals($esperado, $token)) {
    foagExcluirResponder(403, false, 'Verificação de segurança inválida. Atualize a página.');
}
$senha = $_POST['senha'] ?? null;
if (!is_string($senha) || $senha === '') {
    foagExcluirResponder(400, false, 'Digite sua senha para confirmar.');
}
// Defesa adicional contra tentativas automatizadas na mesma sessao.
if ((int)($_SESSION['foag_exclusao_bloqueio_ate'] ?? 0) > time()) {
    foagExcluirResponder(429, false, 'Muitas tentativas. Aguarde quinze minutos.');
}

try {
    $pdo = foagExcluirPDO();
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') {
        throw new RuntimeException('Banco de dados inesperado.');
    }
    if ((string)$pdo->query('SELECT DATABASE()')->fetchColumn() !== 'foag_db') {
        throw new RuntimeException('Banco de dados diferente de foag_db.');
    }
    $q = $pdo->prepare('SELECT codigo_usuario, email, senha_hash FROM usuarios WHERE codigo_usuario=?');
    $q->execute([$codigo]);
    $conta = $q->fetch(PDO::FETCH_ASSOC);
    if (!is_array($conta)) {
        foagExcluirResponder(404, false, 'Conta não localizada.');
    }
    if (!password_verify($senha, (string)$conta['senha_hash'])) {
        $_SESSION['foag_exclusao_falhas'] = (int)($_SESSION['foag_exclusao_falhas'] ?? 0) + 1;
        if ($_SESSION['foag_exclusao_falhas'] >= 5) {
            $_SESSION['foag_exclusao_bloqueio_ate'] = time() + 900;
            $_SESSION['foag_exclusao_falhas'] = 0;
        }
        foagExcluirResponder(403, false, 'Senha incorreta.');
    }
    unset($_SESSION['foag_exclusao_falhas']);

    // Falhar fechado se outra migracao criou uma tabela por usuario ainda nao auditada.
    $permitidas = [
        'usuarios', 'perfis', 'foag_documentos', 'foag_estudos_documentos',
        'foag_quiz_tentativas', 'foag_redacao_rascunhos', 'foag_redacao_correcoes',
        'foag_mapas_mentais', 'foag_pesquisas', 'foag_boletins', 'foag_pontos',
        'foag_movimentos_estrelas', 'foag_loja_inventarios', 'foag_loja_compras',
        'foag_comunidade_posts', 'foag_comunidade_respostas', 'foag_comunidade_interacoes'
    ];
    $tabelas = foagExcluirTabelasComUsuario($pdo);
    $naoAuditadas = array_diff($tabelas, $permitidas);
    if ($naoAuditadas) {
        error_log('[FOAG exclusao 2B] Tabelas nao auditadas: ' . implode(', ', $naoAuditadas));
        throw new RuntimeException('Ha tabelas com usuarios que precisam de revisao.');
    }
    if (!in_array('usuarios', $tabelas, true) || !in_array('perfis', $tabelas, true)) {
        throw new RuntimeException('Estrutura de usuarios/perfis incompleta.');
    }
    $perfil = $pdo->prepare('SELECT foto FROM perfis WHERE codigo_usuario=?');
    $perfil->execute([$codigo]);
    $foto = (string)($perfil->fetchColumn() ?: '');
    $email = strtolower(trim((string)$conta['email']));

    // Verifique caminhos antes do commit para evitar exclusao de pasta de outra pessoa.
    $raiz = dirname(__DIR__);
    $baseUsuarios = $raiz . '/json/usuarios';
    $pastaUsuario = $baseUsuarios . '/' . $codigo;
    if (file_exists($pastaUsuario) && !foagExcluirDentroDaBase($baseUsuarios, $pastaUsuario)) {
        throw new RuntimeException('Caminho de usuario inseguro.');
    }
    if (is_link($pastaUsuario)) throw new RuntimeException('Pasta de usuario simbolica.');

    $pdo->beginTransaction();
    // Repete verificacao sob bloqueio; impede corrida contra uma troca de senha.
    $q = $pdo->prepare('SELECT senha_hash FROM usuarios WHERE codigo_usuario=? FOR UPDATE');
    $q->execute([$codigo]);
    $hashAtual = $q->fetchColumn();
    if (!is_string($hashAtual) || !password_verify($senha, $hashAtual)) {
        $pdo->rollBack();
        foagExcluirResponder(403, false, 'Não foi possível confirmar a senha atual.');
    }
    // Respostas tinham FK ON DELETE SET NULL: excluir antes evita deixar
    // comentarios pessoais anonimizados somente na chave, com autor e texto intactos.
    // Usar uma lista de tabelas auditadas, sem interpolar dados do usuario em SQL.
    $ordem = [
        'foag_comunidade_respostas','foag_comunidade_interacoes',
        'foag_comunidade_posts','foag_loja_compras','foag_loja_inventarios',
        'foag_movimentos_estrelas','foag_pontos','foag_quiz_tentativas',
        'foag_redacao_correcoes','foag_redacao_rascunhos',
        'foag_mapas_mentais','foag_pesquisas','foag_boletins',
        'foag_estudos_documentos','foag_documentos','perfis'
    ];
    foreach ($ordem as $nomeTabela) {
        if (!in_array($nomeTabela, $tabelas, true)) continue;
        $q = $pdo->prepare('DELETE FROM `' . $nomeTabela . '` WHERE codigo_usuario=?');
        $q->execute([$codigo]);
    }
    // A exclusao dos posts remove suas interacoes e respostas via FKs da Comunidade.
    $q = $pdo->prepare('DELETE FROM usuarios WHERE codigo_usuario=?');
    $q->execute([$codigo]);
    if ($q->rowCount() !== 1) throw new RuntimeException('Conta nao excluida do banco.');

    // Recuperacao 2A gera um hash deterministico a partir do email.
    $q = $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='foag_recuperacao_limites'");
    if ((int)$q->fetchColumn() > 0) {
        $chave = hash('sha256', 'foag-recup-2a:resposta-email:' . $email);
        $q = $pdo->prepare('DELETE FROM foag_recuperacao_limites WHERE chave=?');
        $q->execute([$chave]);
    }
    $pdo->commit();
} catch (Throwable $erro) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
    error_log('[FOAG exclusao 2B] ' . $erro->getMessage());
    foagExcluirResponder(503, false, 'Não foi possível concluir a exclusão com segurança. Nenhum dado do banco foi removido.');
}

// SO APOS COMMIT: limpeza de arquivos locais que ainda espelham o MySQL.
$falhasArquivos = [];
try {
    if (is_dir($pastaUsuario)) foagExcluirPastaSegura($pastaUsuario);
} catch (Throwable $erro) {
    $falhasArquivos[] = 'pasta JSON';
    error_log('[FOAG exclusao 2B] Arquivos do usuario: ' . $erro->getMessage());
}
$baseLogin = $raiz . '/json/usuario_login';
if (is_dir($baseLogin)) {
    foreach (glob($baseLogin . '/*.json') ?: [] as $arquivo) {
        if (!foagExcluirDentroDaBase($baseLogin, $arquivo)) continue;
        $conteudo = @file_get_contents($arquivo);
        if ($conteudo === false) continue;
        $dados = json_decode($conteudo, true);
        if (!is_array($dados) || (string)($dados['codigo_usuario'] ?? '') !== $codigo) continue;
        if (!@unlink($arquivo)) {
            $falhasArquivos[] = 'espelho de login';
            error_log('[FOAG exclusao 2B] Nao foi possivel excluir espelho de login.');
        }
    }
}
// Somente apagar fotos criadas pelo proprio FOAG para este codigo.
// Nunca apagar foto padrao nem arquivos compartilhados/nomes arbitrarios.
if ($foto !== '' && preg_match('/^perfil_' . preg_quote($codigo, '/') . '_[0-9a-f]{8}\.(?:png|jpe?g|webp|gif)$/iD', $foto)) {
    $caminhoFoto = $raiz . '/img/perfil/' . $foto;
    if (is_file($caminhoFoto) && !is_link($caminhoFoto) && !@unlink($caminhoFoto)) {
        $falhasArquivos[] = 'foto de perfil';
        error_log('[FOAG exclusao 2B] Nao foi possivel excluir foto.');
    }
} elseif ($foto !== '' && $foto !== 'foto_padrao.png') {
    error_log('[FOAG exclusao 2B] Foto antiga fora do padrao atual: revisar manualmente para limpeza.');
}

$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params['path'], $params['domain'], $params['secure'], $params['httponly']);
}
session_destroy();
$mensagem = $falhasArquivos
    ? 'Conta excluída do MySQL. Alguns arquivos locais não puderam ser removidos; solicite a limpeza ao suporte.'
    : 'Sua conta foi excluída.';
foagExcluirResponder(200, true, $mensagem, [
    'redirect' => '../login/index.php',
    'arquivos_pendentes' => count($falhasArquivos) > 0
]);
