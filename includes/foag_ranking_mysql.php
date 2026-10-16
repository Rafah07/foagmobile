<?php
/**
 * FOAG - Ranking MySQL (8C)
 * Apenas leitura. Banco e fonte principal; sem fallback silencioso para JSON.
 * Nao inclua conexao.php no escopo da pagina: o include define $senha,
 * que poderia sobrescrever credenciais do usuario em outros fluxos.
 */

declare(strict_types=1);

function foagRankingDecodificarJson(?string $conteudo): array
{
    if ($conteudo === null || trim($conteudo) === '') {
        return [];
    }
    $dados = json_decode($conteudo, true);
    return is_array($dados) ? $dados : [];
}

function foagRankingPomodoroMinutos(array $dados): int
{
    $sessoes = $dados['sessions'] ?? [];
    if (!is_array($sessoes)) {
        return 0;
    }
    $minutos = 0;
    foreach ($sessoes as $sessao) {
        if (!is_array($sessao) || ($sessao['mode'] ?? null) !== 'focus') {
            continue;
        }
        $valor = $sessao['minutes'] ?? null;
        if (is_numeric($valor)) {
            $minutos += max(0, (int)$valor);
        }
    }
    return $minutos;
}

/** Preserva a formula de media usada anteriormente no rank.php. */
function foagRankingMediaNotas(array $dados): float
{
    $periodos = $dados['periodos'] ?? null;
    if (!is_array($periodos)) {
        return 0.0;
    }
    $pesos = $dados['pesos'] ?? [];
    if (!is_array($pesos)) {
        $pesos = [];
    }
    $somaNotas = 0.0;
    $somaPesos = 0.0;
    foreach ($periodos as $periodo) {
        if (!is_array($periodo) || !isset($periodo['notas']) || !is_array($periodo['notas'])) {
            continue;
        }
        foreach ($periodo['notas'] as $notasMateria) {
            if (!is_array($notasMateria)) {
                continue;
            }
            foreach ($notasMateria as $numeroAvaliacao => $nota) {
                if (!is_numeric($nota)) {
                    continue;
                }
                $peso = isset($pesos[$numeroAvaliacao]) && is_numeric($pesos[$numeroAvaliacao])
                    ? (float)$pesos[$numeroAvaliacao] : 1.0;
                $somaNotas += (float)$nota * $peso;
                $somaPesos += $peso;
            }
        }
    }
    return $somaPesos > 0 ? $somaNotas / $somaPesos : 0.0;
}

/**
 * Retorna o formato de $usuarios ja esperado pela pagina Ranking.
 * $catalogoMolduras e carregado e normalizado pelo rank.php existente.
 */
function foagRankingCarregarUsuariosMysql(
    array $catalogoMolduras,
    string $pastaFotosArquivo,
    string $pastaFotosUrl,
    string $fotoPadrao
): array {
    // Compatibilidade: FOAG_DB_CONNECTION_FILE, FOAG_DB_CONFIG e FOAG_PRIVATE_DIR.
    // Nenhum caminho privado precisa existir na pasta publica da hospedagem.
    $arquivoConexao = getenv('FOAG_DB_CONNECTION_FILE');
    if (!is_string($arquivoConexao) || trim($arquivoConexao) === '') {
        $arquivoConexao = getenv('FOAG_DB_CONFIG');
    }
    if (!is_string($arquivoConexao) || trim($arquivoConexao) === '') {
        $privado = getenv('FOAG_PRIVATE_DIR');
        if (!is_string($privado) || trim($privado) === '') {
            $privado = dirname(__DIR__, 3) . '/foag-private';
        }
        $arquivoConexao = rtrim($privado, '/\\') . '/conexao.php';
    }
    if (!is_file($arquivoConexao)) {
        throw new RuntimeException('Arquivo privado de conexao nao encontrado.');
    }
    $pdo = (static function (string $caminho): PDO {
        require $caminho;
        if (!isset($pdo) || !($pdo instanceof PDO)) {
            throw new RuntimeException('Conexao PDO nao disponivel.');
        }
        return $pdo;
    })($arquivoConexao);

    $sql = <<<'SQL'
SELECT
    u.codigo_usuario, u.nome,
    p.estado, p.cidade, p.escola, p.serie, p.foto,
    pont.saldo AS estrelas_saldo,
    est.conteudo_json AS pomodoro_json,
    bol.conteudo_json AS notas_json,
    loja.conteudo_json AS loja_json
FROM usuarios AS u
LEFT JOIN perfis AS p ON p.codigo_usuario = u.codigo_usuario
LEFT JOIN foag_pontos AS pont ON pont.codigo_usuario = u.codigo_usuario
LEFT JOIN foag_estudos_documentos AS est
    ON est.codigo_usuario = u.codigo_usuario AND est.tipo = 'pomodoro'
LEFT JOIN foag_boletins AS bol ON bol.codigo_usuario = u.codigo_usuario
LEFT JOIN foag_loja_inventarios AS loja ON loja.codigo_usuario = u.codigo_usuario
ORDER BY u.nome ASC, u.codigo_usuario ASC
SQL;
    $registros = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    $usuarios = [];
    foreach ($registros as $r) {
        $codigo = (string)$r['codigo_usuario'];
        $nome = trim((string)$r['nome']);
        if ($nome === '') {
            continue;
        }
        $foto = $fotoPadrao;
        $fotoSalva = trim((string)($r['foto'] ?? ''));
        if ($fotoSalva !== '') {
            $nomeFoto = basename(str_replace('\\', '/', $fotoSalva));
            if ($nomeFoto !== '' && is_file(rtrim($pastaFotosArquivo, '/\\') . DIRECTORY_SEPARATOR . $nomeFoto)) {
                $foto = $nomeFoto;
            }
        }
        $lojaDados = foagRankingDecodificarJson($r['loja_json'] ?? null);
        $comprados = $lojaDados['itens_comprados'] ?? [];
        $ativos = $lojaDados['itens_ativos'] ?? [];
        $moldura = null;
        if (is_array($comprados) && is_array($ativos)) {
            $molduraId = trim((string)($ativos['moldura'] ?? ''));
            if ($molduraId !== '' && in_array($molduraId, $comprados, true) && isset($catalogoMolduras[$molduraId])) {
                $moldura = $catalogoMolduras[$molduraId];
            }
        }
        $usuarios[] = [
            'codigo_usuario' => $codigo,
            'nome' => $nome,
            'foto' => rtrim($pastaFotosUrl, '/') . '/' . rawurlencode($foto),
            'moldura' => $moldura,
            'estado' => strtoupper(trim((string)($r['estado'] ?? ''))),
            'cidade' => trim((string)($r['cidade'] ?? '')),
            'escola' => trim((string)($r['escola'] ?? '')),
            'serie' => trim((string)($r['serie'] ?? '')),
            // Mantem a regra anterior do Ranking: saldo atual de estrelas.
            'estrelas' => (int)($r['estrelas_saldo'] ?? 0),
            'pomodoro' => foagRankingPomodoroMinutos(foagRankingDecodificarJson($r['pomodoro_json'] ?? null)),
            'notas' => foagRankingMediaNotas(foagRankingDecodificarJson($r['notas_json'] ?? null)),
        ];
    }
    return $usuarios;
}
