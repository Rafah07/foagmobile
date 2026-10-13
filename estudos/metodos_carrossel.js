/* FOAG — Um método central em destaque + navegação circular real.
   Clones nas duas pontas permitem arrastar/deslizar continuamente sem alterar os links reais. */
document.addEventListener('DOMContentLoaded', () => {
  const track = document.getElementById('methods-carousel');
  const prev = document.getElementById('methods-prev');
  const next = document.getElementById('methods-next');
  const counter = document.getElementById('methods-position');
  const fill = document.getElementById('methods-progress-fill');
  if (!track || !prev || !next) return;

  const original = Array.from(track.querySelectorAll(':scope > .method-card'));
  const total = original.length;
  if (!total) return;
  const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
  let physicalIndex = total;
  let logicalIndex = 0;
  let moving = false;
  let resetting = false;
  let pending = [];
  let settleTimer;
  let moveFallback;

  function cloneCard(card, index) {
    const clone = card.cloneNode(true);
    clone.classList.add('method-card--clone');
    clone.dataset.methodIndex = String(index);
    clone.setAttribute('aria-hidden', 'true');
    clone.tabIndex = -1;
    clone.removeAttribute('id');
    clone.querySelectorAll('[id]').forEach(node => node.removeAttribute('id'));
    clone.querySelectorAll('a, button, [tabindex]').forEach(node => { node.tabIndex = -1; });
    return clone;
  }

  // Uma cópia completa em cada extremidade permite o ciclo último -> primeiro
  // e primeiro -> último, inclusive quando o usuário desliza pelo toque.
  const head = original.map(cloneCard);
  const tail = original.map(cloneCard);
  track.prepend(...head);
  track.append(...tail);
  const slides = [...head, ...original, ...tail];

  // As estatísticas de Flashcards/Pomodoro são preenchidas por estudos.js.
  // Mantém também os espelhos visuais atualizados, sem duplicar IDs no DOM.
  original.forEach((card, i) => {
    const text = card.querySelector('.method-info p');
    if (!text || !text.id) return;
    const copies = [head[i], tail[i]];
    const sync = () => copies.forEach(copy => {
      const target = copy.querySelector('.method-info p');
      if (target && target.textContent !== text.textContent) target.textContent = text.textContent;
    });
    new MutationObserver(sync).observe(text, {childList: true, characterData: true, subtree: true});
    sync();
  });

  const wrap = index => ((index % total) + total) % total;
  function positionOf(card) {
    // Coordenadas relativas ao viewport da faixa: não dependem do offsetParent.
    return track.scrollLeft + card.getBoundingClientRect().left - track.getBoundingClientRect().left
      + card.getBoundingClientRect().width / 2 - track.clientWidth / 2;
  }
  function nearest() {
    const center = track.getBoundingClientRect().left + track.clientWidth / 2;
    let closest = physicalIndex;
    let distance = Infinity;
    slides.forEach((slide, i) => {
      const rect = slide.getBoundingClientRect();
      const delta = Math.abs(rect.left + rect.width / 2 - center);
      if (delta < distance) { distance = delta; closest = i; }
    });
    return closest;
  }

  function paint(index) {
    physicalIndex = index;
    logicalIndex = wrap(index);
    slides.forEach((slide, i) => {
      slide.classList.toggle('is-active', i === index);
      slide.classList.toggle('is-near', Math.abs(i - index) === 1);
      if (!slide.classList.contains('method-card--clone')) {
        if (i === index) slide.setAttribute('aria-current', 'true');
        else slide.removeAttribute('aria-current');
      }
    });
    if (counter) {
      counter.textContent = `${String(logicalIndex + 1).padStart(2, '0')} de ${String(total).padStart(2, '0')}`;
      const title = original[logicalIndex].querySelector('h3')?.textContent?.trim() || 'método';
      counter.setAttribute('aria-label', `${title}, método ${logicalIndex + 1} de ${total} em destaque`);
    }
    if (fill) {
      fill.style.width = `${((logicalIndex + 1) / total) * 100}%`;
      fill.style.transform = 'none';
    }
  }

  function reposition(index) {
    resetting = true;
    track.classList.add('methods-is-jumping');
    track.scrollTo({ left: positionOf(slides[index]), behavior: 'instant' });
    paint(index);
    // O snap volta depois do reposicionamento invisível, evitando um flash.
    requestAnimationFrame(() => requestAnimationFrame(() => {
      track.classList.remove('methods-is-jumping');
      resetting = false;
      if (pending.length && !moving) navigate(pending.shift());
    }));
  }

  function finish() {
    clearTimeout(settleTimer);
    clearTimeout(moveFallback);
    if (resetting) return;
    const index = nearest();
    paint(index);
    moving = false;
    if (index < total) {
      reposition(index + total);
    } else if (index >= 2 * total) {
      reposition(index - total);
    } else if (pending.length) {
      navigate(pending.shift());
    }
  }

  function navigate(direction) {
    if (resetting || moving) { pending.push(direction); return; }
    moving = true;
    clearTimeout(settleTimer);
    clearTimeout(moveFallback);
    let target = physicalIndex + direction;
    // Protege a navegação rápida quando os controles são acionados em sequência.
    if (target < 0 || target >= slides.length) {
      moving = false;
      pending.unshift(direction);
      reposition(total + logicalIndex);
      return;
    }
    paint(target);
    track.scrollTo({ left: positionOf(slides[target]), behavior: reducedMotion.matches ? 'instant' : 'smooth' });
    moveFallback = setTimeout(finish, reducedMotion.matches ? 80 : 750);
  }

  prev.disabled = false;
  next.disabled = false;
  prev.addEventListener('click', () => navigate(-1));
  next.addEventListener('click', () => navigate(1));

  track.addEventListener('scroll', () => {
    if (resetting) return;
    paint(nearest());
    clearTimeout(settleTimer);
    settleTimer = setTimeout(finish, 160);
  }, { passive: true });
  track.addEventListener('scrollend', finish, { passive: true });

  track.addEventListener('keydown', event => {
    if (event.target !== track) return;
    if (event.key === 'ArrowRight' || event.key === 'ArrowLeft') {
      event.preventDefault();
      navigate(event.key === 'ArrowRight' ? 1 : -1);
    } else if (event.key === 'Home' || event.key === 'End') {
      event.preventDefault();
      const desired = event.key === 'Home' ? 0 : total - 1;
      pending = [];
      moving = false;
      reposition(total + desired);
    }
  });

  // A margem interna garante um card perfeitamente centralizado em qualquer tela.
  function onResize() {
    const sideSpace = Math.max(0, (track.clientWidth - original[0].getBoundingClientRect().width) / 2);
    track.style.setProperty('--methods-side-space', `${sideSpace}px`);
    if (!moving && !resetting) reposition(total + logicalIndex);
  }
  if ('ResizeObserver' in window) {
    const observer = new ResizeObserver(onResize);
    observer.observe(track);
  } else {
    window.addEventListener('resize', onResize, {passive: true});
  }
  onResize();
});
