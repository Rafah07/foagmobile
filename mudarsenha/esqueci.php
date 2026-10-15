<?php
// Etapa 2A - a conta, pergunta e hash da resposta sao consultados no MySQL.
declare(strict_types=1);
session_start();
require_once __DIR__ . '/recuperacao_mysql.php';
header('Cache-Control: no-store, private');
$erro = '';
$etapa = 1;
$pergunta = '';
$emailExibido = '';
$caminhoCss = __DIR__ . '/mudar.css';
$versaoCss = is_file($caminhoCss) ? filemtime($caminhoCss) : time();
foagRecuperacaoToken();

if (($_GET['novo'] ?? null) === '1') {
    foagRecuperacaoLimpar();
    header('Location: esqueci.php', true, 303);
    exit;
}

if (!empty($_SESSION['recuperacao_codigo']) && !empty($_SESSION['recuperacao_pergunta'])
    && empty($_SESSION['recuperacao_autorizada'])) {
    if (time() - (int)($_SESSION['recuperacao_inicio'] ?? 0) <= 600) {
        $etapa = 2;
        $pergunta = (string)$_SESSION['recuperacao_pergunta'];
        $emailExibido = (string)($_SESSION['recuperacao_email'] ?? '');
    } else {
        foagRecuperacaoLimpar();
    }
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $acao = $_POST['acao'] ?? '';
    if (!foagRecuperacaoCSRFValido($_POST['foag_recuperacao_csrf'] ?? null)) {
        $erro = 'Sua sessão expirou. Atualize a página e tente novamente.';
    } elseif ($acao === 'buscar_email') {
        foagRecuperacaoLimpar();
        $etapa = 1;
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
            $erro = 'Digite um e-mail válido.';
        } else {
            try {
                $pdo = foagRecuperacaoPDO();
                $ip = (string)($_SERVER['REMOTE_ADDR'] ?? 'desconhecido');
                if (!foagRecuperacaoConsumir($pdo, foagRecuperacaoChave('buscar-ip', $ip), 30, 3600, 3600)) {
                    $erro = 'Muitas solicitações. Aguarde antes de tentar novamente.';
                } elseif (foagRecuperacaoBloqueado($pdo, foagRecuperacaoChave('resposta-email', $email))) {
                    $erro = 'A recuperação desta conta está temporariamente bloqueada. Tente mais tarde.';
                } else {
                    $q = $pdo->prepare('SELECT codigo_usuario, email, pergunta_secreta, resposta_secreta_hash
                        FROM usuarios WHERE email=? LIMIT 1');
                    $q->execute([$email]);
                    $conta = $q->fetch(PDO::FETCH_ASSOC);
                    if (!is_array($conta) || trim((string)($conta['pergunta_secreta'] ?? '')) === ''
                        || trim((string)($conta['resposta_secreta_hash'] ?? '')) === '') {
                        $erro = 'Não foi possível iniciar a recuperação com esse e-mail.';
                    } else {
                        $_SESSION['recuperacao_codigo'] = (string)$conta['codigo_usuario'];
                        $_SESSION['recuperacao_email'] = (string)$conta['email'];
                        $_SESSION['recuperacao_pergunta'] = (string)$conta['pergunta_secreta'];
                        $_SESSION['recuperacao_inicio'] = time();
                        $_SESSION['recuperacao_tentativas'] = 0;
                        $pergunta = $_SESSION['recuperacao_pergunta'];
                        $emailExibido = $_SESSION['recuperacao_email'];
                        $etapa = 2;
                    }
                }
            } catch (Throwable $ex) {
                error_log('[FOAG recuperar senha] Consulta: ' . $ex->getMessage());
                $erro = 'Serviço temporariamente indisponível. Tente novamente.';
            }
        }
    } elseif ($acao === 'verificar_resposta') {
        $inicio = (int)($_SESSION['recuperacao_inicio'] ?? 0);
        $codigo = (string)($_SESSION['recuperacao_codigo'] ?? '');
        $email = (string)($_SESSION['recuperacao_email'] ?? '');
        if ($codigo === '' || $email === '' || $inicio < 1 || time() - $inicio > 600
            || !empty($_SESSION['recuperacao_autorizada'])) {
            foagRecuperacaoLimpar();
            $erro = 'A recuperação expirou. Digite seu e-mail novamente.';
            $etapa = 1;
        } else {
            $etapa = 2;
            $pergunta = (string)($_SESSION['recuperacao_pergunta'] ?? '');
            $emailExibido = $email;
            $resposta = foagRecuperacaoNormalizarResposta((string)($_POST['resposta'] ?? ''));
            if ($resposta === '') {
                $erro = 'Digite sua resposta.';
            } elseif (strlen($resposta) > 512) {
                $erro = 'Resposta muito longa.';
            } else {
                try {
                    $pdo = foagRecuperacaoPDO();
                    $chaveEmail = foagRecuperacaoChave('resposta-email', $email);
                    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? 'desconhecido');
                    if (foagRecuperacaoBloqueado($pdo, $chaveEmail)) {
                        foagRecuperacaoLimpar();
                        $erro = 'Limite de tentativas atingido. Tente novamente mais tarde.';
                        $etapa = 1;
                    } elseif (!foagRecuperacaoConsumir($pdo, foagRecuperacaoChave('resposta-ip', $ip), 50, 3600, 3600)) {
                        foagRecuperacaoLimpar();
                        $erro = 'Muitas tentativas. Aguarde para tentar novamente.';
                        $etapa = 1;
                    } else {
                        $q = $pdo->prepare('SELECT resposta_secreta_hash FROM usuarios
                            WHERE codigo_usuario=? AND email=? LIMIT 1');
                        $q->execute([$codigo, $email]);
                        $hash = $q->fetchColumn();
                        if (is_string($hash) && $hash !== '' && password_verify($resposta, $hash)) {
                            $_SESSION['recuperacao_autorizada'] = true;
                            $_SESSION['recuperacao_inicio'] = time();
                            $_SESSION['recuperacao_tentativas'] = 0;
                            foagRecuperacaoApagarLimite($pdo, $chaveEmail);
                            header('Location: mudar.php', true, 303);
                            exit;
                        }
                        // Bloqueio por conta persistente entre sessoes, alem do limite por IP.
                        $_SESSION['recuperacao_tentativas'] = (int)($_SESSION['recuperacao_tentativas'] ?? 0) + 1;
                        if (!foagRecuperacaoConsumir($pdo, $chaveEmail, 5, 1800, 1800)
                            || $_SESSION['recuperacao_tentativas'] >= 5) {
                            foagRecuperacaoLimpar();
                            $erro = 'Limite de tentativas atingido. Tente novamente em 30 minutos.';
                            $etapa = 1;
                        } else {
                            $restam = 5 - (int)$_SESSION['recuperacao_tentativas'];
                            $erro = 'Resposta incorreta. Restam ' . $restam . ' tentativa(s).';
                        }
                    }
                } catch (Throwable $ex) {
                    error_log('[FOAG recuperar senha] Verificacao: ' . $ex->getMessage());
                    $erro = 'Serviço temporariamente indisponível. Tente novamente.';
                }
            }
        }
    } else {
        $erro = 'Operação inválida.';
    }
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

    <title>
        Recuperar Senha
    </title>

    <link
        rel="stylesheet"
        href="mudar.css?v=<?= $versaoCss ?>"
    >

    <link
        href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600&display=swap"
        rel="stylesheet"
    >

</head>

<body>

    <div class="logo">
        FOAG
    </div>


    <main class="login-page">


        <section class="left-section">

            <img
                src="../img/livro.png"
                alt="Imagem FOAG"
            >

        </section>


        <section class="right-section">

            <div class="recuperacao-box">


                <!-- PROGRESSO -->

                <div class="progresso-recuperacao">

                    <div class="progresso-item <?= $etapa >= 1 ? 'ativo' : '' ?>">

                        <span>
                            <?= $etapa > 1 ? '✓' : '1' ?>
                        </span>

                        <small>
                            E-mail
                        </small>

                    </div>


                    <div class="progresso-linha <?= $etapa > 1 ? 'ativa' : '' ?>"></div>


                    <div class="progresso-item <?= $etapa >= 2 ? 'ativo' : '' ?>">

                        <span>
                            <?= $etapa > 2 ? '✓' : '2' ?>
                        </span>

                        <small>
                            Segurança
                        </small>

                    </div>


                    <div class="progresso-linha"></div>


                    <div class="progresso-item">

                        <span>
                            3
                        </span>

                        <small>
                            Nova senha
                        </small>

                    </div>

                </div>


                <!-- ==================================
                     ETAPA 1
                =================================== -->

                <?php if ($etapa === 1): ?>


                    <h1>
                        Recuperar senha
                    </h1>


                    <p class="descricao">
                        Informe o e-mail usado no cadastro da sua conta.
                    </p>


                    <?php if ($erro): ?>

                        <div class="mensagem-erro">

                            <?= htmlspecialchars(
                                $erro,
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>

                        </div>

                    <?php endif; ?>


                    <form
                        method="POST"
                        action=""
                    >

                        <input
                            type="hidden"
                            name="acao"
                            value="buscar_email"
                        >
                        <input type="hidden" name="foag_recuperacao_csrf" value="<?= htmlspecialchars(foagRecuperacaoToken(), ENT_QUOTES, 'UTF-8') ?>">


                        <div class="campo">

                            <label for="email">
                                E-mail
                            </label>


                            <input
                                type="email"
                                id="email"
                                name="email"
                                placeholder="Digite seu e-mail"
                                autocomplete="off"
                                required
                            >

                        </div>


                        <button type="submit">
                            Continuar
                        </button>

                    </form>


                    <a
                        href="../login/index.php"
                        class="voltar-login"
                    >
                        ← Voltar ao login
                    </a>


                <!-- ==================================
                     ETAPA 2
                =================================== -->

                <?php else: ?>


                    <h1>
                        Pergunta de segurança
                    </h1>


                    <p class="descricao">
                        Responda à pergunta escolhida quando sua conta foi criada.
                    </p>


                    <?php if ($erro): ?>

                        <div class="mensagem-erro">

                            <?= htmlspecialchars(
                                $erro,
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>

                        </div>

                    <?php endif; ?>


                    <div class="conta-encontrada">

                        <span>
                            Conta encontrada
                        </span>

                        <strong>
                            <?= htmlspecialchars(
                                $emailExibido,
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>
                        </strong>

                    </div>


                    <div class="pergunta-box">

                        <span>
                            Sua pergunta
                        </span>

                        <strong>
                            <?= htmlspecialchars(
                                $pergunta,
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>
                        </strong>

                    </div>


                    <form
                        method="POST"
                        action=""
                    >

                        <input
                            type="hidden"
                            name="acao"
                            value="verificar_resposta"
                        >
                        <input type="hidden" name="foag_recuperacao_csrf" value="<?= htmlspecialchars(foagRecuperacaoToken(), ENT_QUOTES, 'UTF-8') ?>">


                        <div class="campo">

                            <label for="resposta">
                                Resposta secreta
                            </label>


                            <div class="password-wrapper">

                                <input
                                    type="password"
                                    id="resposta"
                                    name="resposta"
                                    placeholder="Digite sua resposta"
                                    autocomplete="off"
                                    required
                                >


                                <span
                                    class="toggle-visibility"
                                    data-target="resposta"
                                >
                                    🙈
                                </span>

                            </div>

                        </div>


                        <button type="submit">
                            Continuar
                        </button>

                    </form>


                    <a
                        href="esqueci.php?novo=1"
                        class="voltar-login"
                    >
                        ← Informar outro e-mail
                    </a>


                <?php endif; ?>


            </div>

        </section>

    </main>


    <script>

        document
            .querySelectorAll(
                '.toggle-visibility'
            )
            .forEach(icon => {

                icon.addEventListener(
                    'click',
                    function () {

                        const input =
                            document.getElementById(
                                this.dataset.target
                            );


                        if (
                            input.type ===
                            'password'
                        ) {

                            input.type =
                                'text';

                            this.textContent =
                                '🙉';

                        } else {

                            input.type =
                                'password';

                            this.textContent =
                                '🙈';

                        }

                    }
                );

            });

    </script>

</body>

</html>