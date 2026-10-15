document.addEventListener(
  'DOMContentLoaded',
  () => {

    const modal =
      document.getElementById(
        'ai-deck-modal'
      );

    if (!modal) {
      return;
    }

    const materiasData =
      window.MATERIAS_DATA &&
      typeof window.MATERIAS_DATA ===
        'object'
        ? window.MATERIAS_DATA
        : {
            materias: []
          };

    const materias =
      Array.isArray(
        materiasData.materias
      )
        ? materiasData.materias
        : [];

    const anotacoes =
      Array.isArray(
        window.ANOTACOES_DATA
      )
        ? window.ANOTACOES_DATA
        : [];

    const GENERATE_URL =
      window
        .FLASHCARDS_AI_GENERATE_URL ||
      'gerar_baralho_ia.php';

    const SAVE_URL =
      window
        .FLASHCARDS_AI_SAVE_URL ||
      'salvar_baralho_ia.php';

    const openButton =
      document.getElementById(
        'open-ai-deck-modal'
      );

    const closeButton =
      document.getElementById(
        'close-ai-deck-modal'
      );

    const cancelButton =
      document.getElementById(
        'cancel-ai-deck'
      );

    const generateButton =
      document.getElementById(
        'generate-ai-deck'
      );

    const regenerateButton =
      document.getElementById(
        'ai-regenerate-deck'
      );

    const saveButton =
      document.getElementById(
        'save-ai-deck'
      );

    const backButton =
      document.getElementById(
        'back-ai-deck'
      );

    const subjectSelect =
      document.getElementById(
        'ai-deck-subject'
      );

    const countSelect =
      document.getElementById(
        'ai-deck-count'
      );

    const difficultySelect =
      document.getElementById(
        'ai-deck-difficulty'
      );

    const topicInput =
      document.getElementById(
        'ai-deck-topic'
      );

    const researchInput =
      document.getElementById(
        'ai-deck-research'
      );

    const topicArea =
      document.getElementById(
        'ai-topic-area'
      );

    const notesArea =
      document.getElementById(
        'ai-notes-area'
      );

    const notesList =
      document.getElementById(
        'ai-notes-list'
      );

    const notesEmpty =
      document.getElementById(
        'ai-notes-empty'
      );

    const selectAllNotesButton =
      document.getElementById(
        'ai-select-all-notes'
      );

    const configStep =
      document.getElementById(
        'ai-deck-config-step'
      );

    const loadingStep =
      document.getElementById(
        'ai-deck-loading-step'
      );

    const loadingText =
      document.getElementById(
        'ai-deck-loading-text'
      );

    const previewStep =
      document.getElementById(
        'ai-deck-preview-step'
      );

    const previewName =
      document.getElementById(
        'ai-preview-name'
      );

    const previewDescription =
      document.getElementById(
        'ai-preview-description'
      );

    const previewCount =
      document.getElementById(
        'ai-preview-count'
      );

    const previewCards =
      document.getElementById(
        'ai-preview-cards'
      );

    const sourcesBox =
      document.getElementById(
        'ai-research-sources'
      );

    const sourcesList =
      document.getElementById(
        'ai-research-sources-list'
      );

    let preview =
      null;

    let selectedNoteIds =
      new Set();

    let lastTrigger =
      null;


    function toast(
      message
    ) {

      if (
        typeof window
          .foagFlashcardsToast ===
        'function'
      ) {

        window
          .foagFlashcardsToast(
            message
          );

        return;
      }

      console.log(
        message
      );
    }


    function sourceMode() {

      return (
        document
          .querySelector(
            'input[name="ai-deck-source"]:checked'
          )
          ?.value ||
        'tema'
      );

    }


    function populateSubjects() {

      subjectSelect.innerHTML =
        '';

      if (!materias.length) {

        const option =
          document
            .createElement(
              'option'
            );

        option.value =
          '';

        option.textContent =
          'Nenhuma matéria cadastrada';

        subjectSelect
          .appendChild(
            option
          );

        subjectSelect.disabled =
          true;

        return;
      }

      subjectSelect.disabled =
        false;

      materias.forEach(
        (materia) => {

          const nome =
            String(
              materia?.nome ||
              ''
            ).trim();

          if (!nome) {
            return;
          }

          const option =
            document
              .createElement(
                'option'
              );

          option.value =
            nome;

          option.textContent =
            nome;

          subjectSelect
            .appendChild(
              option
            );

        }
      );

    }


    function notesForSubject() {

      const selectedSubject =
        String(
          subjectSelect?.value ||
          ''
        )
          .trim()
          .toLowerCase();

      return anotacoes.filter(
        (note) => {

          const noteSubject =
            String(
              note?.materia ||
              ''
            )
              .trim()
              .toLowerCase();

          return (
            selectedSubject &&
            noteSubject ===
              selectedSubject
          );

        }
      );

    }


    function shortText(
      value,
      max = 180
    ) {

      const text =
        String(
          value ||
          ''
        )
          .replace(
            /\s+/g,
            ' '
          )
          .trim();

      if (
        text.length <= max
      ) {
        return text;
      }

      return (
        text.slice(
          0,
          max
        )
        + '…'
      );

    }


    function renderNotes() {

      if (
        !notesList ||
        !notesEmpty
      ) {
        return;
      }

      notesList.innerHTML =
        '';

      selectedNoteIds =
        new Set();

      const available =
        notesForSubject();

      notesEmpty.hidden =
        available.length > 0;

      notesList.hidden =
        available.length === 0;

      selectAllNotesButton.disabled =
        available.length === 0;

      available.forEach(
        (note) => {

          const label =
            document
              .createElement(
                'label'
              );

          label.className =
            'ai-note-item';

          const checkbox =
            document
              .createElement(
                'input'
              );

          checkbox.type =
            'checkbox';

          checkbox.value =
            String(
              note.id ||
              ''
            );

          checkbox.addEventListener(
            'change',
            () => {

              if (
                checkbox.checked
              ) {

                selectedNoteIds
                  .add(
                    checkbox.value
                  );

              } else {

                selectedNoteIds
                  .delete(
                    checkbox.value
                  );

              }

              updateSelectAllText();

            }
          );

          const copy =
            document
              .createElement(
                'span'
              );

          const title =
            document
              .createElement(
                'strong'
              );

          title.textContent =
            String(
              note.titulo ||
              'Anotação'
            );

          const text =
            document
              .createElement(
                'p'
              );

          text.textContent =
            shortText(
              note.texto,
              220
            );

          copy.appendChild(
            title
          );

          copy.appendChild(
            text
          );

          label.appendChild(
            checkbox
          );

          label.appendChild(
            copy
          );

          notesList
            .appendChild(
              label
            );

        }
      );

      updateSelectAllText();

    }


    function updateSelectAllText() {

      const available =
        notesForSubject();

      const allSelected =
        available.length > 0 &&
        available.every(
          (note) =>
            selectedNoteIds
              .has(
                String(
                  note.id ||
                  ''
                )
              )
        );

      selectAllNotesButton
        .textContent =
          allSelected
            ? 'Desmarcar todas'
            : 'Selecionar todas';

    }


    function toggleSelectAllNotes() {

      const available =
        notesForSubject();

      if (!available.length) {
        return;
      }

      const allSelected =
        available.every(
          (note) =>
            selectedNoteIds
              .has(
                String(
                  note.id ||
                  ''
                )
              )
        );

      selectedNoteIds =
        new Set(
          allSelected
            ? []
            : available
                .map(
                  (note) =>
                    String(
                      note.id ||
                      ''
                    )
                )
        );

      notesList
        .querySelectorAll(
          'input[type="checkbox"]'
        )
        .forEach(
          (checkbox) => {

            checkbox.checked =
              selectedNoteIds
                .has(
                  checkbox.value
                );

          }
        );

      updateSelectAllText();

    }


    function updateSourceMode() {

      const mode =
        sourceMode();

      topicArea.hidden =
        mode !== 'tema';

      notesArea.hidden =
        mode !==
        'anotacoes';

      if (
        mode ===
        'anotacoes'
      ) {

        renderNotes();

      }

    }


    function setStep(
      step
    ) {

      configStep.hidden =
        step !==
        'config';

      loadingStep.hidden =
        step !==
        'loading';

      previewStep.hidden =
        step !==
        'preview';

    }


    function resetModal() {

      preview =
        null;

      selectedNoteIds =
        new Set();

      const topicRadio =
        document
          .querySelector(
            'input[name="ai-deck-source"][value="tema"]'
          );

      if (topicRadio) {
        topicRadio.checked =
          true;
      }

      topicInput.value =
        '';

      researchInput.checked =
        false;

      countSelect.value =
        '15';

      difficultySelect.value =
        'medium';

      if (
        subjectSelect.options
          .length
      ) {

        subjectSelect
          .selectedIndex =
            0;

      }

      previewName.value =
        '';

      previewDescription.value =
        '';

      previewCards.innerHTML =
        '';

      sourcesList.innerHTML =
        '';

      sourcesBox.hidden =
        true;

      updateSourceMode();

      setStep(
        'config'
      );

    }


    function openModal() {

      if (!materias.length) {

        toast(
          'Cadastre uma matéria antes de gerar um baralho com IA.'
        );

        return;
      }

      lastTrigger =
        document.activeElement;

      populateSubjects();

      resetModal();

      modal.classList.add(
        'open'
      );

      modal.setAttribute(
        'aria-hidden',
        'false'
      );

      document.body.style
        .overflow =
          'hidden';

      setTimeout(
        () => {

          subjectSelect
            ?.focus();

        },
        40
      );

    }


    function closeModal() {

      modal.classList.remove(
        'open'
      );

      modal.setAttribute(
        'aria-hidden',
        'true'
      );

      document.body.style
        .removeProperty(
          'overflow'
        );

      if (
        lastTrigger &&
        typeof lastTrigger
          .focus ===
        'function'
      ) {

        lastTrigger.focus();

      }

      lastTrigger =
        null;

    }


    function selectedNotesPayload() {

      return notesForSubject()
        .filter(
          (note) =>
            selectedNoteIds
              .has(
                String(
                  note.id ||
                  ''
                )
              )
        )
        .map(
          (note) => ({
            id:
              String(
                note.id ||
                ''
              ),
            titulo:
              String(
                note.titulo ||
                'Anotação'
              ),
            texto:
              String(
                note.texto ||
                ''
              ),
            materia:
              String(
                note.materia ||
                ''
              )
          })
        );

    }


    function generationPayload() {

      return {
        materia:
          String(
            subjectSelect?.value ||
            ''
          ).trim(),

        modo:
          sourceMode(),

        tema:
          String(
            topicInput?.value ||
            ''
          ).trim(),

        quantidade:
          Number(
            countSelect?.value ||
            15
          ),

        dificuldade:
          String(
            difficultySelect
              ?.value ||
            'medium'
          ),

        pesquisar_web:
          Boolean(
            researchInput
              ?.checked
          ),

        anotacoes:
          selectedNotesPayload()
      };

    }


    function validateGeneration(
      payload
    ) {

      if (!payload.materia) {

        toast(
          'Escolha uma matéria.'
        );

        return false;
      }

      if (
        payload.modo ===
        'tema' &&
        !payload.tema
      ) {

        toast(
          'Digite o conteúdo que deseja transformar em flashcards.'
        );

        topicInput?.focus();

        return false;
      }

      if (
        payload.modo ===
        'anotacoes' &&
        !payload.anotacoes.length
      ) {

        toast(
          'Selecione pelo menos uma anotação.'
        );

        return false;
      }

      return true;

    }


    function updatePreviewCount() {

      const total =
        Array.isArray(
          preview?.cartoes
        )
          ? preview.cartoes
              .length
          : 0;

      previewCount.textContent =
        `${total} ${
          total === 1
            ? 'cartão'
            : 'cartões'
        }`;

    }


    function createSourceLink(
      card
    ) {

      if (
        !card?.fonte_url ||
        !/^https?:\/\//i.test(
          String(
            card.fonte_url
          )
        )
      ) {

        return null;

      }

      const link =
        document
          .createElement(
            'a'
          );

      link.className =
        'ai-research-source';

      link.href =
        card.fonte_url;

      link.target =
        '_blank';

      link.rel =
        'noopener noreferrer';

      const icon =
        document
          .createElement(
            'i'
          );

      icon.className =
        'fa-solid fa-arrow-up-right-from-square';

      const label =
        document
          .createElement(
            'span'
          );

      label.textContent =
        String(
          card.fonte_titulo ||
          'Fonte complementar'
        );

      link.appendChild(
        icon
      );

      link.appendChild(
        label
      );

      return link;

    }


    function renderPreviewCards() {

      previewCards.innerHTML =
        '';

      if (
        !preview ||
        !Array.isArray(
          preview.cartoes
        )
      ) {

        updatePreviewCount();

        return;
      }

      preview.cartoes
        .forEach(
          (
            card,
            index
          ) => {

            const article =
              document
                .createElement(
                  'article'
                );

            article.className =
              'ai-preview-card';

            const head =
              document
                .createElement(
                  'div'
                );

            head.className =
              'ai-preview-card-head';

            const number =
              document
                .createElement(
                  'span'
                );

            number.className =
              'ai-preview-card-number';

            number.textContent =
              `Cartão ${index + 1}`;

            const remove =
              document
                .createElement(
                  'button'
                );

            remove.type =
              'button';

            remove.className =
              'ai-preview-remove';

            remove.title =
              'Excluir cartão';

            remove.innerHTML =
              '<i class="fa-regular fa-trash-can"></i>';

            remove.addEventListener(
              'click',
              () => {

                preview.cartoes
                  .splice(
                    index,
                    1
                  );

                renderPreviewCards();

              }
            );

            head.appendChild(
              number
            );

            head.appendChild(
              remove
            );

            const fields =
              document
                .createElement(
                  'div'
                );

            fields.className =
              'ai-preview-card-fields';

            const questionGroup =
              document
                .createElement(
                  'div'
                );

            questionGroup.className =
              'field-group';

            const questionLabel =
              document
                .createElement(
                  'label'
                );

            questionLabel.className =
              'lbl';

            questionLabel.textContent =
              'Pergunta';

            const question =
              document
                .createElement(
                  'textarea'
                );

            question.className =
              'input';

            question.maxLength =
              500;

            question.value =
              String(
                card.pergunta ||
                ''
              );

            question.addEventListener(
              'input',
              () => {

                card.pergunta =
                  question.value;

              }
            );

            questionGroup
              .appendChild(
                questionLabel
              );

            questionGroup
              .appendChild(
                question
              );

            const answerGroup =
              document
                .createElement(
                  'div'
                );

            answerGroup.className =
              'field-group';

            const answerLabel =
              document
                .createElement(
                  'label'
                );

            answerLabel.className =
              'lbl';

            answerLabel.textContent =
              'Resposta';

            const answer =
              document
                .createElement(
                  'textarea'
                );

            answer.className =
              'input';

            answer.maxLength =
              1000;

            answer.value =
              String(
                card.resposta ||
                ''
              );

            answer.addEventListener(
              'input',
              () => {

                card.resposta =
                  answer.value;

              }
            );

            answerGroup
              .appendChild(
                answerLabel
              );

            answerGroup
              .appendChild(
                answer
              );

            fields.appendChild(
              questionGroup
            );

            fields.appendChild(
              answerGroup
            );

            article.appendChild(
              head
            );

            article.appendChild(
              fields
            );

            const source =
              createSourceLink(
                card
              );

            if (source) {

              source.style
                .marginTop =
                  '9px';

              article
                .appendChild(
                  source
                );

            }

            previewCards
              .appendChild(
                article
              );

          }
        );

      updatePreviewCount();

    }


    function renderSources(
      sources
    ) {

      sourcesList.innerHTML =
        '';

      const validSources =
        Array.isArray(
          sources
        )
          ? sources
              .filter(
                (source) =>
                  source &&
                  /^https?:\/\//i
                    .test(
                      String(
                        source.url ||
                        ''
                      )
                    )
              )
              .slice(
                0,
                8
              )
          : [];

      sourcesBox.hidden =
        validSources.length === 0;

      validSources.forEach(
        (source) => {

          const link =
            document
              .createElement(
                'a'
              );

          link.className =
            'ai-research-source';

          link.href =
            source.url;

          link.target =
            '_blank';

          link.rel =
            'noopener noreferrer';

          const title =
            String(
              source.titulo ||
              source.dominio ||
              'Fonte'
            );

          const icon =
            document
              .createElement(
                'i'
              );

          icon.className =
            'fa-solid fa-arrow-up-right-from-square';

          const label =
            document
              .createElement(
                'span'
              );

          label.textContent =
            title;

          link.appendChild(
            icon
          );

          link.appendChild(
            label
          );

          sourcesList
            .appendChild(
              link
            );

        }
      );

    }


    function renderPreview(
      data
    ) {

      preview = {
        nome:
          String(
            data?.baralho
              ?.nome ||
            ''
          ),
        descricao:
          String(
            data?.baralho
              ?.descricao ||
            ''
          ),
        cartoes:
          Array.isArray(
            data?.baralho
              ?.cartoes
          )
            ? data.baralho
                .cartoes
                .map(
                  (card) => ({
                    pergunta:
                      String(
                        card?.pergunta ||
                        ''
                      ),
                    resposta:
                      String(
                        card?.resposta ||
                        ''
                      ),
                    fonte_titulo:
                      String(
                        card
                          ?.fonte_titulo ||
                        ''
                      ),
                    fonte_url:
                      String(
                        card
                          ?.fonte_url ||
                        ''
                      )
                  })
                )
            : [],
        fontes:
          Array.isArray(
            data?.fontes
          )
            ? data.fontes
            : []
      };

      previewName.value =
        preview.nome;

      previewDescription.value =
        preview.descricao;

      renderPreviewCards();

      renderSources(
        preview.fontes
      );

      setStep(
        'preview'
      );

    }


    async function generateDeck() {

      const payload =
        generationPayload();

      if (
        !validateGeneration(
          payload
        )
      ) {
        return;
      }

      setStep(
        'loading'
      );

      loadingText.textContent =
        payload
          .pesquisar_web
          ? 'Pesquisando o tema e organizando os cartões mais úteis para revisão.'
          : 'A IA está organizando os pontos mais importantes do conteúdo.';

      try {

        const response =
          await fetch(
            GENERATE_URL,
            {
              method:
                'POST',
              credentials:
                'same-origin',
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
            result?.mensagem ||
            'Não foi possível gerar o baralho agora.'
          );

        }

        if (
          !Array.isArray(
            result?.baralho
              ?.cartoes
          ) ||
          !result.baralho
            .cartoes.length
        ) {

          throw new Error(
            'A IA não retornou cartões válidos.'
          );

        }

        renderPreview(
          result
        );

      } catch (
        error
      ) {

        console.error(
          'Erro ao gerar baralho com IA:',
          error
        );

        setStep(
          'config'
        );

        toast(
          error?.message ||
          'Erro ao gerar o baralho.'
        );

      }

    }


    function previewPayload() {

      return {
        materia:
          String(
            subjectSelect
              ?.value ||
            ''
          ).trim(),

        nome:
          String(
            previewName
              ?.value ||
            ''
          ).trim(),

        descricao:
          String(
            previewDescription
              ?.value ||
            ''
          ).trim(),

        cartoes:
          Array.isArray(
            preview?.cartoes
          )
            ? preview.cartoes
                .map(
                  (card) => ({
                    pergunta:
                      String(
                        card?.pergunta ||
                        ''
                      ).trim(),
                    resposta:
                      String(
                        card?.resposta ||
                        ''
                      ).trim(),
                    fonte_titulo:
                      String(
                        card
                          ?.fonte_titulo ||
                        ''
                      ).trim(),
                    fonte_url:
                      String(
                        card
                          ?.fonte_url ||
                        ''
                      ).trim()
                  })
                )
            : [],

        fontes:
          Array.isArray(
            preview?.fontes
          )
            ? preview.fontes
            : []
      };

    }


    async function saveDeck() {

      const payload =
        previewPayload();

      if (!payload.nome) {

        toast(
          'Dê um nome ao baralho.'
        );

        previewName?.focus();

        return;
      }

      payload.cartoes =
        payload.cartoes
          .filter(
            (card) =>
              card.pergunta &&
              card.resposta
          );

      if (
        !payload.cartoes
          .length
      ) {

        toast(
          'Mantenha pelo menos um cartão válido antes de salvar.'
        );

        return;
      }

      const original =
        saveButton.innerHTML;

      saveButton.disabled =
        true;

      saveButton.innerHTML =
        '<i class="fa-solid fa-spinner fa-spin"></i> Salvando...';

      try {

        const response =
          await fetch(
            SAVE_URL,
            {
              method:
                'POST',
              credentials:
                'same-origin',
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
            result?.mensagem ||
            'Não foi possível salvar o baralho.'
          );

        }

        if (
          result.baralho &&
          typeof window
            .foagFlashcardsAdicionarBaralho ===
            'function'
        ) {

          window
            .foagFlashcardsAdicionarBaralho(
              result.baralho
            );

        }

        closeModal();

        let message =
          `Baralho “${payload.nome}” criado com ${payload.cartoes.length} cartões.`;

        const stars =
          Number(
            result?.pontos
              ?.estrelas ||
            0
          );

        if (stars > 0) {

          message +=
            ` +${stars} estrelas!`;

        }

        toast(
          message
        );

      } catch (
        error
      ) {

        console.error(
          'Erro ao salvar baralho com IA:',
          error
        );

        toast(
          error?.message ||
          'Erro ao salvar o baralho.'
        );

      } finally {

        saveButton.disabled =
          false;

        saveButton.innerHTML =
          original;

      }

    }


    openButton
      ?.addEventListener(
        'click',
        openModal
      );

    closeButton
      ?.addEventListener(
        'click',
        closeModal
      );

    cancelButton
      ?.addEventListener(
        'click',
        closeModal
      );

    backButton
      ?.addEventListener(
        'click',
        () => {

          setStep(
            'config'
          );

        }
      );

    generateButton
      ?.addEventListener(
        'click',
        generateDeck
      );

    regenerateButton
      ?.addEventListener(
        'click',
        generateDeck
      );

    saveButton
      ?.addEventListener(
        'click',
        saveDeck
      );

    selectAllNotesButton
      ?.addEventListener(
        'click',
        toggleSelectAllNotes
      );

    subjectSelect
      ?.addEventListener(
        'change',
        () => {

          if (
            sourceMode() ===
            'anotacoes'
          ) {

            renderNotes();

          }

        }
      );

    document
      .querySelectorAll(
        'input[name="ai-deck-source"]'
      )
      .forEach(
        (radio) => {

          radio.addEventListener(
            'change',
            updateSourceMode
          );

        }
      );

    modal.addEventListener(
      'click',
      (event) => {

        if (
          event.target ===
          modal
        ) {

          closeModal();

        }

      }
    );

    document
      .addEventListener(
        'keydown',
        (event) => {

          if (
            event.key ===
              'Escape' &&
            modal.classList
              .contains(
                'open'
              )
          ) {

            closeModal();

          }

        }
      );

    populateSubjects();

  }
);
