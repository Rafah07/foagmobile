<?php
/** FOAG 6D - redacao. Banco = fonte principal; redacoes.json = espelho temporario.
 * Nao inclua conexao.php diretamente no escopo do formulario (conflito de $senha).
 */
declare(strict_types=1);

function foag_red_codigo(string $codigo): string {
    if (!preg_match('/^[A-Za-z0-9]{5}$/D', $codigo)) {
        throw new RuntimeException('Sessao de usuario invalida.');
    }
    return $codigo;
}
function foag_red_pdo(): PDO {
    static $conexao = null;
    if ($conexao instanceof PDO) return $conexao;
    $conexao = (static function (): PDO {
        $private = getenv('FOAG_PRIVATE_DIR');
        if (!is_string($private) || $private === '') {
            $private = dirname(__DIR__, 3) . '/foag-private';
        }
        $arquivo = rtrim($private, '/\\') . '/conexao.php';
        if (!is_file($arquivo)) throw new RuntimeException('Conexao privada nao encontrada.');
        // Importacao isolada protege as variaveis do login/cadastro/redacao.
        return (static function (string $arquivo): PDO {
            require $arquivo;
            if (!isset($pdo) || !$pdo instanceof PDO) {
                throw new RuntimeException('PDO nao encontrado na conexao privada.');
            }
            return $pdo;
        })($arquivo);
    })();
    return $conexao;
}
function foag_red_json(array $data): string {
    return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
}
function foag_red_gravar_stream($handle, string $conteudo): void {
    if (fseek($handle,0,SEEK_SET)!==0 || !ftruncate($handle,0)) {
        throw new RuntimeException('Falha ao preparar JSON de compatibilidade.');
    }
    $offset=0; $total=strlen($conteudo);
    while($offset<$total){
        $n=fwrite($handle,substr($conteudo,$offset));
        if (!is_int($n) || $n<=0) throw new RuntimeException('Falha ao gravar JSON de compatibilidade.');
        $offset+=$n;
    }
    if (!fflush($handle)) throw new RuntimeException('Falha ao concluir JSON de compatibilidade.');
}
function foag_red_ultimo(string $codigo): ?array {
    $query=foag_red_pdo()->prepare(
        'SELECT id,modo_tema,tema,contexto_tema,titulo,texto,criado_em,atualizado_em '
        .'FROM foag_redacao_rascunhos WHERE codigo_usuario=? '
        .'ORDER BY atualizado_em DESC, criado_em DESC, id DESC LIMIT 1'
    );
    $query->execute([foag_red_codigo($codigo)]);
    $item=$query->fetch(PDO::FETCH_ASSOC);
    return is_array($item) ? $item : null;
}
/**
 * O MySQL e a fonte oficial dos rascunhos; nao depende do redacoes.json.
 * Atualizacoes sao serializadas pela linha da conta, evitando corrida de IDs.
 * O espelho legado e produzido somente se a pasta ja existir, APOS o commit,
 * em melhor esforco; erro no arquivo jamais anula um salvamento confirmado.
 */
function foag_red_salvar_rascunho(string $codigo, string $arquivo, array $entrada): array {
    $codigo=foag_red_codigo($codigo);
    $pdo=foag_red_pdo();
    $rascunhos=[];
    $pdo->beginTransaction();
    try {
        // Trava apenas a conta do estudante durante a edicao do rascunho.
        $conta=$pdo->prepare('SELECT codigo_usuario FROM usuarios WHERE codigo_usuario=? FOR UPDATE');
        $conta->execute([$codigo]);
        if ($conta->fetchColumn()===false) throw new RuntimeException('Conta nao encontrada.');

        $id=trim((string)($entrada['id']??''));
        $busca=$pdo->prepare('SELECT criado_em FROM foag_redacao_rascunhos WHERE codigo_usuario=? AND id=?');
        $busca->execute([$codigo,$id]);
        $criado=$id!=='' ? $busca->fetchColumn() : false;
        $agora=date('Y-m-d H:i:s');
        if ($criado !== false) {
            $stmt=$pdo->prepare('UPDATE foag_redacao_rascunhos SET modo_tema=?,tema=?,contexto_tema=?,titulo=?,texto=?,atualizado_em=? WHERE codigo_usuario=? AND id=?');
            $stmt->execute([$entrada['modo_tema'],$entrada['tema'],$entrada['contexto_tema'],$entrada['titulo'],$entrada['texto'],$agora,$codigo,$id]);
        } else {
            $id='RED_'.strtoupper(bin2hex(random_bytes(5)));
            $criado=$agora;
            $stmt=$pdo->prepare('INSERT INTO foag_redacao_rascunhos (codigo_usuario,id,modo_tema,tema,contexto_tema,titulo,texto,criado_em,atualizado_em) VALUES (?,?,?,?,?,?,?,?,?)');
            $stmt->execute([$codigo,$id,$entrada['modo_tema'],$entrada['tema'],$entrada['contexto_tema'],$entrada['titulo'],$entrada['texto'],$criado,$agora]);
        }
        $listar=$pdo->prepare('SELECT id,modo_tema,tema,contexto_tema,titulo,texto,criado_em,atualizado_em FROM foag_redacao_rascunhos WHERE codigo_usuario=? ORDER BY atualizado_em DESC, criado_em DESC, id DESC LIMIT 30');
        $listar->execute([$codigo]);
        $rascunhos=$listar->fetchAll(PDO::FETCH_ASSOC);
        $pdo->commit();
    } catch (Throwable $erro) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $erro;
    }

    // Nao criar pasta de estudante; arquivos antigos sao apenas compatibilidade.
    if (is_dir(dirname($arquivo)) && !is_link(dirname($arquivo))) {
        try {
            $legado=['rascunhos'=>[]];
            if (is_file($arquivo)) {
                $antigo=file_get_contents($arquivo);
                $decodificado=is_string($antigo) ? json_decode($antigo,true) : null;
                if (is_array($decodificado)) $legado=$decodificado;
            }
            $legado['rascunhos']=$rascunhos;
            $tmp=tempnam(dirname($arquivo),'.foag_red_');
            if (!is_string($tmp)) throw new RuntimeException('Temporario indisponivel.');
            try {
                $texto=foag_red_json($legado);
                if (file_put_contents($tmp,$texto,LOCK_EX)!==strlen($texto) || !rename($tmp,$arquivo)) {
                    throw new RuntimeException('Falha no espelho de Redacao.');
                }
            } finally { if (is_file($tmp)) @unlink($tmp); }
        } catch (Throwable $erroEspelho) {
            error_log('[FOAG 2C5A redacao espelho opcional] '.$erroEspelho->getMessage());
        }
    }
    return [
        'id'=>$id,'modo_tema'=>$entrada['modo_tema'],'tema'=>$entrada['tema'],
        'contexto_tema'=>$entrada['contexto_tema'],'titulo'=>$entrada['titulo'],
        'texto'=>$entrada['texto'],'criado_em'=>(string)$criado,'atualizado_em'=>$agora
    ];
}
/** Historico imutavel de cada correcao, sem gastar outra chamada a IA. */
function foag_red_salvar_correcao(string $codigo, array $entrada, array $correcao): string {
    $codigo=foag_red_codigo($codigo);
    $pdo=foag_red_pdo();
    $rascunho=trim((string)($entrada['id']??''));
    if ($rascunho !== '') {
        $check=$pdo->prepare('SELECT 1 FROM foag_redacao_rascunhos WHERE codigo_usuario=? AND id=?');
        $check->execute([$codigo,$rascunho]);
        if (!$check->fetchColumn()) $rascunho=null;
    } else $rascunho=null;
    $nota=(int)($correcao['nota_total']??0);
    if ($nota<0 || $nota>1000) throw new RuntimeException('Nota de correcao invalida.');
    $id=bin2hex(random_bytes(16));
    $query=$pdo->prepare('INSERT INTO foag_redacao_correcoes (id,codigo_usuario,rascunho_id,tema,titulo,texto,nota_total,correcao_json) VALUES (?,?,?,?,?,?,?,?)');
    $query->execute([$id,$codigo,$rascunho,$entrada['tema'],$entrada['titulo'],$entrada['texto'],$nota,foag_red_json($correcao)]);
    return $id;
}
