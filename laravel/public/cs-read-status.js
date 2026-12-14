(()=>{"use strict";
const form=document.querySelector("[data-mark-read]");if(!form)return;
let busy=false,done=false;
const feedback=form.querySelector("[data-read-feedback]");
const button=form.querySelector("button");
async function mark(){
 if(busy||done||document.visibilityState!=="visible")return;
 busy=true;button.disabled=true;
 try{
  const response=await fetch(form.action,{method:"POST",body:new FormData(form),headers:{"Accept":"application/json"},credentials:"same-origin",cache:"no-store"});
  const result=await response.json();
  if(!response.ok||result.ok!==true||!Number.isInteger(result.unread)||result.unread<0)throw Error("not saved");
  const row=Array.from(document.querySelectorAll("[data-thread].tg-thread")).find(el=>el.dataset.thread===form.dataset.thread);
  if(row){
   row.classList.toggle("tg-is-unread",result.unread>0);
   const badge=row.querySelector("[data-unread-count]");badge.textContent=String(result.unread);badge.hidden=result.unread===0;
   row.querySelector("[data-read-label]").textContent=result.unread>0?"Belum dibaca":"Sudah dibaca";
  }
  if(result.unread===0&&Number(form.dataset.unread)>0){
   for(const [key,delta] of [["unread",-1],["read",1]]){
    const count=document.querySelector('[data-count="'+key+'"]');if(count)count.textContent=String(Math.max(0,Number(count.textContent)+delta));
   }
  }
  done=true;feedback.textContent=result.unread>0?"Ada pesan baru. Muat ulang untuk membacanya.":"Sudah dibaca";
  button.hidden=true;
 }catch{feedback.textContent="Status belum tersimpan. Coba lagi.";button.disabled=false;}
 finally{busy=false;}
}
form.addEventListener("submit",e=>{e.preventDefault();mark();});
document.addEventListener("visibilitychange",()=>{if(document.visibilityState==="visible")mark();});
mark();
})();