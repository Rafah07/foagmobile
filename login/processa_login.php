<?php
/**
 * FOAG - Etapa 2: autenticação pelo MySQL.
 * Mantém mensagens, redirecionamento e variáveis de sessão do login anterior.
 * Outros módulos continuam usando os JSON nesta etapa.
 */
declare(strict_types=1);
session_start();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Acesso inválido.');
}

$email = strtolower(trim((string) ($_POST['email'] ?? '')));
$senha = $_POST['senha'] ?? '';

if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !is_string($senha) || $senha === '') {
    exibirMensagem('Preencha o e-mail e a senha corretamente.', 'index.php');
    exit;
}

/*
 * Desenvolvimento (XAMPP): C:\xampp\foag-private\conexao.php
 * Produção: definir a variável de ambiente FOAG_DB_CONFIG com o caminho
 * do arquivo de conexão, SEM colocá-lo no diretório público do site.
 */
$arquivoConexao = getenv('FOAG_DB_CONFIG');
if (!is_string($arquivoConexao) || $arquivoConexao === '') {
    $arquivoConexao = dirname(__DIR__, 3)
        . DIRECTORY_SEPARATOR . 'foag-private'
        . DIRECTORY_SEPARATOR . 'conexao.php';
}

try {
    if (!is_file($arquivoConexao)) {
        throw new RuntimeException('Arquivo privado de conexão não encontrado.');
    }

    $pdo = (static function (string $caminho): PDO {
        // A configuracao local pode usar $senha para a senha DO BANCO.
        // Incluindo-a neste escopo, nao alteramos a senha digitada pelo aluno.
        require $caminho;
        if (!isset($pdo) || !($pdo instanceof PDO)) {
            throw new RuntimeException('Conexao PDO nao configurada.');
        }
        return $pdo;
    })($arquivoConexao);

    $consulta = $pdo->prepare(
        'SELECT codigo_usuario, nome, email, senha_hash
           FROM usuarios
          WHERE email = :email
          LIMIT 1'
    );
    $consulta->execute(['email' => $email]);
    $usuarioEncontrado = $consulta->fetch(PDO::FETCH_ASSOC);
} catch (Throwable $erro) {
    error_log('[FOAG login MySQL] ' . $erro->getMessage());
    http_response_code(503);
    exibirMensagem('Não foi possível acessar o servidor. Tente novamente em instantes.', 'index.php');
    exit;
}

// Não informar se o e-mail existe: evita enumeração de contas.
if (!is_array($usuarioEncontrado) ||
    !password_verify($senha, (string) ($usuarioEncontrado['senha_hash'] ?? ''))) {
    exibirMensagem('E-mail ou senha incorretos.', 'index.php');
    exit;
}

// Este código deve continuar igual ao nome da pasta JSON do estudante.
// Os demais módulos do FOAG ainda utilizam essas pastas, por enquanto.
$codigoUsuario = (string) ($usuarioEncontrado['codigo_usuario'] ?? '');
if (!preg_match('/^[A-Z0-9]{5}$/D', $codigoUsuario)) {
    error_log('[FOAG login MySQL] Código de usuário inválido no banco.');
    exibirMensagem('Não foi possível localizar os dados deste usuário.', 'index.php');
    exit;
}

$pastaUsuario = __DIR__ . '/../json/usuarios/' . $codigoUsuario;
if (!is_dir($pastaUsuario)) {
    exibirMensagem('A pasta de dados deste usuário não foi encontrada.', 'index.php');
    exit;
}

// Registrar o acesso não deve bloquear a autenticação se o registro falhar.
try {
    $atualizarAcesso = $pdo->prepare(
        'UPDATE usuarios SET ultimo_login_em = CURRENT_TIMESTAMP WHERE codigo_usuario = :codigo'
    );
    $atualizarAcesso->execute(['codigo' => $codigoUsuario]);
} catch (Throwable $erro) {
    error_log('[FOAG login MySQL] Falha ao atualizar último acesso: ' . $erro->getMessage());
}

session_regenerate_id(true);

// Mesmas chaves de sessão da versão JSON, para manter compatibilidade.
$_SESSION['codigo_usuario'] = $codigoUsuario;
$_SESSION['user_nome'] = (string) ($usuarioEncontrado['nome'] ?? '');
$_SESSION['user_email'] = (string) ($usuarioEncontrado['email'] ?? '');
$_SESSION['usuario'] = (string) ($usuarioEncontrado['nome'] ?: $usuarioEncontrado['email']);

// Mesmo destino da versão anterior: sem tela intermediária.
header('Location: ../inicioo/inicio.php');
exit;

/* Mensagens visuais originais: preservadas abaixo. */

function exibirMensagem(
    string $mensagem,
    string $redirect
): void {

    $mensagemSegura = htmlspecialchars(
        $mensagem,
        ENT_QUOTES,
        'UTF-8'
    );

    $redirectSeguro = htmlspecialchars(
        $redirect,
        ENT_QUOTES,
        'UTF-8'
    );

    echo <<<HTML
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Login</title>

    <meta
        http-equiv="refresh"
        content="2;url={$redirectSeguro}"
    >

    <link
        href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap"
        rel="stylesheet"
    >

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            font-family: 'Poppins', sans-serif;

            background: linear-gradient(
                to right,
                #38a5ff,
                rgb(46, 154, 241)
            );

            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;

            min-height: 100vh;
            margin: 0;
            padding: 20px;

            text-align: center;
            color: white;
        }

        h2 {
            font-size: 1.8em;
            margin-bottom: 10px;
        }

        p {
            font-size: 16px;
        }

        a {
            color: yellow;
        }
    </style>
</head>

<body>

    <h2>{$mensagemSegura}</h2>

    <p>Redirecionando...</p>

    <small>
        Se não for redirecionado,
        <a href="{$redirectSeguro}">
            clique aqui
        </a>.
    </small>

</body>
</html>
HTML;
}
?>