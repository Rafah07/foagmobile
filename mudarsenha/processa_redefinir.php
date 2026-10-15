<?php
// Etapa 2A - salva senha no MySQL; arquivo JSON antigo apenas como espelho.
declare(strict_types=1);
session_start();
require_once __DIR__ . '/recuperacao_mysql.php';
header('Cache-Control: no-store, private');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Location: esqueci.php', true, 303);
    exit;
}

$codigo = (string)($_SESSION['recuperacao_codigo'] ?? '');
$email = (string)($_SESSION['recuperacao_email'] ?? '');
$inicio = (int)($_SESSION['recuperacao_inicio'] ?? 0);
if (empty($_SESSION['recuperacao_autorizada']) || $codigo === '' || $email === ''
    || $inicio < 1 || time() - $inicio > 600) {
    foagRecuperacaoLimpar();
    header('Location: esqueci.php?novo=1', true, 303);
    exit;
}

function erroRecuperar(string $mensagem): void
{
    $_SESSION['recuperacao_erro'] = $mensagem;
    header('Location: mudar.php', true, 303);
    exit;
}

if (!foagRecuperacaoCSRFValido($_POST['foag_recuperacao_csrf'] ?? null)) {
    erroRecuperar('Sessão expirada. Recarregue a página e tente novamente.');
}
$novaSenha = $_POST['nova_senha'] ?? null;
$confirmarSenha = $_POST['confirmar_senha'] ?? null;
if (!is_string($novaSenha) || !is_string($confirmarSenha) || $novaSenha === '') {
    erroRecuperar('Preencha os dois campos de senha.');
}
if (strlen($novaSenha) > 256 || !preg_match('/^(?=.*[A-Z])(?=.*\d)(?=.*[!@#$%^&*()\-_=+{};:,<.>]).{8,}$/s', $novaSenha)) {
    erroRecuperar('A senha precisa ter pelo menos 8 caracteres, uma maiúscula, um número e um símbolo.');
}
if (!hash_equals($novaSenha, $confirmarSenha)) {
    erroRecuperar('As senhas não coincidem.');
}

try {
    $pdo = foagRecuperacaoPDO();
    $novoHash = password_hash($novaSenha, PASSWORD_DEFAULT);
    if (!is_string($novoHash)) throw new RuntimeException('Falha na geracao do hash.');
    $pdo->beginTransaction();
    $q = $pdo->prepare('SELECT codigo_usuario FROM usuarios
        WHERE codigo_usuario=? AND email=? FOR UPDATE');
    $q->execute([$codigo, $email]);
    if (!$q->fetchColumn()) {
        $pdo->rollBack();
        foagRecuperacaoLimpar();
        header('Location: esqueci.php?novo=1', true, 303);
        exit;
    }
    $q = $pdo->prepare('UPDATE usuarios SET senha_hash=?
        WHERE codigo_usuario=? AND email=?');
    $q->execute([$novoHash, $codigo, $email]);
    $pdo->commit();
    foagRecuperacaoLimpar();
    unset($_SESSION['foag_recuperacao_csrf']);
    session_regenerate_id(true);
} catch (Throwable $erro) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
    error_log('[FOAG recuperar senha] Atualizacao: ' . $erro->getMessage());
    erroRecuperar('Não foi possível alterar a senha agora. Tente novamente.');
}
?>
<!DOCTYPE html>
<html lang="pt-br">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <meta
        http-equiv="refresh"
        content="3;url=../login/index.php"
    >

    <title>Senha alterada</title>

    <link
        rel="stylesheet"
        href="mudar.css"
    >

</head>

<body class="pagina-sucesso">

    <div class="sucesso-box">

        <div class="sucesso-icone">
            ✓
        </div>

        <h1>
            Senha alterada!
        </h1>

        <p>
            Sua nova senha foi salva com sucesso.
        </p>

        <a href="../login/index.php">
            Ir para o login
        </a>

    </div>

</body>

</html>