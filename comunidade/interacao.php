<?php
// FOAG 8D - Resposta e exclusao pelo autor autenticado.
require __DIR__.'/api_comunidade.php';
$acao=trim((string)($dados['acao']??''));
try {
    $postId=foagComunidadeID((string)($dados['pergunta_id']??''));
    if($acao==='responder') {
        $texto=trim((string)($dados['texto']??''));
        $sticker=foagValidarSticker($dados['sticker_id']??'',$codigoUsuario);
        if($texto==='' && $sticker===null) foagComunidadeResponder(['ok'=>false,'mensagem'=>'Escreva uma resposta antes de enviar.'],400);
        if(mb_strlen($texto)>5000) foagComunidadeResponder(['ok'=>false,'mensagem'=>'Resposta muito longa.'],400);
        $resposta=[
            'id'=>foagComunidadeNovoID(), 'usuario_id'=>$codigoUsuario, 'autor'=>$nomeUsuario,
            'texto'=>foagComunidadeCensurar($texto,foagComunidadePalavras()),
            'sticker_id'=>$sticker,'data'=>gmdate('c')
        ];
        $pdo->beginTransaction();
        $q=$pdo->prepare('SELECT codigo_usuario FROM foag_comunidade_posts WHERE id=? FOR UPDATE');
        $q->execute([$postId]);
        $dono=$q->fetchColumn();
        if(!$dono){$pdo->rollBack();foagComunidadeResponder(['ok'=>false,'mensagem'=>'Publicacao nao encontrada.'],404);}
        $q=$pdo->prepare('INSERT INTO foag_comunidade_respostas (id,pergunta_id,codigo_usuario,autor,texto,sticker_id,data_iso,criado_em) VALUES (?,?,?,?,?,?,?,?)');
        $q->execute([$resposta['id'],$postId,$codigoUsuario,$nomeUsuario,$resposta['texto'],$sticker,$resposta['data'],foagComunidadeData($resposta['data'])]);
        $pdo->commit();
        foagComunidadeTentarEspelhar($pdo,(string)$dono,'chat');
        foagComunidadeResponder(['ok'=>true,'mensagem'=>'Resposta salva com sucesso.','resposta'=>$resposta,'pergunta_id'=>$postId,'dono_pergunta_id'=>(string)$dono]);
    }
    if($acao==='excluir_resposta') {
        $id=foagComunidadeID((string)($dados['resposta_id']??''));
        $pdo->beginTransaction();
        $q=$pdo->prepare('SELECT p.codigo_usuario FROM foag_comunidade_respostas r INNER JOIN foag_comunidade_posts p ON p.id=r.pergunta_id WHERE r.id=? AND r.pergunta_id=? FOR UPDATE');
        $q->execute([$id,$postId]);
        $dono=$q->fetchColumn();
        if(!$dono){$pdo->rollBack();foagComunidadeResponder(['ok'=>false,'mensagem'=>'Resposta nao encontrada.'],404);}
        $q=$pdo->prepare('DELETE FROM foag_comunidade_respostas WHERE id=? AND pergunta_id=? AND codigo_usuario=?');
        $q->execute([$id,$postId,$codigoUsuario]);
        if(!$q->rowCount()){$pdo->rollBack();foagComunidadeResponder(['ok'=>false,'mensagem'=>'Voce so pode excluir suas proprias respostas.'],403);}
        $pdo->commit();
        foagComunidadeTentarEspelhar($pdo,(string)$dono,'chat');
        foagComunidadeResponder(['ok'=>true,'mensagem'=>'Resposta excluida com sucesso.']);
    }
    foagComunidadeResponder(['ok'=>false,'mensagem'=>'Acao invalida.'],400);
} catch(InvalidArgumentException $e) {
    if(isset($pdo)&&$pdo->inTransaction())$pdo->rollBack();
    foagComunidadeResponder(['ok'=>false,'mensagem'=>$e->getMessage()],400);
} catch(Throwable $e) {
    if(isset($pdo)&&$pdo->inTransaction())$pdo->rollBack();
    error_log('FOAG comunidade interacao: '.$e->getMessage());
    foagComunidadeResponder(['ok'=>false,'mensagem'=>'Erro ao salvar resposta.'],500);
}
