'use strict';
const link=document.getElementById('capture-link'),btn=document.getElementById('capture-copy'),status=document.getElementById('capture-copy-status');
if(link&&btn&&status)btn.addEventListener('click',async()=>{try{await navigator.clipboard.writeText(link.value);status.textContent='Link berhasil disalin.';}catch{link.select();status.textContent='Salin manual dengan Ctrl+C atau menu Salin.';}});
