document.addEventListener('DOMContentLoaded',()=>{
 const decks=Array.isArray(window.FLASHCARDS_DATA?.baralhos)?window.FLASHCARDS_DATA.baralhos:[];
 const data=decks.map(deck=>{
  const cards=Array.isArray(deck.cartoes)?deck.cartoes:[];
  let last=0;
  cards.forEach(card=>(Array.isArray(card.revisoes)?card.revisoes:[]).forEach(review=>{
   let ts=Number(review.ts??review.timestamp??0);
   if(ts>0&&ts<1e11)ts*=1000;
   if(Number.isFinite(ts))last=Math.max(last,ts);
  }));
  return {deck,cards,last};
 }).filter(item=>item.cards.length>0).sort((a,b)=>a.last-b.last);
 const $=id=>document.getElementById(id);
 $('rev-decks').textContent=data.length;
 $('rev-cards').textContent=data.reduce((sum,item)=>sum+item.cards.length,0);
 const week=Date.now()-7*86400000;
 $('rev-pending').textContent=data.filter(x=>!x.last||x.last<week).length;
 const list=$('revision-list'),search=$('revision-search'),filter=$('revision-filter');
 function render(){
  const term=search.value.trim().toLocaleLowerCase('pt-BR');
  const items=data.filter(x=>{
   const name=String(x.deck.nome||x.deck.titulo||x.deck.materia||'Baralho');
   return name.toLocaleLowerCase('pt-BR').includes(term)&&(filter.value==='all'||(filter.value==='new'?!x.last:!!x.last));
  });
  list.replaceChildren();
  if(!items.length){
   const empty=document.createElement('div');empty.className='revision-empty';
   const icon=document.createElement('i');icon.className='fa-solid fa-layer-group';empty.append(icon);
   const h=document.createElement('h3');h.textContent=data.length?'Nenhum baralho encontrado':'Nenhum cartão para revisar ainda';empty.append(h);
   const para=document.createElement('p');para.textContent=data.length?'Tente outro filtro ou termo de pesquisa.':'Crie um baralho de flashcards para começar suas revisões.';empty.append(para);
   if(!data.length){const a=document.createElement('a');a.className='btn';a.href='../flashcards/flashcards.php';a.textContent='Criar flashcards';empty.append(a)}
   list.append(empty);return;
  }
  items.forEach(({deck,cards,last})=>{
   const item=document.createElement('article');item.className='revision-card';
   const ico=document.createElement('div');ico.className='revision-card-icon';ico.innerHTML='<i class="fa-solid fa-layer-group"></i>';
   const main=document.createElement('div');main.className='revision-card-main';
   const title=document.createElement('h3');title.textContent=String(deck.nome||deck.titulo||deck.materia||'Baralho');
   const subtitle=document.createElement('p');subtitle.textContent=`${cards.length} ${cards.length===1?'cartão':'cartões'} • ${last?'Última revisão: '+new Date(last).toLocaleDateString('pt-BR'):'Ainda não revisado'}`;
   const status=document.createElement('span');status.className='revision-status '+(!last?'fresh':last<week?'due':'recent');status.textContent=!last?'Para começar':last<week?'Hora de retomar':'Revisado recentemente';
   main.append(title,subtitle,status);
   const action=document.createElement('a');action.className='revision-start';action.textContent='Revisar';action.href='../flashcards/estudar.php?id='+encodeURIComponent(String(deck.id??''));
   if(!deck.id)action.href='../flashcards/flashcards.php';
   item.append(ico,main,action);list.append(item);
  });
 }
 search.addEventListener('input',render);filter.addEventListener('change',render);render();
 // Navigation inherited from the same FOAG header as Estudos
 const profile=$('icon-perfil'),exit=$('icon-sair'),settings=$('icon-configuracoes');
 if(profile)profile.addEventListener('click',()=>location.href='../../perfil/perfil.php');
 if(settings)settings.addEventListener('click',()=>location.href='../../configuracoes/configuracoes.php');
 if(exit)exit.addEventListener('click',()=>{if(window.confirm('Deseja sair da sua conta?'))location.href='../../login/logout.php'});
});
