(() => {
    'use strict';

    const materias = Array.isArray(window.MATERIAS_DATA?.materias)
        ? window.MATERIAS_DATA.materias
        : [];

    const baralhos = Array.isArray(window.FLASHCARDS_DATA?.baralhos)
        ? window.FLASHCARDS_DATA.baralhos
        : [];

    const serverNotes = Array.isArray(window.ANOTACOES_DATA)
        ? window.ANOTACOES_DATA
        : [];

    const el = (id) => document.getElementById(id);

    const screens = {
        setup: el('screen-setup'),
        quiz: el('screen-quiz'),
        result: el('screen-result')
    };

    const state = {
        config: null,
        questions: [],
        current: 0,
        answers: [],
        selectedAnswer: null,
        locked: false,
        selectedNoteKeys: new Set(),
        selectedFlashcardKeys: new Set(),
        expandedContentType: null,
        recommendedSites: [],
        tentativaId: null,
        finalizarPromise: null,
        terminando: false
    };

    // Persistência de tentativas no MySQL; nenhum ponto/estrela é concedido aqui.
    async function registrarQuiz(acao, dados) {
        const resposta = await fetch(window.QUIZ_CONFIG.saveAttemptUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'X-FOAG-CSRF': window.QUIZ_CONFIG.csrfToken
            },
            body: JSON.stringify({ acao, ...dados })
        });
        const corpo = await resposta.json().catch(() => null);
        if (!resposta.ok || !corpo?.sucesso) {
            throw new Error(corpo?.mensagem || 'Não foi possível gravar o Quiz no banco.');
        }
        return corpo;
    }

    function dadosQuestaoParaBanco(questao) {
        return {
            id: String(questao.id),
            type: questao.type,
            question: questao.question,
            options: questao.options,
            correctIndex: questao.correctIndex,
            correctText: questao.correctText,
            explanation: questao.explanation,
            topic: questao.topic,
            difficulty: questao.difficulty,
            source: questao.source,
            sourceType: questao.sourceType,
            sourceTitle: questao.sourceTitle,
            sourceUrl: questao.sourceUrl
        };
    }

    async function iniciarTentativaNoBanco(config, questoes, origem = 'normal') {
        const retorno = await registrarQuiz('iniciar', {
            configuracao: {
                materia: config.subjectLabel,
                dificuldade: config.difficulty,
                formato: config.type,
                origem
            },
            questoes: questoes.map(dadosQuestaoParaBanco)
        });
        return retorno.id;
    }

    async function registrarDiagnostico(analise, tentativaId, gravacaoConclusao) {
        if (!tentativaId) return;
        // O diagnóstico só deve ser gravado depois das respostas.
        if (!(await gravacaoConclusao)) return;
        try {
            await registrarQuiz('diagnostico', { id: tentativaId, diagnostico: analise });
        } catch (erro) {
            console.error('FOAG Quiz - falha ao salvar diagnóstico:', erro);
            toast('O diagnóstico foi exibido, mas não foi salvo no histórico.', 'error');
        }
    }

    const COLLAPSED_CONTENT_LIMIT = 3;

    const difficultyLabels = {
        easy: 'Fácil',
        medium: 'Média',
        hard: 'Difícil',
        adaptive: 'Adaptativa'
    };

    function materiaName(materia) {
        return String(materia?.nome ?? materia?.materia ?? '').trim();
    }

    function normalize(value) {
        return String(value ?? '')
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .toLocaleLowerCase('pt-BR')
            .trim();
    }

    function escapeHtml(value) {
        return String(value ?? '')
            .replaceAll('&', '&amp;')
            .replaceAll('<', '&lt;')
            .replaceAll('>', '&gt;')
            .replaceAll('"', '&quot;')
            .replaceAll("'", '&#039;');
    }

    function showScreen(name) {
        Object.entries(screens).forEach(([key, screen]) => {
            screen.classList.toggle('active', key === name);
        });

        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    function toast(message, type = '') {
        const node = el('toast');
        if (!node) return;

        node.textContent = message;
        node.className = `toast ${type}`.trim();
        requestAnimationFrame(() => node.classList.add('show'));

        clearTimeout(toast.timer);
        toast.timer = setTimeout(() => node.classList.remove('show'), 2800);
    }

    function setAlert(node, message, type = '') {
        if (!node) return;

        if (!message) {
            node.hidden = true;
            node.textContent = '';
            node.className = 'inline-alert';
            return;
        }

        node.hidden = false;
        node.textContent = message;
        node.className = `inline-alert ${type}`.trim();
    }

    function shuffle(items) {
        const arr = [...items];
        for (let i = arr.length - 1; i > 0; i--) {
            const j = Math.floor(Math.random() * (i + 1));
            [arr[i], arr[j]] = [arr[j], arr[i]];
        }
        return arr;
    }

    function uniqueText(items) {
        const seen = new Set();
        return items.filter((item) => {
            const key = normalize(item);
            if (!key || seen.has(key)) return false;
            seen.add(key);
            return true;
        });
    }


    function buildNotes() {
        const seen = new Set();
        const notes = [];

        serverNotes.forEach((note, index) => {
            const text = String(note?.texto ?? note?.text ?? note?.conteudo ?? '').trim();
            if (!text) return;

            const title = String(note?.titulo ?? 'Anotação').trim() || 'Anotação';
            const rawId = note?.id ?? `note-${index}`;
            const date = String(note?.data ?? note?.date ?? '');
            const materia = String(note?.materia ?? 'Geral').trim() || 'Geral';
            const materiaId = String(note?.materia_id ?? '').trim();
            const signature = `${String(rawId)}::${normalize(title)}::${normalize(text)}`;

            if (seen.has(signature)) return;
            seen.add(signature);

            notes.push({
                key: `note::${String(rawId)}::${index}`,
                id: rawId,
                title,
                text,
                date,
                timestamp: Number(note?.timestamp ?? note?.id ?? 0) || 0,
                materia,
                materiaId
            });
        });

        return notes.sort((a, b) => b.timestamp - a.timestamp);
    }

    function buildDecks() {
        const decks = [];

        baralhos.forEach((deck, deckIndex) => {
            const deckCards = Array.isArray(deck?.cartoes) ? deck.cartoes : [];
            const deckId = String(deck?.id ?? `deck-${deckIndex}`);
            const deckName = String(deck?.nome ?? deck?.titulo ?? 'Baralho').trim();
            const materia = String(deck?.materia ?? '').trim();

            const cards = deckCards
                .map((card, cardIndex) => {
                    const pergunta = String(card?.pergunta ?? '').trim();
                    const resposta = String(card?.resposta ?? '').trim();
                    if (!pergunta || !resposta) return null;

                    const cardId = String(card?.id ?? `card-${cardIndex}`);

                    return {
                        key: `flash::${deckId}::${cardId}`,
                        id: cardId,
                        deckId,
                        deckName,
                        materia,
                        pergunta,
                        resposta
                    };
                })
                .filter(Boolean);

            if (!cards.length) return;

            decks.push({
                key: `deck::${deckId}`,
                id: deckId,
                nome: deckName,
                materia,
                cards,
                quantidade: cards.length
            });
        });

        return decks;
    }

    const notes = buildNotes();
    const decks = buildDecks();

    function populateSubjects() {
        const select = el('quiz-subject');
        const reviewSelect = el('review-subject');
        const names = uniqueText(materias.map(materiaName))
            .sort((a, b) => a.localeCompare(b, 'pt-BR'));

        names.forEach((nome) => {
            if (select) {
                const option = document.createElement('option');
                option.value = nome;
                option.textContent = nome;
                select.appendChild(option);
            }

            if (reviewSelect) {
                const option = document.createElement('option');
                option.value = nome;
                option.textContent = nome;
                reviewSelect.appendChild(option);
            }
        });

        if (select) {
            select.value = '__geral__';
        }
    }

    function currentSearch() {
        return normalize(el('content-search')?.value ?? '');
    }

    function currentSubjectFilter() {
        return String(el('quiz-subject')?.value ?? '__geral__').trim();
    }

    function isGeneralSubjectFilter() {
        return currentSubjectFilter() === '__geral__';
    }

    function currentSubjectLabel() {
        return isGeneralSubjectFilter()
            ? 'Geral'
            : currentSubjectFilter();
    }

    function visibleNotes() {
        const search = currentSearch();
        const subject = normalize(currentSubjectFilter());
        const geral = isGeneralSubjectFilter();

        return notes.filter((note) => {
            const matchesSearch =
                !search ||
                normalize(`${note.title} ${note.text} ${note.date} ${note.materia}`)
                    .includes(search);

            const matchesSubject =
                geral ||
                normalize(note.materia) === subject;

            return matchesSearch && matchesSubject;
        });
    }

    function visibleDecks() {
        const search = currentSearch();
        const subject = normalize(currentSubjectFilter());
        const geral = isGeneralSubjectFilter();

        return decks.filter((deck) => {
            const haystack = normalize(
                `${deck.nome} ${deck.materia} ${deck.cards
                    .map((card) => `${card.pergunta} ${card.resposta}`)
                    .join(' ')}`
            );

            const matchesSearch =
                !search ||
                haystack.includes(search);

            const matchesSubject =
                geral ||
                normalize(deck.materia) === subject;

            return matchesSearch && matchesSubject;
        });
    }

    function truncate(text, max = 105) {
        const value = String(text ?? '').trim();
        return value.length > max ? `${value.slice(0, max - 1)}…` : value;
    }

    function displayedNotes() {
        return visibleNotes().slice(0, COLLAPSED_CONTENT_LIMIT);
    }

    function displayedDecks() {
        return visibleDecks().slice(0, COLLAPSED_CONTENT_LIMIT);
    }

    function updateExpandButton(buttonId, total) {
        const button = el(buttonId);
        if (!button) return;

        const hasMore = total > COLLAPSED_CONTENT_LIMIT;
        button.hidden = !hasMore;

        if (!hasMore) return;

        const remaining = Math.max(0, total - COLLAPSED_CONTENT_LIMIT);

        button.innerHTML =
            `<span>Expandir +${remaining}</span><i class="fa-solid fa-up-right-and-down-left-from-center"></i>`;
    }

    function renderNotes() {
        const list = el('notes-content-list');
        const empty = el('notes-empty');
        const items = visibleNotes();
        const itemsToRender = displayedNotes();

        list.innerHTML = '';
        empty.hidden = items.length > 0;
        list.hidden = items.length === 0;

        itemsToRender.forEach((note) => {
            const label = document.createElement('label');
            label.className = 'selectable-content-item';
            label.dataset.key = note.key;
            label.dataset.type = 'note';

            const checked = state.selectedNoteKeys.has(note.key);
            label.innerHTML = `
                <input class="content-checkbox note-checkbox" type="checkbox" ${checked ? 'checked' : ''}>
                <span class="content-checkmark"><i class="fa-solid fa-check"></i></span>
                <span class="content-item-body">
                    <span class="content-item-meta">
                        <span><i class="fa-regular fa-note-sticky"></i> ${escapeHtml(note.materia || 'Geral')}</span>
                        ${note.date ? `<span>${escapeHtml(note.date)}</span>` : ''}
                    </span>
                    <strong>${escapeHtml(truncate(note.title, 85))}</strong>
                    <small>${escapeHtml(truncate(note.text, 125))}</small>
                </span>
            `;
            list.appendChild(label);
        });

        updateExpandButton(
            'toggle-notes-expand',
            items.length
        );

        updateBulkButtons();
    }

    function renderFlashcards() {
        const list = el('flashcards-content-list');
        const empty = el('flashcards-empty');
        const items = visibleDecks();
        const itemsToRender = displayedDecks();

        list.innerHTML = '';
        empty.hidden = items.length > 0;
        list.hidden = items.length === 0;

        itemsToRender.forEach((deck) => {
            const label = document.createElement('label');
            label.className = 'selectable-content-item flashcard-content-item deck-content-item';
            label.dataset.key = deck.key;
            label.dataset.type = 'deck';

            const checked = state.selectedFlashcardKeys.has(deck.key);
            const qtdLabel = `${deck.quantidade} ${deck.quantidade === 1 ? 'cartão' : 'cartões'}`;

            label.innerHTML = `
                <input class="content-checkbox flashcard-content-checkbox" type="checkbox" ${checked ? 'checked' : ''}>
                <span class="content-checkmark"><i class="fa-solid fa-check"></i></span>
                <span class="content-item-body">
                    <span class="content-item-meta">
                        <span><i class="fa-solid fa-layer-group"></i> Baralho</span>
                        ${deck.materia ? `<span>${escapeHtml(deck.materia)}</span>` : ''}
                    </span>
                    <strong>${escapeHtml(truncate(deck.nome, 100))}</strong>
                    <small>${escapeHtml(qtdLabel)}</small>
                </span>
            `;
            list.appendChild(label);
        });

        updateExpandButton(
            'toggle-decks-expand',
            items.length
        );

        updateBulkButtons();
    }

    function renderContentLists() {
        renderNotes();
        renderFlashcards();
        updateSelectionSummary();
    }

    function selectedNotes() {
        return notes.filter((note) => state.selectedNoteKeys.has(note.key));
    }

    function selectedDecks() {
        return decks.filter((deck) => state.selectedFlashcardKeys.has(deck.key));
    }

    function selectedFlashcards() {
        return selectedDecks().flatMap((deck) => deck.cards);
    }

    function updateSelectionSummary() {
        const noteCount = state.selectedNoteKeys.size;
        const deckCount = state.selectedFlashcardKeys.size;
        const total = noteCount + deckCount;

        el('selected-content-count').textContent =
            `${total} ${total === 1 ? 'conteúdo selecionado' : 'conteúdos selecionados'}`;

        if (!total) {
            el('selected-content-detail').textContent = `Mostrando: ${currentSubjectLabel()}. Escolha pelo menos um item abaixo.`;
        } else {
            const parts = [];
            if (noteCount) parts.push(`${noteCount} ${noteCount === 1 ? 'anotação' : 'anotações'}`);
            if (deckCount) parts.push(`${deckCount} ${deckCount === 1 ? 'baralho' : 'baralhos'}`);
            el('selected-content-detail').textContent = parts.join(' + ');
        }

        el('clear-content-selection').disabled = total === 0;
    }

    function expandedItems() {
        return state.expandedContentType === 'notes'
            ? visibleNotes()
            : visibleDecks();
    }

    function renderExpandedContent() {
        const list = el('expanded-content-list');
        const title = el('content-expand-title');
        const subtitle = el('content-expand-subtitle');
        const icon = el('content-expand-icon');
        const count = el('content-expand-count');
        const selectedCount = el('content-expand-selected-count');
        const bulkButton = el('select-all-expanded-content');

        if (!list || !state.expandedContentType) return;

        const items = expandedItems();
        const isNotes = state.expandedContentType === 'notes';

        title.textContent = isNotes
            ? 'Anotações'
            : 'Baralhos de Flashcards';

        subtitle.textContent = isNotes
            ? `Anotações disponíveis em ${currentSubjectLabel()}.`
            : `Baralhos disponíveis em ${currentSubjectLabel()}.`;

        icon.innerHTML = isNotes
            ? '<i class="fa-regular fa-note-sticky"></i>'
            : '<i class="fa-solid fa-layer-group"></i>';

        count.textContent =
            `${items.length} ${items.length === 1 ? 'item' : 'itens'}`;

        list.innerHTML = '';

        if (!items.length) {
            const empty = document.createElement('div');
            empty.className = 'content-empty expanded-content-empty';
            empty.innerHTML = isNotes
                ? '<i class="fa-regular fa-note-sticky"></i><span>Nenhuma anotação encontrada.</span>'
                : '<i class="fa-solid fa-layer-group"></i><span>Nenhum baralho encontrado.</span>';
            list.appendChild(empty);
            selectedCount.textContent = '0 selecionados';
            bulkButton.disabled = true;
            bulkButton.textContent = 'Selecionar todos';
            return;
        }

        let selected = 0;

        items.forEach((item) => {
            const label = document.createElement('label');
            label.className = isNotes
                ? 'selectable-content-item expanded-selectable-item'
                : 'selectable-content-item flashcard-content-item deck-content-item expanded-selectable-item';
            label.dataset.key = item.key;
            label.dataset.type = isNotes ? 'note' : 'deck';

            const checked = isNotes
                ? state.selectedNoteKeys.has(item.key)
                : state.selectedFlashcardKeys.has(item.key);

            if (checked) selected += 1;

            if (isNotes) {
                label.innerHTML = `
                    <input class="content-checkbox expanded-note-checkbox" type="checkbox" ${checked ? 'checked' : ''}>
                    <span class="content-checkmark"><i class="fa-solid fa-check"></i></span>
                    <span class="content-item-body">
                        <span class="content-item-meta">
                            <span><i class="fa-regular fa-note-sticky"></i> ${escapeHtml(item.materia || 'Geral')}</span>
                            ${item.date ? `<span>${escapeHtml(item.date)}</span>` : ''}
                        </span>
                        <strong>${escapeHtml(item.title)}</strong>
                        <small>${escapeHtml(truncate(item.text, 180))}</small>
                    </span>
                `;
            } else {
                const qtdLabel = `${item.quantidade} ${item.quantidade === 1 ? 'cartão' : 'cartões'}`;
                label.innerHTML = `
                    <input class="content-checkbox expanded-deck-checkbox" type="checkbox" ${checked ? 'checked' : ''}>
                    <span class="content-checkmark"><i class="fa-solid fa-check"></i></span>
                    <span class="content-item-body">
                        <span class="content-item-meta">
                            <span><i class="fa-solid fa-layer-group"></i> Baralho</span>
                            ${item.materia ? `<span>${escapeHtml(item.materia)}</span>` : ''}
                        </span>
                        <strong>${escapeHtml(item.nome)}</strong>
                        <small>${escapeHtml(qtdLabel)}</small>
                    </span>
                `;
            }

            list.appendChild(label);
        });

        selectedCount.textContent =
            `${selected} ${selected === 1 ? 'selecionado' : 'selecionados'}`;

        bulkButton.disabled = false;
        bulkButton.textContent = selected === items.length
            ? 'Desmarcar todos'
            : 'Selecionar todos';
    }

    function openContentExpandModal(type) {
        state.expandedContentType = type;
        renderExpandedContent();

        const modal = el('content-expand-modal');
        modal?.classList.add('open');
        modal?.setAttribute('aria-hidden', 'false');
        document.body.classList.add('quiz-modal-open');
    }

    function closeContentExpandModal() {
        const modal = el('content-expand-modal');
        modal?.classList.remove('open');
        modal?.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('quiz-modal-open');
        state.expandedContentType = null;
        renderContentLists();
    }

    function toggleAllExpandedContent() {
        const items = expandedItems();
        if (!items.length || !state.expandedContentType) return;

        const targetSet = state.expandedContentType === 'notes'
            ? state.selectedNoteKeys
            : state.selectedFlashcardKeys;

        const allSelected = items.every((item) => targetSet.has(item.key));

        items.forEach((item) => {
            if (allSelected) targetSet.delete(item.key);
            else targetSet.add(item.key);
        });

        renderExpandedContent();
        updateSelectionSummary();
        updateBulkButtons();
    }

    function updateBulkButtons() {
        const visibleNoteItems = displayedNotes();
        const allNotesSelected = visibleNoteItems.length > 0 && visibleNoteItems.every((n) => state.selectedNoteKeys.has(n.key));
        el('select-all-notes').textContent = allNotesSelected ? 'Desmarcar visíveis' : 'Selecionar visíveis';
        el('select-all-notes').disabled = visibleNoteItems.length === 0;

        const visibleDeckItems = displayedDecks();
        const allDecksSelected = visibleDeckItems.length > 0 && visibleDeckItems.every((deck) => state.selectedFlashcardKeys.has(deck.key));
        el('select-all-flashcards-content').textContent = allDecksSelected ? 'Desmarcar visíveis' : 'Selecionar visíveis';
        el('select-all-flashcards-content').disabled = visibleDeckItems.length === 0;
    }

    function toggleVisibleNotes() {
        const items = displayedNotes();
        const allSelected = items.length > 0 && items.every((n) => state.selectedNoteKeys.has(n.key));
        items.forEach((note) => {
            if (allSelected) state.selectedNoteKeys.delete(note.key);
            else state.selectedNoteKeys.add(note.key);
        });
        renderContentLists();
    }

    function toggleVisibleFlashcards() {
        const items = displayedDecks();
        const allSelected = items.length > 0 && items.every((deck) => state.selectedFlashcardKeys.has(deck.key));
        items.forEach((deck) => {
            if (allSelected) state.selectedFlashcardKeys.delete(deck.key);
            else state.selectedFlashcardKeys.add(deck.key);
        });
        renderContentLists();
    }

    function clearSelection() {
        state.selectedNoteKeys.clear();
        state.selectedFlashcardKeys.clear();
        renderContentLists();
        setAlert(el('setup-warning'), '');
    }

    function getConfig() {
        const type = document.querySelector('input[name="quiz-type"]:checked')?.value ?? 'multiple';
        const selectedNotesData = selectedNotes();
        const selectedDecksData = selectedDecks();
        const selectedFlashcardsData = selectedFlashcards();

        return {
            filterSubject: currentSubjectFilter(),
            subjectLabel: currentSubjectLabel(),
            selectedNotes: selectedNotesData,
            selectedDecks: selectedDecksData,
            selectedFlashcards: selectedFlashcardsData,
            count: Number(el('quiz-count').value || 10),
            difficulty: el('quiz-difficulty').value,
            type,
            totalContents: selectedNotesData.length + selectedDecksData.length
        };
    }

    function validateConfig(config) {
        if (!config.totalContents) {
            setAlert(el('setup-warning'), 'Selecione pelo menos uma anotação ou um baralho para montar o quiz.', 'error');
            return false;
        }

        setAlert(el('setup-warning'), '');
        return true;
    }

    async function tryGenerateWithAI(config) {
        const payload = {
            materia_selecionada:
                config.filterSubject === '__geral__'
                    ? 'geral'
                    : config.filterSubject,
            quantidade: config.count,
            dificuldade: config.difficulty,
            tipo: config.type,
            baralhos_selecionados: config.selectedDecks.map((deck) => ({
                id: deck.id,
                nome: deck.nome,
                materia: deck.materia,
                quantidade_cartoes: deck.quantidade
            })),
            conteudos: [
                ...config.selectedNotes.map((note) => ({
                    tipo: 'anotacao',
                    id: note.id,
                    titulo: note.title,
                    texto: note.text,
                    data: note.date,
                    materia_id: note.materiaId || null,
                    materia: note.materia || 'Geral'
                })),
                ...config.selectedFlashcards.map((card) => ({
                    tipo: 'flashcard',
                    id: card.id,
                    baralho_id: card.deckId,
                    baralho: card.deckName,
                    materia: card.materia,
                    pergunta: card.pergunta,
                    resposta: card.resposta
                }))
            ]
        };

        let response;

        try {
            response = await fetch(window.QUIZ_CONFIG.aiEndpoint, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload)
            });
        } catch {
            throw new Error(
                'Não foi possível conectar ao gerador do Quiz. Verifique sua conexão e tente novamente.'
            );
        }

        const data = await response
            .json()
            .catch(() => null);

        if (
            !response.ok ||
            !data?.sucesso
        ) {
            throw new Error(
                data?.mensagem ||
                'A IA não conseguiu gerar o quiz agora.'
            );
        }

        if (
            !Array.isArray(data?.questoes) ||
            !data.questoes.length
        ) {
            throw new Error(
                'A IA não retornou questões válidas. Tente novamente.'
            );
        }

        state.recommendedSites =
            Array.isArray(
                data?.sites_recomendados
            )
                ? data.sites_recomendados
                    .filter(
                        (site) =>
                            site &&
                            /^https?:\/\//i.test(
                                String(
                                    site.url ||
                                    ''
                                )
                            )
                    )
                    .slice(
                        0,
                        4
                    )
                : [];

        return data.questoes;
    }

    function createMultipleQuestion(card, pool, difficulty) {
        const correct = card.resposta;
        const distractors = uniqueText(
            shuffle(pool.filter((other) => other.key !== card.key).map((other) => other.resposta))
        )
            .filter((text) => normalize(text) !== normalize(correct))
            .slice(0, 3);

        const generic = [
            'Nenhuma das alternativas anteriores',
            'Essa informação não corresponde ao conteúdo selecionado',
            'A afirmação apresentada está incorreta',
            'Não é possível concluir isso com o material selecionado'
        ];

        while (distractors.length < 3) {
            const next = generic.find((item) => !distractors.includes(item) && normalize(item) !== normalize(correct));
            if (!next) break;
            distractors.push(next);
        }

        const options = shuffle([correct, ...distractors]).slice(0, 4);
        return {
            id: `q_${crypto.randomUUID?.() ?? Math.random().toString(36).slice(2)}`,
            type: 'multiple',
            question: card.pergunta,
            options,
            correctIndex: options.indexOf(correct),
            correctText: correct,
            explanation: `Resposta esperada: ${correct}`,
            topic: card.deckName || card.materia || 'Flashcard selecionado',
            source: 'flashcard',
            difficulty
        };
    }

    function createTrueFalseQuestion(card, pool, difficulty, forceFalse = null) {
        const otherAnswers = pool
            .filter((other) => other.key !== card.key)
            .map((other) => other.resposta)
            .filter(Boolean);

        const makeFalse = forceFalse === null ? Math.random() > 0.5 : forceFalse;
        const canBeFalse = makeFalse && otherAnswers.length > 0;
        const statementAnswer = canBeFalse ? shuffle(otherAnswers)[0] : card.resposta;

        return {
            id: `q_${crypto.randomUUID?.() ?? Math.random().toString(36).slice(2)}`,
            type: 'truefalse',
            question: `A afirmação abaixo está correta?\n${card.pergunta} — ${statementAnswer}`,
            options: ['Verdadeiro', 'Falso'],
            correctIndex: canBeFalse ? 1 : 0,
            correctText: card.resposta,
            explanation: canBeFalse
                ? `Falso. A resposta correta para esse flashcard é: ${card.resposta}`
                : `Verdadeiro. ${card.resposta}`,
            topic: card.deckName || card.materia || 'Flashcard selecionado',
            source: 'flashcard',
            difficulty
        };
    }

    async function generateQuestions(config) {
        // A API recebe somente as anotações e os baralhos marcados pelo aluno.
        // O Quiz não usa automaticamente o restante da matéria.
        const aiQuestions = await tryGenerateWithAI(config);

        return aiQuestions.slice(
            0,
            config.count
        );
    }

    function normalizeQuestion(raw, index) {
        const options = Array.isArray(raw?.options)
            ? raw.options.map(String)
            : Array.isArray(raw?.alternativas)
                ? raw.alternativas.map(String)
                : [];

        let correctIndex = Number.isInteger(raw?.correctIndex)
            ? raw.correctIndex
            : Number.isInteger(raw?.correta)
                ? raw.correta
                : 0;

        if (correctIndex < 0 || correctIndex >= options.length) correctIndex = 0;

        return {
            id: raw?.id ?? `ai_${index}_${Date.now()}`,
            type: raw?.type ?? raw?.tipo ?? 'multiple',
            question: String(raw?.question ?? raw?.pergunta ?? `Questão ${index + 1}`),
            options,
            correctIndex,
            correctText: String(raw?.correctText ?? raw?.resposta ?? options[correctIndex] ?? ''),
            explanation: String(raw?.explanation ?? raw?.explicacao ?? `Resposta correta: ${options[correctIndex] ?? ''}`),
            topic: String(raw?.topic ?? raw?.topico ?? 'Conteúdo selecionado'),
            difficulty: raw?.difficulty ?? state.config?.difficulty ?? 'medium',
            source: raw?.source ?? 'ai',
            sourceType: String(raw?.sourceType ?? raw?.origem ?? 'material'),
            sourceTitle: String(raw?.sourceTitle ?? raw?.fonte_titulo ?? ''),
            sourceUrl: String(raw?.sourceUrl ?? raw?.fonte_url ?? '')
        };
    }

    async function startQuiz() {
        const config = getConfig();
        if (!validateConfig(config)) return;

        const button = el('generate-quiz');
        const original = button.innerHTML;
        button.disabled = true;
        button.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Pesquisando e preparando quiz...';

        try {
            const generated = await generateQuestions(config);

            state.config = config;
            state.questions = generated
                .map(normalizeQuestion)
                .filter((q) => {
                    if (q.type === 'truefalse') {
                        return q.options.length === 2;
                    }

                    return q.options.length === 4;
                });
            state.current = 0;
            state.answers = [];
            state.selectedAnswer = null;
            state.locked = false;

            if (!state.questions.length) throw new Error('Não foi possível criar questões com os conteúdos selecionados.');
            // Não iniciar um Quiz sem registro persistido no servidor.
            const tentativaId = await iniciarTentativaNoBanco(config, state.questions);
            state.tentativaId = tentativaId;
            state.finalizarPromise = null;
            state.terminando = false;

            el('quiz-subject-badge').textContent =
                config.subjectLabel;
            el('quiz-title').textContent =
                config.subjectLabel === 'Geral'
                    ? 'Quiz de revisão geral'
                    : `Quiz de ${config.subjectLabel}`;

            showScreen('quiz');
            renderQuestion();
        } catch (error) {
            setAlert(el('setup-warning'), error?.message || 'Não foi possível gerar o quiz.', 'error');
        } finally {
            button.disabled = false;
            button.innerHTML = original;
        }
    }

    function renderQuestion() {
        const question = state.questions[state.current];
        if (!question) {
            finishQuiz();
            return;
        }

        state.selectedAnswer = null;
        state.locked = false;

        const currentNumber = state.current + 1;
        const total = state.questions.length;
        const percent = Math.round((currentNumber / total) * 100);

        el('question-counter').textContent = `Questão ${currentNumber} de ${total}`;
        el('progress-percent').textContent = `${percent}%`;
        el('progress-bar').style.width = `${percent}%`;
        el('difficulty-badge').textContent = difficultyLabels[question.difficulty] || difficultyLabels[state.config?.difficulty] || 'Média';

        const typeLabel = question.type === 'truefalse'
            ? ['fa-toggle-on', 'Verdadeiro ou falso']
            : ['fa-list-check', 'Múltipla escolha'];
        el('question-type-label').innerHTML = `<i class="fa-solid ${typeLabel[0]}"></i>${typeLabel[1]}`;

        el('question-text').textContent = question.question;
        const list = el('answers-list');
        list.innerHTML = '';
        const letters = ['A', 'B', 'C', 'D', 'E'];

        question.options.forEach((option, index) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'answer-option';
            button.dataset.index = String(index);
            const marker = question.type === 'truefalse' ? (index === 0 ? 'V' : 'F') : (letters[index] ?? String(index + 1));
            button.innerHTML = `<span class="answer-letter">${marker}</span><span>${escapeHtml(option)}</span>`;
            button.addEventListener('click', () => selectAnswer(index));
            list.appendChild(button);
        });

        el('answer-feedback').hidden = true;
        el('answer-feedback').className = 'answer-feedback';

        const sourceLink =
            el('feedback-source');

        if (sourceLink) {
            sourceLink.hidden =
                true;

            sourceLink.removeAttribute(
                'href'
            );
        }

        el('next-question').disabled = true;
        el('next-question').innerHTML = currentNumber === total
            ? 'Ver resultado <i class="fa-solid fa-flag-checkered"></i>'
            : 'Próxima questão <i class="fa-solid fa-arrow-right"></i>';
    }

    function selectAnswer(index) {
        if (state.locked) return;

        const question = state.questions[state.current];
        const correct = index === question.correctIndex;
        state.locked = true;
        state.selectedAnswer = index;
        state.answers[state.current] = {
            questionId: question.id,
            selectedIndex: index,
            correctIndex: question.correctIndex,
            correct,
            question
        };

        [...document.querySelectorAll('.answer-option')].forEach((button) => {
            const buttonIndex = Number(button.dataset.index);
            button.disabled = true;
            if (buttonIndex === question.correctIndex) button.classList.add('correct');
            if (buttonIndex === index && !correct) button.classList.add('wrong');
        });

        const feedback = el('answer-feedback');
        feedback.hidden = false;
        feedback.className = `answer-feedback ${correct ? 'correct' : 'wrong'}`;
        el('feedback-icon').innerHTML = correct
            ? '<i class="fa-solid fa-check"></i>'
            : '<i class="fa-solid fa-xmark"></i>';
        el('feedback-title').textContent = correct ? 'Resposta correta!' : 'Quase! Essa não é a resposta correta.';
        el('feedback-text').textContent = question.explanation;

        const sourceLink =
            el('feedback-source');

        const sourceText =
            el('feedback-source-text');

        if (
            sourceLink &&
            question.sourceUrl &&
            /^https?:\/\//i.test(
                question.sourceUrl
            )
        ) {
            sourceLink.href =
                question.sourceUrl;

            sourceLink.hidden =
                false;

            if (sourceText) {
                sourceText.textContent =
                    question.sourceTitle
                        ? `Fonte complementar: ${question.sourceTitle}`
                        : 'Ver fonte complementar';
            }
        } else if (sourceLink) {
            sourceLink.hidden =
                true;

            sourceLink.removeAttribute(
                'href'
            );
        }

        el('next-question').disabled = false;
    }

    function nextQuestion() {
        if (!state.locked || state.terminando) return;
        state.current += 1;
        if (state.current >= state.questions.length) finishQuiz();
        else renderQuestion();
    }

    function getWrongAnswers() {
        return state.answers.filter((answer) => answer && !answer.correct);
    }

    function buildLocalPerformanceAnalysis() {
        const wrongAnswers = getWrongAnswers();
        const total = state.questions.length;
        const correct = state.answers.filter((answer) => answer?.correct).length;
        const percent = total ? Math.round((correct / total) * 100) : 0;

        const topicCounts = new Map();

        wrongAnswers.forEach((answer) => {
            const topic = String(
                answer?.question?.topic ||
                'Conteúdo selecionado'
            ).trim();

            topicCounts.set(
                topic,
                (topicCounts.get(topic) || 0) + 1
            );
        });

        const rankedTopics = [...topicCounts.entries()]
            .sort((a, b) => b[1] - a[1])
            .map(([topic]) => topic);

        if (!wrongAnswers.length) {
            return {
                resumo:
                    'Você acertou todas as questões. Isso indica um bom domínio do recorte estudado neste quiz.',
                erros:
                    'Não apareceu um padrão de erro nesta tentativa. Ainda assim, vale revisar as explicações das questões mais difíceis para consolidar o conteúdo.',
                melhorar:
                    'Faça uma nova rodada com dificuldade maior ou usando outros conteúdos da mesma matéria para confirmar que o domínio se mantém.',
                foco:
                    'Consolidação e questões mais difíceis do conteúdo estudado.'
            };
        }

        const focus = rankedTopics
            .slice(0, 3)
            .join(', ');

        let resumo =
            `Você acertou ${correct} de ${total} questões (${percent}%). `;

        if (percent >= 70) {
            resumo +=
                'Seu desempenho é bom, mas alguns pontos específicos ainda estão causando erro.';
        } else if (percent >= 50) {
            resumo +=
                'Você já tem uma base, mas ainda há conceitos que precisam ser reforçados antes de avançar.';
        } else {
            resumo +=
                'Os erros estão concentrados o suficiente para indicar que vale revisar a base antes de aumentar a dificuldade.';
        }

        return {
            resumo,
            erros:
                rankedTopics.length
                    ? `Os erros apareceram principalmente em ${focus}.`
                    : 'Os erros não ficaram concentrados em um único tópico.',
            melhorar:
                'Releia as explicações das questões erradas, tente explicar a resposta correta com suas próprias palavras e depois refaça somente os erros.',
            foco:
                focus ||
                'Nos conceitos ligados às questões que você errou.'
        };
    }

    function renderPerformanceAnalysis(analysis) {
        el('performance-analysis-summary').textContent =
            analysis?.resumo ||
            'Confira os principais pontos da sua revisão.';

        el('performance-analysis-errors').textContent =
            analysis?.erros ||
            'Não foi possível identificar um padrão específico de erro.';

        el('performance-analysis-improve').textContent =
            analysis?.melhorar ||
            'Revise as explicações e refaça as questões erradas.';

        el('performance-analysis-focus').textContent =
            analysis?.foco ||
            'Nos tópicos das questões que você errou.';
    }

    async function requestPerformanceAnalysis(tentativaId, gravacaoConclusao) {
        const fallback =
            buildLocalPerformanceAnalysis();
        let analiseFinal = fallback;

        renderPerformanceAnalysis(
            fallback
        );

        const wrongAnswers =
            getWrongAnswers();

        if (!wrongAnswers.length) {
            const loadingNode =
                el('performance-analysis-loading');

            loadingNode.hidden =
                true;

            loadingNode.style.display =
                'none';

            el('performance-analysis-content').hidden =
                false;

            void registrarDiagnostico(fallback, tentativaId, gravacaoConclusao);
            return;
        }

        const loading =
            el('performance-analysis-loading');

        const content =
            el('performance-analysis-content');

        loading.style.removeProperty(
            'display'
        );

        loading.hidden =
            false;

        content.classList.add(
            'is-loading'
        );

        const total =
            state.questions.length;

        const correct =
            state.answers.filter(
                (answer) =>
                    answer?.correct
            ).length;

        const payload = {
            total,
            acertos: correct,
            erros: wrongAnswers.map((answer) => ({
                topico:
                    answer.question?.topic ||
                    'Conteúdo selecionado',
                pergunta:
                    answer.question?.question ||
                    '',
                resposta_marcada:
                    answer.question?.options?.[
                        answer.selectedIndex
                    ] || '',
                resposta_correta:
                    answer.question?.options?.[
                        answer.correctIndex
                    ] || '',
                explicacao:
                    answer.question?.explanation ||
                    ''
            })),
            acertos_por_topico:
                state.answers
                    .filter(
                        (answer) =>
                            answer?.correct
                    )
                    .map(
                        (answer) =>
                            answer.question?.topic ||
                            'Conteúdo selecionado'
                    )
        };

        try {
            const response =
                await fetch(
                    window.QUIZ_CONFIG
                        .analysisEndpoint,
                    {
                        method:
                            'POST',
                        headers: {
                            'Content-Type':
                                'application/json'
                        },
                        body:
                            JSON.stringify(
                                payload
                            )
                    }
                );

            const data =
                await response
                    .json()
                    .catch(
                        () => null
                    );

            if (
                !response.ok ||
                !data?.sucesso ||
                !data?.analise
            ) {
                throw new Error(
                    data?.mensagem ||
                    'Não foi possível gerar a análise.'
                );
            }

            renderPerformanceAnalysis(
                data.analise
            );
            analiseFinal = data.analise;

        } catch {
            // Mantém o diagnóstico local caso a análise por IA falhe.
            renderPerformanceAnalysis(
                fallback
            );

        } finally {
            void registrarDiagnostico(analiseFinal, tentativaId, gravacaoConclusao);
            loading.hidden =
                true;

            loading.style.display =
                'none';

            content.classList.remove(
                'is-loading'
            );

            content.hidden =
                false;
        }
    }

    function renderStudySites() {
        const section =
            el('study-sites-section');

        const list =
            el('study-sites-list');

        if (
            !section ||
            !list
        ) {
            return;
        }

        const sites =
            Array.isArray(
                state.recommendedSites
            )
                ? state.recommendedSites
                : [];

        list.innerHTML =
            '';

        if (
            !sites.length
        ) {
            section.hidden =
                true;

            return;
        }

        sites.forEach(
            (site) => {
                const url =
                    String(
                        site?.url ||
                        ''
                    );

                if (
                    !/^https?:\/\//i.test(
                        url
                    )
                ) {
                    return;
                }

                const card =
                    document.createElement(
                        'a'
                    );

                card.className =
                    'study-site-card';

                card.href =
                    url;

                card.target =
                    '_blank';

                card.rel =
                    'noopener noreferrer';

                const title =
                    String(
                        site?.titulo ||
                        site?.dominio ||
                        'Fonte de estudo'
                    );

                const domain =
                    String(
                        site?.dominio ||
                        ''
                    );

                const reason =
                    String(
                        site?.motivo ||
                        'Fonte útil para aprofundar o conteúdo estudado.'
                    );

                card.innerHTML = `
                    <span class="study-site-card-icon">
                        <i class="fa-solid fa-arrow-up-right-from-square"></i>
                    </span>

                    <span class="study-site-card-copy">
                        <strong>
                            ${escapeHtml(title)}
                        </strong>

                        ${
                            domain
                                ? `<small>${escapeHtml(domain)}</small>`
                                : ''
                        }

                        <p>
                            ${escapeHtml(reason)}
                        </p>
                    </span>

                    <span class="study-site-card-open">
                        Abrir site
                    </span>
                `;

                list.appendChild(
                    card
                );
            }
        );

        section.hidden =
            list.children.length === 0;
    }

    function finishQuiz() {
        if (state.terminando) return;
        state.terminando = true;
        el('next-question').disabled = true;
        const tentativaId = state.tentativaId;
        const indicesRespondidos = state.answers.map((resposta) => resposta.selectedIndex);
        setAlert(el('quiz-save-status'), 'Salvando resultado no banco de dados...');
        const gravacaoConclusao = registrarQuiz('concluir', {
            id: tentativaId,
            respostas: indicesRespondidos
        }).then((retorno) => {
            setAlert(el('quiz-save-status'), 'Resultado salvo no MySQL.', 'success');
            return retorno;
        }).catch((erro) => {
            console.error('FOAG Quiz - falha na gravação:', erro);
            setAlert(el('quiz-save-status'), 'Não foi possível salvar este resultado. Verifique a conexão antes de sair.', 'error');
            toast('Resultado exibido, mas não salvo no MySQL. Verifique a conexão.', 'error');
            return null;
        });
        state.finalizarPromise = gravacaoConclusao;

        const total = state.questions.length;
        const correct = state.answers.filter((answer) => answer?.correct).length;
        const wrong = total - correct;
        const percent = total ? Math.round((correct / total) * 100) : 0;

        el('result-percent').textContent = `${percent}%`;
        el('result-ring').style.setProperty('--score', String(percent));
        el('correct-count').textContent = String(correct);
        el('wrong-count').textContent = String(wrong);
        el('total-count').textContent = String(total);

        let message = 'Continue revisando!';
        let description = 'Cada tentativa ajuda a descobrir quais pontos merecem mais atenção.';
        if (percent >= 90) {
            message = 'Excelente revisão!';
            description = 'Você dominou muito bem os conteúdos escolhidos.';
        } else if (percent >= 70) {
            message = 'Muito bom!';
            description = 'Seu desempenho foi bom. Vale revisar os poucos pontos em que teve dificuldade.';
        } else if (percent >= 50) {
            message = 'Bom começo!';
            description = 'Você já acertou boa parte. Agora foque exatamente nos erros.';
        }

        el('result-message').textContent = message;
        el('result-description').textContent = description;

        const wrongAnswers = getWrongAnswers();
        el('review-summary-text').textContent = wrongAnswers.length
            ? `Você teve dificuldade em ${wrongAnswers.length} ${wrongAnswers.length === 1 ? 'questão' : 'questões'}.`
            : 'Você acertou todas as questões desta revisão.';

        const topics = uniqueText(wrongAnswers.map((answer) => answer.question.topic || 'Conteúdo selecionado'));
        const topicsNode = el('wrong-topics');
        topicsNode.innerHTML = '';
        (topics.length ? topics : ['Conteúdo dominado']).forEach((topic) => {
            const chip = document.createElement('span');
            chip.className = 'topic-chip';
            chip.textContent = topic;
            topicsNode.appendChild(chip);
        });

        el('retry-wrong').disabled = wrongAnswers.length === 0;
        el('create-review-flashcards').disabled = wrongAnswers.length === 0;

        el('performance-analysis-loading').hidden = false;
        el('performance-analysis-content').hidden = false;

        renderStudySites();

        showScreen('result');
        void requestPerformanceAnalysis(tentativaId, gravacaoConclusao);
    }

    async function retryWrong() {
        const wrong = getWrongAnswers();
        if (!wrong.length) {
            toast('Você não tem questões erradas para refazer.', 'success');
            return;
        }

        const novasQuestoes = wrong.map((answer) => ({
            ...answer.question,
            id: `retry_${answer.question.id}_${Date.now()}`
        }));
        const botao = el('retry-wrong');
        botao.disabled = true;
        try {
            const tentativaId = await iniciarTentativaNoBanco(state.config, novasQuestoes, 'revisao_erros');
            state.questions = novasQuestoes;
            state.tentativaId = tentativaId;
            state.finalizarPromise = null;
            state.terminando = false;
            state.current = 0;
            state.answers = [];
            state.selectedAnswer = null;
            state.locked = false;
            el('quiz-title').textContent = 'Revisão dos erros';
            showScreen('quiz');
            renderQuestion();
        } catch (erro) {
            toast(erro?.message || 'Não foi possível registrar a revisão.', 'error');
        } finally {
            botao.disabled = false;
        }
    }

    function buildReviewCards() {
        return getWrongAnswers().map((answer, index) => ({
            tempId: `review_${index}_${Date.now()}`,
            pergunta: answer.question.question,
            resposta: answer.question.correctText || answer.question.options[answer.question.correctIndex] || '',
            explicacao:
                [
                    answer.question.explanation || '',
                    answer.question.sourceUrl
                        ? `Fonte complementar: ${answer.question.sourceUrl}`
                        : ''
                ]
                    .filter(Boolean)
                    .join('\n\n'),
            topico: answer.question.topic || 'Revisão do quiz'
        }));
    }

    function suggestedReviewSubject() {
        if (
            state.config?.filterSubject &&
            state.config.filterSubject !== '__geral__'
        ) {
            return state.config.filterSubject;
        }

        const subjects = uniqueText([
            ...(state.config?.selectedFlashcards?.map((card) => card.materia).filter(Boolean) ?? []),
            ...(state.config?.selectedNotes?.map((note) => note.materia).filter((materia) => materia && normalize(materia) !== 'geral') ?? [])
        ]);

        return subjects.length === 1 ? subjects[0] : '';
    }

    function openFlashcardModal() {
        const cards = buildReviewCards();
        if (!cards.length) {
            toast('Você não errou nenhuma questão neste quiz.', 'success');
            return;
        }

        const list = el('flashcard-preview-list');
        list.innerHTML = '';
        cards.forEach((card, index) => {
            const item = document.createElement('label');
            item.className = 'flashcard-preview';
            item.innerHTML = `
                <input class="review-card-checkbox" type="checkbox" value="${index}" checked>
                <div>
                    <span class="side-label">Frente</span>
                    <strong>${escapeHtml(card.pergunta)}</strong>
                    <span class="side-label" style="margin-top:9px; display:block;">Verso</span>
                    <p>${escapeHtml(card.resposta)}</p>
                </div>
            `;
            list.appendChild(item);
        });

        el('flashcard-modal').dataset.cards = JSON.stringify(cards);
        el('select-all-flashcards').checked = true;
        el('review-subject').value = suggestedReviewSubject();
        updateSelectionCount();
        setAlert(el('flashcard-save-feedback'), '');
        el('flashcard-modal').classList.add('open');
        el('flashcard-modal').setAttribute('aria-hidden', 'false');
    }

    function closeFlashcardModal() {
        el('flashcard-modal').classList.remove('open');
        el('flashcard-modal').setAttribute('aria-hidden', 'true');
    }

    function updateSelectionCount() {
        const checks = [...document.querySelectorAll('.review-card-checkbox')];
        const selected = checks.filter((check) => check.checked).length;
        el('flashcard-selection-count').textContent = `${selected} ${selected === 1 ? 'selecionado' : 'selecionados'}`;
        el('select-all-flashcards').checked = checks.length > 0 && selected === checks.length;
        el('save-review-flashcards').disabled = selected === 0;
    }

    async function saveReviewFlashcards() {
        const allCards = JSON.parse(el('flashcard-modal').dataset.cards || '[]');
        const selectedIndexes = [...document.querySelectorAll('.review-card-checkbox:checked')]
            .map((check) => Number(check.value));
        const selectedCards = selectedIndexes.map((index) => allCards[index]).filter(Boolean);
        const targetSubject = el('review-subject').value.trim();

        if (!targetSubject) {
            setAlert(el('flashcard-save-feedback'), 'Escolha em qual matéria deseja salvar o baralho de revisão.', 'error');
            return;
        }
        if (!selectedCards.length) {
            setAlert(el('flashcard-save-feedback'), 'Selecione pelo menos um flashcard.', 'error');
            return;
        }

        const button = el('save-review-flashcards');
        const original = button.innerHTML;
        button.disabled = true;
        button.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Salvando...';

        try {
            const response = await fetch(window.QUIZ_CONFIG.saveReviewUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ materia: targetSubject, cards: selectedCards })
            });
            const data = await response.json().catch(() => null);
            if (!response.ok || !data?.sucesso) throw new Error(data?.mensagem || 'Não foi possível salvar os flashcards.');

            setAlert(el('flashcard-save-feedback'), `${selectedCards.length} flashcard(s) salvo(s) com sucesso.`, 'success');
            toast('Flashcards de revisão criados!', 'success');
            setTimeout(closeFlashcardModal, 850);
        } catch (error) {
            setAlert(el('flashcard-save-feedback'), error?.message || 'Não foi possível salvar os flashcards.', 'error');
        } finally {
            button.disabled = false;
            button.innerHTML = original;
        }
    }

    function resetQuiz() {
        state.config = null;
        state.questions = [];
        state.current = 0;
        state.answers = [];
        state.selectedAnswer = null;
        state.locked = false;
        state.expandedContentType = null;
        state.recommendedSites = [];
        state.tentativaId = null;
        state.finalizarPromise = null;
        state.terminando = false;

        const studySitesSection =
            el('study-sites-section');

        const studySitesList =
            el('study-sites-list');

        if (studySitesSection) {
            studySitesSection.hidden =
                true;
        }

        if (studySitesList) {
            studySitesList.innerHTML =
                '';
        }

        const analysisLoading =
            el('performance-analysis-loading');

        const analysisContent =
            el('performance-analysis-content');

        if (analysisLoading) {
            analysisLoading.hidden = true;
        }

        if (analysisContent) {
            analysisContent.hidden = false;
            analysisContent.classList.remove('is-loading');
        }

        if (el('performance-analysis-summary')) {
            el('performance-analysis-summary').textContent =
                'Termine o quiz para receber uma análise personalizada.';
            el('performance-analysis-errors').textContent =
                'Seus principais erros aparecerão aqui.';
            el('performance-analysis-improve').textContent =
                'O FOAG vai sugerir uma estratégia prática.';
            el('performance-analysis-focus').textContent =
                'Os conteúdos prioritários aparecerão aqui.';
        }

        document.body.classList.remove('quiz-modal-open');
        el('content-expand-modal')?.classList.remove('open');
        el('content-expand-modal')?.setAttribute('aria-hidden', 'true');
        renderContentLists();
        showScreen('setup');
    }

    function exitQuiz() {
        if (window.confirm('Deseja sair deste quiz? Seu progresso desta tentativa será perdido.')) resetQuiz();
    }

    function bindContentEvents() {
        el('content-search').addEventListener('input', renderContentLists);
        el('quiz-subject').addEventListener('change', () => {
            state.selectedNoteKeys.clear();
            state.selectedFlashcardKeys.clear();
            setAlert(el('setup-warning'), '');
            renderContentLists();
        });
        el('select-all-notes').addEventListener('click', toggleVisibleNotes);
        el('select-all-flashcards-content').addEventListener('click', toggleVisibleFlashcards);
        el('clear-content-selection').addEventListener('click', clearSelection);

        el('toggle-notes-expand')?.addEventListener('click', () => {
            openContentExpandModal('notes');
        });

        el('toggle-decks-expand')?.addEventListener('click', () => {
            openContentExpandModal('decks');
        });

        el('close-content-expand-modal')?.addEventListener('click', closeContentExpandModal);
        el('select-all-expanded-content')?.addEventListener('click', toggleAllExpandedContent);

        el('content-expand-modal')?.addEventListener('click', (event) => {
            if (event.target === el('content-expand-modal')) {
                closeContentExpandModal();
            }
        });

        el('expanded-content-list')?.addEventListener('change', (event) => {
            const item = event.target.closest('.selectable-content-item');
            if (!item) return;

            const input = event.target.closest('input[type="checkbox"]');
            if (!input) return;

            const targetSet = item.dataset.type === 'note'
                ? state.selectedNoteKeys
                : state.selectedFlashcardKeys;

            if (input.checked) targetSet.add(item.dataset.key);
            else targetSet.delete(item.dataset.key);

            renderExpandedContent();
            updateSelectionSummary();
            updateBulkButtons();
        });

        el('notes-content-list').addEventListener('change', (event) => {
            const input = event.target.closest('.note-checkbox');
            if (!input) return;
            const item = input.closest('.selectable-content-item');
            if (input.checked) state.selectedNoteKeys.add(item.dataset.key);
            else state.selectedNoteKeys.delete(item.dataset.key);
            updateSelectionSummary();
            updateBulkButtons();
        });

        el('flashcards-content-list').addEventListener('change', (event) => {
            const input = event.target.closest('.flashcard-content-checkbox');
            if (!input) return;
            const item = input.closest('.selectable-content-item');
            if (input.checked) state.selectedFlashcardKeys.add(item.dataset.key);
            else state.selectedFlashcardKeys.delete(item.dataset.key);
            updateSelectionSummary();
            updateBulkButtons();
        });
    }

    function bindEvents() {
        el('icon-perfil')?.addEventListener('click', () => { window.location.href = '../../perfil/perfil.php'; });
        el('icon-configuracoes')?.addEventListener('click', () => { window.location.href = '../../configuracoes/configuracoes.php'; });
        el('icon-sair')?.addEventListener('click', () => {
            el('logout-modal')?.classList.add('open');
            el('logout-modal')?.setAttribute('aria-hidden', 'false');
        });
        el('cancel-logout')?.addEventListener('click', () => {
            el('logout-modal')?.classList.remove('open');
            el('logout-modal')?.setAttribute('aria-hidden', 'true');
        });
        el('confirm-logout')?.addEventListener('click', () => { window.location.href = '../../login/logout.php'; });
        el('logout-modal')?.addEventListener('click', (event) => {
            if (event.target === el('logout-modal')) {
                el('logout-modal').classList.remove('open');
                el('logout-modal').setAttribute('aria-hidden', 'true');
            }
        });

        bindContentEvents();
        el('generate-quiz').addEventListener('click', startQuiz);
        el('next-question').addEventListener('click', nextQuestion);
        el('exit-quiz').addEventListener('click', exitQuiz);
        el('new-quiz').addEventListener('click', resetQuiz);
        el('retry-wrong').addEventListener('click', retryWrong);
        el('create-review-flashcards').addEventListener('click', openFlashcardModal);
        el('close-flashcard-modal').addEventListener('click', closeFlashcardModal);
        el('cancel-flashcards').addEventListener('click', closeFlashcardModal);
        el('save-review-flashcards').addEventListener('click', saveReviewFlashcards);

        el('flashcard-modal').addEventListener('click', (event) => {
            if (event.target === el('flashcard-modal')) closeFlashcardModal();
        });
        el('select-all-flashcards').addEventListener('change', (event) => {
            document.querySelectorAll('.review-card-checkbox').forEach((check) => { check.checked = event.target.checked; });
            updateSelectionCount();
        });
        el('flashcard-preview-list').addEventListener('change', (event) => {
            if (event.target.matches('.review-card-checkbox')) updateSelectionCount();
        });

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && el('content-expand-modal')?.classList.contains('open')) {
                closeContentExpandModal();
                return;
            }
            if (event.key !== 'Escape') return;
            if (el('flashcard-modal').classList.contains('open')) closeFlashcardModal();
            if (el('logout-modal')?.classList.contains('open')) {
                el('logout-modal').classList.remove('open');
                el('logout-modal').setAttribute('aria-hidden', 'true');
            }
        });
    }

    populateSubjects();
    renderContentLists();
    bindEvents();
})();
