document.addEventListener('DOMContentLoaded', () => {
  'use strict';
  const $ = id => document.getElementById(id);
  const C = {
    blue: ['#38a5ff','#65b6f7','#98cfff','#79bff6','#4a9ddc','#b5dcff','#8abbf1','#5da3ec'],
    multi: ['#38a5ff','#ad8af4','#fb9a67','#6ec3a1','#f1bd59','#ed8baf','#8da0ef','#51bfc9'],
    pastel: ['#9fbdec','#cbb9f5','#f8bfb4','#9dd9c3','#f2d496','#dfb3df','#b0d4ee','#c0e0ab']
  };
  const state = { id:null, title:'', mode:'ai', nodes:[], layout:'cascade', palette:'blue', scale:1, panX:0, panY:0, selectedId:null, dirty:false, undo:[], pending:false, isEditor:false, moving:null };
  let draftMode = 'ai';
  const edit = { id:null };
  const fields = {
    topic:$('mm-topic'), knowledge:$('mm-knowledge'), depth:$('mm-depth'), branches:$('mm-branches'), palette:$('mm-palette'), include:$('mm-include'),
    source:$('mm-compose'), editor:$('mm-editor'), stage:$('mm-stage'), svg:$('mm-links'), nodes:$('mm-nodes'), canvas:$('mm-canvas')
  };
  let statusTimer;
  const uid = () => 'n' + Date.now().toString(36) + Math.random().toString(36).slice(2,8);
  const valLayout = () => document.querySelector('input[name="mm-layout"]:checked')?.value || 'cascade';
  const getOptions = () => ({layout:valLayout(),depth:fields.depth.value,branches:Number(fields.branches.value),palette:fields.palette.value,include:fields.include.value});
  const setLayout = layout => {
    const input = document.querySelector(`input[name="mm-layout"][value="${layout}"]`);
    if (input) input.checked = true;
    document.querySelectorAll('.mm-layout-option').forEach(label => label.classList.toggle('selected', !!label.querySelector('input:checked')));
  };
  function setMode(mode) {
    draftMode = mode === 'manual' ? 'manual' : 'ai';
    const isManual = draftMode === 'manual';
    for (const name of ['ai', 'manual']) {
      const selected = name === draftMode;
      const btn = $('mm-mode-' + name);
      btn.classList.toggle('active', selected);
      btn.setAttribute('aria-pressed', String(selected));
    }
    document.querySelectorAll('.mm-ai-only').forEach(el => { el.hidden = isManual; });
    $('mm-topic-required').hidden = isManual;
    fields.topic.required = !isManual;
    $('mm-compose-heading').textContent = isManual ? 'Dê um nome ao seu mapa' : 'Conte sobre o que você quer estudar';
    $('mm-compose-help').textContent = isManual
      ? 'O nome é opcional: você também pode editar o tema central depois.'
      : 'Escreva com suas palavras. A IA organiza os conceitos e suas relações.';
    fields.topic.placeholder = isManual ? 'Ex.: Meu mapa mental (opcional)' : 'Ex.: Segunda Guerra Mundial, fotossíntese, equações...';
    $('mm-compose-note').textContent = isManual
      ? 'Modo manual: nenhum texto será enviado à IA. Adicione e edite ramos livremente, depois salve na sua conta.'
      : 'O texto enviado será processado pela IA para montar seu mapa. Revise as informações geradas.';
    $('mm-generate').innerHTML = isManual
      ? '<i class="fa-solid fa-pen-ruler"></i> Abrir mapa em branco <i class="fa-solid fa-arrow-right"></i>'
      : '<i class="fa-solid fa-wand-magic-sparkles"></i> Gerar mapa com IA <i class="fa-solid fa-arrow-right"></i>';
  }
  function updateEditorMode() {
    const manual = state.mode === 'manual';
    $('mm-origin-label').textContent = manual ? 'CRIADO POR VOCÊ' : 'MAPA COM IA';
    $('mm-editor-help').textContent = manual
      ? 'Comece em “Novo ramo”, depois edite ou arraste os blocos para organizar suas ideias.'
      : 'Arraste os tópicos para reorganizar. Clique em um bloco para editá-lo.';
  }
  function notice(message, type='info') {
    const el=$('mm-status');
    clearTimeout(statusTimer); el.textContent=message; el.className='mm-status '+type; el.hidden=false;
    el.scrollIntoView({behavior:'smooth',block:'nearest'});
    statusTimer=setTimeout(()=>{el.hidden=true},6500);
  }
  async function api(url, data) {
    const response=await fetch(url,{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json'},credentials:'same-origin',body:JSON.stringify({...data,csrf:window.FOAG_MM_TOKEN})});
    let result;
    try { result=await response.json(); } catch (_) { throw Error('Resposta inesperada do servidor. Verifique sua sessão e o PHP.'); }
    if(!response.ok || !result.sucesso) throw Error(result.mensagem || 'Não foi possível completar a ação.');
    return result;
  }
  function setBusy(value) {
    state.pending=value; const btn=$('mm-generate'); btn.disabled=value;
    $('mm-mode-ai').disabled=value; $('mm-mode-manual').disabled=value;
    btn.innerHTML=value?'<span class="mm-loading"><i class="fa-solid fa-spinner"></i> Organizando seu conhecimento...</span>':'<i class="fa-solid fa-wand-magic-sparkles"></i> Gerar mapa com IA <i class="fa-solid fa-arrow-right"></i>';
  }
  function showEditor(on) {
    state.isEditor=on; fields.source.hidden=on; fields.editor.hidden=!on;
    $('mm-step-one').classList.toggle('active',!on); $('mm-step-two').classList.toggle('active',on);
    $('mm-step-two').disabled=!state.nodes.length;
    if(on) {
      $('mm-editor-title').textContent=state.title;
      updateEditorMode();
      requestAnimationFrame(()=>{render();fit();});
    }
    window.scrollTo({top:0,behavior:'smooth'});
  }
  const cloneNodes = () => state.nodes.map(n=>({...n}));
  function checkpoint() {
    state.undo.push(cloneNodes());
    if(state.undo.length>35) state.undo.shift();
    $('mm-undo').disabled=false;
  }
  function changed() { state.dirty=true; $('mm-save').innerHTML='<i class="fa-regular fa-floppy-disk"></i> Salvar mapa'; }
  function generateNodes(map) {
    let nodes=[];
    const root=uid();
    nodes.push({id:root,parent:null,title:(map.title || fields.topic.value).slice(0,100),detail:'',x:0,y:0});
    (map.branches || []).slice(0,8).forEach(branch=>{
      const id=uid();
      nodes.push({id,parent:root,title:(branch.title || 'Tópico').slice(0,100),detail:(branch.detail || '').slice(0,350),x:0,y:0});
      (branch.children || []).slice(0,5).forEach(child=>{
        nodes.push({id:uid(),parent:id,title:(child.title || 'Subtópico').slice(0,100),detail:(child.detail || '').slice(0,350),x:0,y:0});
      });
    });
    return nodes;
  }
  const NODE_W=210, NODE_H=134, ROOT_W=240, ROOT_H=110;
  const rootNode=()=>state.nodes.find(n=>n.parent===null);
  const childrenOf = id => state.nodes.filter(n=>n.parent===id);
  function layoutNodes() {
    const root=rootNode();if(!root)return;
    const branches=childrenOf(root.id);
    const palette=state.layout;
    if(palette==='cascade') {
      const col=290, yGap=174, width=Math.max(1,branches.length)*col;
      root.x=Math.round(width/2-ROOT_W/2);root.y=40;
      branches.forEach((b,i)=>{
        b.x=i*col+38; b.y=265;
        const descendants=childrenOf(b.id);
        descendants.forEach((c,j)=>{c.x=b.x;c.y=b.y+(j+1)*yGap});
      });
    } else if(palette==='horizontal') {
      const stride=195, y0=100;
      const count=Math.max(branches.length,1);
      root.x=60;root.y=y0+(count-1)*stride/2;
      branches.forEach((b,i)=>{
        b.x=400;b.y=y0+i*stride;
        const descendants=childrenOf(b.id);
        descendants.forEach((c,j)=>{c.x=750+j%2*250; c.y=b.y+(j-Math.floor((descendants.length-1)/2))*100});
      });
    } else {
      root.x=800;root.y=690;
      branches.forEach((b,i)=>{
        const angle=(i/Math.max(1,branches.length))*Math.PI*2-Math.PI/2;
        b.x=root.x+Math.cos(angle)*380+(ROOT_W-NODE_W)/2;
        b.y=root.y+Math.sin(angle)*330+(ROOT_H-NODE_H)/2;
        const descendants=childrenOf(b.id);
        descendants.forEach((c,j)=>{
          const offset=(j-(descendants.length-1)/2)*.27;
          c.x=Math.round(root.x+Math.cos(angle+offset)*700);
          c.y=Math.round(root.y+Math.sin(angle+offset)*650);
        });
      });
    }
    // Nodes added manually may have grandchildren. Arrange all depths safely.
    let seen=new Set([root.id,...branches.map(b=>b.id),...branches.flatMap(b=>childrenOf(b.id).map(c=>c.id))]);
    state.nodes.filter(n=>!seen.has(n.id)).forEach((n)=>{
      const p=state.nodes.find(k=>k.id===n.parent);
      if(!p)return;
      const sisters=childrenOf(p.id),idx=sisters.indexOf(n);
      const dir=palette==='horizontal'?1:0;
      n.x=p.x+(dir?280:Math.max(0,(idx%3)*220));
      n.y=p.y+(dir?(idx-(sisters.length-1)/2)*155:200+Math.floor(idx/3)*165);
    });
  }
  function branchIndex(n) {
    const root=rootNode(); if(!root)return 0;
    let current=n,limit=0;
    while(current.parent && current.parent!==root.id && limit++<50) {
      current=state.nodes.find(p=>p.id===current.parent)||current;
    }
    return Math.max(0,childrenOf(root.id).findIndex(p=>p.id===current.id));
  }
  function nodeColor(n) { return C[state.palette]?.[branchIndex(n)%8] || C.blue[0]; }
  function applyTransform() {
    fields.stage.style.transform=`translate(${state.panX}px,${state.panY}px) scale(${state.scale})`;
    $('mm-zoom-label').textContent=Math.round(state.scale*100)+'%';
  }
  function measure(n) {
    const el=fields.nodes.querySelector(`[data-id="${CSS.escape(n.id)}"]`);
    return {w:el?.offsetWidth|| (n.parent?NODE_W:ROOT_W),h:el?.offsetHeight||(n.parent?NODE_H:ROOT_H)};
  }
  function updateLinks() {
    fields.svg.replaceChildren();
    const visible=new Map(state.nodes.map(n=>[n.id,n]));
    for(const n of state.nodes) {
      const p=n.parent && visible.get(n.parent);
      if(!p)continue;
      const ps=measure(p), ns=measure(n);
      const sx=p.x+ps.w/2,sy=p.y+ps.h/2,ex=n.x+ns.w/2,ey=n.y+ns.h/2;
      let d;
      if(state.layout==='horizontal') {
        const pX=p.x+ps.w, nX=n.x;
        d=`M ${pX} ${sy} C ${(pX+nX)/2} ${sy}, ${(pX+nX)/2} ${ey}, ${nX} ${ey}`;
      } else if(state.layout==='cascade') {
        const pY=p.y+ps.h, nY=n.y;
        d=`M ${sx} ${pY} C ${sx} ${(pY+nY)/2}, ${ex} ${(pY+nY)/2}, ${ex} ${nY}`;
      } else {
        d=`M ${sx} ${sy} Q ${(sx+ex)/2} ${(sy+ey)/2-35} ${ex} ${ey}`;
      }
      const path=document.createElementNS('http://www.w3.org/2000/svg','path');
      path.setAttribute('d',d);path.setAttribute('fill','none');path.setAttribute('stroke',nodeColor(n));path.setAttribute('stroke-width','3');path.setAttribute('stroke-linecap','round');path.setAttribute('opacity','.8');
      fields.svg.appendChild(path);
    }
  }
  function createElement(tag,cls,content) {
    const el=document.createElement(tag);if(cls)el.className=cls;
    if(content!==undefined)el.textContent=content;return el;
  }
  function render() {
    fields.nodes.replaceChildren();
    const root=rootNode();
    state.nodes.forEach(n=>{
      const el=createElement('div','mm-node'+(n===root?' root':''));
      el.dataset.id=n.id;el.tabIndex=0;el.style.left=n.x+'px';el.style.top=n.y+'px';el.style.setProperty('--branch-color',nodeColor(n));
      el.append(createElement('span','mm-node-chip',n===root?'TEMA CENTRAL':n.parent===root?.id?'RAMO PRINCIPAL':'SUBTÓPICO'));
      el.append(createElement('strong','',n.title));
      if(n.detail)el.append(createElement('p','',n.detail));
      const pencil=createElement('button','mm-node-edit');pencil.type='button';pencil.title='Editar tópico';pencil.setAttribute('aria-label','Editar '+n.title);pencil.innerHTML='<i class="fa-solid fa-pen"></i>';
      pencil.addEventListener('pointerdown',e=>e.stopPropagation());pencil.addEventListener('click',e=>{e.stopPropagation();openNode(n.id)});
      el.append(pencil);
      el.addEventListener('dblclick',()=>openNode(n.id));
      el.addEventListener('keydown',e=>{if(e.key==='Enter' || e.key===' '){e.preventDefault();openNode(n.id)}});
      el.addEventListener('pointerdown',e=>startDrag(e,n,el));
      fields.nodes.append(el);
    });
    updateLinks();applyTransform();
  }
  function bounds() {
    if(!state.nodes.length)return {minX:0,minY:0,maxX:1,maxY:1};
    const xs=state.nodes.map(n=>n.x),ys=state.nodes.map(n=>n.y);
    const ends=state.nodes.map(n=>({x:n.x+measure(n).w,y:n.y+measure(n).h}));
    return {minX:Math.min(...xs), minY:Math.min(...ys), maxX:Math.max(...ends.map(o=>o.x)), maxY:Math.max(...ends.map(o=>o.y))};
  }
  function fit() {
    const b=bounds(), width=b.maxX-b.minX+100,height=b.maxY-b.minY+100;
    const rect=fields.canvas.getBoundingClientRect();
    state.scale=Math.max(.28,Math.min(1.25,(rect.width-75)/width,(rect.height-75)/height));
    state.panX=(rect.width-(b.minX+b.maxX)*state.scale)/2;
    state.panY=(rect.height-(b.minY+b.maxY)*state.scale)/2;
    applyTransform();
  }
  function startDrag(e,n,el) {
    if(e.button!==0 || state.pending || e.target.closest('button'))return;
    e.preventDefault();e.stopPropagation();
    el.setPointerCapture(e.pointerId);
    let moved=false;
    const sx=e.clientX,sy=e.clientY,ox=n.x,oy=n.y;
    const move=ev=>{
      const dx=(ev.clientX-sx)/state.scale,dy=(ev.clientY-sy)/state.scale;
      if(!moved && Math.hypot(dx,dy)<5)return;
      if(!moved){checkpoint();moved=true}
      n.x=Math.round(ox+dx);n.y=Math.round(oy+dy);
      el.style.left=n.x+'px';el.style.top=n.y+'px';updateLinks();
    };
    const end=()=>{el.removeEventListener('pointermove',move);el.removeEventListener('pointerup',end);el.removeEventListener('pointercancel',end);if(moved)changed();};
    el.addEventListener('pointermove',move);el.addEventListener('pointerup',end);el.addEventListener('pointercancel',end);
  }
  function addNode(parent, title='Novo tópico', detail='') {
    if(state.nodes.length>=75){notice('Limite de 75 tópicos por mapa.','error');return false}
    checkpoint();const p=state.nodes.find(n=>n.id===parent);
    state.nodes.push({id:uid(),parent,title,detail,x:(p?.x||0)+260,y:(p?.y||0)+80});
    changed();layoutNodes();render();fit();return true;
  }
  function openNode(id) {
    const node=state.nodes.find(n=>n.id===id);if(!node)return;
    edit.id=id;$('mm-node-title').value=node.title;$('mm-node-detail').value=node.detail;
    $('mm-node-delete').disabled=node.parent===null;
    $('mm-node-overlay').hidden=false;$('mm-node-title').focus();
  }
  function closeNode(){ $('mm-node-overlay').hidden=true;edit.id=null; }
  function applyNode() {
    const n=state.nodes.find(o=>o.id===edit.id);
    if(!n)return false;
    const title=$('mm-node-title').value.trim(),detail=$('mm-node-detail').value.trim();
    if(!title){notice('O título do tópico não pode ficar vazio.','error');return false}
    if(title!==n.title || detail!==n.detail){checkpoint();n.title=title;n.detail=detail;if(n.parent===null){state.title=title;$('mm-editor-title').textContent=title;fields.topic.value=title;}changed();render();}
    closeNode();return true;
  }
  function deleteNode() {
    const n=state.nodes.find(o=>o.id===edit.id);if(!n || !n.parent)return;
    const remove=new Set([n.id]);
    for(let i=0;i<state.nodes.length;i++){for(const v of state.nodes)if(remove.has(v.parent))remove.add(v.id)}
    if(!confirm(`Excluir este tópico e seus ${remove.size-1} subtópicos?`))return;
    checkpoint();state.nodes=state.nodes.filter(v=>!remove.has(v.id));changed();render();closeNode();
  }
  function warnDiscard() {return !state.dirty || confirm('Existem alterações não salvas neste mapa. Deseja continuar sem salvá-las?');}
  function resetForm() {
    state.id=null;state.title='';state.mode='ai';state.nodes=[];state.undo=[];state.dirty=false;
    fields.topic.value='';fields.knowledge.value='';fields.depth.value='balanced';fields.branches.value='5';fields.palette.value='blue';fields.include.value='only';setLayout('cascade');
    $('mm-undo').disabled=true;$('mm-counter').textContent='0 / 12.000';setMode('ai');showEditor(false);$('mm-mode-ai').focus();
  }
  function dataForSave() {
    const opts=getOptions();
    return {...opts,mode:state.mode,title:state.title,knowledge:state.mode==='manual'?'':fields.knowledge.value.trim(),nodes:cloneNodes()};
  }
  async function save() {
    if(!state.nodes.length)return;
    const button=$('mm-save');button.disabled=true;button.innerHTML='<i class="fa-solid fa-spinner fa-spin"></i> Salvando...';
    try {
      const result=await api('mapas_api.php',{action:'save',id:state.id || '',map:dataForSave()});
      state.id=result.id;state.dirty=false;
      notice('Mapa salvo na sua conta. Você pode continuar editando depois.','success');
    }catch(err){notice(err.message,'error')}finally{button.disabled=false;button.innerHTML='<i class="fa-regular fa-floppy-disk"></i> Salvar mapa'}
  }
  async function loadMap(id) {
    if(!warnDiscard())return;
    try {
      const result=await api('mapas_api.php',{action:'get',id});
      const map=result.map;
      if(!Array.isArray(map.nodes)||!map.nodes.length)throw Error('Esse mapa está vazio.');
      state.id=map.id;state.title=map.title;state.mode=map.mode==='manual'?'manual':'ai';state.nodes=map.nodes.map(n=>({...n}));state.layout=map.layout;state.palette=map.palette;state.undo=[];state.dirty=false;
      fields.topic.value=map.title;fields.knowledge.value=map.knowledge||'';fields.depth.value=map.depth||'balanced';fields.branches.value=String(map.branches||5);fields.palette.value=map.palette||'blue';fields.include.value=map.include||'only';setLayout(map.layout||'cascade');setMode(state.mode);
      $('mm-counter').textContent=fields.knowledge.value.length.toLocaleString('pt-BR')+' / 12.000';
      $('mm-undo').disabled=true;$('mm-library-overlay').hidden=true;showEditor(true);
      notice('Mapa aberto. Você pode continuar editando.','success');
    } catch(err){notice(err.message,'error')}
  }
  async function openLibrary() {
    $('mm-library-overlay').hidden=false;
    const list=$('mm-library-list');list.replaceChildren();list.append(createElement('p','mm-library-empty','Carregando seus mapas...'));
    try {
      const result=await api('mapas_api.php',{action:'list'});
      list.replaceChildren();
      if(!result.maps.length){list.append(createElement('p','mm-library-empty','Você ainda não salvou nenhum mapa mental.'));return}
      for(const m of result.maps) {
        const row=createElement('article','mm-library-item');const data=createElement('div');const title=createElement('strong','',m.title);
        const when=new Date(m.updated_at);
        data.append(title,createElement('small','',`${m.nodes} tópicos • ${Number.isNaN(when.getTime())?'Data não disponível':when.toLocaleDateString('pt-BR')}`));
        const actions=createElement('div','mm-library-actions');
        const open=createElement('button','mm-btn mm-btn-outline','Abrir');open.type='button';open.addEventListener('click',()=>loadMap(m.id));
        const del=createElement('button','mm-icon-btn');del.type='button';del.title='Excluir mapa';del.setAttribute('aria-label','Excluir '+m.title);del.innerHTML='<i class="fa-regular fa-trash-can"></i>';
        del.addEventListener('click',async()=>{
          if(!confirm('Excluir permanentemente o mapa "'+m.title+'"?'))return;
          try{await api('mapas_api.php',{action:'delete',id:m.id});if(state.id===m.id){state.id=null;state.dirty=true;}row.remove();if(!list.children.length)list.append(createElement('p','mm-library-empty','Você ainda não salvou nenhum mapa mental.'));notice('Mapa excluído.','success');}
          catch(err){notice(err.message,'error')}
        });
        actions.append(open,del);row.append(data,actions);list.append(row);
      }
    }catch(err){list.replaceChildren(createElement('p','mm-library-empty',err.message))}
  }
  function wrap(ctx,text,maxWidth) {
    const result=[];let line='';
    for(const word of String(text).split(/\s+/)) {
      if(!word)continue;
      const part=line?line+' '+word:word;
      if(ctx.measureText(part).width>maxWidth && line){result.push(line);line=word} else line=part;
    }
    if(line)result.push(line);
    return result;
  }
  function drawRound(ctx,x,y,w,h,r){ctx.beginPath();ctx.roundRect(x,y,w,h,r)}
  function exportPNG() {
    if(!state.nodes.length)return;
    const b=bounds(),pad=55,w=b.maxX-b.minX+pad*2,h=b.maxY-b.minY+pad*2;
    const scale=Math.min(2,3500/Math.max(w,h));
    const canvas=document.createElement('canvas');canvas.width=Math.max(1,Math.round(w*scale));canvas.height=Math.max(1,Math.round(h*scale));
    const ctx=canvas.getContext('2d');if(!ctx){notice('Não foi possível exportar a imagem.','error');return}
    ctx.scale(scale,scale);ctx.fillStyle='#f9fcff';ctx.fillRect(0,0,w,h);ctx.translate(-b.minX+pad,-b.minY+pad);
    for(const n of state.nodes) {
      const p=state.nodes.find(q=>q.id===n.parent);if(!p)continue;
      const a=measure(p),c=measure(n),sx=p.x+a.w/2,sy=p.y+a.h/2,ex=n.x+c.w/2,ey=n.y+c.h/2;
      ctx.beginPath();ctx.lineWidth=3;ctx.strokeStyle=nodeColor(n);
      if(state.layout==='horizontal'){const s=p.x+a.w,t=n.x;ctx.moveTo(s,sy);ctx.bezierCurveTo((s+t)/2,sy,(s+t)/2,ey,t,ey)}
      else if(state.layout==='cascade'){const s=p.y+a.h,t=n.y;ctx.moveTo(sx,s);ctx.bezierCurveTo(sx,(s+t)/2,ex,(s+t)/2,ex,t)}
      else{ctx.moveTo(sx,sy);ctx.quadraticCurveTo((sx+ex)/2,(sy+ey)/2-35,ex,ey)}ctx.stroke();
    }
    for(const n of state.nodes) {
      const root=n.parent===null, size=measure(n),fill=root?'#258fe5':'#ffffff';
      ctx.fillStyle=fill;ctx.strokeStyle=root?'#258fe5':nodeColor(n);ctx.lineWidth=2;
      drawRound(ctx,n.x,n.y,size.w,size.h,15);ctx.fill();ctx.stroke();
      const x=n.x+15;let y=n.y+25;
      ctx.fillStyle=root?'#e1f5ff':'#6a819e';ctx.font='700 10px Poppins, Arial';ctx.fillText(root?'TEMA CENTRAL':n.parent===rootNode()?.id?'RAMO PRINCIPAL':'SUBTÓPICO',x,y);
      ctx.fillStyle=root?'#fff':'#19314d';ctx.font='700 14px Poppins, Arial';
      for(const line of wrap(ctx,n.title,size.w-30).slice(0,3)){y+=22;ctx.fillText(line,x,y)}
      if(n.detail){ctx.font='11px Poppins, Arial';ctx.fillStyle=root?'#effaff':'#617489';for(const line of wrap(ctx,n.detail,size.w-30).slice(0,3)){y+=18;ctx.fillText(line,x,y)}}
    }
    const name=(state.title||'mapa-mental').normalize('NFD').replace(/[\u0300-\u036f]/g,'').replace(/[^a-zA-Z0-9_-]+/g,'-').slice(0,70);
    canvas.toBlob(blob=>{
      if(!blob){notice('Não foi possível gerar o PNG.','error');return}
      const url=URL.createObjectURL(blob),a=document.createElement('a');a.href=url;a.download=`FOAG-${name}.png`;a.click();setTimeout(()=>URL.revokeObjectURL(url),2000);
    },'image/png');
  }
  fields.knowledge.addEventListener('input',()=>{$('mm-counter').textContent=fields.knowledge.value.length.toLocaleString('pt-BR')+' / 12.000';if(state.nodes.length)changed()});
  fields.topic.addEventListener('input',()=>{if(state.nodes.length)changed()});
  document.querySelectorAll('input[name="mm-layout"]').forEach(el=>el.addEventListener('change',()=>{setLayout(el.value);if(state.nodes.length){state.layout=el.value;checkpoint();layoutNodes();changed();if(state.isEditor){render();fit()}}}));
  [fields.depth,fields.branches,fields.palette,fields.include].forEach(el=>el.addEventListener('change',()=>{if(state.nodes.length){changed();if(el===fields.palette){state.palette=el.value;if(state.isEditor)render()}}}));
  $('mm-mode-ai').addEventListener('click', () => setMode('ai'));
  $('mm-mode-manual').addEventListener('click', () => setMode('manual'));
  $('mm-generate').addEventListener('click',async()=>{
    const topic = fields.topic.value.trim();
    if(topic.length===1){notice('O tema central precisa ter pelo menos 2 caracteres, ou pode ficar em branco no modo manual.','error');fields.topic.focus();return}
    if(draftMode==='ai' && topic.length<2){notice('Informe o tema central do mapa.','error');fields.topic.focus();return}
    if(state.dirty && state.nodes.length && !confirm('Criar outro mapa substituirá as alterações que ainda não foram salvas. Continuar?'))return;
    const options=getOptions();
    if(draftMode==='manual') {
      const title=topic||'Tema central';
      state.id=null;state.title=title;state.mode='manual';state.layout=options.layout;state.palette=options.palette;
      state.nodes=[{id:uid(),parent:null,title:title.slice(0,100),detail:'',x:0,y:0}];
      state.undo=[];state.dirty=true;
      fields.topic.value=title;
      layoutNodes();$('mm-undo').disabled=true;showEditor(true);
      notice('Mapa em branco criado! Clique no tema central para editar e em “Novo ramo” para acrescentar ideias.','success');
      return;
    }
    const knowledge=fields.knowledge.value.trim();
    if(knowledge.length<40){notice('Conte um pouco mais do que sabe sobre o tema (mínimo 40 caracteres).','error');fields.knowledge.focus();return}
    setBusy(true);
    try {
      const result=await api('gerar_mapa.php',{topic,knowledge,...options});
      state.id=null;state.title=topic;state.mode='ai';state.layout=options.layout;state.palette=options.palette;
      state.nodes=generateNodes(result.map);state.undo=[];state.dirty=true;
      layoutNodes();$('mm-undo').disabled=true;showEditor(true);
      notice('Seu mapa foi gerado! Edite os tópicos e salve para acessar depois.','success');
    }catch(err){notice(err.message,'error')}finally{setBusy(false)}
  });
  setMode('ai');
  $('mm-step-one').addEventListener('click',()=>showEditor(false));
  $('mm-step-two').addEventListener('click',()=>{if(state.nodes.length)showEditor(true)});
  $('mm-back').addEventListener('click',()=>showEditor(false));
  $('mm-new').addEventListener('click',()=>{if(warnDiscard())resetForm()});
  $('mm-save').addEventListener('click',save);
  $('mm-open-library').addEventListener('click',openLibrary);
  $('mm-library-close').addEventListener('click',()=>{$('mm-library-overlay').hidden=true});
  $('mm-node-close').addEventListener('click',closeNode);
  $('mm-node-apply').addEventListener('click',applyNode);
  $('mm-node-add').addEventListener('click',()=>{const parent=edit.id;if(applyNode())addNode(parent)});
  $('mm-node-delete').addEventListener('click',deleteNode);
  $('mm-add-root').addEventListener('click',()=>{const root=rootNode();if(root)addNode(root.id,'Novo ramo')});
  $('mm-arrange').addEventListener('click',()=>{checkpoint();layoutNodes();changed();render();fit()});
  $('mm-fit').addEventListener('click',fit);
  $('mm-zoom-in').addEventListener('click',()=>{state.scale=Math.min(2.5,state.scale*1.2);applyTransform()});
  $('mm-zoom-out').addEventListener('click',()=>{state.scale=Math.max(.2,state.scale/1.2);applyTransform()});
  $('mm-undo').addEventListener('click',()=>{if(!state.undo.length)return;state.nodes=state.undo.pop();$('mm-undo').disabled=!state.undo.length;changed();render()});
  $('mm-export').addEventListener('click',exportPNG);
  fields.canvas.addEventListener('pointerdown',e=>{
    if(e.button!==0 || e.target.closest('.mm-node') || e.target.closest('button') || !state.isEditor)return;
    fields.canvas.setPointerCapture(e.pointerId);fields.canvas.classList.add('panning');
    const x=e.clientX,y=e.clientY,px=state.panX,py=state.panY;
    const move=ev=>{state.panX=px+ev.clientX-x;state.panY=py+ev.clientY-y;applyTransform()};
    const stop=()=>{fields.canvas.removeEventListener('pointermove',move);fields.canvas.removeEventListener('pointerup',stop);fields.canvas.removeEventListener('pointercancel',stop);fields.canvas.classList.remove('panning')};
    fields.canvas.addEventListener('pointermove',move);fields.canvas.addEventListener('pointerup',stop);fields.canvas.addEventListener('pointercancel',stop);
  });
  fields.canvas.addEventListener('wheel',e=>{
    if(!state.isEditor || !e.ctrlKey)return;
    e.preventDefault();const old=state.scale, rect=fields.canvas.getBoundingClientRect(),cx=e.clientX-rect.left,cy=e.clientY-rect.top;
    state.scale=Math.max(.2,Math.min(2.5,old*(e.deltaY<0?1.12:.89)));
    state.panX=cx-(cx-state.panX)*state.scale/old;state.panY=cy-(cy-state.panY)*state.scale/old;
    applyTransform();
  },{passive:false});
  [$('mm-node-overlay'),$('mm-library-overlay')].forEach(overlay=>overlay.addEventListener('click',e=>{if(e.target===overlay)overlay.hidden=true}));
  document.addEventListener('keydown',e=>{
    if(e.key==='Escape'){$('mm-node-overlay').hidden=true;$('mm-library-overlay').hidden=true;return}
    if((e.ctrlKey||e.metaKey) && e.key.toLowerCase()==='s' && state.isEditor){e.preventDefault();save()}
    if((e.ctrlKey||e.metaKey) && e.key.toLowerCase()==='z' && state.isEditor && !e.target.closest('input,textarea')){e.preventDefault();$('mm-undo').click()}
  });
  window.addEventListener('beforeunload',e=>{if(state.dirty && state.nodes.length){e.preventDefault();e.returnValue=''}});
});
