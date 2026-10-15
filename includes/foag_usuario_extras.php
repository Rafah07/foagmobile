<?php
/** FOAG 2C.4: preferencias de usuario/insignias. Dados MySQL com importacao unica do JSON legado. */
declare(strict_types=1);
require_once __DIR__ . '/../perfil/mysql_perfil.php';

function foagExtraCodigo(string $codigo): string {
    if (!preg_match('/^[A-Z0-9]{5}$/D', $codigo)) throw new InvalidArgumentException('Codigo invalido.');
    return $codigo;
}
function foagExtraTipo(string $tipo): string {
    if (!in_array($tipo, ['insignias','primeiro_acesso','inicio'], true)) throw new InvalidArgumentException('Tipo invalido.');
    return $tipo;
}
function foagExtraJson(array $dados): string {
    return json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
}
function foagExtraCarregar(PDO $pdo, string $codigo, string $tipo, string $legacy, array $padrao): array {
    $codigo=foagExtraCodigo($codigo); $tipo=foagExtraTipo($tipo);
    $q=$pdo->prepare('SELECT conteudo_json FROM foag_usuario_extras WHERE codigo_usuario=? AND tipo=?');
    $q->execute([$codigo,$tipo]); $raw=$q->fetchColumn();
    if ($raw !== false) {
        $dados=json_decode((string)$raw,true,512,JSON_THROW_ON_ERROR);
        if (!is_array($dados)) throw new RuntimeException('Registro extra invalido no MySQL.');
        return $dados;
    }
    $dados=$padrao;
    if (is_file($legacy)) {
        $bytes=file_get_contents($legacy);
        if ($bytes===false) throw new RuntimeException('Nao foi possivel importar dado legado.');
        $antigo=json_decode($bytes,true,512,JSON_THROW_ON_ERROR);
        if (!is_array($antigo)) throw new RuntimeException('Dado legado invalido: nao importado.');
        $dados=$antigo;
    }
    $pdo->prepare('INSERT IGNORE INTO foag_usuario_extras (codigo_usuario,tipo,conteudo_json) VALUES (?,?,?)')
       ->execute([$codigo,$tipo,foagExtraJson($dados)]);
    $q->execute([$codigo,$tipo]);
    $real=$q->fetchColumn();
    if ($real===false) throw new RuntimeException('Falha ao buscar dados extras.');
    $res=json_decode((string)$real,true,512,JSON_THROW_ON_ERROR);
    if (!is_array($res)) throw new RuntimeException('Dados extras invalidos.');
    return $res;
}
function foagExtraAtualizar(PDO $pdo,string $codigo,string $tipo,string $legacy,array $padrao,callable $fn): array {
    foagExtraCarregar($pdo,$codigo,$tipo,$legacy,$padrao);
    $pdo->beginTransaction();
    try {
        $q=$pdo->prepare('SELECT conteudo_json FROM foag_usuario_extras WHERE codigo_usuario=? AND tipo=? FOR UPDATE');
        $q->execute([$codigo,$tipo]); $raw=$q->fetchColumn();
        if ($raw===false) throw new RuntimeException('Registro extra desapareceu.');
        $antes=json_decode((string)$raw,true,512,JSON_THROW_ON_ERROR);
        if (!is_array($antes)) throw new RuntimeException('Extra invalido.');
        $depois=$fn($antes);
        if (!is_array($depois)) throw new RuntimeException('Alteracao extra invalida.');
        if ($depois!==$antes) {
           $pdo->prepare('UPDATE foag_usuario_extras SET conteudo_json=?, atualizado_em=CURRENT_TIMESTAMP WHERE codigo_usuario=? AND tipo=?')
               ->execute([foagExtraJson($depois),$codigo,$tipo]);
        }
        $pdo->commit();return $depois;
    } catch (Throwable $e) {if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
function foagExtraPrimeiraVisita(PDO $pdo,string $codigo,string $arquivoAntigo): bool {
    $codigo=foagExtraCodigo($codigo);
    $q=$pdo->prepare("SELECT conteudo_json FROM foag_usuario_extras WHERE codigo_usuario=? AND tipo='primeiro_acesso'");
    $q->execute([$codigo]);
    if ($q->fetchColumn()!==false) return false;
    $jaVisitou=is_file($arquivoAntigo);
    $marcador=['primeiro_acesso_em'=>date('Y-m-d H:i:s'),'origem'=>'mysql'];
    $insert=$pdo->prepare("INSERT IGNORE INTO foag_usuario_extras (codigo_usuario,tipo,conteudo_json) VALUES (?,'primeiro_acesso',?)");
    $insert->execute([$codigo,foagExtraJson($marcador)]);
    return $insert->rowCount()===1 && !$jaVisitou;
}
