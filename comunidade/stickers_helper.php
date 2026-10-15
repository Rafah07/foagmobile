<?php
// FOAG Etapa 8D - catalogo publico, posse obrigatoriamente validada no MySQL 8B.
require_once __DIR__.'/../includes/foag_loja_mysql.php';
function foagCatalogoStickers(): array {
    $data=json_decode(@file_get_contents(__DIR__.'/../json/loja/produtos.json') ?: '{}',true);
    $itens=is_array($data['itens']??null)?$data['itens']:[];
    $resultado=[];
    foreach($itens as $item){
        if(!is_array($item)||!in_array(strtolower((string)($item['categoria']??'')),['emojis','stickers','sticker','figurinhas'],true))continue;
        $id=(string)($item['id']??'');$imagem=(string)($item['imagem']??'');
        if($id===''||$imagem==='')continue;
        if(preg_match('~^(?:javascript:|data:|//)~i',$imagem))continue;
        $resultado[$id]=['id'=>$id,'nome'=>(string)($item['nome']??'Sticker'),'imagem'=>$imagem];
    }
    return $resultado;
}
function foagStickersUsuario(string $usuario): array {
    $itens=foagLojaLer($usuario)['itens_comprados']??[];
    $catalogo=foagCatalogoStickers();
    return array_values(array_filter(array_map('strval',$itens),static fn($id)=>isset($catalogo[$id])));
}
function foagValidarSticker($id,string $usuario): ?string {
    $id=trim((string)$id);
    if($id==='')return null;
    if(!isset(foagCatalogoStickers()[$id])||!in_array($id,foagStickersUsuario($usuario),true))
        throw new InvalidArgumentException('Sticker nao comprado ou indisponivel.');
    return $id;
}
