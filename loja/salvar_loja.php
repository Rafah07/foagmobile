<?php
session_start();

header('Content-Type: application/json; charset=utf-8');

// ======================================
// LOGIN
// ======================================

if (empty($_SESSION['codigo_usuario'])) {
    http_response_code(401);

    echo json_encode([
        'sucesso' => false,
        'mensagem' => 'Usuário não autenticado.'
    ], JSON_UNESCAPED_UNICODE);

    exit;
}

$codigoUsuario = $_SESSION['codigo_usuario'];

// ======================================
// SOMENTE POST
// ======================================

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);

    echo json_encode([
        'sucesso' => false,
        'mensagem' => 'Método não permitido.'
    ], JSON_UNESCAPED_UNICODE);

    exit;
}

// ======================================
// SISTEMA CENTRAL DE PONTOS
// ======================================

$arquivoSistemaPontos =
    __DIR__ . '/../estrelas/adicionar_estrelas.php';

if (!file_exists($arquivoSistemaPontos)) {
    http_response_code(500);

    echo json_encode([
        'sucesso' => false,
        'mensagem' => 'Sistema de pontos não encontrado.'
    ], JSON_UNESCAPED_UNICODE);

    exit;
}

require_once $arquivoSistemaPontos;

require_once __DIR__ . '/../includes/foag_loja_mysql.php';

// ======================================
// FUNÇÕES AUXILIARES
// ======================================

function responderLoja(
    bool $sucesso,
    string $mensagem,
    array $extra = [],
    int $status = 200
): void {
    http_response_code($status);

    echo json_encode(
        array_merge([
            'sucesso' => $sucesso,
            'mensagem' => $mensagem
        ], $extra),
        JSON_UNESCAPED_UNICODE |
        JSON_UNESCAPED_SLASHES
    );

    exit;
}

function salvarJsonLoja(
    string $arquivo,
    array $dados
): bool {
    $json = json_encode(
        $dados,
        JSON_PRETTY_PRINT |
        JSON_UNESCAPED_UNICODE |
        JSON_UNESCAPED_SLASHES
    );

    if ($json === false) {
        return false;
    }

    return file_put_contents(
        $arquivo,
        $json,
        LOCK_EX
    ) !== false;
}

function estruturaLojaUsuario(): array
{
    return [
        'itens_comprados' => [],
        'itens_ativos' => [
            'tema' => null,
            'fundo' => null,
            'moldura' => null,
            'cursor' => null
        ]
    ];
}

function normalizarLojaUsuario($dados): array
{
    $padrao = estruturaLojaUsuario();

    if (!is_array($dados)) {
        return $padrao;
    }

    $comprados =
        isset($dados['itens_comprados']) &&
        is_array($dados['itens_comprados'])
            ? array_values(array_unique(
                array_filter(
                    array_map('strval', $dados['itens_comprados']),
                    static fn($id) => trim($id) !== ''
                )
            ))
            : [];

    $ativos =
        isset($dados['itens_ativos']) &&
        is_array($dados['itens_ativos'])
            ? $dados['itens_ativos']
            : [];

    foreach ($padrao['itens_ativos'] as $tipo => $valor) {
        $idAtivo = $ativos[$tipo] ?? null;

        $padrao['itens_ativos'][$tipo] =
            is_string($idAtivo) && trim($idAtivo) !== ''
                ? trim($idAtivo)
                : null;
    }

    $padrao['itens_comprados'] = $comprados;

    return $padrao;
}

function tipoEquipavelProduto(array $produto): ?string
{
    $categoria = (string)($produto['categoria'] ?? '');

    return match ($categoria) {
        'temas' => 'tema',
        'fundos' => 'fundo',
        'molduras' => 'moldura',
        'especiais' => 'cursor',
        default => null
    };
}

function encontrarProdutoPorId(
    array $produtos,
    string $itemId
): ?array {
    foreach ($produtos as $produto) {
        if (!is_array($produto)) {
            continue;
        }

        if ((string)($produto['id'] ?? '') === $itemId) {
            return $produto;
        }
    }

    return null;
}

function gerarIdGastoLoja(): string
{
    try {
        return 'gasto_' . bin2hex(random_bytes(6));
    } catch (Throwable $e) {
        return 'gasto_' . uniqid('', true);
    }
}

// ======================================
// RECEBER JSON
// ======================================

$input = file_get_contents('php://input');

if ($input === false || trim($input) === '') {
    responderLoja(
        false,
        'Nenhum dado foi recebido.',
        [],
        400
    );
}

$dados = json_decode($input, true);

if (
    json_last_error() !== JSON_ERROR_NONE ||
    !is_array($dados)
) {
    responderLoja(
        false,
        'JSON inválido.',
        [],
        400
    );
}

$acao = trim((string)($dados['acao'] ?? ''));
$itemId = trim((string)($dados['item_id'] ?? ''));

if ($acao === '') {
    responderLoja(
        false,
        'Ação não informada.',
        [],
        400
    );
}

if ($itemId === '') {
    responderLoja(
        false,
        'Item não informado.',
        [],
        400
    );
}

// ======================================
// CAMINHOS
// ======================================

$pastaUsuario =
    __DIR__ . '/../json/usuarios/' . $codigoUsuario;

if (!is_dir($pastaUsuario)) {
    if (!mkdir($pastaUsuario, 0777, true)) {
        responderLoja(
            false,
            'Não foi possível criar a pasta do usuário.',
            [],
            500
        );
    }
}

$arquivoLoja =
    $pastaUsuario . '/loja.json';

$arquivoProdutos =
    __DIR__ . '/../json/loja/produtos.json';

// ======================================
// CATÁLOGO OFICIAL
// ======================================

if (!file_exists($arquivoProdutos)) {
    responderLoja(
        false,
        'Catálogo de produtos não encontrado.',
        [],
        500
    );
}

$produtosData = json_decode(
    file_get_contents($arquivoProdutos),
    true
);

if (
    !is_array($produtosData) ||
    !isset($produtosData['itens']) ||
    !is_array($produtosData['itens'])
) {
    responderLoja(
        false,
        'Catálogo de produtos inválido.',
        [],
        500
    );
}

$produto = encontrarProdutoPorId(
    $produtosData['itens'],
    $itemId
);

if ($produto === null) {
    responderLoja(
        false,
        'Produto não encontrado.',
        [],
        404
    );
}

$preco = (int)($produto['preco'] ?? 0);

if ($preco < 0) {
    responderLoja(
        false,
        'Preço do produto inválido.',
        [],
        500
    );
}

// ======================================
// INVENTARIO OFICIAL: MYSQL (JSON apenas espelho)
// ======================================
try {
    $lojaUsuario = foagLojaLer((string)$codigoUsuario);
} catch (Throwable $erro) {
    error_log('FOAG Loja leitura: ' . $erro->getMessage());
    responderLoja(false, 'Nao foi possivel consultar a sua colecao.', [], 500);
}

// ======================================
// COMPRAR ITEM: saldo e inventario protegidos
// ======================================
if ($acao === 'comprar') {
    try {
        $resultado = foagLojaComprar((string)$codigoUsuario, (string)$itemId,
            (int)$preco, (string)($produto['nome'] ?? $itemId));
    } catch (Throwable $erro) {
        responderLoja(false, 'Nao foi possivel concluir a compra. Tente novamente.', [], 500);
    }
    $saldoAtual = (int)$resultado['estrelas'];
    $lojaRetornada = normalizarLojaUsuario($resultado['loja']);
    $resposta = [
        'estrelas' => $saldoAtual,
        'itens_comprados' => $lojaRetornada['itens_comprados'],
        'itens_ativos' => $lojaRetornada['itens_ativos']
    ];
    if ($resultado['situacao'] === 'ja_comprado') {
        responderLoja(false, 'Este item ja foi comprado.', ['dados' => $resposta], 409);
    }
    if ($resultado['situacao'] === 'sem_saldo') {
        $resposta['preco'] = $preco;
        $resposta['faltam'] = $preco - $saldoAtual;
        responderLoja(false, 'Voce nao tem estrelas suficientes para comprar este item.', ['dados' => $resposta], 422);
    }
    responderLoja(true, 'Compra realizada com sucesso.', ['item' => $produto, 'dados' => $resposta]);
}

// ======================================
// ATIVAR ITEM
// ======================================

if ($acao === 'ativar') {
    $tipo = tipoEquipavelProduto($produto);
    if ($tipo === null) {
        responderLoja(false, 'Este item nao precisa ser ativado. Ja esta na sua colecao.', [
            'dados' => ['itens_comprados' => $lojaUsuario['itens_comprados'],
                        'itens_ativos' => $lojaUsuario['itens_ativos']]
        ], 422);
    }
    try {
        $retorno = foagLojaAtivar((string)$codigoUsuario, (string)$itemId, (string)$tipo);
        $pontos = carregarPontos($codigoUsuario);
    } catch (Throwable $erro) {
        responderLoja(false, 'Nao foi possivel ativar o item.', [], 500);
    }
    $colecao = foagLojaNormalizar($retorno['loja']);
    if ($retorno['situacao'] === 'nao_comprado') {
        responderLoja(false, 'Voce precisa comprar este item antes de ativa-lo.', [], 403);
    }
    responderLoja(true, 'Item ativado com sucesso.', [
        'item' => $produto, 'tipo_ativo' => $tipo,
        'dados' => [
            'estrelas' => (int)($pontos['estrelas'] ?? 0),
            'itens_comprados' => $colecao['itens_comprados'],
            'itens_ativos' => $colecao['itens_ativos']
        ]
    ]);
}

responderLoja(
    false,
    'Ação inválida.',
    [],
    400
);
