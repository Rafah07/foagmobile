/* Confirmação reutilizável para ações destrutivas — FOAG */
(function () {
  'use strict';
  let active = false;
  window.foagConfirmar = function (options = {}) {
    if (active) return Promise.resolve(false);
    active = true;
    const previousFocus = document.activeElement;
    const overlay = document.createElement('div');
    overlay.className = 'foag-confirm-backdrop';
    overlay.setAttribute('role', 'presentation');
    overlay.innerHTML = `
      <section class="foag-confirm-box" role="alertdialog" aria-modal="true" aria-labelledby="foag-confirm-title" aria-describedby="foag-confirm-message">
        <div class="foag-confirm-icon" aria-hidden="true"><i class="fa-solid fa-trash-can"></i></div>
        <h2 class="foag-confirm-title" id="foag-confirm-title"></h2>
        <p class="foag-confirm-message" id="foag-confirm-message"></p>
        <div class="foag-confirm-detail" id="foag-confirm-detail" hidden></div>
        <p class="foag-confirm-warning">Esta ação não poderá ser desfeita.</p>
        <div class="foag-confirm-actions">
          <button type="button" class="foag-confirm-cancel">Cancelar</button>
          <button type="button" class="foag-confirm-accept">Sim, excluir</button>
        </div>
      </section>`;
    overlay.querySelector('#foag-confirm-title').textContent = options.titulo || 'Tem certeza?';
    overlay.querySelector('#foag-confirm-message').textContent = options.mensagem || 'Deseja realmente excluir este item?';
    const detail = overlay.querySelector('#foag-confirm-detail');
    if (options.detalhe) { detail.hidden = false; detail.textContent = options.detalhe; }
    const cancel = overlay.querySelector('.foag-confirm-cancel');
    const accept = overlay.querySelector('.foag-confirm-accept');
    if (options.confirmarTexto) accept.textContent = options.confirmarTexto;
    document.body.appendChild(overlay);
    requestAnimationFrame(() => overlay.classList.add('foag-visible'));
    cancel.focus();
    return new Promise(resolve => {
      function finish(answer) {
        overlay.removeEventListener('keydown', handleKeys);
        overlay.remove(); active = false;
        if (previousFocus && previousFocus.isConnected && typeof previousFocus.focus === 'function') previousFocus.focus();
        resolve(answer);
      }
      function handleKeys(event) {
        if (event.key === 'Escape') { event.preventDefault(); finish(false); }
        if (event.key === 'Tab') {
          if (event.shiftKey && document.activeElement === cancel) { event.preventDefault(); accept.focus(); }
          else if (!event.shiftKey && document.activeElement === accept) { event.preventDefault(); cancel.focus(); }
        }
      }
      cancel.addEventListener('click', () => finish(false), { once:true });
      accept.addEventListener('click', () => finish(true), { once:true });
      overlay.addEventListener('click', event => { if (event.target === overlay) finish(false); });
      overlay.addEventListener('keydown', handleKeys);
    });
  };
})();
