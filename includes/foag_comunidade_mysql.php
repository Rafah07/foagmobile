<?php
/** FOAG - Comunidade MySQL 8D. Banco = fonte oficial; JSON = espelho temporario. */
declare(strict_types=1);

function foagComunidadePDO(): PDO {
    static $conexao = null;
    if ($conexao instanceof PDO) return $conexao;
    $conexao = (static function (): PDO {
        require 'C:/xampp/foag-private/conexao.php';
        if (!isset($pdo) || !($pdo instanceof PDO)) throw new RuntimeException('Conexao PDO nao encontrada.');
        return $pdo;
    })();
    return $conexao;
}

function foagComunidadeCodigo(string $codigo): string {
    if (!preg_match('/^[A-Za-z0-9]{5}$/D', $codigo)) throw new InvalidArgumentException('Conta invalida.');
    return $codigo;
}
function foagComunidadeID(string $id): string {
    $id = trim($id);
    if ($id === '' || strlen($id) > 64 || !preg_match('/^[a-zA-Z0-9_-]+$/D', $id)) {
        throw new InvalidArgumentException('Identificador de publicacao invalido.');
    }
    return $id;
}
function foagComunidadeNovoID(): string {
    return (string) round(microtime(true) * 1000) . '_' . bin2hex(random_bytes(8));
}
function foagComunidadeData(string $iso): string {
    $time = strtotime($iso);
    return $time === false ? gmdate('Y-m-d H:i:s') : gmdate('Y-m-d H:i:s', $time);
}
function foagComunidadeCensurar(string $texto, array $palavras): string {
    $resultado = trim($texto);
    usort($palavras, fn($a,$b)=>mb_strlen((string)$b)<=>mb_strlen((string)$a));
    foreach ($palavras as $palavra) {
        $palavra = trim((string)$palavra);
        if ($palavra === '') continue;
        $resultado = preg_replace_callback('/(?<![\p{L}\p{N}])'.preg_quote($palavra,'/').'(?![\p{L}\p{N}])/iu',
            static fn($m)=>str_repeat('*',mb_strlen($m[0])), $resultado);
    }
    return $resultado;
}
function foagComunidadePalavras(): array {
    $p = require dirname(__DIR__).'/comunidade/palavram.php';
    return is_array($p)?$p:[];
}
function foagComunidadeResponder(array $body, int $http=200): void {
    http_response_code($http);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($body, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    exit;
}
function foagComunidadePerguntas(PDO $pdo, ?string $codigo = null): array {
    $query = 'SELECT id, codigo_usuario, autor, texto, materia, sticker_id, data_iso FROM foag_comunidade_posts';
    $params = [];
    if ($codigo !== null) { $query .= ' WHERE codigo_usuario=?'; $params[] = foagComunidadeCodigo($codigo); }
    $query .= ' ORDER BY criado_em DESC, id DESC';
    $stmt=$pdo->prepare($query);$stmt->execute($params);
    $posts=[];
    while($p=$stmt->fetch(PDO::FETCH_ASSOC)) {
        $id=(string)$p['id'];
        $posts[$id]=[
            'id'=>$id,'usuario_id'=>(string)$p['codigo_usuario'],
            'autor'=>(string)$p['autor'],'texto'=>(string)$p['texto'],
            'materia'=>(string)$p['materia'],'data'=>(string)$p['data_iso'],
            'sticker_id'=>$p['sticker_id'], 'respostas'=>[]
        ];
    }
    if (!$posts) return [];
    // Evita IN com lista potencialmente enorme e garante filtro de dono quando informado.
    $sql='SELECT r.id,r.pergunta_id,r.codigo_usuario,r.autor,r.texto,r.sticker_id,r.data_iso
          FROM foag_comunidade_respostas r INNER JOIN foag_comunidade_posts p ON p.id=r.pergunta_id';
    $params=[];
    if ($codigo !== null) { $sql.=' WHERE p.codigo_usuario=?'; $params[]=$codigo; }
    $sql.=' ORDER BY r.criado_em ASC, r.id ASC';
    $q=$pdo->prepare($sql);$q->execute($params);
    while ($r=$q->fetch(PDO::FETCH_ASSOC)) {
        $id=(string)$r['pergunta_id'];
        if (!isset($posts[$id])) continue;
        $posts[$id]['respostas'][]=[
            'id'=>(string)$r['id'], 'usuario_id'=>$r['codigo_usuario'],
            'autor'=>(string)$r['autor'],'texto'=>(string)$r['texto'],
            'data'=>(string)$r['data_iso'], 'sticker_id'=>$r['sticker_id']
        ];
    }
    return array_values($posts);
}
function foagComunidadeInteracoes(PDO $pdo, string $codigo): array {
    $q=$pdo->prepare('SELECT tipo,pergunta_id FROM foag_comunidade_interacoes WHERE codigo_usuario=? ORDER BY criado_em ASC');
    $q->execute([foagComunidadeCodigo($codigo)]);
    $result=['curtidas'=>[], 'salvos'=>[]];
    while($r=$q->fetch(PDO::FETCH_ASSOC)) {
        if($r['tipo']==='curtida') $result['curtidas'][]=$r['pergunta_id'];
        elseif($r['tipo']==='salvo') $result['salvos'][]=$r['pergunta_id'];
    }
    return $result;
}
function foagComunidadeEspelharChat(PDO $pdo, string $codigo): void {
    // Chama com lock de arquivo envolvendo consulta, para evitar snapshots antigos.
    foagComunidadeEspelharAtual($pdo,$codigo,'chat.json', fn()=>['perguntas'=>foagComunidadePerguntas($pdo,$codigo)]);
}
function foagComunidadeEspelharInteracoes(PDO $pdo, string $codigo): void {
    foagComunidadeEspelharAtual($pdo,$codigo,'interacoes.json', fn()=>foagComunidadeInteracoes($pdo,$codigo));
}
function foagComunidadeEspelharAtual(PDO $pdo,string $codigo,string $nome, callable $dados): void {
    $pasta=dirname(__DIR__).'/json/usuarios/'.foagComunidadeCodigo($codigo);
    if (!is_dir($pasta)) throw new RuntimeException('Pasta JSON nao encontrada.');
    $lock=@fopen($pasta.'/'.$nome.'.lock','c');
    if (!$lock || !flock($lock,LOCK_EX)) throw new RuntimeException('Nao foi possivel bloquear espelho.');
    try {
        $body=json_encode($dados(),JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
        $tmp=tempnam($pasta,'foagcom_');
        if($tmp===false) throw new RuntimeException('Arquivo temporario nao criado.');
        try {
            if (file_put_contents($tmp,$body,LOCK_EX)===false || !rename($tmp,$pasta.'/'.$nome)) {
                throw new RuntimeException('Falha no espelho JSON.');
            }
        } finally { if(is_file($tmp)) @unlink($tmp); }
    } finally { flock($lock,LOCK_UN);fclose($lock); }
}
function foagComunidadeTentarEspelhar(PDO $pdo, string $codigo, string $tipo): void {
    try {
        if($tipo==='chat') foagComunidadeEspelharChat($pdo,$codigo);
        else foagComunidadeEspelharInteracoes($pdo,$codigo);
    } catch (Throwable $e) {
        // O registro ja foi salvo e permanece valido no MySQL.
        error_log('FOAG Comunidade: espelho JSON pendente: '.$e->getMessage());
    }
}
