<?php
/**
 * FOAG - Armazenamento MySQL da Agenda, Calendario e Horario.
 * 1 registro por usuario/tipo, estrutura JSON preservada nesta fase.
 * A pasta json continua recebendo espelhos temporarios para modulos legados.
 * Nao exponha /json/usuarios ou /foag-private publicamente.
 */

declare(strict_types=1);

function foag_doc_pdo(): PDO
{
    static $banco = null;
    if ($banco instanceof PDO) {
        return $banco;
    }
    // Isolamento IMPORTANTE: conexao.php usa $senha para a SENHA DO MYSQL.
    // O require dentro da closure evita sobrescrever a senha de qualquer formulario.
    $banco = (static function (): PDO {
        $dirPrivado = getenv('FOAG_PRIVATE_DIR');
        if (!is_string($dirPrivado) || trim($dirPrivado) === '') {
            // Local Windows: C:/xampp/foag-private, fora de htdocs.
            $dirPrivado = dirname(__DIR__, 3) . '/foag-private';
        }
        $arquivo = rtrim($dirPrivado, '/\\') . '/conexao.php';
        if (!is_file($arquivo)) {
            throw new RuntimeException('Conexao privada do FOAG nao encontrada.');
        }
        $conexao = (static function (string $arquivo): PDO {
            require $arquivo;
            if (!isset($pdo) || !($pdo instanceof PDO)) {
                throw new RuntimeException('conexao.php nao retornou uma instancia PDO.');
            }
            return $pdo;
        })($arquivo);
        return $conexao;
    })();
    return $banco;
}

function foag_doc_codigo(string $codigo): string
{
    if (!preg_match('/^[A-Za-z0-9]{5}$/D', $codigo)) {
        throw new InvalidArgumentException('Codigo de usuario invalido.');
    }
    return $codigo;
}

function foag_doc_tipo(string $tipo): string
{
    if (!in_array($tipo, ['agenda', 'calendario', 'horario'], true)) {
        throw new InvalidArgumentException('Tipo de documento invalido.');
    }
    return $tipo;
}

function foag_doc_padrao(string $tipo): array
{
    switch (foag_doc_tipo($tipo)) {
        case 'agenda': return ['notas' => [], 'tarefas' => [], 'nao_esquecer' => []];
        case 'calendario': return ['dias' => [], 'metas' => [], 'configuracoes' => []];
        default: return ['html' => ''];
    }
}

function foag_doc_json(array $documento): string
{
    return json_encode($documento, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE |
        JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
}

/** Consulta MySQL, e na primeira leitura importa JSON original se ainda nao tiver registro. */
function foag_doc_carregar(string $codigo, string $tipo, string $arquivoJson): array
{
    $codigo = foag_doc_codigo($codigo);
    $tipo = foag_doc_tipo($tipo);
    $pdo = foag_doc_pdo();
    $select = $pdo->prepare('SELECT conteudo_json FROM foag_documentos WHERE codigo_usuario = ? AND tipo = ?');
    $select->execute([$codigo, $tipo]);
    $registro = $select->fetchColumn();
    if ($registro !== false) {
        $dados = json_decode((string)$registro, true);
        if (!is_array($dados)) {
            throw new RuntimeException('Dados invalidos no banco para ' . $tipo . '.');
        }
        return $dados;
    }

    $dados = foag_doc_padrao($tipo);
    if (is_file($arquivoJson)) {
        $conteudo = file_get_contents($arquivoJson);
        if ($conteudo === false) {
            throw new RuntimeException('Erro ao ler JSON original de ' . $tipo . '.');
        }
        $importado = json_decode($conteudo, true);
        if (!is_array($importado)) {
            throw new RuntimeException('JSON original de ' . $tipo . ' invalido; preservado para reparo.');
        }
        $dados = $importado;
    }
    $sql = 'INSERT IGNORE INTO foag_documentos (codigo_usuario, tipo, conteudo_json) VALUES (?, ?, ?)';
    $pdo->prepare($sql)->execute([$codigo, $tipo, foag_doc_json($dados)]);
    // Se houve insercao concorrente, prevalece sempre o registro MySQL.
    $select->execute([$codigo, $tipo]);
    $atual = $select->fetchColumn();
    $decodificado = json_decode((string)$atual, true);
    if (!is_array($decodificado)) {
        throw new RuntimeException('Nao foi possivel carregar ' . $tipo . ' do banco.');
    }
    return $decodificado;
}

function foag_doc_gravar_atomico(string $destino, string $conteudo): void
{
    $pasta = dirname($destino);
    if (!is_dir($pasta)) {
        throw new RuntimeException('Pasta JSON original nao encontrada: ' . basename($pasta));
    }
    $tmp = tempnam($pasta, '.foag_tmp_');
    if ($tmp === false) {
        throw new RuntimeException('Nao foi possivel criar arquivo temporario.');
    }
    try {
        if (file_put_contents($tmp, $conteudo, LOCK_EX) !== strlen($conteudo)) {
            throw new RuntimeException('Nao foi possivel gravar espelho JSON.');
        }
        if (!rename($tmp, $destino)) {
            throw new RuntimeException('Nao foi possivel substituir espelho JSON.');
        }
    } finally {
        if (file_exists($tmp)) { @unlink($tmp); }
    }
}

/**
 * Salva o documento no MySQL e um espelho JSON para compatibilidade.
 * O lock serializa gravacoes entre Agenda e Calendario para este documento.
 * O callback recebe o ultimo estado confirmado e devolve o proximo estado.
 */
function foag_doc_atualizar(string $codigo, string $tipo, string $arquivoJson, callable $alterar): array
{
    $codigo = foag_doc_codigo($codigo);
    $tipo = foag_doc_tipo($tipo);
    // O MySQL e a fonte oficial; espelho legado so quando a pasta existe.
    $diretorio = dirname($arquivoJson);
    $manterEspelho = is_dir($diretorio);
    // Os locks ficam fora da pasta publica, inclusive em desenvolvimento.
    $privado = getenv('FOAG_PRIVATE_DIR');
    if (!is_string($privado) || trim($privado) === '') {
        $privado = dirname(__DIR__, 3) . '/foag-private';
    }
    $lockDir = rtrim($privado, '/\\') . '/locks';
    if (!is_dir($lockDir) && !@mkdir($lockDir, 0700, true) && !is_dir($lockDir)) {
        throw new RuntimeException('Nao foi possivel criar locks privados.');
    }
    $handle = fopen($lockDir . '/' . $codigo . '_' . $tipo . '.lock', 'c');
    if ($handle === false) {
        throw new RuntimeException('Nao foi possivel abrir lock privado.');
    }
    if (!flock($handle, LOCK_EX)) {
        fclose($handle);
        throw new RuntimeException('Nao foi possivel bloquear a gravação.');
    }

    try {
        $pdo = foag_doc_pdo();
        // Caso seja o primeiro acesso, importa previamente o JSON existente.
        $atual = foag_doc_carregar($codigo, $tipo, $arquivoJson);
        $novo = $alterar($atual);
        if (!is_array($novo)) {
            throw new RuntimeException('O conteudo atualizado e invalido.');
        }
        $json = foag_doc_json($novo);
        $antes = ($manterEspelho && is_file($arquivoJson)) ? file_get_contents($arquivoJson) : null;
        if ($antes === false) {
            throw new RuntimeException('Nao foi possivel fazer copia do JSON antes de gravar.');
        }

        $pdo->beginTransaction();
        $arquivoAlterado = false;
        try {
            $sql = 'INSERT INTO foag_documentos (codigo_usuario, tipo, conteudo_json) VALUES (?, ?, ?) '
                 . 'ON DUPLICATE KEY UPDATE conteudo_json = VALUES(conteudo_json), atualizado_em = CURRENT_TIMESTAMP';
            $pdo->prepare($sql)->execute([$codigo, $tipo, $json]);
            if ($manterEspelho) {
                foag_doc_gravar_atomico($arquivoJson, $json);
                $arquivoAlterado = true;
            }
            $pdo->commit();
        } catch (Throwable $falha) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            if ($arquivoAlterado) {
                // Melhor esforco para devolver o espelho ao conteudo anterior.
                try {
                    if ($antes === null) { @unlink($arquivoJson); }
                    else { foag_doc_gravar_atomico($arquivoJson, $antes); }
                } catch (Throwable $restauracao) {
                    error_log('FOAG: falha ao restaurar JSON apos erro SQL: ' . $restauracao->getMessage());
                }
            }
            throw $falha;
        }
        return $novo;
    } finally {
        flock($handle, LOCK_UN);
        fclose($handle);
    }
}
