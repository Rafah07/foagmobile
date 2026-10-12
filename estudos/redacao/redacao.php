<?php
session_start();

if (empty($_SESSION['codigo_usuario'])) {
    header('Location: ../../login/index.php');
    exit;
}

$codigoUsuario = $_SESSION['codigo_usuario'];
$current = basename($_SERVER['PHP_SELF']);

$baseJsonDir = __DIR__ . '/../../json/usuarios';
$pastaUsuario = $baseJsonDir . '/' . $codigoUsuario;

if (!is_dir($pastaUsuario)) {
    exit('Pasta do usuário não encontrada.');
}

$arquivoRedacoes = $pastaUsuario . '/redacoes.json';

$redacoesData = [
    'rascunhos' => []
];

if (file_exists($arquivoRedacoes)) {
    $dados = json_decode(
        file_get_contents($arquivoRedacoes),
        true
    );

    if (is_array($dados)) {
        $redacoesData = $dados;
    }
}

if (
    !isset($redacoesData['rascunhos']) ||
    !is_array($redacoesData['rascunhos'])
) {
    $redacoesData['rascunhos'] = [];
}

usort(
    $redacoesData['rascunhos'],
    function ($a, $b) {
        return strcmp(
            (string)($b['atualizado_em'] ?? ''),
            (string)($a['atualizado_em'] ?? '')
        );
    }
);

$ultimoRascunho =
    $redacoesData['rascunhos'][0]
    ?? null;
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<script>
try {
    if (
        localStorage.getItem(
            'foag_calendario_menu_recolhido'
        ) === '1'
    ) {
        document.documentElement
            .classList
            .add(
                'foag-menu-inicial-recolhido'
            );
    }
} catch (_) {}
</script>

    <meta charset="UTF-8">
    <meta
        name="viewport"
        content="width=device-width, initial-scale=1"
    >
    <title>FOAG – Redação</title>

    <link
        href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap"
        rel="stylesheet"
    >
    <link
        rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css"
    >

    <link
        rel="stylesheet"
        href="redacao.css?v=<?= time() ?>"
    >
    <link
        rel="stylesheet"
        href="../../m.escuro/dark_basee.css"
    >
    <link
        rel="stylesheet"
        href="../../global/css/cursor.css"
    >
    <link
        rel="stylesheet"
        href="dark_redacao.css?v=<?= time() ?>"
    >
    <link
        rel="stylesheet"
        href="menu_cabecalho_foag.css?v=<?= time() ?>"
    >

    <script src="../../m.escuro/dark-mode.js"></script>

    <script>
        window.REDACAO_CONFIG = {
            correctionUrl:
                'corrigir_redacao.php',

            saveDraftUrl:
                'salvar_rascunho.php',

            generateThemeUrl:
                'gerar_tema.php',

            lastDraft:
                <?= json_encode(
                    $ultimoRascunho,
                    JSON_UNESCAPED_UNICODE |
                    JSON_UNESCAPED_SLASHES
                ); ?>
        };
    </script>
</head>

<body>

<header class="cabecalho">
    FOAG

    <div class="header-icons">
        <i
            id="icon-configuracoes"
            class="fa-solid fa-gear"
            title="Configurações"
        ></i>

        <i
            id="icon-perfil"
            class="fa-regular fa-user"
            title="Perfil"
        ></i>

        <i
            id="icon-sair"
            class="fa-solid fa-right-from-bracket"
            title="Sair"
        ></i>
    </div>
</header>

<div class="container">

    <nav
        class="menu"
        id="menu-foag"
        aria-label="Menu principal"
    >
        <button
            type="button"
            class="menu-foag-toggle"
            id="menu-foag-toggle"
            aria-label="Recolher menu"
            aria-expanded="true"
            title="Recolher menu"
        >
            <i
                class="fa-solid fa-chevron-left"
                aria-hidden="true"
            ></i>
        </button>

        <a href="../../inicioo/inicio.php">
            <i
                class="fa-solid fa-house"
                aria-hidden="true"
            ></i>
            <span class="menu-foag-label">
                Início
            </span>
        </a>

        <a
            href="../../estudos/estudos.php"
            class="active"
            aria-current="page"
        >
            <i
                class="fa-solid fa-graduation-cap"
                aria-hidden="true"
            ></i>
            <span class="menu-foag-label">
                Estudos
            </span>
        </a>

        <a href="../../bloco/agenda.php">
            <i
                class="fa-solid fa-book"
                aria-hidden="true"
            ></i>
            <span class="menu-foag-label">
                Agenda
            </span>
        </a>

        <a href="../../calend/calendario.php">
            <i
                class="fa-solid fa-calendar-days"
                aria-hidden="true"
            ></i>
            <span class="menu-foag-label">
                Calendário
            </span>
        </a>

        <a href="../../notas/notas.php">
            <i
                class="fa-solid fa-check-double"
                aria-hidden="true"
            ></i>
            <span class="menu-foag-label">
                Boletim
            </span>
        </a>

        <a href="../../comunidade/comunidade.php">
            <i
                class="fa-solid fa-comments"
                aria-hidden="true"
            ></i>
            <span class="menu-foag-label">
                Comunidade
            </span>
        </a>

        <a href="../../rank/rank.php">
            <i
                class="fa-solid fa-trophy"
                aria-hidden="true"
            ></i>
            <span class="menu-foag-label">
                Ranking
            </span>
        </a>

        <a href="../../loja/loja.php">
            <i
                class="fa-solid fa-store"
                aria-hidden="true"
            ></i>
            <span class="menu-foag-label">
                Loja
            </span>
        </a>
    </nav>

    <div class="page-area">

        <main class="conteudo">
            <div class="redacao-shell">

                <div class="back-row">
                    <a
                        href="../estudos.php"
                        class="back-link"
                    >
                        <i
                            class="fa-solid fa-arrow-left"
                        ></i>
                        Voltar para Estudos
                    </a>
                </div>

                <section class="redacao-heading">
                    <div class="heading-icon">
                        <i
                            class="fa-solid fa-pen-nib"
                        ></i>
                    </div>

                    <div>
                        <span class="eyebrow">
                            Correção inteligente
                        </span>

                        <h1>
                            Redação
                        </h1>

                        <p>
                            Escreva sua redação e receba uma análise
                            baseada nas cinco competências do ENEM.
                        </p>
                    </div>
                </section>

                <section
                    id="screen-editor"
                    class="screen active"
                >
                    <div class="editor-grid">

                        <section class="panel editor-panel">

                            <div class="panel-heading">
                                <div>
                                    <span class="step-pill">
                                        1
                                    </span>

                                    <div>
                                        <h2>
                                            Escreva sua redação
                                        </h2>

                                        <p>
                                            Informe o tema e cole ou digite
                                            o texto completo.
                                        </p>
                                    </div>
                                </div>
                            </div>

                            <div class="field">
                                <span class="field-label">
                                    Como você quer escolher o tema?
                                </span>

                                <div class="theme-mode-grid">
                                    <label class="theme-mode-card">
                                        <input
                                            type="radio"
                                            name="theme-mode"
                                            value="manual"
                                            checked
                                        >

                                        <span class="theme-mode-icon">
                                            <i class="fa-solid fa-pen"></i>
                                        </span>

                                        <span>
                                            <strong>
                                                Eu escolho o tema
                                            </strong>

                                            <small>
                                                Digite o tema que deseja treinar.
                                            </small>
                                        </span>
                                    </label>

                                    <label class="theme-mode-card">
                                        <input
                                            type="radio"
                                            name="theme-mode"
                                            value="ai"
                                        >

                                        <span class="theme-mode-icon">
                                            <i class="fa-solid fa-wand-magic-sparkles"></i>
                                        </span>

                                        <span>
                                            <strong>
                                                Tema aleatório com IA
                                            </strong>

                                            <small>
                                                A IA escolhe uma proposta para você.
                                            </small>
                                        </span>
                                    </label>
                                </div>
                            </div>

                            <div
                                id="manual-theme-area"
                                class="field"
                            >
                                <label for="essay-theme">
                                    Tema da redação
                                </label>

                                <div class="input-wrap">
                                    <i
                                        class="fa-solid fa-bullseye"
                                    ></i>

                                    <input
                                        id="essay-theme"
                                        type="text"
                                        maxlength="220"
                                        placeholder="Ex.: Desafios para combater a desinformação no Brasil"
                                    >
                                </div>
                            </div>

                            <div
                                id="ai-theme-area"
                                class="ai-theme-area"
                                hidden
                            >
                                <div
                                    id="ai-theme-empty"
                                    class="ai-theme-empty"
                                >
                                    <span class="ai-theme-big-icon">
                                        <i class="fa-solid fa-wand-magic-sparkles"></i>
                                    </span>

                                    <div>
                                        <strong>
                                            Deixe a IA escolher o tema
                                        </strong>

                                        <p>
                                            Gere uma proposta aleatória para praticar sua redação.
                                        </p>
                                    </div>

                                    <button
                                        id="generate-theme"
                                        class="btn-primary"
                                        type="button"
                                    >
                                        <i class="fa-solid fa-shuffle"></i>
                                        Gerar tema
                                    </button>
                                </div>

                                <div
                                    id="ai-theme-result"
                                    class="ai-theme-result"
                                    hidden
                                >
                                    <div class="ai-theme-result-head">
                                        <span>
                                            Tema escolhido pela IA
                                        </span>

                                        <button
                                            id="regenerate-theme"
                                            class="btn-ghost btn-small"
                                            type="button"
                                        >
                                            <i class="fa-solid fa-rotate"></i>
                                            Gerar outro
                                        </button>
                                    </div>

                                    <h3 id="generated-theme-text"></h3>

                                    <p
                                        id="generated-theme-context"
                                        class="generated-theme-context"
                                    ></p>
                                </div>
                            </div>

                            <div class="field">
                                <label for="essay-title">
                                    Título
                                    <span class="optional-label">
                                        opcional
                                    </span>
                                </label>

                                <div class="input-wrap">
                                    <i
                                        class="fa-solid fa-heading"
                                    ></i>

                                    <input
                                        id="essay-title"
                                        type="text"
                                        maxlength="120"
                                        placeholder="Título da redação"
                                    >
                                </div>
                            </div>

                            <div class="field essay-field">
                                <div class="essay-label-row">
                                    <label for="essay-text">
                                        Sua redação
                                    </label>

                                    <span
                                        id="autosave-status"
                                        class="autosave-status"
                                    >
                                        Rascunho não salvo
                                    </span>
                                </div>

                                <textarea
                                    id="essay-text"
                                    maxlength="12000"
                                    placeholder="Comece a escrever sua redação aqui..."
                                    spellcheck="true"
                                ></textarea>

                                <div class="text-stats">
                                    <span>
                                        <strong id="word-count">
                                            0
                                        </strong>
                                        palavras
                                    </span>

                                    <span>
                                        <strong id="char-count">
                                            0
                                        </strong>
                                        caracteres
                                    </span>

                                    <span>
                                        <strong id="paragraph-count">
                                            0
                                        </strong>
                                        parágrafos
                                    </span>
                                </div>
                            </div>

                            <div
                                id="editor-warning"
                                class="inline-alert"
                                hidden
                            ></div>

                            <div class="editor-actions">
                                <button
                                    id="clear-essay"
                                    class="btn-secondary"
                                    type="button"
                                >
                                    <i
                                        class="fa-solid fa-eraser"
                                    ></i>
                                    Limpar
                                </button>

                                <button
                                    id="save-draft"
                                    class="btn-secondary"
                                    type="button"
                                >
                                    <i
                                        class="fa-regular fa-floppy-disk"
                                    ></i>
                                    Salvar rascunho
                                </button>

                                <button
                                    id="correct-essay"
                                    class="btn-primary"
                                    type="button"
                                >
                                    <i
                                        class="fa-solid fa-wand-magic-sparkles"
                                    ></i>
                                    Corrigir redação
                                </button>
                            </div>

                        </section>

                        <aside class="side-column">

                            <section class="panel correction-model">

                                <div class="side-heading">
                                    <span class="side-icon">
                                        <i
                                            class="fa-solid fa-graduation-cap"
                                        ></i>
                                    </span>

                                    <div>
                                        <span class="eyebrow">
                                            Modelo de correção
                                        </span>

                                        <h2>
                                            ENEM
                                        </h2>
                                    </div>
                                </div>

                                <div class="competence-list">

                                    <article>
                                        <span>1</span>
                                        <div>
                                            <strong>
                                                Norma-padrão
                                            </strong>
                                            <small>
                                                Domínio da escrita formal.
                                            </small>
                                        </div>
                                    </article>

                                    <article>
                                        <span>2</span>
                                        <div>
                                            <strong>
                                                Compreensão do tema
                                            </strong>
                                            <small>
                                                Desenvolvimento do tema e repertório.
                                            </small>
                                        </div>
                                    </article>

                                    <article>
                                        <span>3</span>
                                        <div>
                                            <strong>
                                                Argumentação
                                            </strong>
                                            <small>
                                                Organização das informações e argumentos.
                                            </small>
                                        </div>
                                    </article>

                                    <article>
                                        <span>4</span>
                                        <div>
                                            <strong>
                                                Coesão
                                            </strong>
                                            <small>
                                                Articulação entre as partes do texto.
                                            </small>
                                        </div>
                                    </article>

                                    <article>
                                        <span>5</span>
                                        <div>
                                            <strong>
                                                Proposta de intervenção
                                            </strong>
                                            <small>
                                                Solução detalhada e respeito aos direitos humanos.
                                            </small>
                                        </div>
                                    </article>

                                </div>
                            </section>

                            <section class="tip-card">
                                <div class="tip-icon">
                                    <i
                                        class="fa-regular fa-lightbulb"
                                    ></i>
                                </div>

                                <div>
                                    <strong>
                                        Dica FOAG
                                    </strong>

                                    <p>
                                        A nota exibida será uma estimativa
                                        educacional para ajudar na revisão,
                                        não uma nota oficial do ENEM.
                                    </p>
                                </div>
                            </section>

                        </aside>
                    </div>
                </section>

                <section
                    id="screen-result"
                    class="screen"
                >
                    <div class="result-topbar">

                        <div>
                            <span class="result-badge">
                                Correção concluída
                            </span>

                            <h2>
                                Resultado da sua redação
                            </h2>
                        </div>

                        <button
                            id="edit-essay"
                            class="btn-ghost"
                            type="button"
                        >
                            <i
                                class="fa-solid fa-arrow-left"
                            ></i>
                            Voltar ao texto
                        </button>

                    </div>

                    <div class="result-grid">

                        <section class="panel score-panel">

                            <div
                                id="score-ring"
                                class="score-ring"
                                style="--score: 0"
                            >
                                <div>
                                    <strong id="score-total">
                                        0
                                    </strong>
                                    <span>
                                        / 1000
                                    </span>
                                </div>
                            </div>

                            <div class="score-copy">
                                <span class="eyebrow">
                                    Nota estimada
                                </span>

                                <h2 id="score-message">
                                    Resultado
                                </h2>

                                <p id="score-summary">
                                    A análise da redação aparecerá aqui.
                                </p>
                            </div>

                            <p class="estimate-note">
                                <i
                                    class="fa-solid fa-circle-info"
                                ></i>
                                Estimativa educacional. Não representa
                                correção oficial do ENEM.
                            </p>

                            <p
                                id="calibration-note"
                                class="estimate-note"
                                hidden
                            ></p>

                        </section>

                        <section class="panel competencies-panel">

                            <div class="panel-heading compact">
                                <div>
                                    <span class="step-pill">
                                        <i
                                            class="fa-solid fa-chart-simple"
                                        ></i>
                                    </span>

                                    <div>
                                        <h2>
                                            Competências
                                        </h2>

                                        <p>
                                            Desempenho em cada critério.
                                        </p>
                                    </div>
                                </div>
                            </div>

                            <div
                                id="competencies-result"
                                class="competencies-result"
                            ></div>

                        </section>
                    </div>

                    <div class="feedback-grid">

                        <section class="panel feedback-panel strengths">
                            <div class="feedback-heading">
                                <span>
                                    <i
                                        class="fa-solid fa-check"
                                    ></i>
                                </span>

                                <div>
                                    <h3>
                                        Pontos fortes
                                    </h3>

                                    <p>
                                        O que funcionou bem no texto.
                                    </p>
                                </div>
                            </div>

                            <div
                                id="strengths-list"
                                class="feedback-list"
                            ></div>
                        </section>

                        <section class="panel feedback-panel improvements">
                            <div class="feedback-heading">
                                <span>
                                    <i
                                        class="fa-solid fa-arrow-trend-up"
                                    ></i>
                                </span>

                                <div>
                                    <h3>
                                        O que melhorar
                                    </h3>

                                    <p>
                                        Prioridades para a próxima versão.
                                    </p>
                                </div>
                            </div>

                            <div
                                id="improvements-list"
                                class="feedback-list"
                            ></div>
                        </section>

                    </div>

                    <section class="panel annotations-panel">

                        <div class="panel-heading compact">
                            <div>
                                <span class="step-pill">
                                    <i
                                        class="fa-solid fa-highlighter"
                                    ></i>
                                </span>

                                <div>
                                    <h2>
                                        Comentários no texto
                                    </h2>

                                    <p>
                                        Trechos que merecem atenção e como aprimorá-los.
                                    </p>
                                </div>
                            </div>
                        </div>

                        <div
                            id="annotations-list"
                            class="annotations-list"
                        ></div>

                    </section>

                    <div class="result-actions">
                        <button
                            id="new-essay"
                            class="btn-secondary"
                            type="button"
                        >
                            <i
                                class="fa-solid fa-file-circle-plus"
                            ></i>
                            Nova redação
                        </button>

                        <button
                            id="rewrite-essay"
                            class="btn-primary"
                            type="button"
                        >
                            <i
                                class="fa-solid fa-pen"
                            ></i>
                            Revisar meu texto
                        </button>
                    </div>

                </section>

            </div>
        </main>

        <footer class="footer">
            <div class="footer-content">
                <div class="footer-left">
                    <span class="footer-brand">
                        FOAG
                    </span>

                    <nav class="footer-links">
                        <a href="../../sobre/sobre.php">
                            Sobre
                        </a>

                        <a href="../../contato/contato.php">
                            Contato
                        </a>

                        <a href="../../privacidade/privacidade.php">
                            Privacidade
                        </a>
                    </nav>
                </div>

                <span class="footer-copy">
                    © <?= date('Y') ?> FOAG
                </span>
            </div>
        </footer>

    </div>
</div>

<div
    id="logout-modal"
    class="modal"
    aria-hidden="true"
    role="dialog"
    aria-modal="true"
    aria-labelledby="logout-modal-title"
    aria-describedby="logout-modal-description"
>
    <div
        class="modal-card logout-card"
        role="document"
    >
        <button
            id="close-logout"
            class="modal-close"
            type="button"
            aria-label="Fechar"
            title="Fechar"
        >
            <i
                class="fa-solid fa-xmark"
                aria-hidden="true"
            ></i>
        </button>

        <div class="logout-icon">
            <i
                class="fa-solid fa-arrow-right-from-bracket"
                aria-hidden="true"
            ></i>
        </div>

        <h3 id="logout-modal-title">
            Ah... já vai?
        </h3>

        <p id="logout-modal-description">
            Tem certeza que deseja sair da sua conta?
        </p>

        <div class="modal-actions">
            <button
                id="cancel-logout"
                class="btn-secondary"
                type="button"
            >
                Cancelar
            </button>

            <button
                id="confirm-logout"
                class="btn-primary"
                type="button"
            >
                <i
                    class="fa-solid fa-right-from-bracket"
                    aria-hidden="true"
                ></i>
                Sim, sair
            </button>
        </div>
    </div>
</div>

<div
    id="toast"
    class="toast"
    role="status"
    aria-live="polite"
></div>


<div
    id="global-dialog-modal"
    class="modal"
    aria-hidden="true"
    role="dialog"
    aria-modal="true"
    aria-labelledby="global-dialog-title"
    aria-describedby="global-dialog-description"
>
    <div
        class="modal-card app-dialog-card"
        role="document"
    >
        <button
            id="close-global-dialog"
            class="modal-close"
            type="button"
            aria-label="Fechar"
            title="Fechar"
        >
            <i class="fa-solid fa-xmark" aria-hidden="true"></i>
        </button>

        <div id="global-dialog-icon" class="dialog-icon dialog-icon-warning">
            <i id="global-dialog-icon-symbol" class="fa-solid fa-circle-question" aria-hidden="true"></i>
        </div>

        <span id="global-dialog-label" class="dialog-label">
            Confirmação
        </span>

        <h3 id="global-dialog-title">
            Deseja continuar?
        </h3>

        <p id="global-dialog-description">
            Confirme sua ação para continuar.
        </p>

        <div id="global-dialog-actions" class="modal-actions dialog-actions">
            <button id="global-dialog-cancel" class="btn-secondary" type="button">
                Cancelar
            </button>

            <button id="global-dialog-confirm" class="btn-primary" type="button">
                Confirmar
            </button>
        </div>
    </div>
</div>

<script
    src="../../global/js/cursor.js?v=<?= time() ?>"
></script>

<script
    src="redacao.js?v=<?= time() ?>"
    defer
></script>

<script
    src="../../configuracoes/aparencia.js?v=6"
></script>

<script
    src="../../configuracoes/acessibilidade.js?v=26"
    defer
></script>

<script>
document.addEventListener(
    'DOMContentLoaded',
    function () {
        const menu =
            document.getElementById(
                'menu-foag'
            );

        const toggle =
            document.getElementById(
                'menu-foag-toggle'
            );

        if (
            !menu ||
            !toggle
        ) {
            return;
        }

        const key =
            'foag_calendario_menu_recolhido';

        function atualizar(
            recolhido
        ) {
            menu.classList.toggle(
                'menu-foag-recolhido',
                recolhido
            );

            toggle.setAttribute(
                'aria-expanded',
                String(!recolhido)
            );

            toggle.setAttribute(
                'aria-label',
                recolhido
                    ? 'Expandir menu'
                    : 'Recolher menu'
            );

            toggle.title =
                recolhido
                    ? 'Expandir menu'
                    : 'Recolher menu';

            const icone =
                toggle.querySelector(
                    'i'
                );

            if (icone) {
                icone.className =
                    recolhido
                        ? 'fa-solid fa-chevron-right'
                        : 'fa-solid fa-chevron-left';
            }
        }

        let recolhido =
            document.documentElement
                .classList
                .contains(
                    'foag-menu-inicial-recolhido'
                );

        atualizar(
            recolhido
        );

        document.documentElement
            .classList
            .remove(
                'foag-menu-inicial-recolhido'
            );

        toggle.addEventListener(
            'click',
            function () {
                recolhido =
                    !menu.classList
                        .contains(
                            'menu-foag-recolhido'
                        );

                atualizar(
                    recolhido
                );

                try {
                    localStorage.setItem(
                        key,
                        recolhido
                            ? '1'
                            : '0'
                    );
                } catch (_) {}
            }
        );
    }
);
</script>

</body>
</html>
