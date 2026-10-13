document.addEventListener('DOMContentLoaded', () => {
 const track=document.getElementById('methods-carousel');
 const prev=document.getElementById('methods-prev'),next=document.getElementById('methods-next');
 if(!track||!prev||!next)return;
 const step=()=>{const item=track.querySelector('.method-card');return item?item.getBoundingClientRect().width+16:270};
 const update=()=>{prev.disabled=track.scrollLeft<4;next.disabled=track.scrollLeft+track.clientWidth>=track.scrollWidth-4};
 prev.addEventListener('click',()=>track.scrollBy({left:-step(),behavior:'smooth'}));
 next.addEventListener('click',()=>track.scrollBy({left:step(),behavior:'smooth'}));
 track.addEventListener('scroll',update,{passive:true});window.addEventListener('resize',update);
 track.addEventListener('keydown',e=>{if(e.key==='ArrowRight'||e.key==='ArrowLeft'){e.preventDefault();track.scrollBy({left:(e.key==='ArrowRight'?1:-1)*step(),behavior:'smooth'})}});
 update();
});
