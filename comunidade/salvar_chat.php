<?php
// FOAG 8D - Criacao/exclusao de perguntas no banco, nao sobrescreve respostas.
require __DIR__.'/api_comunidade.php';
$acao=trim((string)($dados['acao']??''));
try {
    if($acao==='criar_pergunta') {
        $texto=trim((string)($dados['texto']??''));
        $materia=mb_substr(trim((string)($dados['materia']??'Geral')),0,80);
        if($materia==='')$materia='Geral';
        $sticker=foagValidarSticker($dados['sticker_id']??'',$codigoUsuario);
        if(mb_strlen($texto)<5 && $sticker===null) foagComunidadeResponder(['ok'=>false,'mensagem'=>'A pergunta precisa ter ao menos 5 caracteres.'],400);
        if(mb_strlen($texto)>5000) foagComunidadeResponder(['ok'=>false,'mensagem'=>'Pergunta muito longa.'],400);
        $pergunta=[
            'id'=>foagComunidadeNovoID(),'usuario_id'=>$codigoUsuario,'autor'=>$nomeUsuario,
            'texto'=>foagComunidadeCensurar($texto,foagComunidadePalavras()),
            'materia'=>$materia,'sticker_id'=>$sticker,'data'=>gmdate('c'),'respostas'=>[]
        ];
        $q=$pdo->prepare('INSERT INTO foag_comunidade_posts (id,codigo_usuario,autor,texto,materia,sticker_id,data_iso,criado_em) VALUES (?,?,?,?,?,?,?,?)');
        $q->execute([$pergunta['id'],$codigoUsuario,$nomeUsuario,$pergunta['texto'],$materia,$sticker,$pergunta['data'],foagComunidadeData($pergunta['data'])]);
        foagComunidadeTentarEspelhar($pdo,$codigoUsuario,'chat');
        foagComunidadeResponder(['ok'=>true,'mensagem'=>'Pergunta publicada com sucesso.','pergunta'=>$pergunta]);
    }
    if($acao==='excluir_pergunta') {
        $id=foagComunidadeID((string)($dados['pergunta_id']??''));
        // Autoria validada no WHERE, inclui remocao de respostas e interacoes por FK.
        $q=$pdo->prepare('DELETE FROM foag_comunidade_posts WHERE id=? AND codigo_usuario=?');
        $q->execute([$id,$codigoUsuario]);
        if(!$q->rowCount()) foagComunidadeResponder(['ok'=>false,'mensagem'=>'Publicacao nao encontrada ou sem permissao.'],404);
        foagComunidadeTentarEspelhar($pdo,$codigoUsuario,'chat');
        foagComunidadeResponder(['ok'=>true,'mensagem'=>'Pergunta excluida com sucesso.']);
    }
    // Modo antigo que sobrescrevia todas as perguntas foi desativado para evitar perdas.
    foagComunidadeResponder(['ok'=>false,'mensagem'=>'Acao nao suportada. Atualize a pagina.'],400);
} catch(InvalidArgumentException $e) {
    foagComunidadeResponder(['ok'=>false,'mensagem'=>$e->getMessage()],400);
} catch(Throwable $e) {
    error_log('FOAG comunidade salvar_chat: '.$e->getMessage());
    foagComunidadeResponder(['ok'=>false,'mensagem'=>'Nao foi possivel salvar a publicacao.'],500);
}
