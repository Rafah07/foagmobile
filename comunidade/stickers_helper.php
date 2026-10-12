<?php
// Catálogo e posse dos stickers da Loja, sem banco de dados.
function foagCatalogoStickers(): array {
    $data = json_decode(@file_get_contents(__DIR__ . '/../json/loja/produtos.json') ?: '{}', true);
    $itens = is_array($data['itens'] ?? null) ? $data['itens'] : [];
    $resultado = [];
    foreach ($itens as $item) {
        if (!is_array($item) || !in_array(strtolower((string)($item['categoria'] ?? '')), ['emojis', 'stickers', 'sticker', 'figurinhas'], true)) continue;
        $id = (string)($item['id'] ?? '');
        $imagem = (string)($item['imagem'] ?? '');
        if ($id === '' || $imagem === '') continue;
        // Somente arquivos/imagens do próprio site ou URLs HTTPS do catálogo.
        if (preg_match('~^(?:javascript:|data:|//)~i', $imagem)) continue;
        $resultado[$id] = ['id'=>$id, 'nome'=>(string)($item['nome'] ?? 'Sticker'), 'imagem'=>$imagem];
    }
    return $resultado;
}
function foagStickersUsuario(string $usuario): array {
    $loja = json_decode(@file_get_contents(__DIR__ . '/../json/usuarios/' . $usuario . '/loja.json') ?: '{}', true);
    return is_array($loja['itens_comprados'] ?? null) ? array_map('strval', $loja['itens_comprados']) : [];
}
function foagValidarSticker($id, string $usuario): ?string {
    $id = trim((string)$id);
    if ($id === '') return null;
    if (!isset(foagCatalogoStickers()[$id]) || !in_array($id, foagStickersUsuario($usuario), true)) {
        throw new InvalidArgumentException('Sticker não comprado ou indisponível.');
    }
    return $id;
}
