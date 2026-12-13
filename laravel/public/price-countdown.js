'use strict';
const el=document.getElementById('price-countdown');
if(el){const target=Number(el.dataset.target),server=Number(el.dataset.now),initial=performance.now();const tick=()=>{const n=Math.max(0,Math.ceil(target-server-(performance.now()-initial)/1000));el.textContent=n===0?'Jadwal berubah. Muat ulang untuk harga terbaru.':Math.floor(n/86400)+' hari '+String(Math.floor(n%86400/3600)).padStart(2,'0')+':'+String(Math.floor(n%3600/60)).padStart(2,'0')+':'+String(n%60).padStart(2,'0');if(n===0)location.reload();};tick();setInterval(tick,1000);}
