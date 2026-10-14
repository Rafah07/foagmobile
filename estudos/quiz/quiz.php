<?php
require_once __DIR__ . '/../../includes/foag_flashcards_documento.php';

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

// Etapa 6C: ler dados das fontes MySQL, mantendo os espelhos JSON legados.
require_once __DIR__ . '/../../includes/foag_documentos.php';
$materiasData = foag_est_ler($codigoUsuario, 'materias', $pastaUsuario . '/materias.json');
$flashcardsData = foag_flash_ler($codigoUsuario, $pastaUsuario . '/flashcards.json');
$agendaData = foag_doc_carregar($codigoUsuario, 'agenda', $pastaUsuario . '/agenda.json');

// Token vinculado à sessão para impedir gravações por sites externos.
if (empty($_SESSION['foag_quiz_csrf'])) {
    $_SESSION['foag_quiz_csrf'] = bin2hex(random_bytes(32));
}

if (!isset($materiasData['materias']) || !is_array($materiasData['materias'])) {
    $materiasData['materias'] = [];
}

if (!isset($flashcardsData['baralhos']) || !is_array($flashcardsData['baralhos'])) {
    $flashcardsData['baralhos'] = [];
}

if (!isset($agendaData['notas']) || !is_array($agendaData['notas'])) {
    $agendaData['notas'] = [];
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<script>/* FOAG: aplica estado salvo antes da renderização */
try { if (localStorage.getItem('foag_calendario_menu_recolhido') === '1') document.documentElement.classList.add('foag-menu-inicial-recolhido'); } catch (_) {}
</script>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>FOAG – Quiz</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

    <link rel="stylesheet" href="quiz.css?v=<?= time() ?>">
    <link rel="stylesheet" href="../../m.escuro/dark_basee.css">
    <link rel="stylesheet" href="../../global/css/cursor.css">
    <link rel="stylesheet" href="dark_quiz.css?v=<?= time() ?>">

    <script src="../../m.escuro/dark-mode.js"></script>

    <script>
        window.MATERIAS_DATA = <?= json_encode(
            $materiasData,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        ); ?>;

        window.FLASHCARDS_DATA = <?= json_encode(
            $flashcardsData,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        ); ?>;

        window.ANOTACOES_DATA = <?= json_encode(
            $agendaData['notas'],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        ); ?>;

        window.QUIZ_CONFIG = {
            saveReviewUrl: 'salvar_flashcards_revisao.php',
            aiEndpoint: 'gerar_quiz.php',
            analysisEndpoint: 'analisar_resultado.php',
            saveAttemptUrl: 'salvar_tentativa.php',
            csrfToken: <?= json_encode($_SESSION['foag_quiz_csrf'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>
        };
    </script>
<link rel="stylesheet" href="menu_cabecalho_foag.css?v=20261012-3">
</head>

<body>
<header class="cabecalho">
    FOAG
    <div class="header-icons">
        <i id="icon-configuracoes" class="fa-solid fa-gear" title="Configurações"></i>
        <i id="icon-perfil" class="fa-regular fa-user" title="Perfil"></i>
        <i id="icon-sair" class="fa-solid fa-right-from-bracket" title="Sair"></i>
    </div>
</header>

<div class="container">
    <nav class="menu" id="menu-foag" aria-label="Menu principal">
<button type="button" class="menu-foag-toggle" id="menu-foag-toggle" aria-label="Recolher menu" aria-expanded="true" title="Recolher menu"><i class="fa-solid fa-chevron-left" aria-hidden="true"></i></button>
<a href="../../inicioo/inicio.php"><i class="fa-solid fa-house" aria-hidden="true"></i> <span class="menu-foag-label">Início</span></a>
<a href="../../estudos/estudos.php" class="active" aria-current="page"><i class="fa-solid fa-graduation-cap" aria-hidden="true"></i> <span class="menu-foag-label">Estudos</span></a>
<a href="../../bloco/agenda.php"><i class="fa-solid fa-book" aria-hidden="true"></i> <span class="menu-foag-label">Agenda</span></a>
<a href="../../calend/calendario.php"><i class="fa-solid fa-calendar-days" aria-hidden="true"></i> <span class="menu-foag-label">Calendário</span></a>
<a href="../../notas/notas.php"><i class="fa-solid fa-check-double" aria-hidden="true"></i> <span class="menu-foag-label">Boletim</span></a>
<a href="../../comunidade/comunidade.php"><i class="fa-solid fa-comments" aria-hidden="true"></i> <span class="menu-foag-label">Comunidade</span></a>
<a href="../../rank/rank.php"><i class="fa-solid fa-trophy" aria-hidden="true"></i> <span class="menu-foag-label">Ranking</span></a>
<a href="../../loja/loja.php"><i class="fa-solid fa-store" aria-hidden="true"></i> <span class="menu-foag-label">Loja</span></a>
</nav>

    <div class="page-area">
    <main class="conteudo">
        <div class="quiz-shell">
            <div class="back-row">
                <a href="../estudos.php" class="back-link">
                    <i class="fa-solid fa-arrow-left"></i>
                    Voltar para Estudos
                </a>
            </div>

            <section class="quiz-heading">
                <div class="heading-icon">
                    <i class="fa-solid fa-circle-question"></i>
                </div>

                <div>
                    <span class="eyebrow">Revisão inteligente</span>
                    <h1>Quiz</h1>
                    <p>
                        Revise o que você estudou usando suas anotações e baralhos de flashcards.
                    </p>
                </div>
            </section>

            <!-- CONFIGURAÇÃO -->
            <section id="screen-setup" class="screen active">
                <div class="setup-grid setup-grid-content">
                    <section class="panel setup-panel">
                        <div class="panel-heading">
                            <div>
                                <span class="step-pill">1</span>
                                <h2>Escolha a matéria e o conteúdo</h2>
                            </div>
                            <p>Escolha uma matéria para ver somente os conteúdos dela. Em Geral, aparecem todas as matérias.</p>
                        </div>

                        <div class="content-toolbar">
                            <div class="field compact-field">
                                <label for="quiz-subject">Matéria para estudar</label>
                                <div class="select-wrap">
                                    <i class="fa-solid fa-book-open"></i>
                                    <select id="quiz-subject">
                                        <option value="__geral__">Geral — todas as matérias</option>
                                    </select>
                                </div>
                                <small>Ao escolher uma matéria, aparecem somente os flashcards e as anotações vinculados a ela.</small>
                            </div>

                            <div class="field compact-field">
                                <label for="content-search">Buscar conteúdo</label>
                                <div class="input-wrap">
                                    <i class="fa-solid fa-magnifying-glass"></i>
                                    <input id="content-search" type="search" placeholder="Buscar nos conteúdos desta seleção...">
                                </div>
                            </div>
                        </div>

                        <div class="selection-summary" id="selection-summary">
                            <div>
                                <span class="selection-icon"><i class="fa-solid fa-check"></i></span>
                                <div>
                                    <strong id="selected-content-count">0 conteúdos selecionados</strong>
                                    <small id="selected-content-detail">Escolha pelo menos um item abaixo.</small>
                                </div>
                            </div>
                            <button id="clear-content-selection" class="text-button" type="button" disabled>Limpar seleção</button>
                        </div>

                        <div class="content-source-grid">
                            <section id="notes-source-card" class="content-source-card">
                                <div class="content-source-head">
                                    <div>
                                        <span class="choice-icon notes-icon"><i class="fa-regular fa-note-sticky"></i></span>
                                        <div>
                                            <h3>Anotações</h3>
                                            <p>Mostrando as anotações da matéria escolhida.</p>
                                        </div>
                                    </div>
                                    <button id="select-all-notes" class="mini-action" type="button">Selecionar visíveis</button>
                                </div>
                                <div id="notes-content-list" class="content-item-list"></div>
                                <div id="notes-empty" class="content-empty" hidden>
                                    <i class="fa-regular fa-note-sticky"></i>
                                    <span>Nenhuma anotação encontrada.</span>
                                </div>

                                <button id="toggle-notes-expand" class="content-expand-button" type="button" hidden>
                                    <span>Expandir</span>
                                    <i class="fa-solid fa-chevron-down"></i>
                                </button>
                            </section>

                            <section id="decks-source-card" class="content-source-card">
                                <div class="content-source-head">
                                    <div>
                                        <span class="choice-icon flash-icon"><i class="fa-solid fa-layer-group"></i></span>
                                        <div>
                                            <h3>Baralhos de Flashcards</h3>
                                            <p>Escolha os baralhos da matéria que quer usar no quiz.</p>
                                        </div>
                                    </div>
                                    <button id="select-all-flashcards-content" class="mini-action" type="button">Selecionar visíveis</button>
                                </div>
                                <div id="flashcards-content-list" class="content-item-list"></div>
                                <div id="flashcards-empty" class="content-empty" hidden>
                                    <i class="fa-solid fa-layer-group"></i>
                                    <span>Nenhum baralho encontrado.</span>
                                </div>

                                <button id="toggle-decks-expand" class="content-expand-button" type="button" hidden>
                                    <span>Expandir</span>
                                    <i class="fa-solid fa-chevron-down"></i>
                                </button>
                            </section>
                        </div>

                        <div class="quiz-options-divider">
                            <span>Configurações do quiz</span>
                        </div>

                        <div class="settings-row">
                            <div class="field">
                                <label for="quiz-count">Quantidade</label>
                                <div class="select-wrap">
                                    <i class="fa-solid fa-list-ol"></i>
                                    <select id="quiz-count">
                                        <option value="5">5 questões</option>
                                        <option value="10" selected>10 questões</option>
                                        <option value="15">15 questões</option>
                                        <option value="20">20 questões</option>
                                    </select>
                                </div>
                            </div>

                            <div class="field">
                                <label for="quiz-difficulty">Dificuldade</label>
                                <div class="select-wrap">
                                    <i class="fa-solid fa-signal"></i>
                                    <select id="quiz-difficulty">
                                        <option value="easy">Fácil</option>
                                        <option value="medium" selected>Média</option>
                                        <option value="hard">Difícil</option>
                                        <option value="adaptive">Adaptativa</option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <div class="field">
                            <span class="field-label">Tipo de questão</span>

                            <div class="type-grid">
                                <label class="type-option">
                                    <input type="radio" name="quiz-type" value="multiple" checked>
                                    <span><i class="fa-solid fa-list-check"></i>Múltipla escolha</span>
                                </label>

                                <label class="type-option">
                                    <input type="radio" name="quiz-type" value="truefalse">
                                    <span><i class="fa-solid fa-toggle-on"></i>Verdadeiro ou falso</span>
                                </label>

                                <label class="type-option">
                                    <input type="radio" name="quiz-type" value="mixed">
                                    <span><i class="fa-solid fa-shuffle"></i>Misturado</span>
                                </label>
                            </div>
                        </div>

                        <div id="setup-warning" class="inline-alert" hidden></div>

                        <button id="generate-quiz" class="btn-primary btn-large" type="button">
                            <i class="fa-solid fa-wand-magic-sparkles"></i>
                            Gerar quiz com os conteúdos selecionados
                        </button>
                    </section>

                    <aside class="panel preview-panel compact-preview-panel">
                        <div class="preview-visual">
                            <div class="bubble bubble-1"></div>
                            <div class="bubble bubble-2"></div>

                            <div class="preview-card">
                                <span class="preview-tag">Por matéria</span>
                                <div class="preview-question-mark"><i class="fa-solid fa-crosshairs"></i></div>
                                <h3>Escolha primeiro onde quer focar</h3>
                                <p>Selecione uma matéria para ver só os conteúdos dela ou use Geral para visualizar tudo.</p>

                                <div class="preview-benefits">
                                    <span><i class="fa-solid fa-check"></i> Filtra anotações por matéria</span>
                                    <span><i class="fa-solid fa-check"></i> Filtra baralhos por matéria</span>
                                    <span><i class="fa-solid fa-check"></i> Geral reúne todos os conteúdos</span>
                                </div>
                            </div>
                        </div>

                        <div class="tip-card">
                            <div class="tip-icon"><i class="fa-regular fa-lightbulb"></i></div>
                            <div>
                                <strong>Dica FOAG</strong>
                                <p>Depois de escolher a matéria, marque as anotações e os baralhos de flashcards que quer usar naquele quiz.</p>
                            </div>
                        </div>
                    </aside>
                </div>
            </section>

            <!-- QUIZ EM ANDAMENTO -->
            <section id="screen-quiz" class="screen">
                <div class="quiz-topbar">
                    <div>
                        <span id="quiz-subject-badge" class="subject-badge">Conteúdo selecionado</span>
                        <h2 id="quiz-title">Quiz de revisão</h2>
                    </div>

                    <button id="exit-quiz" class="btn-ghost" type="button">
                        <i class="fa-solid fa-xmark"></i>
                        Sair
                    </button>
                </div>

                <div class="progress-panel">
                    <div class="progress-meta">
                        <span id="question-counter">Questão 1 de 10</span>
                        <strong id="progress-percent">10%</strong>
                    </div>
                    <div class="progress-track">
                        <div id="progress-bar" class="progress-bar"></div>
                    </div>
                </div>

                <section class="question-card">
                    <div class="question-header">
                        <span id="difficulty-badge" class="difficulty-badge">Média</span>
                        <span id="question-type-label" class="question-type-label">
                            <i class="fa-solid fa-list-check"></i>
                            Múltipla escolha
                        </span>
                    </div>

                    <h2 id="question-text">Pergunta</h2>
                    <div id="answers-list" class="answers-list"></div>

                    <div id="answer-feedback" class="answer-feedback" hidden>
                        <div id="feedback-icon" class="feedback-icon"></div>
                        <div>
                            <strong id="feedback-title"></strong>
                            <p id="feedback-text"></p>

                            <a
                                id="feedback-source"
                                class="feedback-source"
                                href="#"
                                target="_blank"
                                rel="noopener noreferrer"
                                hidden
                            >
                                <i class="fa-solid fa-arrow-up-right-from-square"></i>
                                <span id="feedback-source-text">
                                    Ver fonte complementar
                                </span>
                            </a>
                        </div>
                    </div>

                    <div class="question-actions">
                        <button id="next-question" class="btn-primary" type="button" disabled>
                            Próxima questão
                            <i class="fa-solid fa-arrow-right"></i>
                        </button>
                    </div>
                </section>
            </section>

            <!-- RESULTADO -->
            <section id="screen-result" class="screen">
                <div class="result-grid">
                    <section class="panel result-main">
                        <div id="result-ring" class="result-ring" style="--score: 0">
                            <div>
                                <strong id="result-percent">0%</strong>
                                <span>aproveitamento</span>
                            </div>
                        </div>

                        <div class="result-copy">
                            <span class="eyebrow">Quiz concluído</span>
                            <h2 id="result-message">Boa revisão!</h2>
                            <p id="result-description">
                                Veja seu desempenho e transforme seus erros em uma nova revisão.
                            </p>
                            <p id="quiz-save-status" class="inline-alert" role="status" aria-live="polite" hidden></p>
                        </div>

                        <div class="result-stats">
                            <article>
                                <span class="result-stat-icon correct">
                                    <i class="fa-solid fa-check"></i>
                                </span>
                                <div>
                                    <strong id="correct-count">0</strong>
                                    <small>Acertos</small>
                                </div>
                            </article>

                            <article>
                                <span class="result-stat-icon wrong">
                                    <i class="fa-solid fa-xmark"></i>
                                </span>
                                <div>
                                    <strong id="wrong-count">0</strong>
                                    <small>Erros</small>
                                </div>
                            </article>

                            <article>
                                <span class="result-stat-icon total">
                                    <i class="fa-solid fa-list"></i>
                                </span>
                                <div>
                                    <strong id="total-count">0</strong>
                                    <small>Questões</small>
                                </div>
                            </article>
                        </div>
                    </section>

                    <aside class="panel review-summary">
                        <div class="panel-heading compact">
                            <div>
                                <span class="step-pill">
                                    <i class="fa-solid fa-bullseye"></i>
                                </span>
                                <h2>Revisar depois</h2>
                            </div>
                        </div>

                        <p id="review-summary-text">
                            Seus erros vão aparecer aqui.
                        </p>

                        <div id="wrong-topics" class="wrong-topics"></div>
                    </aside>
                </div>

                <section
                    id="performance-analysis"
                    class="panel performance-analysis"
                >
                    <div class="performance-analysis-heading">
                        <span class="performance-analysis-icon">
                            <i class="fa-solid fa-brain"></i>
                        </span>

                        <div>
                            <span class="eyebrow">Diagnóstico da sua revisão</span>
                            <h2>O que seus erros estão mostrando?</h2>
                            <p>
                                O FOAG analisa seu desempenho para indicar onde focar na próxima revisão.
                            </p>
                        </div>
                    </div>

                    <div
                        id="performance-analysis-loading"
                        class="performance-analysis-loading"
                        hidden
                    >
                        <i class="fa-solid fa-spinner fa-spin"></i>
                        Analisando seu desempenho...
                    </div>

                    <div
                        id="performance-analysis-content"
                        class="performance-analysis-content"
                    >
                        <p
                            id="performance-analysis-summary"
                            class="performance-analysis-summary"
                        >
                            Termine o quiz para receber uma análise personalizada.
                        </p>

                        <div class="performance-analysis-grid">
                            <article>
                                <span>
                                    <i class="fa-solid fa-triangle-exclamation"></i>
                                    O que está pegando
                                </span>
                                <p id="performance-analysis-errors">
                                    Seus principais erros aparecerão aqui.
                                </p>
                            </article>

                            <article>
                                <span>
                                    <i class="fa-solid fa-arrow-trend-up"></i>
                                    Como melhorar
                                </span>
                                <p id="performance-analysis-improve">
                                    O FOAG vai sugerir uma estratégia prática.
                                </p>
                            </article>

                            <article>
                                <span>
                                    <i class="fa-solid fa-crosshairs"></i>
                                    Foque agora
                                </span>
                                <p id="performance-analysis-focus">
                                    Os conteúdos prioritários aparecerão aqui.
                                </p>
                            </article>
                        </div>
                    </div>
                </section>

                <section
                    id="study-sites-section"
                    class="panel study-sites-section"
                    hidden
                >
                    <div class="study-sites-heading">
                        <span class="study-sites-icon">
                            <i class="fa-solid fa-book-open-reader"></i>
                        </span>

                        <div>
                            <span class="eyebrow">Continue estudando</span>
                            <h2>Onde estudar mais</h2>
                            <p>
                                Fontes pesquisadas pela IA para aprofundar o tema deste Quiz.
                            </p>
                        </div>
                    </div>

                    <div
                        id="study-sites-list"
                        class="study-sites-list"
                    ></div>

                    <p class="study-sites-note">
                        <i class="fa-solid fa-circle-info"></i>
                        Estes links são fontes externas consultadas durante a pesquisa do Quiz.
                    </p>
                </section>

                <section id="review-cta" class="review-cta">
                    <div class="review-cta-icon">
                        <i class="fa-solid fa-layer-group"></i>
                    </div>

                    <div class="review-cta-copy">
                        <span class="eyebrow">Revisão personalizada</span>
                        <h2>Transforme seus erros em flashcards</h2>
                        <p>
                            O FOAG cria cartões usando somente as questões que você errou,
                            para você revisar exatamente o que precisa.
                        </p>
                    </div>

                    <button id="create-review-flashcards" class="btn-primary" type="button">
                        <i class="fa-solid fa-wand-magic-sparkles"></i>
                        Criar flashcards de revisão
                    </button>
                </section>

                <div class="result-actions">
                    <button id="retry-wrong" class="btn-secondary" type="button">
                        <i class="fa-solid fa-rotate-right"></i>
                        Refazer questões erradas
                    </button>

                    <button id="new-quiz" class="btn-primary" type="button">
                        <i class="fa-solid fa-plus"></i>
                        Gerar novo quiz
                    </button>
                </div>
            </section>
        </div>
    </main>

    <footer class="footer">
        <div class="footer-content">
            <div class="footer-left">
                <span class="footer-brand">FOAG</span>
                <nav class="footer-links">
                    <a href="../../sobre/sobre.php">Sobre</a>
                    <a href="../../contato/contato.php">Contato</a>
                    <a href="../../privacidade/privacidade.php">Privacidade</a>
                </nav>
            </div>
            <span class="footer-copy">© <?= date('Y') ?> FOAG</span>
        </div>
    </footer>

    </div>
</div>

<!-- MODAL DE CONTEÚDOS EXPANDIDOS -->
<div id="content-expand-modal" class="modal content-expand-modal" aria-hidden="true">
    <div
        class="modal-card content-expand-modal-card"
        role="dialog"
        aria-modal="true"
        aria-labelledby="content-expand-title"
    >
        <button
            id="close-content-expand-modal"
            class="modal-close content-expand-close"
            type="button"
            aria-label="Fechar"
        >
            <i class="fa-solid fa-xmark"></i>
        </button>

        <div class="content-expand-heading">
            <span id="content-expand-icon" class="modal-icon">
                <i class="fa-regular fa-note-sticky"></i>
            </span>

            <div>
                <span class="eyebrow">Conteúdos disponíveis</span>
                <h2 id="content-expand-title">Anotações</h2>
                <p id="content-expand-subtitle">Selecione os conteúdos que entrarão no quiz.</p>
            </div>
        </div>

        <div class="content-expand-toolbar">
            <div>
                <strong id="content-expand-count">0 itens</strong>
                <small id="content-expand-selected-count">0 selecionados</small>
            </div>

            <button id="select-all-expanded-content" class="mini-action" type="button">
                Selecionar todos
            </button>
        </div>

        <div id="expanded-content-list" class="expanded-content-list"></div>
    </div>
</div>

<!-- MODAL FLASHCARDS -->
<div id="flashcard-modal" class="modal" aria-hidden="true">
    <div class="modal-card flashcard-modal-card">
        <button id="close-flashcard-modal" class="modal-close" type="button" aria-label="Fechar">
            <i class="fa-solid fa-xmark"></i>
        </button>

        <div class="modal-heading">
            <span class="modal-icon">
                <i class="fa-solid fa-layer-group"></i>
            </span>
            <div>
                <span class="eyebrow">Antes de salvar</span>
                <h2>Flashcards de revisão</h2>
                <p>Escolha quais cartões você quer adicionar ao FOAG.</p>
            </div>
        </div>

        <div class="review-save-subject field">
            <label for="review-subject">Salvar este baralho em qual matéria?</label>
            <div class="select-wrap">
                <i class="fa-solid fa-book-open"></i>
                <select id="review-subject">
                    <option value="">Selecione a matéria</option>
                </select>
            </div>
            <small>Como o quiz pode misturar conteúdos, você escolhe onde guardar os flashcards de revisão.</small>
        </div>

        <div class="select-all-row">
            <label>
                <input id="select-all-flashcards" type="checkbox" checked>
                Selecionar todos
            </label>
            <span id="flashcard-selection-count">0 selecionados</span>
        </div>

        <div id="flashcard-preview-list" class="flashcard-preview-list"></div>

        <div id="flashcard-save-feedback" class="inline-alert" hidden></div>

        <div class="modal-actions">
            <button id="cancel-flashcards" class="btn-secondary" type="button">
                Cancelar
            </button>
            <button id="save-review-flashcards" class="btn-primary" type="button">
                <i class="fa-solid fa-floppy-disk"></i>
                Salvar no Flashcards
            </button>
        </div>
    </div>
</div>


<!-- MODAL LOGOUT -->
<div id="logout-modal" class="modal" aria-hidden="true">
    <div class="modal-card logout-card">
        <div class="logout-icon"><i class="fa-solid fa-arrow-right-from-bracket"></i></div>
        <h3>Ah... já vai?</h3>
        <p>Tem certeza que deseja sair?</p>
        <div class="modal-actions">
            <button id="cancel-logout" class="btn-secondary" type="button">Cancelar</button>
            <button id="confirm-logout" class="btn-primary" type="button">Sim, sair</button>
        </div>
    </div>
</div>

<div id="toast" class="toast" role="status" aria-live="polite"></div>


<script src="../../global/js/cursor.js?v=<?= time() ?>"></script>
<script src="quiz.js?v=<?= time() ?>" defer></script>
<script src="../../configuracoes/aparencia.js?v=6"></script>
<script src="../../configuracoes/acessibilidade.js?v=26" defer></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
 const menu = document.getElementById('menu-foag'), toggle = document.getElementById('menu-foag-toggle');
 if (!menu || !toggle) return;
 const key = 'foag_calendario_menu_recolhido';
 function atualizar(recolhido) {
   menu.classList.toggle('menu-foag-recolhido', recolhido);
   toggle.setAttribute('aria-expanded', String(!recolhido));
   toggle.setAttribute('aria-label', recolhido ? 'Expandir menu' : 'Recolher menu');
   toggle.title = recolhido ? 'Expandir menu' : 'Recolher menu';
   const icone = toggle.querySelector('i'); if (icone) icone.className = recolhido ? 'fa-solid fa-chevron-right' : 'fa-solid fa-chevron-left';
 }
 let recolhido = document.documentElement.classList.contains('foag-menu-inicial-recolhido');
 atualizar(recolhido);
 document.documentElement.classList.remove('foag-menu-inicial-recolhido');
 toggle.addEventListener('click', function () {
   recolhido = !menu.classList.contains('menu-foag-recolhido');
   atualizar(recolhido);
   try { localStorage.setItem(key, recolhido ? '1' : '0'); } catch (_) {}
 });
});
</script>
</body>
</html>
