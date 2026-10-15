<?php
/** FOAG 8B - Loja no MySQL. Usar junto da Etapa 8A (foag_pontos_mysql.php).
 * Saldo e inventario sao travados na mesma transacao para compras.
 */
declare(strict_types=1);
require_once __DIR__ . '/foag_pontos_mysql.php';

function foagLojaPadrao(): array
{
    return [
        'itens_comprados' => [],
        'itens_ativos' => ['tema' => null, 'fundo' => null, 'moldura' => null, 'cursor' => null]
    ];
}

function foagLojaNormalizar($valor): array
{
    $base = foagLojaPadrao();
    if (!is_array($valor)) return $base;
    if (isset($valor['itens_comprados']) && is_array($valor['itens_comprados'])) {
        $ids = [];
        foreach ($valor['itens_comprados'] as $item) {
            if (!is_string($item) && !is_numeric($item)) continue;
            $item = trim((string)$item);
            if ($item !== '' && strlen($item) <= 120) $ids[$item] = $item;
        }
        $base['itens_comprados'] = array_values($ids);
    }
    if (isset($valor['itens_ativos']) && is_array($valor['itens_ativos'])) {
        foreach ($base['itens_ativos'] as $tipo => $_) {
            $item = $valor['itens_ativos'][$tipo] ?? null;
            if (is_string($item) && $item !== '' && in_array($item, $base['itens_comprados'], true)) {
                $base['itens_ativos'][$tipo] = $item;
            }
        }
    }
    return $base;
}

function foagLojaArquivo(string $codigo): string
{
    if (!preg_match('/^[A-Za-z0-9]{5}$/D', $codigo)) {
        throw new InvalidArgumentException('Codigo de usuario invalido.');
    }
    return dirname(__DIR__) . '/json/usuarios/' . $codigo . '/loja.json';
}

function foagLojaGarantir(PDO $pdo, string $codigo): void
{
    foagLojaArquivo($codigo);
    $stmt = $pdo->prepare('INSERT IGNORE INTO foag_loja_inventarios (codigo_usuario, conteudo_json) VALUES (?, ?)');
    $stmt->execute([$codigo, json_encode(foagLojaPadrao(), JSON_THROW_ON_ERROR)]);
}

function foagLojaLinha(PDO $pdo, string $codigo, bool $bloquear = false): array
{
    $stmt = $pdo->prepare('SELECT conteudo_json, revisao FROM foag_loja_inventarios WHERE codigo_usuario = ?'
        . ($bloquear ? ' FOR UPDATE' : ''));
    $stmt->execute([$codigo]);
    $linha = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$linha) throw new RuntimeException('Inventario nao encontrado.');
    return $linha;
}

function foagLojaDaLinha(array $linha): array
{
    return foagLojaNormalizar(json_decode((string)$linha['conteudo_json'], true, 512, JSON_THROW_ON_ERROR));
}

function foagLojaAtualizar(PDO $pdo, string $codigo, array $valor, int $revisao): void
{
    $stmt = $pdo->prepare('UPDATE foag_loja_inventarios SET conteudo_json=?, revisao=revisao+1
                           WHERE codigo_usuario=? AND revisao=?');
    $stmt->execute([
        json_encode(foagLojaNormalizar($valor), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
        $codigo, $revisao
    ]);
    if ($stmt->rowCount() !== 1) throw new RuntimeException('Inventario desatualizado; tente novamente.');
}

/** Fonte oficial do inventario: banco, nunca recupera um JSON desatualizado. */
function foagLojaLer(string $codigo): array
{
    $pdo = foagPontosPDO();
    foagLojaGarantir($pdo, $codigo);
    return foagLojaDaLinha(foagLojaLinha($pdo, $codigo));
}

function foagLojaEscreverEspelho(string $codigo, array $loja): void
{
    $arquivo = foagLojaArquivo($codigo);
    if (!is_dir(dirname($arquivo))) throw new RuntimeException('Pasta JSON nao encontrada.');
    $json = json_encode(foagLojaNormalizar($loja), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    $tmp = tempnam(dirname($arquivo), 'loja_');
    if ($tmp === false) throw new RuntimeException('Nao foi possivel criar arquivo temporario.');
    try {
        if (file_put_contents($tmp, $json, LOCK_EX) === false || !rename($tmp, $arquivo)) {
            throw new RuntimeException('Nao foi possivel gravar espelho da Loja.');
        }
    } finally {
        if (is_file($tmp)) @unlink($tmp);
    }
}

function foagLojaRestaurarArquivo(string $arquivo, $anterior): void
{
    if (is_string($anterior)) @file_put_contents($arquivo, $anterior, LOCK_EX);
    else @unlink($arquivo);
}

/** Compra unica por item e usuario, com debito e propriedade no mesmo COMMIT. */
function foagLojaComprar(string $codigo, string $itemId, int $preco, string $nome): array
{
    if ($itemId === '' || strlen($itemId) > 120 || $preco < 0) throw new InvalidArgumentException('Compra invalida.');
    $pdo = foagPontosPDO();
    $arquivoPontos = foagPontosArquivo($codigo);
    $arquivoLoja = foagLojaArquivo($codigo);
    $antesPontosJson = is_file($arquivoPontos) ? file_get_contents($arquivoPontos) : null;
    $antesLojaJson = is_file($arquivoLoja) ? file_get_contents($arquivoLoja) : null;
    $pontosEscritos = false;
    $lojaEscrita = false;
    try {
        $pdo->beginTransaction();
        foagPontosGarantir($pdo, $codigo);
        foagLojaGarantir($pdo, $codigo);
        // Ordem fixa dos bloqueios em operacoes que modificam pontos/inventario.
        $linhaPontos = foagPontosLinha($pdo, $codigo, true);
        $linhaLoja = foagLojaLinha($pdo, $codigo, true);
        $pontos = foagPontosDaLinha($linhaPontos);
        $loja = foagLojaDaLinha($linhaLoja);
        $saldo = (int)$pontos['estrelas'];
        if (in_array($itemId, $loja['itens_comprados'], true)) {
            $pdo->rollBack();
            return ['situacao' => 'ja_comprado', 'estrelas' => $saldo, 'loja' => $loja];
        }
        if ($saldo < $preco) {
            $pdo->rollBack();
            return ['situacao' => 'sem_saldo', 'estrelas' => $saldo, 'loja' => $loja];
        }
        $novosPontos = foagPontosNormalizar($pontos);
        $novosPontos['estrelas'] = $saldo - $preco;
        $agora = new DateTimeImmutable('now', new DateTimeZone('America/Cuiaba'));
        $novosPontos['historico'][] = [
            'id' => 'gasto_' . bin2hex(random_bytes(9)),
            'tipo' => 'compra_loja',
            'descricao' => 'Compra na loja: ' . $nome,
            'estrelas' => -$preco,
            'data' => $agora->format('Y-m-d H:i:s'), 'timestamp' => $agora->getTimestamp(),
            'chave' => 'compra_loja_' . $itemId
        ];
        $loja['itens_comprados'][] = $itemId;
        $loja = foagLojaNormalizar($loja);
        // Restricao UNIQUE por conta e produto como segunda defesa.
        $stmt = $pdo->prepare('INSERT INTO foag_loja_compras
            (codigo_usuario, item_id, nome_produto, preco_pago, origem) VALUES (?, ?, ?, ?, ?)');
        $stmt->execute([$codigo, $itemId, substr($nome, 0, 200), $preco, 'compra']);
        foagPontosGravarLinha($pdo, $codigo, $pontos, $novosPontos, (int)$linhaPontos['revisao']);
        foagLojaAtualizar($pdo, $codigo, $loja, (int)$linhaLoja['revisao']);
        foagPontosEscreverEspelho($codigo, $novosPontos);
        $pontosEscritos = true;
        foagLojaEscreverEspelho($codigo, $loja);
        $lojaEscrita = true;
        $pdo->commit();
        return ['situacao' => 'ok', 'estrelas' => $saldo - $preco, 'loja' => $loja];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($pontosEscritos) foagLojaRestaurarArquivo($arquivoPontos, $antesPontosJson);
        if ($lojaEscrita) foagLojaRestaurarArquivo($arquivoLoja, $antesLojaJson);
        error_log('FOAG 8B compra: ' . $e->getMessage());
        throw new RuntimeException('Nao foi possivel concluir a compra. Tente novamente.');
    }
}

/** Ativa somente produto equipavel ja adquirido, mantendo MySQL e JSON. */
function foagLojaAtivar(string $codigo, string $itemId, string $tipo): array
{
    if (!in_array($tipo, ['tema', 'fundo', 'moldura', 'cursor'], true)) {
        throw new InvalidArgumentException('Tipo de produto nao equipavel.');
    }
    $pdo = foagPontosPDO();
    $arquivo = foagLojaArquivo($codigo);
    $antesJson = is_file($arquivo) ? file_get_contents($arquivo) : null;
    $gravouJson = false;
    try {
        $pdo->beginTransaction();
        foagLojaGarantir($pdo, $codigo);
        $linha = foagLojaLinha($pdo, $codigo, true);
        $loja = foagLojaDaLinha($linha);
        if (!in_array($itemId, $loja['itens_comprados'], true)) {
            $pdo->rollBack();
            return ['situacao' => 'nao_comprado', 'loja' => $loja];
        }
        if ($loja['itens_ativos'][$tipo] === $itemId) {
            $pdo->rollBack();
            return ['situacao' => 'ok', 'loja' => $loja];
        }
        $loja['itens_ativos'][$tipo] = $itemId;
        foagLojaAtualizar($pdo, $codigo, $loja, (int)$linha['revisao']);
        foagLojaEscreverEspelho($codigo, $loja);
        $gravouJson = true;
        $pdo->commit();
        return ['situacao' => 'ok', 'loja' => $loja];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($gravouJson) foagLojaRestaurarArquivo($arquivo, $antesJson);
        error_log('FOAG 8B ativacao: ' . $e->getMessage());
        throw new RuntimeException('Nao foi possivel ativar este item.');
    }
}
