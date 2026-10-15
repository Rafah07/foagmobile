(() => {
  'use strict';
  const $ = id => document.getElementById(id);
  const labels = {sites:'Sites', academic:'Acadêmicos', books:'Livros', videos:'Videoaulas'};
  const icons = {sites:'fa-globe', academic:'fa-graduation-cap', books:'fa-book-open', videos:'fa-circle-play'};
  let current = null;
  let activeFilter = 'all';
  let busy = false;
  const form = $('rs-form');
  const status = $('rs-message');
  const modal = $('rs-history-modal');
  const empty = $('rs-empty');
  const loading = $('rs-loading');
  const results = $('rs-results');
  const submit = $('rs-submit');
  const cards = $('rs-cards');
  const getSourceTypes = () => [...form.querySelectorAll('input[name="sources"]:checked')].map(item => item.value);

  function elt(tag, className, text) {
    const el = document.createElement(tag);
    if (className) el.className = className;
    if (text !== undefined) el.textContent = String(text);
    return el;
  }
  function icon(name) {
    const i = elt('i', `fa-solid ${name}`);
    i.setAttribute('aria-hidden','true');
    return i;
  }
  function info(message, isError = false) {
    status.hidden = false;
    status.classList.toggle('error',isError);
    status.textContent = message;
  }
  function clearStatus() { status.hidden=true; status.textContent=''; }
  async function request(endpoint, data) {
    const res = await fetch(endpoint, {
      method:'POST',credentials:'same-origin',cache:'no-store',
      headers:{'Content-Type':'application/json','Accept':'application/json'},
      body:JSON.stringify({...data,csrf:window.FOAG_RESEARCH_TOKEN})
    });
    let body;
    try { body = await res.json(); } catch (_) { throw new Error('O servidor não retornou uma resposta válida.'); }
    if (!res.ok || !body.sucesso) throw new Error(body.mensagem || 'Não foi possível concluir a operação.');
    return body;
  }
  function toggleBusy(value) {
    busy = value;
    submit.disabled = value;
    submit.querySelector('span').textContent = value ? 'Pesquisando...' : 'Pesquisar com IA';
    submit.querySelector('i:first-child').className = value ? 'fa-solid fa-spinner fa-spin' : 'fa-solid fa-wand-magic-sparkles';
  }
  function makeButton(label,iconName,handler,className='rs-link-btn') {
    const btn = elt('button',className);
    btn.type='button'; btn.append(icon(iconName),document.createTextNode(' '+label));
    btn.addEventListener('click',handler);
    return btn;
  }
  async function copy(text) {
    try {
      if (navigator.clipboard?.writeText) await navigator.clipboard.writeText(text);
      else {
        const ta = elt('textarea'); ta.value=text;ta.style.position='fixed';ta.style.left='-9999px';document.body.append(ta);ta.select();
        if (!document.execCommand('copy')) throw new Error('Falha ao copiar'); ta.remove();
      }
      info('Copiado para a área de transferência.');
    } catch (_) { info('Não foi possível copiar automaticamente. Selecione e copie o link.',true); }
  }
  function makeCard(item) {
    const card = elt('article','rs-result-card');
    const top = elt('div','rs-card-top');
    const badge = elt('span','rs-source-type');badge.append(icon(icons[item.category] || 'fa-link'), document.createTextNode(' '+(labels[item.category]||'Fonte')));
    top.append(badge,elt('span','rs-card-lang',item.language==='en'?'Inglês':item.language==='pt'?'Português':'Idioma não identificado'));
    const title = elt('a','rs-card-title',item.title||item.domain||'Fonte encontrada');
    title.href=item.url;title.target='_blank';title.rel='noopener noreferrer external';
    const summary=elt('p','',item.summary || 'Acesse o material e confira o conteúdo diretamente na fonte.');
    const reason=elt('div','rs-reason');reason.append(icon('fa-lightbulb'),elt('span','',item.why || 'Material relacionado ao tema pesquisado.'));
    const bottom = elt('div','rs-card-bottom');const domain=elt('span','rs-domain',item.domain||'Fonte externa');
    const actions=elt('div','rs-card-actions');actions.append(makeButton('Copiar','fa-regular fa-copy',()=>copy(item.url)));
    const open=elt('a','rs-link-btn');open.href=item.url;open.target='_blank';open.rel='noopener noreferrer external';open.append(icon('fa-arrow-up-right-from-square'),document.createTextNode(' Acessar'));
    actions.append(open);bottom.append(domain,actions);card.append(top,title,summary,reason,bottom);
    return card;
  }
  function drawFilters() {
    const holder=$('rs-type-filters');holder.replaceChildren();
    if (!current) return;
    const totalTypes=new Set(current.results.map(x=>x.category));
    for(const key of ['all',...Object.keys(labels).filter(x=>totalTypes.has(x))]){
      const btn = elt('button','rs-filter'+(activeFilter===key?' active':''),key==='all'?'Todos':labels[key]);
      btn.type='button';btn.setAttribute('aria-pressed',String(activeFilter===key));
      btn.addEventListener('click',()=>{activeFilter=key;drawFilters();drawCards()});holder.append(btn);
    }
  }
  function drawCards(){
    cards.replaceChildren();
    if(!current)return;
    const filtered=current.results.filter(x=>activeFilter==='all'||x.category===activeFilter);
    $('rs-count').textContent=`${filtered.length} ${filtered.length===1?'material encontrado':'materiais encontrados'}`;
    if(!filtered.length)cards.append(elt('div','rs-empty-mini','Nenhum resultado nesta categoria.'));
    else filtered.forEach(x=>cards.append(makeCard(x)));
  }
  function showResearch(data) {
    current=data; activeFilter='all';
    loading.hidden=true; empty.hidden=true; results.hidden=false;
    $('rs-copy-all').hidden=!data.results.length;
    $('rs-result-topic').textContent=data.topic;
    $('rs-result-description').textContent=data.description||'Materiais encontrados por pesquisa na web.';
    $('rs-results-subtitle').textContent='Abra uma fonte para conferir e aprofundar seus estudos.';
    drawFilters();drawCards();
    const missing=Array.isArray(data.missing)?data.missing:[];
    $('rs-missing').hidden=!missing.length;
    $('rs-missing').textContent=missing.length?'Não foram encontrados resultados suficientes para: '+missing.map(x=>labels[x]||x).join(', ')+'. Tente pesquisar novamente com um tema mais específico.':'';
    if(!data.results.length)info('Nenhuma fonte adequada foi encontrada. Tente outra combinação de tema, idiomas e formatos.',true);
    if(matchMedia('(max-width:1100px)').matches)$('rs-results-section').scrollIntoView({behavior:'smooth',block:'start'});
  }
  form.addEventListener('submit',async e=>{
    e.preventDefault(); if(busy)return;
    const topic=$('rs-topic').value.trim(),focus=$('rs-focus').value.trim(),sources=getSourceTypes();
    if(topic.length<3){info('Informe um tema com pelo menos 3 caracteres.',true);$('rs-topic').focus();return;}
    if(!sources.length){info('Escolha pelo menos um tipo de fonte para pesquisar.',true);return;}
    clearStatus();toggleBusy(true);empty.hidden=true;results.hidden=true;loading.hidden=false;
    $('rs-results-subtitle').textContent='Pesquisando na web e organizando os links...';
    try{
      const data=await request('pesquisar.php',{topic,focus,sources,language:form.querySelector('input[name="language"]:checked').value,limit:Number($('rs-limit').value)});
      showResearch(data);
      if(data.historico_salvo===false) info(data.aviso || 'Pesquisa concluída, mas histórico não salvo.',true);
    }catch(error){loading.hidden=true;if(current){results.hidden=false}else{empty.hidden=false};info(error.message || 'Ocorreu um erro na pesquisa.',true);}
    finally{toggleBusy(false)}
  });
  $('rs-copy-all').addEventListener('click',()=>{if(current)copy(current.results.map(x=>`${x.title}\n${x.url}`).join('\n\n'))});
  async function loadHistory(){
    const holder=$('rs-history-list');holder.replaceChildren(elt('p','','Carregando histórico...'));
    try {
      const data=await request('historico.php',{action:'list'});holder.replaceChildren();
      if(!data.history.length){holder.append(elt('p','','Você ainda não fez nenhuma pesquisa.'));return;}
      data.history.forEach(entry=>{
        const line=elt('div','rs-history-item');const badge=elt('div','rs-history-icon');badge.append(icon('fa-magnifying-glass'));
        const text=elt('div','rs-history-main');text.append(elt('strong','',entry.topic),elt('span','',`${entry.count} resultados • ${new Date(entry.created_at).toLocaleDateString('pt-BR')}`));
        const actions=elt('div','rs-history-actions');
        actions.append(makeButton('Abrir','fa-solid fa-arrow-up-right-from-square',async()=>{
          try{const res=await request('historico.php',{action:'get',id:entry.id});modal.hidden=true;showResearch(res.search);clearStatus();}
          catch(err){info(err.message,true)}
        },''));
        const del=makeButton('Excluir','fa-regular fa-trash-can',async()=>{
          if(!confirm('Excluir esta pesquisa do histórico?'))return;
          try{await request('historico.php',{action:'delete',id:entry.id});await loadHistory()}
          catch(err){info(err.message,true)}
        },'rs-delete');actions.append(del);line.append(badge,text,actions);holder.append(line);
      });
    } catch(error){holder.replaceChildren(elt('p','',error.message))}
  }
  $('rs-history-open').addEventListener('click',()=>{modal.hidden=false;loadHistory();$('rs-history-close').focus()});
  $('rs-history-close').addEventListener('click',()=>{modal.hidden=true;$('rs-history-open').focus()});
  modal.addEventListener('click',e=>{if(e.target===modal)modal.hidden=true});
  window.addEventListener('keydown',e=>{if(e.key==='Escape'&&!modal.hidden)modal.hidden=true});
})();
