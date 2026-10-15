<?php
session_start();
if (empty($_SESSION['codigo_usuario'])) { header('Location: ../../login/index.php'); exit; }
if (empty($_SESSION['foag_research_csrf'])) $_SESSION['foag_research_csrf'] = bin2hex(random_bytes(24));
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<script>try{if(localStorage.getItem('foag_calendario_menu_recolhido')==='1')document.documentElement.classList.add('foag-menu-inicial-recolhido')}catch(_){}</script>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>FOAG – Pesquisas</title>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
<link rel="stylesheet" href="../../m.escuro/dark_basee.css">
<link rel="stylesheet" href="menu_cabecalho_foag.css?v=20261013">
<link rel="stylesheet" href="../../global/css/cursor.css">
<link rel="stylesheet" href="pesquisas.css?v=20261013-1">
<script src="../../m.escuro/dark-mode.js"></script>
<script>window.FOAG_RESEARCH_TOKEN=<?= json_encode($_SESSION['foag_research_csrf'],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;</script>
<script defer src="pesquisas.js?v=20261013-1"></script>
</head>
<body>
<header class="cabecalho">FOAG
<div class="header-icons"><i id="icon-configuracoes" class="fa-solid fa-gear" title="Configurações" role="button" tabindex="0"></i><i id="icon-perfil" class="fa-regular fa-user" title="Perfil" role="button" tabindex="0"></i><i id="icon-sair" class="fa-solid fa-right-from-bracket" title="Sair" role="button" tabindex="0"></i></div>
</header>
<div class="container">
  <nav class="menu" id="menu-foag" aria-label="Menu principal">
    <button type="button" class="menu-foag-toggle" id="menu-foag-toggle" aria-label="Recolher menu" aria-expanded="true" title="Recolher menu"><i class="fa-solid fa-chevron-left"></i></button>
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
    <main class="conteudo research-page">
      <div class="research-shell">
        <div class="rs-back-row"><a class="rs-back" href="../estudos.php"><i class="fa-solid fa-arrow-left"></i> Voltar para Estudos</a></div>
        <section class="rs-pagehead">
          <div class="rs-heading-leading"><div class="rs-heading-icon"><i class="fa-solid fa-magnifying-glass"></i></div><div><span class="rs-eyebrow">Exploração inteligente</span><h1>Pesquisas</h1><p>Descubra materiais confiáveis para aprofundar o tema que você está estudando.</p></div></div>
          <button type="button" id="rs-history-open" class="rs-btn rs-btn-soft"><i class="fa-regular fa-clock"></i> Histórico</button>
        </section>
        <div id="rs-message" class="rs-message" role="status" aria-live="polite" hidden></div>
        <div class="rs-main-grid">
          <section class="rs-panel rs-setup" aria-label="Configurar pesquisa">
            <div class="rs-panel-head"><span class="rs-step">1</span><div><h2>O que vamos pesquisar?</h2><p>Conte o assunto e escolha os melhores formatos para estudar.</p></div></div>
            <form id="rs-form" novalidate>
              <div class="rs-field"><label for="rs-topic">Tema da pesquisa <span aria-hidden="true">*</span></label><input id="rs-topic" name="topic" maxlength="180" required placeholder="Ex.: Fotossíntese, Era Vargas, função quadrática..."><small>Seja específico para encontrar resultados mais relevantes.</small></div>
              <div class="rs-field"><label for="rs-focus">O que você quer aprender? <em>Opcional</em></label><textarea id="rs-focus" name="focus" rows="3" maxlength="800" placeholder="Ex.: Quero entender as etapas, aplicações e exemplos práticos."></textarea></div>
              <fieldset class="rs-fieldset"><legend>Onde você quer pesquisar?</legend><p class="rs-hint">Selecione um ou mais tipos de fonte.</p>
                <div class="rs-source-grid">
                  <label class="rs-source"><input type="checkbox" name="sources" value="sites" checked><span class="rs-source-icon"><i class="fa-solid fa-globe"></i></span><span class="rs-source-text"><strong>Sites</strong><small>Portais e conteúdos didáticos</small></span><i class="fa-solid fa-circle-check rs-checked"></i></label>
                  <label class="rs-source"><input type="checkbox" name="sources" value="academic" checked><span class="rs-source-icon"><i class="fa-solid fa-graduation-cap"></i></span><span class="rs-source-text"><strong>Acadêmicos</strong><small>Artigos, teses e pesquisas</small></span><i class="fa-solid fa-circle-check rs-checked"></i></label>
                  <label class="rs-source"><input type="checkbox" name="sources" value="books"><span class="rs-source-icon"><i class="fa-solid fa-book-open"></i></span><span class="rs-source-text"><strong>Livros</strong><small>Catálogos e leitura on-line</small></span><i class="fa-solid fa-circle-check rs-checked"></i></label>
                  <label class="rs-source"><input type="checkbox" name="sources" value="videos"><span class="rs-source-icon"><i class="fa-solid fa-circle-play"></i></span><span class="rs-source-text"><strong>Videoaulas</strong><small>Aulas e explicações em vídeo</small></span><i class="fa-solid fa-circle-check rs-checked"></i></label>
                </div>
              </fieldset>
              <div class="rs-split">
                <fieldset class="rs-fieldset rs-language"><legend>Idioma dos materiais</legend><div class="rs-radio-stack"><label><input type="radio" name="language" value="pt" checked><span>Somente português</span></label><label><input type="radio" name="language" value="both"><span>Português e inglês</span></label><label><input type="radio" name="language" value="en"><span>Somente inglês</span></label></div></fieldset>
                <div class="rs-field rs-quantity"><label for="rs-limit">Quantidade de links</label><select id="rs-limit"><option value="6">Até 6 materiais</option><option value="10" selected>Até 10 materiais</option><option value="15">Até 15 materiais</option></select><small>Depende dos resultados encontrados.</small></div>
              </div>
              <div class="rs-search-note"><i class="fa-solid fa-circle-info"></i><p>O FOAG busca páginas reais na web. Resultados são sugestões de estudo; confira autoria, data e acesso ao abrir.</p></div>
              <button type="submit" class="rs-btn rs-btn-primary rs-search-btn" id="rs-submit"><i class="fa-solid fa-wand-magic-sparkles"></i> <span>Pesquisar com IA</span><i class="fa-solid fa-arrow-right"></i></button>
            </form>
          </section>
          <section class="rs-panel rs-results-panel" id="rs-results-section" aria-label="Resultados da pesquisa">
            <div class="rs-panel-head rs-results-head"><span class="rs-step">2</span><div><h2>Fontes para estudar</h2><p id="rs-results-subtitle">Seus resultados aparecerão aqui.</p></div><button class="rs-icon-btn" id="rs-copy-all" type="button" hidden title="Copiar os links" aria-label="Copiar todos os links"><i class="fa-regular fa-copy"></i></button></div>
            <div id="rs-empty" class="rs-empty"><div class="rs-empty-art"><i class="fa-solid fa-compass"></i><span><i class="fa-solid fa-book-open"></i></span></div><h3>Vamos descobrir o que estudar?</h3><p>Escolha um tema e as fontes desejadas. A IA encontrará links para você explorar.</p><div class="rs-empty-tags"><span><i class="fa-solid fa-globe"></i> Sites</span><span><i class="fa-solid fa-graduation-cap"></i> Artigos</span><span><i class="fa-solid fa-circle-play"></i> Aulas</span></div></div>
            <div id="rs-loading" class="rs-loading" hidden role="status" aria-live="polite"><div class="rs-loader"></div><h3>Pesquisando fontes na web...</h3><p id="rs-loading-text">Buscando materiais relevantes para seu tema.</p><div class="rs-loading-lines"><span></span><span></span><span></span></div></div>
            <div id="rs-results" hidden>
              <div class="rs-results-summary"><div class="rs-summary-symbol"><i class="fa-solid fa-sparkles"></i></div><div><span class="rs-small-label">PESQUISA CONCLUÍDA</span><h3 id="rs-result-topic"></h3><p id="rs-result-description"></p></div></div>
              <div class="rs-toolbar"><div class="rs-count" id="rs-count"></div><div class="rs-type-filters" id="rs-type-filters" role="group" aria-label="Filtrar resultados"></div></div>
              <div id="rs-cards" class="rs-cards" aria-live="polite"></div>
              <div id="rs-missing" class="rs-missing" hidden></div>
              <div class="rs-disclaimer"><i class="fa-solid fa-shield-halved"></i> Os links foram retornados por uma busca na web. O FOAG não garante acesso gratuito ou disponibilidade permanente; verifique informações na fonte.</div>
            </div>
          </section>
        </div>
      </div>
    </main>
    <footer class="footer"><div class="footer-content"><div class="footer-left"><span class="footer-brand">FOAG</span><nav class="footer-links"><a href="../../sobre/sobre.php">Sobre</a><a href="../../contato/contato.php">Contato</a><a href="../../privacidade/privacidade.php">Privacidade</a></nav></div><span class="footer-copy">© <?= date('Y') ?> FOAG</span></div></footer>
  </div>
</div>
<div class="rs-overlay" id="rs-history-modal" hidden><div class="rs-dialog" role="dialog" aria-modal="true" aria-labelledby="rs-history-title"><div class="rs-dialog-head"><div><h2 id="rs-history-title">Pesquisas anteriores</h2><p>Resultados que você já encontrou com o FOAG.</p></div><button type="button" class="rs-icon-btn" id="rs-history-close" aria-label="Fechar histórico"><i class="fa-solid fa-xmark"></i></button></div><div id="rs-history-list" class="rs-history-list"></div></div></div>
<script src="../../global/js/cursor.js?v=20261013"></script>
<script src="../../configuracoes/aparencia.js?v=5"></script>
<script src="../../configuracoes/acessibilidade.js?v=25" defer></script>
<script>
(function(){
 const menu=document.getElementById('menu-foag'),toggle=document.getElementById('menu-foag-toggle');
 if(menu&&toggle){const key='foag_calendario_menu_recolhido';const set=(value)=>{menu.classList.toggle('menu-foag-recolhido',value);toggle.setAttribute('aria-expanded',String(!value));toggle.setAttribute('aria-label',value?'Expandir menu':'Recolher menu');toggle.title=value?'Expandir menu':'Recolher menu';const i=toggle.querySelector('i');if(i)i.className=value?'fa-solid fa-chevron-right':'fa-solid fa-chevron-left'};set(document.documentElement.classList.contains('foag-menu-inicial-recolhido'));document.documentElement.classList.remove('foag-menu-inicial-recolhido');toggle.addEventListener('click',()=>{const v=!menu.classList.contains('menu-foag-recolhido');set(v);try{localStorage.setItem(key,v?'1':'0')}catch(_){}})}
 const routes={'icon-perfil':'../../perfil/perfil.php','icon-configuracoes':'../../configuracoes/configuracoes.php'};
 for(const [id,route] of Object.entries(routes)){const el=document.getElementById(id);el?.addEventListener('click',()=>location.href=route);el?.addEventListener('keydown',e=>{if(e.key==='Enter'||e.key===' '){e.preventDefault();location.href=route}})}
 const exit=document.getElementById('icon-sair');const logout=()=>{if(confirm('Deseja sair da sua conta?'))location.href='../../login/logout.php'};exit?.addEventListener('click',logout);exit?.addEventListener('keydown',e=>{if(e.key==='Enter'||e.key===' '){e.preventDefault();logout()}})
})();
</script>
</body></html>
