<?php
/**
 * FOAG - Armazenamento MySQL da Agenda, Calendario e Horario.
 * 1 registro por usuario/tipo, estrutura JSON preservada nesta fase.
 * Nenhum arquivo JSON individual e consultado ou gravado.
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

/** Consulta MySQL; registro ausente e inicializado com padrao seguro. */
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

    // A migracao historica foi concluida: sem registro SQL, iniciar vazio.
    $dados = foag_doc_padrao($tipo);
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

/**
 * Salva o documento exclusivamente no MySQL.
 * O lock serializa gravacoes entre Agenda e Calendario para este documento.
 * O callback recebe o ultimo estado confirmado e devolve o proximo estado.
 */
function foag_doc_atualizar(string $codigo, string $tipo, string $arquivoJson, callable $alterar): array
{
    $codigo = foag_doc_codigo($codigo);
    $tipo = foag_doc_tipo($tipo);
    // JSON de usuario desativado: a persistencia e exclusivamente MySQL.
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
        // O salvamento confirmado no MySQL nunca deve depender do espelho JSON.
        $pdo->beginTransaction();
        try {
            $sql = 'INSERT INTO foag_documentos (codigo_usuario, tipo, conteudo_json) VALUES (?, ?, ?) '
                 . 'ON DUPLICATE KEY UPDATE conteudo_json = VALUES(conteudo_json), atualizado_em = CURRENT_TIMESTAMP';
            $pdo->prepare($sql)->execute([$codigo, $tipo, $json]);
            $pdo->commit();
        } catch (Throwable $falha) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            throw $falha;
        }
        return $novo;
    } finally {
        flock($handle, LOCK_UN);
        fclose($handle);
    }
}
