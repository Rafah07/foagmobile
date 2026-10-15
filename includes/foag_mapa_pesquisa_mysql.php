<?php
/** FOAG Etapa 2C.2B — mapas mentais e pesquisas: MySQL unico armazenamento.
 * IMPORTANTE: conexao.php e incluido em escopo isolado para nao sobrescrever $senha.
 */
declare(strict_types=1);

function foag6e_pdo(): PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;
    $pdo = (static function (): PDO {
        $private = getenv('FOAG_PRIVATE_DIR');
        if (!is_string($private) || trim($private)==='') $private = dirname(__DIR__, 3) . '/foag-private';
        $file = rtrim($private, '/\\') . '/conexao.php';
        if (!is_file($file)) throw new RuntimeException('Arquivo privado de conexao nao encontrado.');
        return (static function (string $file): PDO {
            require $file;
            if (!isset($pdo) || !($pdo instanceof PDO)) throw new RuntimeException('Conexao PDO nao disponivel.');
            return $pdo;
        })($file);
    })();
    return $pdo;
}
function foag6e_codigo(string $codigo): string {
    if (!preg_match('/^[A-Za-z0-9]{5}$/D', $codigo)) throw new RuntimeException('Codigo de usuario invalido.');
    return $codigo;
}
function foag6e_tipo(string $tipo): string {
    if (!in_array($tipo, ['mapas', 'pesquisas'], true)) throw new InvalidArgumentException('Tipo invalido.');
    return $tipo;
}
function foag6e_tabela(string $tipo): string {
    return foag6e_tipo($tipo) === 'mapas' ? 'foag_mapas_mentais' : 'foag_pesquisas';
}
function foag6e_encode($value): string {
    return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRETTY_PRINT);
}
function foag6e_data_sql(string $iso): string {
    $timestamp = strtotime($iso);
    if ($timestamp === false) throw new RuntimeException('Data invalida no registro.');
    return gmdate('Y-m-d H:i:s', $timestamp);
}
/** Consulta SEMPRE filtrada pela conta logada. */
function foag6e_listar(string $tipo, string $codigo, ?PDO $pdo = null): array {
    $tipo=foag6e_tipo($tipo); $codigo=foag6e_codigo($codigo); $pdo=$pdo ?? foag6e_pdo();
    $tabela=foag6e_tabela($tipo);
    $ordenacao=$tipo==='mapas' ? 'atualizado_em DESC, id DESC' : 'criado_em ASC, id ASC';
    $stmt=$pdo->prepare("SELECT dados_json FROM $tabela WHERE codigo_usuario=? ORDER BY $ordenacao");
    $stmt->execute([$codigo]); $items=[];
    foreach ($stmt as $row) {
        $item=json_decode((string)$row['dados_json'], true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($item)) throw new RuntimeException('Registro do banco invalido.');
        $items[]=$item;
    }
    return $items;
}
function foag6e_um(string $tipo,string $codigo,string $id): ?array {
    $tabela=foag6e_tabela($tipo); $codigo=foag6e_codigo($codigo);
    $stmt=foag6e_pdo()->prepare("SELECT dados_json FROM $tabela WHERE codigo_usuario=? AND id=?");
    $stmt->execute([$codigo,$id]); $data=$stmt->fetchColumn();
    if ($data === false) return null;
    $item=json_decode((string)$data,true,512,JSON_THROW_ON_ERROR);
    if (!is_array($item)) throw new RuntimeException('Registro invalido.');
    return $item;
}
/**
 * Etapa 2C.2B: os JSON de mapas e pesquisas nao sao mais necessarios.
 * Conservamos o parametro $arquivo para manter chamadas antigas compativeis;
 * ele NUNCA e lido, aberto, criado ou modificado.
 *
 * A linha do usuario e travada durante a transacao, serializando escritas
 * concorrentes deste usuario para mapas/pesquisas. O banco faz COMMIT ou
 * ROLLBACK de toda a operacao, sem depender de gravacao em disco.
 */
function foag6e_alterar(string $tipo,string $codigo,string $arquivo, callable $operacao) {
    $tipo=foag6e_tipo($tipo); $codigo=foag6e_codigo($codigo);
    $pdo=foag6e_pdo();
    try {
        $pdo->beginTransaction();
        $lock=$pdo->prepare('SELECT codigo_usuario FROM usuarios WHERE codigo_usuario=? FOR UPDATE');
        $lock->execute([$codigo]);
        if ($lock->fetchColumn()===false) throw new RuntimeException('Conta de usuario inexistente.');
        $resultado=$operacao($pdo);
        $pdo->commit();
        return $resultado;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}
function foag6e_salvar_mapa(string $codigo,string $arquivo,array $map): array {
    return foag6e_alterar('mapas',$codigo,$arquivo,static function(PDO $pdo) use($codigo,$map): array {
        $id=(string)$map['id'];
        $get=$pdo->prepare('SELECT dados_json FROM foag_mapas_mentais WHERE codigo_usuario=? AND id=? FOR UPDATE');
        $get->execute([$codigo,$id]); $found=$get->fetchColumn();
        if ($found===false) {
            $ct=$pdo->prepare('SELECT COUNT(*) FROM foag_mapas_mentais WHERE codigo_usuario=?');
            $ct->execute([$codigo]);
            if ((int)$ct->fetchColumn()>=50) throw new DomainException('Limite de 50 mapas atingido. Exclua um mapa antigo.');
        }
        $now=gmdate('c');
        if ($found!==false) {
            $old=json_decode((string)$found,true,512,JSON_THROW_ON_ERROR);
            $map['created_at']=(string)($old['created_at'] ?? $now);
        } else $map['created_at']=$now;
        $map['updated_at']=$now;
        $stmt=$pdo->prepare('INSERT INTO foag_mapas_mentais (codigo_usuario,id,titulo,dados_json,criado_em,atualizado_em) VALUES (?,?,?,?,?,?) ON DUPLICATE KEY UPDATE titulo=VALUES(titulo),dados_json=VALUES(dados_json),atualizado_em=VALUES(atualizado_em)');
        $stmt->execute([$codigo,$id,(string)$map['title'],foag6e_encode($map),foag6e_data_sql($map['created_at']),foag6e_data_sql($now)]);
        return ['id'=>$id,'updated_at'=>$now];
    });
}
function foag6e_excluir(string $tipo,string $codigo,string $arquivo,string $id): bool {
    return foag6e_alterar($tipo,$codigo,$arquivo,static function(PDO $pdo)use($tipo,$codigo,$id):bool{
        $tabela=foag6e_tabela($tipo);
        $stmt=$pdo->prepare("DELETE FROM $tabela WHERE codigo_usuario=? AND id=?");
        $stmt->execute([$codigo,$id]);
        return $stmt->rowCount()>0;
    });
}
function foag6e_salvar_pesquisa(string $codigo,string $arquivo,array $pesquisa): void {
    foag6e_alterar('pesquisas',$codigo,$arquivo,static function(PDO $pdo)use($codigo,$pesquisa): void {
        $stmt=$pdo->prepare('INSERT INTO foag_pesquisas (codigo_usuario,id,tema,dados_json,criado_em) VALUES (?,?,?,?,?)');
        $stmt->execute([$codigo,(string)$pesquisa['id'],(string)$pesquisa['topic'],foag6e_encode($pesquisa),foag6e_data_sql((string)$pesquisa['created_at'])]);
        // O historico antigo mantinha as ultimas 20 pesquisas.
        $ids=$pdo->prepare('SELECT id FROM foag_pesquisas WHERE codigo_usuario=? ORDER BY criado_em DESC,id DESC');
        $ids->execute([$codigo]);$all=$ids->fetchAll(PDO::FETCH_COLUMN);
        if (count($all)>20) {
            $rm=$pdo->prepare('DELETE FROM foag_pesquisas WHERE codigo_usuario=? AND id=?');
            foreach(array_slice($all,20) as $id) $rm->execute([$codigo,$id]);
        }
    });
}
