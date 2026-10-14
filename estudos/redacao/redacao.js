(() => {
    'use strict';

    const el = (id) =>
        document.getElementById(id);

    const state = {
        lastCorrection: null,
        draftId:
            window.REDACAO_CONFIG
                ?.lastDraft
                ?.id
            ?? null
    };

    const screens = {
        editor:
            el('screen-editor'),

        result:
            el('screen-result')
    };

    let dirty =
        false;

    let saveTimer =
        null;

    function showScreen(name) {
        Object.entries(
            screens
        ).forEach(
            ([key, screen]) => {
                screen.classList.toggle(
                    'active',
                    key === name
                );
            }
        );

        window.scrollTo({
            top: 0,
            behavior: 'smooth'
        });
    }

    function toast(
        message,
        type = ''
    ) {
        const node =
            el('toast');

        node.textContent =
            message;

        node.className =
            `toast ${type}`.trim();

        requestAnimationFrame(
            () => {
                node.classList.add(
                    'show'
                );
            }
        );

        clearTimeout(
            toast.timer
        );

        toast.timer =
            setTimeout(
                () => {
                    node.classList.remove(
                        'show'
                    );
                },
                2600
            );
    }

    function setAlert(
        message,
        type = ''
    ) {
        const node =
            el('editor-warning');

        if (!message) {
            node.hidden =
                true;

            node.textContent =
                '';

            node.className =
                'inline-alert';

            return;
        }

        node.hidden =
            false;

        node.textContent =
            message;

        node.className =
            `inline-alert ${type}`.trim();
    }

    function getThemeMode() {
        return document
            .querySelector(
                'input[name="theme-mode"]:checked'
            )
            ?.value
            ?? 'manual';
    }

    function getEssayData() {
        return {
            id:
                state.draftId,

            modo_tema:
                getThemeMode(),

            tema:
                el('essay-theme')
                    .value
                    .trim(),

            contexto_tema:
                getThemeMode() === 'ai'
                    ? el(
                        'generated-theme-context'
                    ).textContent
                    .trim()
                    : '',

            titulo:
                el('essay-title')
                    .value
                    .trim(),

            texto:
                el('essay-text')
                    .value
                    .trim()
        };
    }

    function countWords(
        text
    ) {
        const value =
            String(
                text ?? ''
            )
                .trim();

        if (!value) {
            return 0;
        }

        return value
            .split(
                /\s+/u
            )
            .filter(Boolean)
            .length;
    }

    function countParagraphs(
        text
    ) {
        const value =
            String(
                text ?? ''
            )
                .trim();

        if (!value) {
            return 0;
        }

        return value
            .split(
                /\n\s*\n|\n+/u
            )
            .map(
                (part) =>
                    part.trim()
            )
            .filter(Boolean)
            .length;
    }

    function updateStats() {
        const text =
            el('essay-text')
                .value;

        el('word-count')
            .textContent =
                String(
                    countWords(
                        text
                    )
                );

        el('char-count')
            .textContent =
                String(
                    text.length
                );

        el('paragraph-count')
            .textContent =
                String(
                    countParagraphs(
                        text
                    )
                );
    }

    function setDraftStatus(
        message,
        saved = false
    ) {
        const node =
            el(
                'autosave-status'
            );

        node.textContent =
            message;

        node.classList.toggle(
            'saved',
            saved
        );
    }

    function markDirty() {
        dirty =
            true;

        setDraftStatus(
            'Alterações não salvas',
            false
        );

        updateStats();

        clearTimeout(
            saveTimer
        );

        saveTimer =
            setTimeout(
                () => {
                    saveDraft(
                        true
                    );
                },
                15000
            );
    }

    function loadLastDraft() {
        const draft =
            window.REDACAO_CONFIG
                ?.lastDraft;

        if (!draft) {
            updateStats();
            return;
        }

        const draftThemeMode =
            draft.modo_tema === 'ai'
                ? 'ai'
                : 'manual';

        const themeRadio =
            document.querySelector(
                `input[name="theme-mode"][value="${draftThemeMode}"]`
            );

        if (themeRadio) {
            themeRadio.checked = true;
        }

        el('essay-theme')
            .value =
                draft.tema
                ?? '';

        updateThemeModeUI(
            false
        );

        if (
            draftThemeMode === 'ai' &&
            draft.tema
        ) {
            showGeneratedTheme(
                draft.tema,
                draft.contexto_tema
                ?? ''
            );
        }

        el('essay-title')
            .value =
                draft.titulo
                ?? '';

        el('essay-text')
            .value =
                draft.texto
                ?? '';

        state.draftId =
            draft.id
            ?? null;

        dirty =
            false;

        updateStats();

        setDraftStatus(
            'Último rascunho carregado',
            true
        );
    }

    async function saveDraft(
        silent = false
    ) {
        const data =
            getEssayData();

        if (
            !data.tema &&
            !data.titulo &&
            !data.texto
        ) {
            if (!silent) {
                toast(
                    'Não há conteúdo para salvar.'
                );
            }

            return;
        }

        const button =
            el('save-draft');

        const original =
            button.innerHTML;

        if (!silent) {
            button.disabled =
                true;

            button.innerHTML =
                '<i class="fa-solid fa-spinner fa-spin"></i> Salvando...';
        }

        try {
            const response =
                await fetch(
                    window.REDACAO_CONFIG
                        .saveDraftUrl,
                    {
                        method:
                            'POST',

                        headers: {
                            'Content-Type':
                                'application/json'
                        },

                        body:
                            JSON.stringify(
                                data
                            )
                    }
                );

            const result =
                await response
                    .json()
                    .catch(
                        () => null
                    );

            if (
                !response.ok ||
                !result?.sucesso
            ) {
                throw new Error(
                    result?.mensagem
                    ||
                    'Não foi possível salvar o rascunho.'
                );
            }

            state.draftId =
                result.rascunho
                    ?.id
                ?? state.draftId;

            dirty =
                false;

            setDraftStatus(
                'Rascunho salvo',
                true
            );

            if (!silent) {
                toast(
                    'Rascunho salvo.',
                    'success'
                );
            }

        } catch (error) {
            setDraftStatus(
                'Não foi possível salvar',
                false
            );

            if (!silent) {
                toast(
                    error?.message
                    ||
                    'Erro ao salvar rascunho.',
                    'error'
                );
            }

        } finally {
            if (!silent) {
                button.disabled =
                    false;

                button.innerHTML =
                    original;
            }
        }
    }

    function updateThemeModeUI(
        clearTheme = true
    ) {
        const mode =
            getThemeMode();

        const manualArea =
            el(
                'manual-theme-area'
            );

        const aiArea =
            el(
                'ai-theme-area'
            );

        if (
            mode === 'ai'
        ) {
            manualArea.hidden =
                true;

            aiArea.hidden =
                false;

            if (
                clearTheme
            ) {
                el('essay-theme')
                    .value =
                        '';

                hideGeneratedTheme();
            }

        } else {
            manualArea.hidden =
                false;

            aiArea.hidden =
                true;

            if (
                clearTheme
            ) {
                el('essay-theme')
                    .value =
                        '';

                hideGeneratedTheme();
            }
        }

        markDirty();
    }

    function hideGeneratedTheme() {
        const empty =
            el(
                'ai-theme-empty'
            );

        const result =
            el(
                'ai-theme-result'
            );

        if (empty) {
            empty.hidden =
                false;
        }

        if (result) {
            result.hidden =
                true;
        }

        el(
            'generated-theme-text'
        ).textContent =
            '';

        el(
            'generated-theme-context'
        ).textContent =
            '';
    }

    function showGeneratedTheme(
        theme,
        context = ''
    ) {
        el(
            'essay-theme'
        ).value =
            theme;

        el(
            'generated-theme-text'
        ).textContent =
            theme;

        const contextNode =
            el(
                'generated-theme-context'
            );

        contextNode.textContent =
            context;

        contextNode.hidden =
            !context;

        el(
            'ai-theme-empty'
        ).hidden =
            true;

        el(
            'ai-theme-result'
        ).hidden =
            false;

        markDirty();
    }

    async function generateTheme() {
        const buttons = [
            el('generate-theme'),
            el('regenerate-theme')
        ].filter(Boolean);

        const originals =
            buttons.map(
                (button) =>
                    button.innerHTML
            );

        buttons.forEach(
            (button) => {
                button.disabled =
                    true;

                button.innerHTML =
                    '<i class="fa-solid fa-spinner fa-spin"></i> Gerando...';
            }
        );

        setAlert(
            ''
        );

        try {
            const response =
                await fetch(
                    window.REDACAO_CONFIG
                        .generateThemeUrl,
                    {
                        method:
                            'POST',

                        headers: {
                            'Content-Type':
                                'application/json'
                        },

                        body:
                            JSON.stringify(
                                {
                                    tipo:
                                        'enem',
                                    evitar_tema:
                                        el(
                                            'essay-theme'
                                        ).value
                                        .trim()
                                }
                            )
                    }
                );

            const result =
                await response
                    .json()
                    .catch(
                        () => null
                    );

            if (
                !response.ok ||
                !result?.sucesso ||
                !result?.tema
            ) {
                throw new Error(
                    result?.mensagem
                    ||
                    'Não foi possível gerar um tema agora.'
                );
            }

            showGeneratedTheme(
                String(
                    result.tema
                ).trim(),
                String(
                    result.contexto
                    ?? ''
                ).trim()
            );

            toast(
                'Novo tema gerado.',
                'success'
            );

        } catch (error) {
            setAlert(
                error?.message
                ||
                'Não foi possível gerar o tema.',
                'error'
            );

        } finally {
            buttons.forEach(
                (button, index) => {
                    button.disabled =
                        false;

                    button.innerHTML =
                        originals[index];
                }
            );
        }
    }

    function validateEssay(
        data
    ) {
        if (!data.tema) {
            setAlert(
                'Informe o tema da redação.',
                'error'
            );

            return false;
        }

        if (!data.texto) {
            setAlert(
                'Digite ou cole sua redação antes de solicitar a correção.',
                'error'
            );

            return false;
        }

        if (
            countWords(
                data.texto
            ) < 80
        ) {
            setAlert(
                'A redação está muito curta para uma análise completa. Continue desenvolvendo o texto.',
                'error'
            );

            return false;
        }

        setAlert(
            ''
        );

        return true;
    }

    async function correctEssay() {
        const data =
            getEssayData();

        if (
            !validateEssay(
                data
            )
        ) {
            return;
        }

        const button =
            el('correct-essay');

        const original =
            button.innerHTML;

        button.disabled =
            true;

        button.innerHTML =
            '<i class="fa-solid fa-spinner fa-spin"></i> Analisando redação...';

        try {
            await saveDraft(
                true
            );

            const correctionData =
                getEssayData();

            const response =
                await fetch(
                    window.REDACAO_CONFIG
                        .correctionUrl,
                    {
                        method:
                            'POST',

                        headers: {
                            'Content-Type':
                                'application/json'
                        },

                        body:
                            JSON.stringify(
                                {
                                    ...correctionData,
                                    modelo:
                                        'enem'
                                }
                            )
                    }
                );

            const result =
                await response
                    .json()
                    .catch(
                        () => null
                    );

            if (
                !response.ok ||
                !result?.sucesso
            ) {
                throw new Error(
                    result?.mensagem
                    ||
                    'Não foi possível corrigir a redação.'
                );
            }

            if (result.historico_salvo === false) {
                toast(result.aviso || 'Correção exibida, mas histórico não foi salvo.', 'error');
            }

            state.lastCorrection =
                result.correcao;

            renderCorrection(
                result.correcao
            );

            showScreen(
                'result'
            );

        } catch (error) {
            setAlert(
                error?.message
                ||
                'Não foi possível corrigir a redação.',
                'error'
            );

        } finally {
            button.disabled =
                false;

            button.innerHTML =
                original;
        }
    }

    function renderCorrection(
        correction
    ) {
        const total =
            Math.max(
                0,
                Math.min(
                    1000,
                    Number(
                        correction
                            ?.nota_total
                        ?? correction
                            ?.score_total
                        ?? 0
                    )
                )
            );

        el('score-total')
            .textContent =
                String(
                    Math.round(
                        total
                    )
                );

        el('score-ring')
            .style
            .setProperty(
                '--score',
                String(
                    total
                )
            );

        el('score-message')
            .textContent =
                correction
                    ?.titulo_resultado
                ??
                scoreMessage(
                    total
                );

        el('score-summary')
            .textContent =
                correction
                    ?.resumo
                ??
                'Confira a análise detalhada abaixo.';

        const calibrationNote =
            el('calibration-note');

        if (calibrationNote) {
            const calibration =
                correction
                    ?.calibracao;

            if (calibration) {
                const grades = [
                    `Avaliador 1: ${calibration.avaliador_1 ?? '-'}`,
                    `Avaliador 2: ${calibration.avaliador_2 ?? '-'}`
                ];

                if (
                    calibration
                        .terceiro_usado
                ) {
                    grades.push(
                        `Avaliador 3: ${calibration.avaliador_3 ?? '-'}`
                    );
                }

                calibrationNote.hidden =
                    false;

                calibrationNote.innerHTML = `
                    <i class="fa-solid fa-scale-balanced"></i>
                    ${escapeHtml(
                        grades.join(' • ')
                    )}
                    <br>
                    <span>
                        Calibração: Matriz oficial do ENEM e padrões pedagógicos
                        da Cartilha do Participante do Inep 2026.
                    </span>
                `;
            } else {
                calibrationNote.hidden =
                    true;

                calibrationNote.textContent =
                    '';
            }
        }

        renderCompetencies(
            correction
                ?.competencias
            ?? []
        );

        renderFeedbackList(
            'strengths-list',
            correction
                ?.pontos_fortes
            ?? []
        );

        renderFeedbackList(
            'improvements-list',
            correction
                ?.melhorias
            ?? []
        );

        renderAnnotations(
            correction
                ?.observacoes
            ?? correction
                ?.anotacoes
            ?? []
        );
    }

    function scoreMessage(
        score
    ) {
        if (score >= 900) {
            return 'Excelente desempenho';
        }

        if (score >= 700) {
            return 'Bom desempenho';
        }

        if (score >= 500) {
            return 'Há uma boa base';
        }

        return 'Vamos fortalecer sua redação';
    }

    function renderCompetencies(
        competencies
    ) {
        const container =
            el(
                'competencies-result'
            );

        container.innerHTML =
            '';

        const labels = [
            'Norma-padrão',
            'Compreensão do tema',
            'Argumentação',
            'Coesão',
            'Proposta de intervenção'
        ];

        const list =
            Array.isArray(
                competencies
            )
                ? competencies
                : [];

        for (
            let index = 0;
            index < 5;
            index++
        ) {
            const item =
                list[index]
                ?? {};

            const score =
                Math.max(
                    0,
                    Math.min(
                        200,
                        Number(
                            item.nota
                            ?? item.score
                            ?? 0
                        )
                    )
                );

            const card =
                document.createElement(
                    'article'
                );

            card.className =
                'competency-result';

            card.innerHTML = `
                <div class="competency-top">
                    <strong>
                        C${index + 1} — ${escapeHtml(
                            item.nome
                            ?? labels[index]
                        )}
                    </strong>

                    <span>
                        ${Math.round(score)}/200
                    </span>
                </div>

                <div class="competency-track">
                    <div
                        class="competency-bar"
                        style="width:${score / 2}%"
                    ></div>
                </div>

                <p>
                    ${escapeHtml(
                        item.feedback
                        ?? 'Sem comentário.'
                    )}
                </p>
            `;

            container
                .appendChild(
                    card
                );
        }
    }

    function renderFeedbackList(
        id,
        items
    ) {
        const container =
            el(id);

        container.innerHTML =
            '';

        const list =
            Array.isArray(
                items
            )
                ? items
                : [];

        if (!list.length) {
            const empty =
                document.createElement(
                    'div'
                );

            empty.className =
                'feedback-item';

            empty.innerHTML = `
                <i class="fa-solid fa-circle-info"></i>
                <span>
                    Nenhum comentário adicional.
                </span>
            `;

            container
                .appendChild(
                    empty
                );

            return;
        }

        list.forEach(
            (text) => {
                const item =
                    document.createElement(
                        'div'
                    );

                item.className =
                    'feedback-item';

                item.innerHTML = `
                    <i class="fa-solid fa-chevron-right"></i>
                    <span>
                        ${escapeHtml(
                            typeof text === 'string'
                                ? text
                                : text?.texto
                                ?? text?.feedback
                                ?? ''
                        )}
                    </span>
                `;

                container
                    .appendChild(
                        item
                    );
            }
        );
    }

    function renderAnnotations(
        items
    ) {
        const container =
            el(
                'annotations-list'
            );

        container.innerHTML =
            '';

        const list =
            Array.isArray(
                items
            )
                ? items
                : [];

        if (!list.length) {
            const empty =
                document.createElement(
                    'div'
                );

            empty.className =
                'annotation-item';

            empty.innerHTML = `
                <p>
                    Nenhum trecho específico foi destacado.
                </p>
            `;

            container
                .appendChild(
                    empty
                );

            return;
        }

        list.forEach(
            (item) => {
                const card =
                    document.createElement(
                        'article'
                    );

                card.className =
                    'annotation-item';

                card.innerHTML = `
                    <p class="annotation-quote">
                        “${escapeHtml(
                            item.trecho
                            ?? ''
                        )}”
                    </p>

                    <p>
                        ${escapeHtml(
                            item.comentario
                            ?? item.feedback
                            ?? ''
                        )}
                    </p>
                `;

                container
                    .appendChild(
                        card
                    );
            }
        );
    }

    async function clearEssay() {
        const hasContent =
            el('essay-theme')
                .value
                .trim()
            ||
            el('essay-title')
                .value
                .trim()
            ||
            el('essay-text')
                .value
                .trim();

        if (hasContent) {
            const shouldReset =
                await appConfirm(
                    'Deseja limpar o texto atual?',
                    {
                        title:
                            'Nova redação',
                        confirmText:
                            'Sim, limpar',
                        cancelText:
                            'Voltar',
                        variant:
                            'danger'
                    }
                );

            if (!shouldReset) {
                return;
            }
        }

        const manualThemeRadio =
            document.querySelector(
                'input[name="theme-mode"][value="manual"]'
            );

        if (
            manualThemeRadio
        ) {
            manualThemeRadio.checked =
                true;
        }

        el('essay-theme')
            .value =
                '';

        hideGeneratedTheme();

        if (
            el(
                'manual-theme-area'
            )
        ) {
            el(
                'manual-theme-area'
            ).hidden =
                false;
        }

        if (
            el(
                'ai-theme-area'
            )
        ) {
            el(
                'ai-theme-area'
            ).hidden =
                true;
        }

        el('essay-title')
            .value =
                '';

        el('essay-text')
            .value =
                '';

        state.draftId =
            null;

        dirty =
            false;

        updateStats();

        setDraftStatus(
            'Rascunho não salvo'
        );

        setAlert(
            ''
        );
    }

    function newEssay() {
        clearEssay();
        showScreen(
            'editor'
        );
    }

    function escapeHtml(
        value
    ) {
        return String(
            value ?? ''
        )
            .replaceAll(
                '&',
                '&amp;'
            )
            .replaceAll(
                '<',
                '&lt;'
            )
            .replaceAll(
                '>',
                '&gt;'
            )
            .replaceAll(
                '"',
                '&quot;'
            )
            .replaceAll(
                "'",
                '&#039;'
            );
    }

    function setupHeader() {
        el('icon-configuracoes')
            ?.addEventListener(
                'click',
                () => {
                    window.location.href =
                        '../../configuracoes/configuracoes.php';
                }
            );

        el('icon-perfil')
            ?.addEventListener(
                'click',
                () => {
                    window.location.href =
                        '../../config/perfil.php';
                }
            );

        el('icon-sair')
            ?.addEventListener(
                'click',
                openLogout
            );

        el('cancel-logout')
            ?.addEventListener(
                'click',
                closeLogout
            );

        el('close-logout')
            ?.addEventListener(
                'click',
                closeLogout
            );

        el('global-dialog-cancel')
            ?.addEventListener(
                'click',
                () => closeAppDialog(
                    false
                )
            );

        el('global-dialog-confirm')
            ?.addEventListener(
                'click',
                () => closeAppDialog(
                    true
                )
            );

        el('close-global-dialog')
            ?.addEventListener(
                'click',
                () => closeAppDialog(
                    false
                )
            );

        el('confirm-logout')
            ?.addEventListener(
                'click',
                () => {
                    window.location.href =
                        '../../login/logout.php';
                }
            );

        el('logout-modal')
            ?.addEventListener(
                'click',
                (event) => {
                    if (
                        event.target ===
                        el(
                            'logout-modal'
                        )
                    ) {
                        closeLogout();
                    }
                }
            );

        el('global-dialog-modal')
            ?.addEventListener(
                'click',
                (event) => {
                    if (
                        event.target ===
                        el(
                            'global-dialog-modal'
                        )
                    ) {
                        closeAppDialog(
                            false
                        );
                    }
                }
            );
    }

    let lastModalTrigger =
        null;

    function openLogout() {
        const modal =
            el(
                'logout-modal'
            );

        if (!modal) {
            return;
        }

        lastModalTrigger =
            document.activeElement;

        modal.classList.add(
            'open'
        );

        modal.setAttribute(
            'aria-hidden',
            'false'
        );

        document.body
            .classList
            .add(
                'redacao-modal-open'
            );

        requestAnimationFrame(
            () => {
                el('cancel-logout')
                    ?.focus();
            }
        );
    }

    function closeLogout() {
        const modal =
            el(
                'logout-modal'
            );

        if (!modal) {
            return;
        }

        modal.classList.remove(
            'open'
        );

        modal.setAttribute(
            'aria-hidden',
            'true'
        );

        document.body
            .classList
            .remove(
                'redacao-modal-open'
            );

        if (
            lastModalTrigger &&
            typeof lastModalTrigger
                .focus === 'function'
        ) {
            lastModalTrigger.focus();
        }

        lastModalTrigger =
            null;
    }

    
    let activeAppDialogResolver =
        null;

    let appDialogTrigger =
        null;

    function setDialogVariant(
        variant = 'warning'
    ) {
        const iconBox =
            el('global-dialog-icon');

        const iconSymbol =
            el('global-dialog-icon-symbol');

        const label =
            el('global-dialog-label');

        if (!iconBox || !iconSymbol || !label) {
            return;
        }

        iconBox.className =
            'dialog-icon';

        if (variant === 'danger') {
            iconBox.classList.add('dialog-icon-danger');
            iconSymbol.className =
                'fa-solid fa-triangle-exclamation';
            label.textContent =
                'Atenção';
            return;
        }

        if (variant === 'success') {
            iconBox.classList.add('dialog-icon-success');
            iconSymbol.className =
                'fa-solid fa-circle-check';
            label.textContent =
                'Aviso';
            return;
        }

        iconBox.classList.add('dialog-icon-warning');
        iconSymbol.className =
            'fa-solid fa-circle-question';
        label.textContent =
            'Confirmação';
    }

    function closeAppDialog(
        result = false
    ) {
        const modal =
            el('global-dialog-modal');

        if (!modal) {
            return;
        }

        modal.classList.remove('open');
        modal.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('redacao-modal-open');

        const resolver =
            activeAppDialogResolver;

        activeAppDialogResolver =
            null;

        if (
            appDialogTrigger &&
            typeof appDialogTrigger.focus === 'function'
        ) {
            appDialogTrigger.focus();
        }

        appDialogTrigger =
            null;

        if (typeof resolver === 'function') {
            resolver(result);
        }
    }

    function openAppDialog({
        title = 'Deseja continuar?',
        description = 'Confirme sua ação para continuar.',
        confirmText = 'Confirmar',
        cancelText = 'Cancelar',
        variant = 'warning',
        allowCancel = true
    } = {}) {
        const modal =
            el('global-dialog-modal');

        if (!modal) {
            return Promise.resolve(false);
        }

        appDialogTrigger =
            document.activeElement;

        el('global-dialog-title').textContent =
            title;
        el('global-dialog-description').textContent =
            description;

        const cancelBtn =
            el('global-dialog-cancel');

        const confirmBtn =
            el('global-dialog-confirm');

        const actions =
            el('global-dialog-actions');

        confirmBtn.textContent =
            confirmText;

        cancelBtn.textContent =
            cancelText;

        cancelBtn.hidden =
            !allowCancel;

        actions.classList.toggle(
            'dialog-single-action',
            !allowCancel
        );

        setDialogVariant(variant);

        modal.classList.add('open');
        modal.setAttribute('aria-hidden', 'false');
        document.body.classList.add('redacao-modal-open');

        return new Promise((resolve) => {
            activeAppDialogResolver =
                resolve;

            requestAnimationFrame(() => {
                (
                    allowCancel
                        ? cancelBtn
                        : confirmBtn
                )?.focus();
            });
        });
    }

    function appConfirm(
        message,
        options = {}
    ) {
        return openAppDialog({
            title:
                options.title ||
                'Confirmar ação',
            description:
                message ||
                'Deseja continuar?',
            confirmText:
                options.confirmText ||
                'Confirmar',
            cancelText:
                options.cancelText ||
                'Cancelar',
            variant:
                options.variant ||
                'warning',
            allowCancel: true
        });
    }

function bindEvents() {
        [
            'essay-theme',
            'essay-title',
            'essay-text'
        ].forEach(
            (id) => {
                el(id)
                    ?.addEventListener(
                        'input',
                        markDirty
                    );
            }
        );

        document
            .querySelectorAll(
                'input[name="theme-mode"]'
            )
            .forEach(
                (radio) => {
                    radio.addEventListener(
                        'change',
                        () => {
                            updateThemeModeUI(
                                true
                            );
                        }
                    );
                }
            );

        el('generate-theme')
            ?.addEventListener(
                'click',
                generateTheme
            );

        el('regenerate-theme')
            ?.addEventListener(
                'click',
                generateTheme
            );

        el('save-draft')
            ?.addEventListener(
                'click',
                () => {
                    saveDraft(
                        false
                    );
                }
            );

        el('clear-essay')
            ?.addEventListener(
                'click',
                clearEssay
            );

        el('correct-essay')
            ?.addEventListener(
                'click',
                correctEssay
            );

        el('edit-essay')
            ?.addEventListener(
                'click',
                () => {
                    showScreen(
                        'editor'
                    );
                }
            );

        el('rewrite-essay')
            ?.addEventListener(
                'click',
                () => {
                    showScreen(
                        'editor'
                    );

                    el('essay-text')
                        ?.focus();
                }
            );

        el('new-essay')
            ?.addEventListener(
                'click',
                newEssay
            );

        window.addEventListener(
            'beforeunload',
            (event) => {
                if (!dirty) {
                    return;
                }

                event.preventDefault();
                event.returnValue =
                    '';
            }
        );

        document.addEventListener(
            'keydown',
            (event) => {
                const modal =
                    el(
                        'logout-modal'
                    );

                const isOpen =
                    modal
                        ?.classList
                        .contains(
                            'open'
                        );

                if (!isOpen) {
                    return;
                }

                if (
                    event.key ===
                    'Escape'
                ) {
                    event.preventDefault();
                    closeLogout();
                    return;
                }

                if (
                    event.key !==
                    'Tab'
                ) {
                    return;
                }

                const focusable =
                    [
                        ...modal
                            .querySelectorAll(
                                'button:not([disabled]), a[href], input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'
                            )
                    ];

                if (!focusable.length) {
                    return;
                }

                const first =
                    focusable[0];

                const last =
                    focusable[
                        focusable.length - 1
                    ];

                if (
                    event.shiftKey &&
                    document.activeElement ===
                        first
                ) {
                    event.preventDefault();
                    last.focus();

                } else if (
                    !event.shiftKey &&
                    document.activeElement ===
                        last
                ) {
                    event.preventDefault();
                    first.focus();
                }
            }
        );
    }

    
        document.addEventListener(
            'keydown',
            (event) => {
                const modal =
                    el('global-dialog-modal');

                if (
                    !modal
                        ?.classList
                        .contains(
                            'open'
                        )
                ) {
                    return;
                }

                if (
                    event.key ===
                    'Escape'
                ) {
                    event.preventDefault();
                    closeAppDialog(
                        false
                    );
                    return;
                }

                if (
                    event.key !==
                    'Tab'
                ) {
                    return;
                }

                const focusable =
                    [
                        ...modal
                            .querySelectorAll(
                                'button:not([disabled]):not([hidden]), a[href], input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'
                            )
                    ];

                if (!focusable.length) {
                    return;
                }

                const first =
                    focusable[0];

                const last =
                    focusable[
                        focusable.length - 1
                    ];

                if (
                    event.shiftKey &&
                    document.activeElement ===
                        first
                ) {
                    event.preventDefault();
                    last.focus();
                } else if (
                    !event.shiftKey &&
                    document.activeElement ===
                        last
                ) {
                    event.preventDefault();
                    first.focus();
                }
            }
        );

loadLastDraft();
    bindEvents();
    setupHeader();
})();
