<?php
require_once __DIR__ . '/../../includes/foag_flashcards_documento.php';


session_start();

if (empty($_SESSION['codigo_usuario'])) {
    header('Location: ../../login/index.php');
    exit;
}

$codigoUsuario = $_SESSION['codigo_usuario'];


// ======================================
// PASTA DO USUÁRIO
// ======================================

$baseJsonDir =
    __DIR__ . '/../../json/usuarios';

$pastaUsuario =
    $baseJsonDir . '/' . $codigoUsuario;

if (!is_dir($pastaUsuario)) {
    exit('Pasta do usuário não encontrada.');
}


// ======================================
// CARREGAR materias.json
// ======================================

$arquivoMaterias =
    $pastaUsuario . '/materias.json';

$materiasData = [
    'materias' => []
];

if (file_exists($arquivoMaterias)) {

    $conteudoMaterias =
        file_get_contents(
            $arquivoMaterias
        );

    $dadosMaterias =
        json_decode(
            $conteudoMaterias,
            true
        );


    if (
        is_array($dadosMaterias) &&
        isset($dadosMaterias['materias']) &&
        is_array($dadosMaterias['materias'])
    ) {

        $materiasData =
            $dadosMaterias;

    }

}


// ======================================
// CARREGAR flashcards.json
// ======================================

$arquivoFlashcards =
    $pastaUsuario . '/flashcards.json';


if (!file_exists($arquivoFlashcards)) {

    $estadoInicial = [
        'baralhos' => []
    ];


    file_put_contents(
        $arquivoFlashcards,

        json_encode(
            $estadoInicial,
            JSON_PRETTY_PRINT |
            JSON_UNESCAPED_UNICODE
        ),

        LOCK_EX
    );

}


$flashcardsData =
    json_decode(
        file_get_contents(
            $arquivoFlashcards
        ),
        true
    );


if (!is_array($flashcardsData)) {

    $flashcardsData = [
        'baralhos' => []
    ];

}


if (
    !isset($flashcardsData['baralhos']) ||
    !is_array($flashcardsData['baralhos'])
) {

    $flashcardsData['baralhos'] =
        [];

}
// FOAG 6B: MySQL e a fonte principal dos baralhos.
$flashcardsData = foag_flash_ler($codigoUsuario, $arquivoFlashcards);



// ======================================
// CARREGAR ANOTAÇÕES DA AGENDA
// ======================================

$anotacoesData =
    [];

$arquivoAgenda =
    $pastaUsuario . '/agenda.json';

if (
    file_exists(
        $arquivoAgenda
    )
) {

    $agendaData =
        json_decode(
            file_get_contents(
                $arquivoAgenda
            ),
            true
        );

    if (
        is_array(
            $agendaData
        )
    ) {

        $adicionarAnotacao =
            function (
                $item,
                $chaveOrigem = ''
            ) use (
                &$anotacoesData
            ) {

                if (
                    !is_array(
                        $item
                    )
                ) {
                    return;
                }

                $tipo =
                    mb_strtolower(
                        trim(
                            (string) (
                                $item['tipo']
                                ?? $item['categoria']
                                ?? ''
                            )
                        )
                    );

                $origem =
                    mb_strtolower(
                        (string) $chaveOrigem
                    );

                $pareceAnotacao =
                    str_contains(
                        $tipo,
                        'anot'
                    )
                    ||
                    str_contains(
                        $origem,
                        'anot'
                    );

                if (
                    !$pareceAnotacao
                ) {
                    return;
                }

                $texto =
                    trim(
                        (string) (
                            $item['texto']
                            ?? $item['conteudo']
                            ?? $item['nota']
                            ?? ''
                        )
                    );

                if (
                    $texto === ''
                ) {
                    return;
                }

                $titulo =
                    trim(
                        (string) (
                            $item['titulo']
                            ?? $item['nome']
                            ?? 'Anotação'
                        )
                    );

                $materia =
                    trim(
                        (string) (
                            $item['materia']
                            ?? 'Geral'
                        )
                    );

                $materiaId =
                    trim(
                        (string) (
                            $item['materia_id']
                            ?? ''
                        )
                    );

                $id =
                    trim(
                        (string) (
                            $item['id']
                            ?? $item['codigo']
                            ?? ''
                        )
                    );

                if (
                    $id === ''
                ) {

                    $id =
                        'ANOT_'
                        . substr(
                            sha1(
                                $titulo
                                . '|'
                                . $texto
                            ),
                            0,
                            12
                        );
                }

                $anotacoesData[] = [
                    'id' =>
                        $id,

                    'titulo' =>
                        mb_substr(
                            $titulo,
                            0,
                            180
                        ),

                    'texto' =>
                        mb_substr(
                            $texto,
                            0,
                            12000
                        ),

                    'materia' =>
                        $materia !== ''
                            ? $materia
                            : 'Geral',

                    'materia_id' =>
                        $materiaId
                ];
            };

        if (
            isset(
                $agendaData['anotacoes']
            )
            &&
            is_array(
                $agendaData['anotacoes']
            )
        ) {

            foreach (
                $agendaData['anotacoes']
                as $anotacao
            ) {

                $adicionarAnotacao(
                    $anotacao,
                    'anotacoes'
                );
            }

        } else {

            $percorrerAgenda =
                function (
                    $valor,
                    $chavePai = ''
                ) use (
                    &$percorrerAgenda,
                    $adicionarAnotacao
                ) {

                    if (
                        !is_array(
                            $valor
                        )
                    ) {
                        return;
                    }

                    $associativo =
                        array_keys(
                            $valor
                        )
                        !==
                        range(
                            0,
                            count(
                                $valor
                            ) - 1
                        );

                    if (
                        $associativo
                    ) {

                        $adicionarAnotacao(
                            $valor,
                            $chavePai
                        );
                    }

                    foreach (
                        $valor
                        as $chave =>
                        $filho
                    ) {

                        if (
                            is_array(
                                $filho
                            )
                        ) {

                            $percorrerAgenda(
                                $filho,
                                (string) $chave
                            );
                        }
                    }
                };

            $percorrerAgenda(
                $agendaData
            );
        }
    }
}


$current = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<script>/* FOAG: aplica estado salvo antes da renderização */
try { if (localStorage.getItem('foag_calendario_menu_recolhido') === '1') document.documentElement.classList.add('foag-menu-inicial-recolhido'); } catch (_) {}
</script>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FOAG – Flashcards</title>

    <link rel="stylesheet" href="flashcards.css">
    <link rel="stylesheet" href="dark_flash.css">
    <link rel="stylesheet" href="confirmacao.css?v=<?= time() ?>">
    <link rel="stylesheet" href="../../m.escuro/dark_basee.css">
    <link rel="stylesheet" href="../../global/css/cursor.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

    <script src="../../m.escuro/dark-mode.js"></script>

<script>

        window.MATERIAS_DATA =
            <?= json_encode(
                $materiasData,
                JSON_UNESCAPED_UNICODE |
                JSON_UNESCAPED_SLASHES
            ); ?>;

        window.FLASHCARDS_DATA =
            <?= json_encode(
                $flashcardsData,
                JSON_UNESCAPED_UNICODE |
                JSON_UNESCAPED_SLASHES
            ); ?>;

        window.ANOTACOES_DATA =
            <?= json_encode(
                $anotacoesData,
                JSON_UNESCAPED_UNICODE |
                JSON_UNESCAPED_SLASHES
            ); ?>;

        window.FLASHCARDS_AI_GENERATE_URL =
            'gerar_baralho_ia.php';

        window.FLASHCARDS_AI_SAVE_URL =
            'salvar_baralho_ia.php';

            window.CARTAO_SAVE_URL =
            'salvar_cartao.php';

        window.CARTAO_EDIT_URL =
            'editar_cartao.php';
        
        window.CARTAO_DELETE_URL =
            'excluir_cartao.php';

    </script>


<style>
  /* ==========================================
     ÁREA PRINCIPAL + FOOTER PADRÃO FOAG
  ========================================== */
  .page-area {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
  }

  .page-area > .conteudo {
    flex: 1;
    width: 100%;
  }

  .footer {
    width: 100% !important;
    margin: 30px 0 0 !important;
    padding: 0 !important;
    background: #ffffff !important;
    color: inherit !important;
    border-top: 1px solid #e5edf5 !important;
    box-shadow: none !important;
    text-align: left !important;
  }

  .footer-content {
    width: 100%;
    max-width: 1180px;
    min-height: 50px;
    margin: 0 auto;
    padding: 0 24px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 24px;
  }

  .footer-left {
    display: flex;
    align-items: center;
    gap: 38px;
  }

  .footer-brand {
    color: #38a5ff;
    font-size: 17px;
    font-weight: 700;
  }

  .footer-links {
    display: flex;
    align-items: center;
    gap: 25px;
  }

  .footer-links a {
    color: #667085;
    font-size: 12px;
    font-weight: 500;
    text-decoration: none;
    transition: color .2s ease;
  }

  .footer-links a:hover {
    color: #38a5ff;
  }

  .footer-copy {
    color: #98a2b3;
    font-size: 10px;
    white-space: nowrap;
  }

  @media (max-width: 768px) {
    .page-area {
      width: 100%;
    }

    .footer-content {
      min-height: auto;
      padding: 16px 18px;
      flex-direction: column;
      justify-content: center;
      gap: 10px;
    }

    .footer-left {
      flex-direction: column;
      gap: 8px;
    }

    .footer-links {
      flex-wrap: wrap;
      justify-content: center;
      gap: 16px 22px;
    }
  }
</style>

<link rel="stylesheet" href="menu_cabecalho_foag.css?v=20261012-2">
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

    <!-- MENU -->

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


    <!-- CONTEÚDO -->

    <main class="conteudo">

        <div class="flashcards-wrapper">


            <!-- VOLTAR -->

            <div class="flashcards-nav">

                <a
                    href="../estudos.php"
                    class="back-studies"
                >

                    <i class="fa-solid fa-arrow-left"></i>

                    Voltar para Estudos

                </a>

            </div>


            <!-- TÍTULO -->

            <section class="flashcards-header">

                <div>

                    <span class="page-icon">
                        <i class="fa-solid fa-layer-group"></i>
                    </span>

                    <div>

                        <h1>Flashcards</h1>

                        <p>
                            Crie seus cartões e revise seus conteúdos.
                        </p>

                    </div>

                </div>

            </section>


            <!-- ESTATÍSTICAS -->

            <section class="stats-grid">

                <article class="stat-card">

                    <div class="stat-icon">
                        <i class="fa-solid fa-box"></i>
                    </div>

                    <div>

                        <span class="stat-label">
                            Baralhos
                        </span>

                        <strong id="stat-decks">
                            0
                        </strong>

                    </div>

                </article>


                <article class="stat-card">

                    <div class="stat-icon">
                        <i class="fa-solid fa-clone"></i>
                    </div>

                    <div>

                        <span class="stat-label">
                            Cartões
                        </span>

                        <strong id="stat-cards">
                            0
                        </strong>

                    </div>

                </article>


                <article class="stat-card">

                    <div class="stat-icon">
                        <i class="fa-solid fa-check"></i>
                    </div>

                    <div>

                        <span class="stat-label">
                            Revisados hoje
                        </span>

                        <strong id="stat-reviewed">
                            0
                        </strong>

                    </div>

                </article>

            </section>


            <!-- BARALHOS -->

            <section class="card decks-section">

                <div class="section-header">

                    <div>

                        <h2>
                            Meus baralhos
                        </h2>

                        <p>
                            Organize seus flashcards por matéria.
                        </p>

                    </div>


                    <div class="deck-header-buttons">

                        <button
                            class="btn ai-deck-button"
                            id="open-ai-deck-modal"
                            type="button"
                        >
                            <i class="fa-solid fa-wand-magic-sparkles"></i>
                            Gerar com IA
                        </button>

                        <button
                            class="btn"
                            id="open-deck-modal"
                            type="button"
                        >

                            <i class="fa-solid fa-plus"></i>

                            Novo baralho

                        </button>

                    </div>

                </div>


                <!-- FILTRO -->

                <div class="filter-area">

                    <div class="field-group">

                        <label
                            class="lbl"
                            for="filter-subject"
                        >
                            Filtrar por matéria
                        </label>

                        <select
                            id="filter-subject"
                            class="select"
                        >

                            <option value="todos">
                                Todas as matérias
                            </option>

                        </select>

                    </div>

                </div>


                <!-- GRID -->

                <div
                    id="decks-grid"
                    class="decks-grid"
                    hidden
                ></div>


                <!-- ESTADO VAZIO -->

                <div
                    id="decks-empty"
                    class="empty-state"
                >

                    <div class="empty-icon">

                        <i class="fa-solid fa-layer-group"></i>

                    </div>

                    <h3>
                        Nenhum baralho criado
                    </h3>

                    <p>
                        Crie seu primeiro baralho e comece a estudar com flashcards.
                    </p>

                    <button
                        class="btn"
                        id="open-deck-modal-empty"
                    >

                        <i class="fa-solid fa-plus"></i>

                        Criar primeiro baralho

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
<!-- =====================================
     MODAL GERAR BARALHO COM IA
====================================== -->

<div
    id="ai-deck-modal"
    class="modal ai-deck-modal"
    aria-hidden="true"
>
    <div class="modal-content ai-deck-modal-content">

        <button
            type="button"
            id="close-ai-deck-modal"
            class="modal-close"
            aria-label="Fechar"
        >
            <i class="fa-solid fa-xmark"></i>
        </button>

        <div class="modal-title ai-modal-title">
            <div class="modal-title-icon ai-modal-title-icon">
                <i class="fa-solid fa-wand-magic-sparkles"></i>
            </div>

            <div>
                <h3>Gerar baralho com IA</h3>
                <p>
                    Escolha o conteúdo e revise os cartões antes de salvar.
                </p>
            </div>
        </div>

        <div
            id="ai-deck-config-step"
            class="ai-deck-step"
        >
            <div class="ai-form-grid">

                <div class="field-group">
                    <label
                        class="lbl"
                        for="ai-deck-subject"
                    >
                        Matéria
                    </label>

                    <select
                        id="ai-deck-subject"
                        class="select"
                    ></select>
                </div>

                <div class="field-group">
                    <label
                        class="lbl"
                        for="ai-deck-count"
                    >
                        Quantidade de cartões
                    </label>

                    <select
                        id="ai-deck-count"
                        class="select"
                    >
                        <option value="15" selected>15 cartões</option>
                        <option value="20">20 cartões</option>
                        <option value="30">30 cartões</option>
                        <option value="40">40 cartões</option>
                    </select>
                </div>

                <div class="field-group">
                    <label
                        class="lbl"
                        for="ai-deck-difficulty"
                    >
                        Nível
                    </label>

                    <select
                        id="ai-deck-difficulty"
                        class="select"
                    >
                        <option value="easy">Básico</option>
                        <option value="medium" selected>Médio</option>
                        <option value="hard">Difícil</option>
                        <option value="mixed">Misto</option>
                    </select>
                </div>
            </div>

            <div class="ai-source-label">
                Como a IA deve montar o baralho?
            </div>

            <div class="ai-source-grid">

                <label class="ai-source-card">
                    <input
                        type="radio"
                        name="ai-deck-source"
                        value="tema"
                        checked
                    >

                    <span class="ai-source-icon">
                        <i class="fa-solid fa-bullseye"></i>
                    </span>

                    <span>
                        <strong>Tema específico</strong>
                        <small>
                            Escreva exatamente o conteúdo que deseja estudar.
                        </small>
                    </span>
                </label>

                <label class="ai-source-card">
                    <input
                        type="radio"
                        name="ai-deck-source"
                        value="anotacoes"
                    >

                    <span class="ai-source-icon">
                        <i class="fa-regular fa-note-sticky"></i>
                    </span>

                    <span>
                        <strong>Minhas anotações</strong>
                        <small>
                            Transforme suas próprias anotações em flashcards.
                        </small>
                    </span>
                </label>

            </div>

            <div
                id="ai-topic-area"
                class="ai-source-content"
            >
                <div class="field-group">
                    <label
                        class="lbl"
                        for="ai-deck-topic"
                    >
                        Conteúdo específico
                    </label>

                    <textarea
                        id="ai-deck-topic"
                        class="input"
                        maxlength="500"
                        placeholder="Ex.: Mitose e meiose, com foco nas diferenças entre as fases e sua função."
                    ></textarea>
                </div>
            </div>

            <div
                id="ai-notes-area"
                class="ai-source-content"
                hidden
            >
                <div class="ai-notes-head">
                    <div>
                        <strong>Anotações disponíveis</strong>
                        <small>
                            Selecione uma ou mais anotações desta matéria.
                        </small>
                    </div>

                    <button
                        id="ai-select-all-notes"
                        class="ai-link-button"
                        type="button"
                    >
                        Selecionar todas
                    </button>
                </div>

                <div
                    id="ai-notes-list"
                    class="ai-notes-list"
                ></div>

                <div
                    id="ai-notes-empty"
                    class="ai-notes-empty"
                    hidden
                >
                    <i class="fa-regular fa-note-sticky"></i>
                    <span>
                        Nenhuma anotação encontrada para esta matéria.
                    </span>
                </div>
            </div>

            <label class="ai-research-option">
                <input
                    id="ai-deck-research"
                    type="checkbox"
                >

                <span class="ai-research-check">
                    <i class="fa-solid fa-check"></i>
                </span>

                <span>
                    <strong>Complementar com pesquisa na web</strong>
                    <small>
                        A IA pesquisa fontes confiáveis relacionadas ao tema antes de criar o baralho.
                    </small>
                </span>
            </label>

            <div class="ai-deck-actions">
                <button
                    id="cancel-ai-deck"
                    class="btn secondary"
                    type="button"
                >
                    Cancelar
                </button>

                <button
                    id="generate-ai-deck"
                    class="btn"
                    type="button"
                >
                    <i class="fa-solid fa-wand-magic-sparkles"></i>
                    Gerar baralho
                </button>
            </div>
        </div>

        <div
            id="ai-deck-loading-step"
            class="ai-deck-loading"
            hidden
        >
            <div class="ai-loading-orb">
                <i class="fa-solid fa-wand-magic-sparkles"></i>
            </div>

            <h4>Preparando seu baralho...</h4>

            <p id="ai-deck-loading-text">
                A IA está organizando os pontos mais importantes do conteúdo.
            </p>

            <div class="ai-loading-bar">
                <span></span>
            </div>
        </div>

        <div
            id="ai-deck-preview-step"
            class="ai-deck-step ai-preview-step"
            hidden
        >
            <div class="ai-preview-top">

                <div class="field-group">
                    <label
                        class="lbl"
                        for="ai-preview-name"
                    >
                        Nome do baralho
                    </label>

                    <input
                        id="ai-preview-name"
                        class="input"
                        maxlength="60"
                        type="text"
                    >
                </div>

                <div class="field-group">
                    <label
                        class="lbl"
                        for="ai-preview-description"
                    >
                        Descrição
                    </label>

                    <textarea
                        id="ai-preview-description"
                        class="input ai-preview-description"
                        maxlength="180"
                    ></textarea>
                </div>

            </div>

            <div class="ai-preview-header">
                <div>
                    <strong>
                        Revise os cartões antes de salvar
                    </strong>

                    <span id="ai-preview-count">
                        0 cartões
                    </span>
                </div>

                <button
                    id="ai-regenerate-deck"
                    class="btn secondary"
                    type="button"
                >
                    <i class="fa-solid fa-rotate"></i>
                    Gerar novamente
                </button>
            </div>

            <div
                id="ai-preview-cards"
                class="ai-preview-cards"
            ></div>

            <div
                id="ai-research-sources"
                class="ai-research-sources"
                hidden
            >
                <div class="ai-research-sources-title">
                    <i class="fa-solid fa-globe"></i>
                    Fontes consultadas
                </div>

                <div
                    id="ai-research-sources-list"
                    class="ai-research-sources-list"
                ></div>
            </div>

            <div class="ai-deck-actions ai-preview-actions">
                <button
                    id="back-ai-deck"
                    class="btn secondary"
                    type="button"
                >
                    <i class="fa-solid fa-arrow-left"></i>
                    Voltar
                </button>

                <button
                    id="save-ai-deck"
                    class="btn"
                    type="button"
                >
                    <i class="fa-solid fa-floppy-disk"></i>
                    Salvar baralho
                </button>
            </div>
        </div>

    </div>
</div>


<!-- =====================================
     MODAL NOVO BARALHO
====================================== -->

<div
    id="deck-modal"
    class="modal"
    aria-hidden="true"
>

    <div class="modal-content deck-modal-content">

        <button
            type="button"
            id="close-deck-modal"
            class="modal-close"
            aria-label="Fechar"
        >

            <i class="fa-solid fa-xmark"></i>

        </button>


        <div class="modal-title">

            <div class="modal-title-icon">

                <i class="fa-solid fa-layer-group"></i>

            </div>

            <div>

                <h3>
                    Novo baralho
                </h3>

                <p>
                    Escolha uma matéria e dê um nome ao seu baralho.
                </p>

            </div>

        </div>


        <form id="deck-form">


            <!-- MATÉRIA -->

            <div class="field-group">

                <label
                    class="lbl"
                    for="deck-subject"
                >
                    Matéria
                </label>

                <select
                    id="deck-subject"
                    class="select"
                    required
                ></select>

            </div>


            <!-- NOME -->

            <div class="field-group">

                <label
                    class="lbl"
                    for="deck-name"
                >
                    Nome do baralho
                </label>

                <input
                    type="text"
                    id="deck-name"
                    class="input"
                    maxlength="60"
                    placeholder="Ex.: Química Orgânica"
                    required
                >

            </div>


            <!-- DESCRIÇÃO -->

            <div class="field-group">

                <label
                    class="lbl"
                    for="deck-description"
                >
                    Descrição
                    <span class="optional">
                        opcional
                    </span>
                </label>

                <textarea
                    id="deck-description"
                    class="input"
                    maxlength="180"
                    placeholder="Ex.: Revisão para a prova do 3º bimestre"
                ></textarea>

            </div>


            <div class="modal-actions">

                <button
                    type="button"
                    class="btn secondary"
                    id="cancel-deck-modal"
                >
                    Cancelar
                </button>

                <button
                    type="submit"
                    class="btn"
                >

                    <i class="fa-solid fa-plus"></i>

                    Criar baralho

                </button>

            </div>

        </form>

    </div>

</div>


<!-- =====================================
     MODAL LOGOUT
====================================== -->

<div
    id="logout-modal"
    class="modal"
>

    <div class="modal-content">

        <h3>
            Ah... já vai?
        </h3>

        <h4>
            Tem certeza que deseja sair?
        </h4>

        <div class="modal-buttons">

            <button
                id="confirm-logout"
                class="btn"
            >
                Sim
            </button>

            <button
                id="cancel-logout"
                class="btn secondary"
            >
                Cancelar
            </button>

        </div>

    </div>

</div>


<!-- TOAST -->

<div
    id="toast"
    class="toast"
></div>
<script src="../../global/js/cursor.js?v=<?= time() ?>"></script>

<script defer src="confirmacao.js?v=<?= time() ?>"></script>
<script defer src="flashcards.js?v=<?= time() ?>"></script>
<script defer src="flashcards_ai.js?v=<?= time() ?>"></script>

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