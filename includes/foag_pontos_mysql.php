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
    $arquivo = getenv('FOAG_DB_CONFIG');
    if (!is_string($arquivo) || $arquivo === '') {
        $privado = getenv('FOAG_PRIVATE_DIR');
        if (!is_string($privado) || $privado === '') {
            $privado = dirname(__DIR__, 3) . '/foag-private';
        }
        $arquivo = rtrim($privado, '/\\') . '/conexao.php';
    }
    if (!is_file($arquivo)) throw new RuntimeException('Conexao privada nao encontrada.');
    $conexao = (static function (string $arquivo): PDO {
        // Evita colisao com variaveis $senha dos formularios.
        require $arquivo;
        if (!isset($pdo) || !($pdo instanceof PDO)) {
            throw new RuntimeException('Conexao PDO nao encontrada.');
        }
        return $pdo;
    })($arquivo);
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
    if (!is_dir(dirname($arquivo))) return; // espelho legado opcional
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

/** Nunca bloqueia operacao MySQL por falha na copia legado; permite migração gradual. */
function foagPontosEspelhoOpcional(string $codigo, array $dados): void
{
    try {
        foagPontosEscreverEspelho($codigo, $dados);
    } catch (Throwable $erro) {
        error_log('[FOAG 2C3 espelho pontos] ' . $erro->getMessage());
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
    try {
        $pdo = foagPontosPDO();
        $pdo->beginTransaction();
        try {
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
            $pdo->commit();
        } catch (Throwable $erro) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $erro;
        }
        foagPontosEspelhoOpcional($codigo, $novos);
        return true;
    } catch (Throwable $erro) {
        error_log('FOAG estrelas: erro ao salvar ' . $erro->getMessage());
        return false;
    }
}

/** Credito idempotente e atomico por chave de recompensa. */
function foagPontosCreditar(string $codigo, string $tipo, string $descricao, int $quantidade, string $chave): bool
{
    if ($quantidade <= 0 || trim($chave) === '') return false;
    try {
        $pdo = foagPontosPDO();
        $pdo->beginTransaction();
        try {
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
            $pdo->commit();
        } catch (Throwable $erro) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $erro;
        }
        foagPontosEspelhoOpcional($codigo, $depois);
        return true;
    } catch (Throwable $erro) {
        error_log('FOAG estrelas: erro ao creditar ' . $erro->getMessage());
        return false;
    }
}

/** Compatibilidade: compras legadas usam a mesma transacao MySQL da Loja atual.
 * O caminho $arquivoLoja deixa de influenciar o resultado.
 */
function foagPontosComprar(string $codigo, string $itemId, int $preco, string $nome, string $arquivoLoja): array
{
    require_once __DIR__ . '/foag_loja_mysql.php';
    return foagLojaComprar($codigo, $itemId, $preco, $nome);
}
