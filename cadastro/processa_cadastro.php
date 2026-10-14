<?php
/**
 * FOAG | Cadastro MySQL - Etapa 3
 * Banco (usuarios/perfis) = registro principal.
 * JSON continua sendo gerado temporariamente para as paginas ainda nao migradas.
 * Nao altera o cadastro.php, o CSS nem as sessoes do login.
 */
declare(strict_types=1);

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Acesso invalido.');
}


foreach (['nome', 'email', 'data_nascimento', 'pergunta_secreta', 'resposta_secreta', 'telefone', 'serie', 'escola'] as $campo) {
    if (isset($_POST[$campo]) && !is_string($_POST[$campo])) {
        exibirMensagem('Por favor, preencha todos os campos corretamente.', 'cadastro.php');
        exit;
    }
}

$nome = trim(strip_tags((string) ($_POST['nome'] ?? '')));
$email = strtolower(trim((string) ($_POST['email'] ?? '')));
$senhaInformada = $_POST['senha'] ?? null;
$confirmacaoInformada = $_POST['confirmar_senha'] ?? null;
$nascimento = trim((string) ($_POST['data_nascimento'] ?? ''));
$perguntaSecreta = trim((string) ($_POST['pergunta_secreta'] ?? ''));
$respostaSecreta = trim((string) ($_POST['resposta_secreta'] ?? ''));
$telefone = trim((string) ($_POST['telefone'] ?? ''));
$serie = trim((string) ($_POST['serie'] ?? ''));
$escola = trim((string) ($_POST['escola'] ?? ''));
$termos = isset($_POST['termos']);

$perguntasPermitidas = [
    'Qual o nome do seu primeiro animal?',
    'Qual era seu apelido de infância?',
    'Qual o nome da sua primeira escola?',
    'Qual o nome do seu personagem favorito?',
    'Qual era sua brincadeira favorita quando criança?'
];

$data = DateTimeImmutable::createFromFormat('!Y-m-d', $nascimento);
$nascimentoValido = $data instanceof DateTimeImmutable
    && $data->format('Y-m-d') === $nascimento
    && (int) $data->format('Y') >= 1930
    && $data <= new DateTimeImmutable('today');

if ($nome === '' || strlen($nome) > 200 || !filter_var($email, FILTER_VALIDATE_EMAIL)
    || strlen($email) > 254 || !is_string($senhaInformada) || $senhaInformada === ''
    || !is_string($confirmacaoInformada) || !$nascimentoValido
    || !in_array($perguntaSecreta, $perguntasPermitidas, true)
    || $respostaSecreta === '' || strlen($respostaSecreta) > 500
    || strlen($telefone) > 30 || strlen($serie) > 150 || strlen($escola) > 255) {
    exibirMensagem('Por favor, preencha todos os campos corretamente.', 'cadastro.php');
    exit;
}

if (!$termos) {
    exibirMensagem('Você precisa aceitar os termos de uso.', 'cadastro.php');
    exit;
}

// Mesma regra de senha do cadastro atual, sem inventar requisitos diferentes.
$regexSenha = '/^(?=.*[A-Z])(?=.*\d)(?=.*[!@#$%^&*()\-_=+{};:,<.>]).{8,}$/';
if (!preg_match($regexSenha, $senhaInformada)) {
    exibirMensagem('A senha deve ter pelo menos 8 caracteres, uma letra maiúscula, um número e um símbolo.', 'cadastro.php');
    exit;
}
if ($senhaInformada !== $confirmacaoInformada) {
    exibirMensagem('As senhas não coincidem.', 'cadastro.php');
    exit;
}

$senhaHash = password_hash($senhaInformada, PASSWORD_DEFAULT);
$respostaNormalizada = normalizarRespostaSecreta($respostaSecreta);
$respostaSecretaHash = password_hash($respostaNormalizada, PASSWORD_DEFAULT);
if ($senhaHash === false || $respostaSecretaHash === false) {
    exibirMensagem('Não foi possível proteger as credenciais. Tente novamente.', 'cadastro.php');
    exit;
}
// Nenhuma senha de aluno e gravada em texto puro.
unset($senhaInformada, $confirmacaoInformada, $respostaSecreta, $respostaNormalizada);

$pastaLogin = __DIR__ . '/../json/usuario_login';
$pastaUsuarios = __DIR__ . '/../json/usuarios';
$pastaCriada = null;
$arquivoLoginCriado = null;
$mensagemFinal = 'Não foi possível concluir o cadastro. Tente novamente.';
$redirecionamento = 'cadastro.php';
$arquivoLock = null;
$pdo = null;

try {
    foreach ([$pastaLogin, $pastaUsuarios] as $diretorio) {
        if (!is_dir($diretorio) && !mkdir($diretorio, 0755, true) && !is_dir($diretorio)) {
            throw new RuntimeException('Pasta JSON sem permissao de escrita.');
        }
    }

    // Preserva a protecao original contra dois cadastros simultaneos.
    $arquivoLock = fopen($pastaLogin . '/.cadastro.lock', 'c');
    if ($arquivoLock === false || !flock($arquivoLock, LOCK_EX)) {
        throw new RuntimeException('Nao foi possivel bloquear cadastros simultaneos.');
    }

    /* O arquivo privado de conexao usa $senha para a senha do BANCO.
     * Carregar em escopo isolado impede sobrescrever informacoes do cadastro.
     * Mesmo padrao do login MySQL que ja esta funcionando.
     */
    $arquivoConexao = getenv('FOAG_DB_CONFIG');
    if (!is_string($arquivoConexao) || $arquivoConexao === '') {
        $arquivoConexao = dirname(__DIR__, 3) . '/foag-private/conexao.php';
    }
    if (!is_file($arquivoConexao)) {
        throw new RuntimeException('Configuracao privada do banco nao localizada.');
    }
    $pdo = (static function (string $caminho): PDO {
        require $caminho;
        if (!isset($pdo) || !($pdo instanceof PDO)) {
            throw new RuntimeException('Conexao PDO nao inicializada.');
        }
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        return $pdo;
    })($arquivoConexao);

    // E-mail unico no banco e nos JSON temporarios (compatibilidade).
    $buscarEmail = $pdo->prepare('SELECT codigo_usuario FROM usuarios WHERE email = :email LIMIT 1');
    $buscarEmail->execute(['email' => $email]);
    if ($buscarEmail->fetchColumn() !== false) {
        throw new EmailJaCadastrado('E-mail ja cadastrado no MySQL.');
    }

    foreach (glob($pastaLogin . '/*.json') ?: [] as $arquivo) {
        $dados = json_decode((string) @file_get_contents($arquivo), true);
        if (is_array($dados) && isset($dados['email'])
            && strcasecmp(trim((string) $dados['email']), $email) === 0) {
            throw new EmailJaCadastrado('E-mail ja cadastrado nos JSON.');
        }
    }

    // Codigo de 5 caracteres: inexistente TANTO no MySQL QUANTO nos JSON.
    $buscarCodigo = $pdo->prepare('SELECT codigo_usuario FROM usuarios WHERE codigo_usuario = :codigo LIMIT 1');
    $codigoUsuario = null;
    $alfabeto = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
    for ($tentativa = 0; $tentativa < 200; ++$tentativa) {
        $candidato = '';
        for ($i = 0; $i < 5; ++$i) {
            $candidato .= $alfabeto[random_int(0, strlen($alfabeto) - 1)];
        }
        if (is_dir($pastaUsuarios . '/' . $candidato)) {
            continue;
        }
        $buscarCodigo->execute(['codigo' => $candidato]);
        if ($buscarCodigo->fetchColumn() === false) {
            $codigoUsuario = $candidato;
            break;
        }
    }
    if ($codigoUsuario === null) {
        throw new RuntimeException('Nao foi possivel gerar codigo unico.');
    }

    $arquivoBase = criarNomeArquivoUsuario($nome);
    $caminhoArquivoLogin = $pastaLogin . '/' . $arquivoBase . '.json';
    if (file_exists($caminhoArquivoLogin)) {
        $caminhoArquivoLogin = $pastaLogin . '/' . $arquivoBase . '_' . $codigoUsuario . '.json';
    }
    if (file_exists($caminhoArquivoLogin)) {
        throw new RuntimeException('Colisao no arquivo de login JSON.');
    }

    $agora = date('Y-m-d H:i:s');
    $dadosPerfil = [
        'codigo_usuario' => $codigoUsuario,
        'nome' => $nome,
        'email' => $email,
        'nascimento' => $nascimento,
        'telefone' => $telefone,
        'serie' => $serie,
        'escola' => $escola,
        'termos_aceitos' => true,
        'cadastrado_em' => $agora
    ];
    $dadosLogin = [
        'nome' => $nome,
        'email' => $email,
        'senha' => $senhaHash,
        'codigo_usuario' => $codigoUsuario,
        'pergunta_secreta' => $perguntaSecreta,
        'resposta_secreta' => $respostaSecretaHash
    ];

    $pdo->beginTransaction();
    $inserirUsuario = $pdo->prepare(
        'INSERT INTO usuarios
           (codigo_usuario, nome, email, senha_hash, pergunta_secreta, resposta_secreta_hash, cadastrado_em)
         VALUES (:codigo, :nome, :email, :hash, :pergunta, :resposta, :cadastro)'
    );
    $inserirUsuario->execute([
        'codigo' => $codigoUsuario,
        'nome' => $nome,
        'email' => $email,
        'hash' => $senhaHash,
        'pergunta' => $perguntaSecreta,
        'resposta' => $respostaSecretaHash,
        'cadastro' => $agora
    ]);

    $inserirPerfil = $pdo->prepare(
        'INSERT INTO perfis
           (codigo_usuario, nascimento, telefone, serie, escola, termos_aceitos)
         VALUES (:codigo, :nascimento, :telefone, :serie, :escola, :termos)'
    );
    $inserirPerfil->execute([
        'codigo' => $codigoUsuario,
        'nascimento' => $nascimento,
        'telefone' => $telefone !== '' ? $telefone : null,
        'serie' => $serie !== '' ? $serie : null,
        'escola' => $escola !== '' ? $escola : null,
        'termos' => 1
    ]);

    // Criar arquivos JSON apenas enquanto as outras paginas precisarem deles.
    $pastaUsuario = $pastaUsuarios . '/' . $codigoUsuario;
    if (!mkdir($pastaUsuario, 0755)) {
        throw new RuntimeException('Nao foi possivel criar a pasta do estudante.');
    }
    $pastaCriada = $pastaUsuario;

    salvarJsonNovo($pastaUsuario . '/perfil.json', $dadosPerfil);
    foreach (['agenda.json', 'calendario.json', 'horario.json', 'pomodoro.json', 'notas.json'] as $nomeJson) {
        salvarJsonNovo($pastaUsuario . '/' . $nomeJson, []);
    }
    salvarJsonNovo($caminhoArquivoLogin, $dadosLogin);
    $arquivoLoginCriado = $caminhoArquivoLogin;

    $pdo->commit();
    $mensagemFinal = 'Cadastro realizado com sucesso :)';
    $redirecionamento = '../login/index.php';
} catch (Throwable $erro) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        try {
            $pdo->rollBack();
        } catch (Throwable $erroRollback) {
            error_log('[FOAG cadastro MySQL rollback] ' . $erroRollback->getMessage());
        }
    }
    // Se falhar, remover SOMENTE os arquivos que acabaram de ser criados.
    if ($arquivoLoginCriado !== null && is_file($arquivoLoginCriado)) {
        @unlink($arquivoLoginCriado);
    }
    if ($pastaCriada !== null && is_dir($pastaCriada)) {
        removerDiretorio($pastaCriada);
    }

    if ($erro instanceof EmailJaCadastrado) {
        $mensagemFinal = 'Ops... este e-mail já está cadastrado!';
    } else {
        // Informacoes tecnicas ficam apenas no log local do Apache/PHP.
        error_log('[FOAG cadastro MySQL] ' . $erro->getMessage());
        $mensagemFinal = 'Não foi possível concluir o cadastro. Verifique o servidor e tente novamente.';
    }
} finally {
    if (is_resource($arquivoLock)) {
        flock($arquivoLock, LOCK_UN);
        fclose($arquivoLock);
    }
}

exibirMensagem($mensagemFinal, $redirecionamento);
exit;

class EmailJaCadastrado extends RuntimeException {}

function normalizarRespostaSecreta(string $resposta): string
{
    $resposta = preg_replace('/\s+/u', ' ', trim($resposta)) ?? trim($resposta);
    return function_exists('mb_strtolower')
        ? mb_strtolower($resposta, 'UTF-8')
        : strtolower($resposta);
}

function criarNomeArquivoUsuario(string $nome): string
{
    $nome = preg_replace('/\s+/u', ' ', trim($nome)) ?? trim($nome);
    $nome = function_exists('mb_strtolower') ? mb_strtolower($nome, 'UTF-8') : strtolower($nome);
    $nome = strtr($nome, [
        'á'=>'a','à'=>'a','ã'=>'a','â'=>'a','ä'=>'a',
        'é'=>'e','è'=>'e','ê'=>'e','ë'=>'e',
        'í'=>'i','ì'=>'i','î'=>'i','ï'=>'i',
        'ó'=>'o','ò'=>'o','õ'=>'o','ô'=>'o','ö'=>'o',
        'ú'=>'u','ù'=>'u','û'=>'u','ü'=>'u',
        'ç'=>'c','ñ'=>'n'
    ]);
    $nome = trim((string) preg_replace('/[^a-z0-9]+/', '_', $nome), '_');
    return $nome === '' ? 'Usuario' : ucfirst($nome);
}

/** Cria exclusivamente um novo JSON; nunca sobrescreve arquivo existente. */
function salvarJsonNovo(string $caminho, array $dados): void
{
    $conteudo = json_encode($dados, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    $fp = @fopen($caminho, 'x');
    if ($fp === false) {
        throw new RuntimeException('Nao foi possivel criar um dos arquivos JSON.');
    }
    try {
        $total = strlen($conteudo);
        $gravados = 0;
        while ($gravados < $total) {
            $quantidade = fwrite($fp, substr($conteudo, $gravados));
            if ($quantidade === false || $quantidade === 0) {
                throw new RuntimeException('Falha durante a gravacao JSON.');
            }
            $gravados += $quantidade;
        }
        if (!fflush($fp)) {
            throw new RuntimeException('Falha ao finalizar a gravacao JSON.');
        }
    } catch (Throwable $erro) {
        fclose($fp);
        @unlink($caminho);
        throw $erro;
    }
    fclose($fp);
}

function removerDiretorio(string $diretorio): void
{
    if (!is_dir($diretorio)) {
        return;
    }
    foreach (array_diff(scandir($diretorio) ?: [], ['.', '..']) as $arquivo) {
        $caminho = $diretorio . '/' . $arquivo;
        if (is_dir($caminho)) {
            removerDiretorio($caminho);
        } else {
            @unlink($caminho);
        }
    }
    @rmdir($diretorio);
}

/* Mesmo estilo de mensagem do cadastro atual. */
function exibirMensagem(string $mensagem, string $redirect): void
{
    $mensagemSegura = htmlspecialchars($mensagem, ENT_QUOTES, 'UTF-8');
    $redirectSeguro = htmlspecialchars($redirect, ENT_QUOTES, 'UTF-8');
    echo <<<HTML
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="refresh" content="3;url={$redirectSeguro}">
    <title>Mensagem</title>
    <style>
        body { min-height: 100vh; margin: 0; font-family: Arial, sans-serif;
            background: linear-gradient(to right, #38a5ff, rgb(46, 154, 241));
            display: flex; flex-direction: column; align-items: center;
            justify-content: center; color: white; }
        h1 { margin: 0 0 10px; font-size: 5em; }
        h2 { margin-bottom: 10px; text-align: center; }
        p, small { text-align: center; }
        a { color: yellow; }
    </style>
</head>
<body>
    <h1>FOAG</h1>
    <h2>{$mensagemSegura}</h2>
    <p>Você será redirecionado em alguns segundos...</p>
    <small>Se não for redirecionado, <a href="{$redirectSeguro}">clique aqui</a>.</small>
</body>
</html>
HTML;
}
