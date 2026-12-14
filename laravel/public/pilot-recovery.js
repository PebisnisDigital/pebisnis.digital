'use strict';
document.addEventListener('DOMContentLoaded',()=>{
 const gen=document.getElementById('generate-recovery'),out=document.getElementById('generated-recovery'),copy=document.getElementById('copy-recovery'),msg=document.getElementById('recovery-feedback'),form=document.getElementById('recovery-export'),verify=document.getElementById('recovery-verify');
 if(!gen||!out||!copy||!msg||!form||!verify)return;
 gen.addEventListener('click',()=>{
  if(!window.isSecureContext||!window.crypto?.getRandomValues){msg.textContent='Browser tidak mendukung generator aman. Gunakan password manager.';return;}
  const bytes=crypto.getRandomValues(new Uint8Array(32));const phrase=Array.from(bytes,b=>b.toString(16).padStart(2,'0')).join('');
  out.value=phrase;form.elements.recovery_passphrase.value=phrase;form.elements.recovery_passphrase_confirmation.value=phrase;verify.elements.recovery_passphrase.value=phrase;
  msg.textContent='Simpan passphrase secara terpisah sebelum mengunduh. Jangan kirim ke chat.';
 });
 copy.addEventListener('click',async()=>{
  if(!out.value)return;out.select();
  try{await navigator.clipboard.writeText(out.value);msg.textContent='Disalin. Simpan di password manager, bukan bersama file backup.';}
  catch{msg.textContent='Tekan Ctrl+C untuk menyalin passphrase terpilih.';}
 });
});