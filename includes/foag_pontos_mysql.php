<?php
/** FOAG 8A - nucleo central. Requer: tabelas da etapa 8A e /xampp/foag-private/conexao.php.
 * Nao exponha este arquivo como API HTTP; acesse-o por require_once nos PHPs internos.
 */

declare(strict_types=1);

function foagPontosPDO(): PDO
{
    static $conexao = null;
    if ($conexao instanceof PDO) return $conexao;
    // Isola $senha do banco das variaveis de senha dos demais PHPs.
    $conexao = (static function (): PDO {
        require 'C:/xampp/foag-private/conexao.php';
        if (!isset($pdo) || !($pdo instanceof PDO)) {
            throw new RuntimeException('Conexao PDO nao encontrada.');
        }
        return $pdo;
    })();
    return $conexao;
}

function foagPontosBase(): array
{
    return [
        'estrelas' => 0, 'historico' => [],
        'controle' => [
            'pomodoro' => ['bonus_diarios' => []],
            'flashcards' => ['ultimo_dia' => null, 'estrelas_dia' => 0],
            'frequencia' => ['meses_processados' => [], 'sequencia_presenca' => [
                'dias' => 0, 'ultima_data' => null, 'marcos_recebidos' => []]],
            'notas' => ['recompensas' => []],
            'sequencia_estudo' => ['dias' => 0, 'ultima_data_estudo' => null, 'marcos_recebidos' => []],
            'recompensas_recebidas' => []
        ]
    ];
}

function foagPontosNormalizar($entrada): array
{
    $dados = is_array($entrada) ? array_replace_recursive(foagPontosBase(), $entrada) : foagPontosBase();
    $dados['estrelas'] = (int)($dados['estrelas'] ?? 0);
    $dados['historico'] = is_array($dados['historico'] ?? null) ? $dados['historico'] : [];
    $dados['controle'] = is_array($dados['controle'] ?? null) ? $dados['controle'] : foagPontosBase()['controle'];
    unset($dados['__foag_revisao']);
    return $dados;
}

function foagPontosArquivo(string $codigo): string
{
    if (!preg_match('/^[A-Za-z0-9]{5}$/D', $codigo)) throw new InvalidArgumentException('Codigo de usuario invalido.');
    return dirname(__DIR__) . '/json/usuarios/' . $codigo . '/pontos.json';
}

function foagPontosEscreverEspelho(string $codigo, array $dados): void
{
    $arquivo = foagPontosArquivo($codigo);
    if (!is_dir(dirname($arquivo))) throw new RuntimeException('Pasta JSON do usuario nao encontrada.');
    $json = json_encode(foagPontosNormalizar($dados), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    $tmp = tempnam(dirname($arquivo), 'pontos_');
    if ($tmp === false) throw new RuntimeException('Falha ao criar espelho temporario.');
    try {
        if (file_put_contents($tmp, $json, LOCK_EX) === false) throw new RuntimeException('Falha ao gravar espelho JSON.');
        if (!rename($tmp, $arquivo)) throw new RuntimeException('Falha ao substituir espelho JSON.');
    } finally {
        if (is_file($tmp)) @unlink($tmp);
    }
}

function foagPontosGarantir(PDO $pdo, string $codigo): void
{
    foagPontosArquivo($codigo); // valida codigo
    $padrao = json_encode(foagPontosBase(), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    $stmt = $pdo->prepare('INSERT IGNORE INTO foag_pontos (codigo_usuario, saldo, conteudo_json) VALUES (?, 0, ?)');
    $stmt->execute([$codigo, $padrao]);
}

function foagPontosLinha(PDO $pdo, string $codigo, bool $bloquear = false): array
{
    $sql = 'SELECT saldo, conteudo_json, revisao FROM foag_pontos WHERE codigo_usuario = ?' . ($bloquear ? ' FOR UPDATE' : '');
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$codigo]);
    $linha = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$linha) throw new RuntimeException('Conta de pontos nao encontrada.');
    return $linha;
}

function foagPontosDaLinha(array $linha): array
{
    $dados = json_decode((string)$linha['conteudo_json'], true, 512, JSON_THROW_ON_ERROR);
    $dados = foagPontosNormalizar($dados);
    // A coluna saldo do MySQL e a fonte oficial.
    $dados['estrelas'] = (int)$linha['saldo'];
    $dados['__foag_revisao'] = (int)$linha['revisao'];
    return $dados;
}

function foagPontosRegistrarMovimentos(PDO $pdo, string $codigo, array $antes, array $depois): void
{
    $ja = [];
    foreach (($antes['historico'] ?? []) as $h) {
        if (is_array($h)) $ja[(string)($h['id'] ?? '')] = true;
    }
    $stmt = $pdo->prepare('INSERT IGNORE INTO foag_movimentos_estrelas
        (codigo_usuario, movimento_id, tipo, descricao, quantidade, chave, ocorrido_em)
        VALUES (?, ?, ?, ?, ?, ?, ?)');
    foreach (($depois['historico'] ?? []) as $h) {
        if (!is_array($h)) continue;
        $id = (string)($h['id'] ?? '');
        if ($id === '' || isset($ja[$id])) continue;
        $stmt->execute([
            $codigo, substr($id, 0, 130), substr((string)($h['tipo'] ?? 'outro'), 0, 80),
            substr((string)($h['descricao'] ?? ''), 0, 400), (int)($h['estrelas'] ?? 0),
            isset($h['chave']) ? substr((string)$h['chave'], 0, 255) : null,
            !empty($h['data']) && preg_match('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/', (string)$h['data']) ? $h['data'] : null
        ]);
    }
}

function foagPontosGravarLinha(PDO $pdo, string $codigo, array $antes, array $depois, int $revisao): void
{
    $depois = foagPontosNormalizar($depois);
    $saldoAnterior = (int)($antes['estrelas'] ?? 0);
    $saldoNovo = (int)($depois['estrelas'] ?? 0);
    if ($saldoNovo < 0) throw new RuntimeException('Saldo negativo nao permitido.');
    // Alteracoes de saldo precisam ser justificadas por movimento novo.
    $ids = [];
    foreach (($antes['historico'] ?? []) as $h) {
        if (is_array($h)) $ids[(string)($h['id'] ?? '')] = true;
    }
    $delta = 0;
    foreach ($depois['historico'] as $h) {
        if (!is_array($h)) continue;
        $id = (string)($h['id'] ?? '');
        if ($id !== '' && !isset($ids[$id])) {
            $delta += (int)($h['estrelas'] ?? 0);
            $ids[$id] = true;
        }
    }
    if ($delta !== ($saldoNovo - $saldoAnterior)) {
        throw new RuntimeException('Saldo e historico divergentes. Operacao bloqueada.');
    }
    $stmt = $pdo->prepare('UPDATE foag_pontos SET saldo = ?, conteudo_json = ?, revisao = revisao + 1 WHERE codigo_usuario = ? AND revisao = ?');
    $stmt->execute([$saldoNovo, json_encode($depois, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), $codigo, $revisao]);
    if ($stmt->rowCount() !== 1) throw new RuntimeException('Revisao de pontos desatualizada.');
    foagPontosRegistrarMovimentos($pdo, $codigo, $antes, $depois);
}

/** Leitura de saldo/MySQL. Falha fechada: nao retorna JSON antigo se MySQL cair. */
function foagPontosLer(string $codigo): array
{
    $pdo = foagPontosPDO();
    foagPontosGarantir($pdo, $codigo);
    return foagPontosDaLinha(foagPontosLinha($pdo, $codigo));
}

/** Atualiza controle/historico em modo otimista; recusa snapshots desatualizados. */
function foagPontosSalvar(string $codigo, array $dados): bool
{
    $revisao = $dados['__foag_revisao'] ?? null;
    if (!is_int($revisao)) {
        error_log('FOAG estrelas: gravacao sem revisao bloqueada');
        return false;
    }
    $pdo = foagPontosPDO();
    $antigoEspelho = null;
    $espelhoAlterado = false;
    $pasta = foagPontosArquivo($codigo);
    if (is_file($pasta)) $antigoEspelho = file_get_contents($pasta);
    try {
        $pdo->beginTransaction();
        foagPontosGarantir($pdo, $codigo);
        $linha = foagPontosLinha($pdo, $codigo, true);
        if ((int)$linha['revisao'] !== $revisao) {
            $pdo->rollBack();
            error_log('FOAG estrelas: revisao concorrente bloqueada');
            return false;
        }
        $antes = foagPontosDaLinha($linha);
        $novos = foagPontosNormalizar($dados);
        foagPontosGravarLinha($pdo, $codigo, $antes, $novos, $revisao);
        foagPontosEscreverEspelho($codigo, $novos);
        $espelhoAlterado = true;
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($espelhoAlterado && $antigoEspelho !== null) @file_put_contents($pasta, $antigoEspelho, LOCK_EX);
        error_log('FOAG estrelas: erro ao salvar ' . $e->getMessage());
        return false;
    }
}

/** Credito idempotente e atomico por chave de recompensa. */
function foagPontosCreditar(string $codigo, string $tipo, string $descricao, int $quantidade, string $chave): bool
{
    if ($quantidade <= 0 || trim($chave) === '') return false;
    $pdo = foagPontosPDO();
    $caminho = foagPontosArquivo($codigo);
    $espelhoAntes = is_file($caminho) ? file_get_contents($caminho) : null;
    $espelhoAlterado = false;
    try {
        $pdo->beginTransaction();
        foagPontosGarantir($pdo, $codigo);
        $linha = foagPontosLinha($pdo, $codigo, true);
        $antes = foagPontosDaLinha($linha);
        $depois = foagPontosNormalizar($antes);
        $recebidas = $depois['controle']['recompensas_recebidas'] ?? [];
        if (in_array($chave, $recebidas, true)) {
            $pdo->rollBack();
            return false;
        }
        $depois['estrelas'] += $quantidade;
        $agora = new DateTimeImmutable('now', new DateTimeZone('America/Cuiaba'));
        $depois['historico'][] = [
            'id' => 'estrela_' . bin2hex(random_bytes(9)),
            'tipo' => $tipo, 'descricao' => $descricao, 'estrelas' => $quantidade,
            'data' => $agora->format('Y-m-d H:i:s'), 'timestamp' => $agora->getTimestamp(), 'chave' => $chave
        ];
        $depois['controle']['recompensas_recebidas'][] = $chave;
        foagPontosGravarLinha($pdo, $codigo, $antes, $depois, (int)$linha['revisao']);
        foagPontosEscreverEspelho($codigo, $depois);
        $espelhoAlterado = true;
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($espelhoAlterado && $espelhoAntes !== null) @file_put_contents($caminho, $espelhoAntes, LOCK_EX);
        error_log('FOAG estrelas: erro ao creditar ' . $e->getMessage());
        return false;
    }
}

/** Compra: trava saldo e inventario na mesma transacao SQL; volta JSON se falhar. */
function foagPontosComprar(string $codigo, string $itemId, int $preco, string $nome, string $arquivoLoja): array
{
    if ($preco < 0 || $itemId === '') throw new InvalidArgumentException('Compra invalida.');
    $pdo = foagPontosPDO();
    $pontosArq = foagPontosArquivo($codigo);
    $pontosBackup = is_file($pontosArq) ? file_get_contents($pontosArq) : null;
    $lojaBackup = is_file($arquivoLoja) ? file_get_contents($arquivoLoja) : null;
    $jsonAlterado = false;
    $pontosAlterados = false;
    try {
        $pdo->beginTransaction();
        foagPontosGarantir($pdo, $codigo);
        $linha = foagPontosLinha($pdo, $codigo, true);
        $antes = foagPontosDaLinha($linha);
        $saldo = (int)$antes['estrelas'];
        $loja = is_file($arquivoLoja) ? json_decode((string)file_get_contents($arquivoLoja), true) : [];
        if (!is_array($loja)) throw new RuntimeException('Inventario da loja invalido.');
        $comprados = array_values(array_unique(array_map('strval', $loja['itens_comprados'] ?? [])));
        if (in_array($itemId, $comprados, true)) {
            $pdo->rollBack();
            return ['situacao' => 'ja_comprado', 'estrelas' => $saldo, 'loja' => $loja];
        }
        if ($saldo < $preco) {
            $pdo->rollBack();
            return ['situacao' => 'sem_saldo', 'estrelas' => $saldo, 'loja' => $loja];
        }
        $novos = foagPontosNormalizar($antes);
        $novos['estrelas'] -= $preco;
        $agora = new DateTimeImmutable('now', new DateTimeZone('America/Cuiaba'));
        $novos['historico'][] = [
            'id' => 'gasto_' . bin2hex(random_bytes(9)), 'tipo' => 'compra_loja',
            'descricao' => 'Compra na loja: ' . $nome, 'estrelas' => -$preco,
            'data' => $agora->format('Y-m-d H:i:s'), 'timestamp' => $agora->getTimestamp(),
            'chave' => 'compra_loja_' . $itemId
        ];
        $loja['itens_comprados'] = array_values(array_unique(array_merge($comprados, [$itemId])));
        if (!isset($loja['itens_ativos']) || !is_array($loja['itens_ativos'])) {
            $loja['itens_ativos'] = ['tema' => null, 'fundo' => null, 'moldura' => null, 'cursor' => null];
        }
        foagPontosGravarLinha($pdo, $codigo, $antes, $novos, (int)$linha['revisao']);
        foagPontosEscreverEspelho($codigo, $novos);
        $pontosAlterados = true;
        $texto = json_encode($loja, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $tmp = tempnam(dirname($arquivoLoja), 'loja_');
        if ($tmp === false) throw new RuntimeException('Falha ao criar inventario temporario.');
        try {
            if (file_put_contents($tmp, $texto, LOCK_EX) === false || !rename($tmp, $arquivoLoja)) {
                throw new RuntimeException('Falha ao gravar inventario.');
            }
        } finally { if (is_file($tmp)) @unlink($tmp); }
        $jsonAlterado = true;
        $pdo->commit();
        return ['situacao' => 'ok', 'estrelas' => (int)$novos['estrelas'], 'loja' => $loja];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($pontosAlterados && $pontosBackup !== null) @file_put_contents($pontosArq, $pontosBackup, LOCK_EX);
        if ($jsonAlterado) {
            if ($lojaBackup !== null) @file_put_contents($arquivoLoja, $lojaBackup, LOCK_EX);
            else @unlink($arquivoLoja);
        }
        error_log('FOAG Loja / estrelas: ' . $e->getMessage());
        throw new RuntimeException('Nao foi possivel concluir a compra. Tente novamente.');
    }
}
