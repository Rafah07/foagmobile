<?php
// FOAG 8D - Curtidas e posts salvos na conta correta. Valida IDs existentes.
require __DIR__.'/api_comunidade.php';
try {
    $novo=[];
    foreach(['curtidas'=>'curtida','salvos'=>'salvo'] as $chave=>$tipo) {
        $ids=$dados[$chave]??[];
        if(!is_array($ids)||count($ids)>10000) throw new InvalidArgumentException('Lista de interacoes invalida.');
        foreach($ids as $id){
            if(!is_string($id)) continue;
            try { $id=foagComunidadeID($id); }
            catch(InvalidArgumentException $e){continue;}
            $novo[$tipo][$id]=true;
        }
    }
    $pdo->beginTransaction();
    // Serializa salvamentos simultaneos feitos pela mesma conta.
    $q=$pdo->prepare('SELECT codigo_usuario FROM usuarios WHERE codigo_usuario=? FOR UPDATE');
    $q->execute([$codigoUsuario]);
    if(!$q->fetchColumn()) throw new RuntimeException('Conta nao encontrada.');
    $todos=array_keys(($novo['curtida']??[])+($novo['salvo']??[]));
    $validos=[];
    if($todos){
        foreach(array_chunk($todos,500) as $parte){
            $q=$pdo->prepare('SELECT id FROM foag_comunidade_posts WHERE id IN ('.implode(',',array_fill(0,count($parte),'?')).')');
            $q->execute($parte);
            while($id=$q->fetchColumn())$validos[(string)$id]=true;
        }
    }
    $q=$pdo->prepare('DELETE FROM foag_comunidade_interacoes WHERE codigo_usuario=?');
    $q->execute([$codigoUsuario]);
    $ins=$pdo->prepare('INSERT INTO foag_comunidade_interacoes(codigo_usuario,tipo,pergunta_id) VALUES(?,?,?)');
    foreach($novo as $tipo=>$ids)foreach($ids as $id=>$_)if(isset($validos[$id]))$ins->execute([$codigoUsuario,$tipo,$id]);
    $pdo->commit();
    $atual=foagComunidadeInteracoes($pdo,$codigoUsuario);
    foagComunidadeTentarEspelhar($pdo,$codigoUsuario,'interacoes');
    foagComunidadeResponder(['ok'=>true,'mensagem'=>'Interacoes salvas com sucesso.','interacoes'=>$atual]);
} catch(InvalidArgumentException $e) {
    if(isset($pdo)&&$pdo->inTransaction())$pdo->rollBack();
    foagComunidadeResponder(['ok'=>false,'mensagem'=>$e->getMessage()],400);
} catch(Throwable $e) {
    if(isset($pdo)&&$pdo->inTransaction())$pdo->rollBack();
    error_log('FOAG salvar_interacao '.$e->getMessage());
    foagComunidadeResponder(['ok'=>false,'mensagem'=>'Nao foi possivel salvar interacoes.'],500);
}
