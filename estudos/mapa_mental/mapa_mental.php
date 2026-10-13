<?php
session_start();
if (empty($_SESSION['codigo_usuario'])) {
    header('Location: ../../login/index.php');
    exit;
}
if (empty($_SESSION['foag_mm_csrf'])) {
    $_SESSION['foag_mm_csrf'] = bin2hex(random_bytes(24));
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<script>try{if(localStorage.getItem('foag_calendario_menu_recolhido')==='1')document.documentElement.classList.add('foag-menu-inicial-recolhido')}catch(_){}</script>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>FOAG – Mapa mental</title>
<link rel="stylesheet" href="../../m.escuro/dark_basee.css">
<link rel="stylesheet" href="menu_cabecalho_foag.css?v=20261012-3">
<link rel="stylesheet" href="../../global/css/cursor.css">
<link rel="stylesheet" href="mapa_mental.css?v=4">
<link rel="stylesheet" href="mapa_mental_padrao.css?v=4">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
<script src="../../m.escuro/dark-mode.js"></script>
<script>window.FOAG_MM_TOKEN = <?= json_encode($_SESSION['foag_mm_csrf']) ?>;</script>
</head>
<body>
<header class="cabecalho">FOAG
  <div class="header-icons">
    <i id="icon-configuracoes" class="fa-solid fa-gear" title="Configurações" role="button" tabindex="0" aria-label="Configurações"></i>
    <i id="icon-perfil" class="fa-regular fa-user" title="Perfil" role="button" tabindex="0" aria-label="Perfil"></i>
    <i id="icon-sair" class="fa-solid fa-right-from-bracket" title="Sair" role="button" tabindex="0" aria-label="Sair"></i>
  </div>
</header>
<div class="container">
  <nav class="menu" id="menu-foag" aria-label="Menu principal">
    <button type="button" class="menu-foag-toggle" id="menu-foag-toggle" aria-label="Recolher menu" aria-expanded="true" title="Recolher menu"><i class="fa-solid fa-chevron-left" aria-hidden="true"></i></button>
    <a href="../../inicioo/inicio.php"><i class="fa-solid fa-house"></i><span class="menu-foag-label">Início</span></a>
    <a href="../estudos.php" class="active" aria-current="page"><i class="fa-solid fa-graduation-cap"></i><span class="menu-foag-label">Estudos</span></a>
    <a href="../../bloco/agenda.php"><i class="fa-solid fa-book"></i><span class="menu-foag-label">Agenda</span></a>
    <a href="../../calend/calendario.php"><i class="fa-solid fa-calendar-days"></i><span class="menu-foag-label">Calendário</span></a>
    <a href="../../notas/notas.php"><i class="fa-solid fa-check-double"></i><span class="menu-foag-label">Boletim</span></a>
    <a href="../../comunidade/comunidade.php"><i class="fa-solid fa-comments"></i><span class="menu-foag-label">Comunidade</span></a>
    <a href="../../rank/rank.php"><i class="fa-solid fa-trophy"></i><span class="menu-foag-label">Ranking</span></a>
    <a href="../../loja/loja.php"><i class="fa-solid fa-store"></i><span class="menu-foag-label">Loja</span></a>
  </nav>
  <div class="page-area">
    <main class="conteudo mm-page">
      <div class="mm-shell">
        <div class="mm-back-row"><a href="../estudos.php" class="mm-back-link"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Voltar para Estudos</a></div>
        <div class="mm-pagehead">
          <div class="mm-pagehead-leading">
            <div class="mm-heading-icon"><i class="fa-solid fa-diagram-project" aria-hidden="true"></i></div>
            <div class="mm-pagehead-text"><span class="mm-heading-eyebrow">Organização de ideias</span><h1>Mapa mental</h1><p>Crie do zero ou use a IA para organizar suas ideias. Depois, personalize livremente.</p></div>
          </div>
          <div class="mm-pagehead-actions"><button class="mm-btn mm-btn-soft" id="mm-open-library" type="button"><i class="fa-regular fa-folder-open"></i> Meus mapas</button><button class="mm-btn mm-btn-outline" id="mm-new" type="button"><i class="fa-solid fa-plus"></i> Novo mapa</button></div>
        </div>
      <section class="mm-steps" aria-label="Etapas de criação">
        <button type="button" class="mm-step active" id="mm-step-one"><span>1</span><div><strong>Começar</strong><small>Escolha o modo de criação</small></div></button>
        <div class="mm-step-line"></div>
        <button type="button" class="mm-step" id="mm-step-two" disabled><span>2</span><div><strong>Seu mapa mental</strong><small>Personalize e salve</small></div></button>
      </section>
      <div id="mm-status" role="status" aria-live="polite" class="mm-status" hidden></div>
      <section id="mm-compose" class="mm-compose mm-panel">
        <div class="mm-start-method" role="group" aria-label="Como criar seu mapa mental">
          <div class="mm-method-heading"><h2>Como deseja criar seu mapa?</h2><p>Você pode usar a IA ou montar tudo sozinho, sem enviar conteúdo para a IA.</p></div>
          <div class="mm-mode-grid">
            <button type="button" class="mm-mode-card active" id="mm-mode-ai" aria-pressed="true">
              <span class="mm-mode-icon"><i class="fa-solid fa-wand-magic-sparkles"></i></span>
              <span class="mm-mode-text"><strong>Gerar com IA</strong><small>Escreva o que sabe e deixe a IA organizar os tópicos.</small></span>
              <i class="fa-solid fa-circle-check mm-mode-check" aria-hidden="true"></i>
            </button>
            <button type="button" class="mm-mode-card" id="mm-mode-manual" aria-pressed="false">
              <span class="mm-mode-icon"><i class="fa-solid fa-pen-ruler"></i></span>
              <span class="mm-mode-text"><strong>Criar do zero</strong><small>Comece com um tema central e adicione os ramos manualmente.</small></span>
              <i class="fa-solid fa-circle-check mm-mode-check" aria-hidden="true"></i>
            </button>
          </div>
        </div>
        <div class="mm-section-title"><div class="mm-round-icon"><i class="fa-solid fa-pen-to-square"></i></div><div><h2 id="mm-compose-heading">Conte sobre o que você quer estudar</h2><p id="mm-compose-help">A IA vai organizar os conceitos escritos por você.</p></div></div>
        <div class="mm-field"><label for="mm-topic">Tema central <span class="mm-required" id="mm-topic-required">*</span></label><input id="mm-topic" maxlength="120" autocomplete="off" placeholder="Ex.: Segunda Guerra Mundial, fotossíntese, equações..." required></div>
        <div class="mm-field mm-ai-only" id="mm-knowledge-area"><label for="mm-knowledge">Seus conhecimentos <span class="mm-required">*</span></label><textarea id="mm-knowledge" rows="10" minlength="40" maxlength="12000" placeholder="Escreva tudo o que você lembra sobre o assunto: conceitos, características, exemplos, causas, consequências, relações entre ideias... Não precisa estar organizado.&#10;&#10;A IA vai transformar seu texto em um mapa mental."></textarea><div class="mm-field-foot"><span><i class="fa-solid fa-circle-info"></i> Quanto mais específico o texto, mais fiel será o mapa.</span><span id="mm-counter">0 / 12.000</span></div></div>
        <div class="mm-divider"></div>
        <div class="mm-section-title mm-section-title-sm"><div class="mm-round-icon"><i class="fa-solid fa-sliders"></i></div><div><h2>Como você quer organizar?</h2><p>Escolha um formato. Depois você pode mover e editar os tópicos.</p></div></div>
        <div class="mm-label">Estrutura do mapa</div>
        <div class="mm-layout-options" role="radiogroup" aria-label="Estrutura do mapa">
          <label class="mm-layout-option selected"><input type="radio" name="mm-layout" value="cascade" checked><span class="mm-layout-icon"><i class="fa-solid fa-sitemap"></i></span><strong>Em cascata</strong><small>Do tema para os subtópicos</small><i class="fa-solid fa-circle-check mm-choice-check"></i></label>
          <label class="mm-layout-option"><input type="radio" name="mm-layout" value="radial"><span class="mm-layout-icon"><i class="fa-solid fa-circle-nodes"></i></span><strong>Radial</strong><small>Ideias ao redor do centro</small><i class="fa-solid fa-circle-check mm-choice-check"></i></label>
          <label class="mm-layout-option"><input type="radio" name="mm-layout" value="horizontal"><span class="mm-layout-icon"><i class="fa-solid fa-code-branch"></i></span><strong>Horizontal</strong><small>Da esquerda para a direita</small><i class="fa-solid fa-circle-check mm-choice-check"></i></label>
        </div>
        <div class="mm-config-grid">
          <div class="mm-field mm-ai-only"><label for="mm-depth">Nível de detalhes</label><select id="mm-depth"><option value="simple">Essencial — palavras-chave</option><option value="balanced" selected>Equilibrado — conceitos e explicações</option><option value="deep">Aprofundado — mais subtópicos</option></select></div>
          <div class="mm-field mm-ai-only"><label for="mm-branches">Ramos principais</label><select id="mm-branches"><option value="3">3 ramos</option><option value="4">4 ramos</option><option value="5" selected>5 ramos</option><option value="6">6 ramos</option><option value="7">7 ramos</option><option value="8">8 ramos</option></select></div>
          <div class="mm-field"><label for="mm-palette">Cores do mapa</label><select id="mm-palette"><option value="blue" selected>Azul FOAG</option><option value="multi">Colorido por ramo</option><option value="pastel">Tons suaves</option></select></div>
          <div class="mm-field mm-ai-only"><label for="mm-include">Conteúdo</label><select id="mm-include"><option value="only" selected>Somente minhas informações</option><option value="complement">Complementar explicações com IA</option></select></div>
        </div>
        <div class="mm-compose-bottom"><div class="mm-ai-info"><i class="fa-solid fa-shield-halved"></i><span id="mm-compose-note">O texto enviado será processado pela IA para montar seu mapa. Revise as informações geradas.</span></div><button class="mm-btn mm-btn-primary mm-generate" id="mm-generate" type="button"><i class="fa-solid fa-wand-magic-sparkles"></i> Gerar mapa com IA <i class="fa-solid fa-arrow-right"></i></button></div>
      </section>
      <section id="mm-editor" class="mm-editor" hidden>
        <div class="mm-editor-top mm-panel"><div><span class="mm-eyebrow"><i class="fa-solid fa-circle-check"></i> <span id="mm-origin-label">MAPA MENTAL</span></span><h2 id="mm-editor-title">Seu mapa</h2><p id="mm-editor-help">Arraste os tópicos para reorganizar. Clique em um bloco para editá-lo.</p></div><div class="mm-editor-actions"><button class="mm-btn mm-btn-outline" type="button" id="mm-back"><i class="fa-solid fa-arrow-left"></i> Configurações</button><button class="mm-btn mm-btn-primary" type="button" id="mm-save"><i class="fa-regular fa-floppy-disk"></i> Salvar mapa</button></div></div>
        <div class="mm-workspace mm-panel"><div class="mm-toolbar"><div class="mm-toolbar-group"><button class="mm-icon-btn" id="mm-zoom-out" type="button" aria-label="Diminuir zoom" title="Diminuir zoom"><i class="fa-solid fa-minus"></i></button><span id="mm-zoom-label">100%</span><button class="mm-icon-btn" id="mm-zoom-in" type="button" aria-label="Aumentar zoom" title="Aumentar zoom"><i class="fa-solid fa-plus"></i></button><button class="mm-icon-btn" id="mm-fit" type="button" title="Enquadrar mapa" aria-label="Enquadrar mapa"><i class="fa-solid fa-expand"></i></button></div><div class="mm-toolbar-group"><button class="mm-btn mm-btn-light" type="button" id="mm-arrange"><i class="fa-solid fa-wand-magic"></i> Organizar</button><button class="mm-btn mm-btn-light" type="button" id="mm-add-root"><i class="fa-solid fa-plus"></i> Novo ramo</button><button class="mm-btn mm-btn-light" type="button" id="mm-undo" disabled><i class="fa-solid fa-rotate-left"></i> Desfazer</button><button class="mm-btn mm-btn-light" type="button" id="mm-export"><i class="fa-solid fa-image"></i> PNG</button></div></div>
          <div class="mm-canvas" id="mm-canvas" tabindex="0" aria-label="Editor de mapa mental: clique para editar ou arraste os tópicos">
            <div class="mm-stage" id="mm-stage"><svg class="mm-links" id="mm-links" aria-hidden="true"></svg><div class="mm-nodes" id="mm-nodes"></div></div>
            <div class="mm-canvas-help"><i class="fa-solid fa-computer-mouse"></i> Arraste os blocos • Arraste o fundo para navegar • Duplo clique para editar</div>
          </div>
        </div>
        <div class="mm-editor-note"><i class="fa-solid fa-lightbulb"></i> Para editar, selecione um tópico. É possível modificar o texto, adicionar ramificações, excluir blocos ou mover tudo livremente.</div>
      </section>
      </div><!-- /mm-shell -->
    </main>
    <footer class="footer"><div class="footer-content"><div class="footer-left"><span class="footer-brand">FOAG</span><nav class="footer-links"><a href="../../sobre/sobre.php">Sobre</a><a href="../../contato/contato.php">Contato</a><a href="../../privacidade/privacidade.php">Privacidade</a></nav></div><span class="footer-copy">© <?= date('Y') ?> FOAG</span></div></footer>
  </div>
</div>
<div class="mm-overlay" id="mm-node-overlay" hidden><div class="mm-dialog" role="dialog" aria-modal="true" aria-labelledby="mm-dialog-title"><div class="mm-dialog-head"><h3 id="mm-dialog-title">Editar tópico</h3><button class="mm-icon-btn" id="mm-node-close" type="button" aria-label="Fechar"><i class="fa-solid fa-xmark"></i></button></div><div class="mm-field"><label for="mm-node-title">Título</label><input id="mm-node-title" maxlength="100"></div><div class="mm-field"><label for="mm-node-detail">Detalhes (opcional)</label><textarea id="mm-node-detail" maxlength="350" rows="4"></textarea></div><div class="mm-dialog-actions"><button class="mm-btn mm-btn-danger" id="mm-node-delete" type="button"><i class="fa-regular fa-trash-can"></i> Excluir</button><button class="mm-btn mm-btn-outline" id="mm-node-add" type="button"><i class="fa-solid fa-plus"></i> Subtópico</button><button class="mm-btn mm-btn-primary" id="mm-node-apply" type="button">Concluir</button></div></div></div>
<div class="mm-overlay" id="mm-library-overlay" hidden><div class="mm-dialog mm-library-dialog" role="dialog" aria-modal="true" aria-labelledby="mm-library-heading"><div class="mm-dialog-head"><div><h3 id="mm-library-heading">Meus mapas mentais</h3><p>Continue de onde parou.</p></div><button class="mm-icon-btn" type="button" id="mm-library-close" aria-label="Fechar"><i class="fa-solid fa-xmark"></i></button></div><div id="mm-library-list" class="mm-library-list"></div></div></div>
<script src="../../global/js/cursor.js?v=<?= time() ?>"></script>
<script defer src="mapa_mental.js?v=3"></script>
<script src="../../configuracoes/aparencia.js?v=5"></script>
<script src="../../configuracoes/acessibilidade.js?v=25" defer></script>
<script>
document.addEventListener('DOMContentLoaded',()=>{
 const menu=document.getElementById('menu-foag'),toggle=document.getElementById('menu-foag-toggle');
 if(menu&&toggle){const key='foag_calendario_menu_recolhido';const set=(value)=>{menu.classList.toggle('menu-foag-recolhido',value);toggle.setAttribute('aria-expanded',String(!value));toggle.setAttribute('aria-label',value?'Expandir menu':'Recolher menu');toggle.title=value?'Expandir menu':'Recolher menu';const i=toggle.querySelector('i');if(i)i.className=value?'fa-solid fa-chevron-right':'fa-solid fa-chevron-left'};set(document.documentElement.classList.contains('foag-menu-inicial-recolhido'));document.documentElement.classList.remove('foag-menu-inicial-recolhido');toggle.addEventListener('click',()=>{const v=!menu.classList.contains('menu-foag-recolhido');set(v);try{localStorage.setItem(key,v?'1':'0')}catch(_){}})}
 const bindings=[['icon-perfil','../../perfil/perfil.php'],['icon-configuracoes','../../configuracoes/configuracoes.php']];bindings.forEach(([id,url])=>{const el=document.getElementById(id);if(el){const go=()=>{location.href=url};el.addEventListener('click',go);el.addEventListener('keydown',e=>{if(e.key==='Enter'||e.key===' '){e.preventDefault();go()}})}});
 const exit=document.getElementById('icon-sair');if(exit){const go=()=>{if(confirm('Deseja sair da sua conta?'))location.href='../../login/logout.php'};exit.addEventListener('click',go);exit.addEventListener('keydown',e=>{if(e.key==='Enter'||e.key===' '){e.preventDefault();go()}})}
});
</script>
</body>
</html>
