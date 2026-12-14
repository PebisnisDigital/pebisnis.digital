(()=>{
"use strict";
const root=document.querySelector("[data-cs-workspace]");if(!root)return;
const windowEl=root.querySelector(".tg-chat-window");
let current=root.dataset.currentThread||"", epoch=0, navigation=null, sending=false;
let activeFilter=new URL(location.href).searchParams.get("filter")||"all";
const validFilters=new Set(["all","unread","read","pending","replied"]);
if(!validFilters.has(activeFilter))activeFilter="all";
const cache=new Map(), drafts=new Map(), readPending=new Set();
const notice=()=>document.querySelector("[data-cs-notice]");
function status(t){const n=notice();if(n)n.textContent=t;}
function route(thread="",filter=activeFilter){const u=new URL("/admin/cs",location.origin);u.searchParams.set("filter",filter);if(thread)u.searchParams.set("thread",thread);return u;}
function row(id){return Array.from(root.querySelectorAll(".tg-thread[data-thread]")).find(x=>x.dataset.thread===id);}
function rows(){return Array.from(root.querySelectorAll(".tg-thread[data-thread]"));}
function isUnread(r){return r.classList.contains("tg-is-unread");}
function isPending(r){return !!r.querySelector(".tg-pending-label");}
function updateCounts(){
 const all=rows(), n=all.filter(isUnread).length,p=all.filter(isPending).length;
 for(const [k,v] of Object.entries({all:all.length,unread:n,read:all.length-n,pending:p,replied:all.length-p})){const el=root.querySelector('[data-count="'+k+'"]');if(el)el.textContent=String(v);}
}
function filterRows(){
 for(const r of rows()){
  const id=r.dataset.thread,selected=id===current;
  const visible=activeFilter==="all"||activeFilter==="unread"&&isUnread(r)||activeFilter==="read"&&!isUnread(r)||activeFilter==="pending"&&isPending(r)||activeFilter==="replied"&&!isPending(r)||selected;
  r.hidden=!visible;r.classList.toggle("tg-active",selected);
  if(selected)r.setAttribute("aria-current","page");else r.removeAttribute("aria-current");
  r.href=route(id);
 }
 for(const a of root.querySelectorAll(".tg-inbox-tabs a")){
  const f=new URL(a.href).searchParams.get("filter");if(f===activeFilter)a.setAttribute("aria-current","page");else a.removeAttribute("aria-current");
 }
 updateCounts();
}
function readUI(id,n){
 const r=row(id);if(!r)return;
 r.classList.toggle("tg-is-unread",n>0);
 const b=r.querySelector("[data-unread-count]");if(b){b.textContent=String(n);b.hidden=n===0;}
 const l=r.querySelector("[data-read-label]");if(l)l.textContent=n>0?"Belum dibaca":"Sudah dibaca";
 filterRows();
}
function saveDraft(){const t=root.querySelector(".tg-composer textarea");if(current&&t&&!sending)drafts.set(current,t.value);}
function restoreDraft(){const t=root.querySelector(".tg-composer textarea");if(t&&drafts.has(current))t.value=drafts.get(current);}
function remember(id,section){
 if(!id||!section)return;cache.delete(id);cache.set(id,{html:section.cloneNode(true),at:Date.now()});while(cache.size>20)cache.delete(cache.keys().next().value);
}
function mount(section,id){
 const prev=root.querySelector(".tg-conversation");
 if(!prev||!section)return;
 const oldHistory=prev.querySelector('.tg-chat-history');const same=current===id&&!!oldHistory;const fromBottom=same?oldHistory.scrollHeight-oldHistory.scrollTop-oldHistory.clientHeight:0;
 prev.replaceWith(section.cloneNode(true));current=id;root.dataset.currentThread=id;
 windowEl.classList.toggle("tg-has-thread",!!id);windowEl.classList.toggle("tg-no-thread",!id);
 for(const input of root.querySelectorAll('.tg-conversation input[name="filter"]'))input.value=activeFilter;
 const history=root.querySelector(".tg-chat-history");if(history)history.scrollTop=same&&fromBottom>50?Math.max(0,history.scrollHeight-history.clientHeight-fromBottom):history.scrollHeight;
 restoreDraft();filterRows();if(document.visibilityState==="visible")markRead();
}
function placeholder(id){
 const old=root.querySelector(".tg-conversation"), section=document.createElement("section");
 section.className="tg-conversation";section.setAttribute("aria-label","Percakapan aktif");
 const head=document.createElement("header");head.className="tg-chat-header";
 const back=document.createElement("a");back.className="tg-mobile-back";back.href=route();back.textContent="‹";back.setAttribute("aria-label","Kembali");head.append(back);
 const title=document.createElement("h2");title.textContent=row(id)?.querySelector(".tg-thread-info strong")?.textContent||"Percakapan";head.append(title);
 const msg=document.createElement("div");msg.className="tg-empty-conversation";msg.textContent=id?"Memuat pesan…":"Pilih percakapan";
 section.append(head,msg);old.replaceWith(section);
 current=id;root.dataset.currentThread=id;windowEl.classList.toggle("tg-has-thread",!!id);windowEl.classList.toggle("tg-no-thread",!id);filterRows();
}
async function load(id,signal){
 // All rows are returned so local filters never require another server request.
 const response=await fetch(route(id,"all"),{credentials:"same-origin",cache:"no-store",signal,headers:{"Accept":"text/html"}});
 if(!response.ok)throw Error("HTTP "+response.status);
 const doc=new DOMParser().parseFromString(await response.text(),"text/html");
 const src=doc.querySelector("[data-cs-workspace]");
 if(!src)throw Error("Inbox unavailable");
 return {section:src.querySelector(".tg-conversation"),list:src.querySelector(".tg-thread-list"),thread:src.dataset.currentThread||""};
}
function mergeList(list){
 if(!list)return;
 const target=root.querySelector(".tg-thread-list");
 const scroll=target.scrollTop;
 // Protect in-flight read UI from an older inbox response.
 for(const incoming of list.querySelectorAll(".tg-thread[data-thread]")){
  const id=incoming.dataset.thread;
  if(readPending.has(id)){const old=row(id);if(old)incoming.replaceWith(old.cloneNode(true));}
 }
 target.replaceChildren(...Array.from(list.childNodes).map(x=>x.cloneNode(true)));target.scrollTop=scroll;filterRows();
}
async function markRead(){
 const form=root.querySelector("[data-mark-read]");if(!form||document.visibilityState!=="visible")return;
 const id=form.dataset.thread;if(id!==current||readPending.has(id)||form.dataset.done==="1")return;
 const source=form.querySelector('input[name="source"]')?.value;if(!source)return;
 const btn=form.querySelector("button"),feedback=form.querySelector("[data-read-feedback]");const before=Number(row(id)?.querySelector("[data-unread-count]")?.textContent||form.dataset.unread||0);
 readPending.add(id);btn.disabled=true;feedback.textContent="Menyimpan…";readUI(id,0);
 try{
  const res=await fetch(form.action,{method:"POST",body:new FormData(form),headers:{"Accept":"application/json"},credentials:"same-origin",cache:"no-store"});
  const j=await res.json();if(!res.ok||j.ok!==true||!Number.isInteger(j.unread)||j.unread<0)throw Error("read failed");
  readUI(id,j.unread);form.dataset.done="1";btn.hidden=true;feedback.textContent=j.unread?"Ada pesan baru. Muat ulang.":"Sudah dibaca";
  const stored=cache.get(id);if(stored&&j.unread===0)stored.html.querySelector("[data-mark-read]")?.remove();
 }catch{readUI(id,before);btn.disabled=false;feedback.textContent="Belum tersimpan. Coba lagi.";}
 finally{readPending.delete(id);}
}
async function open(id,push=true,refresh=false){
 if(sending)return;
 saveDraft();const token=++epoch;if(navigation)navigation.abort();navigation=new AbortController();
 if(push)history.pushState(null,"",route(id));
 const item=cache.get(id);
 if(item&&Date.now()-item.at<30000&&!refresh){mount(item.html,id);}
 else if(id!==current||!id){placeholder(id);}
 try{
  const data=await load(id,navigation.signal);if(token!==epoch)return;
  if(data.thread!==id)throw Error("Thread mismatch");
  saveDraft();mergeList(data.list);remember(id,data.section);mount(data.section,id);
  status("Terhubung · Pesan teks privat.");
 }catch(e){if(e.name==="AbortError"||token!==epoch)return;status("Gagal memuat pesan. Tekan muat ulang untuk mencoba lagi.");}
}
function setFilter(f,push=true){
 if(!validFilters.has(f))return;activeFilter=f;
 if(push)history.pushState(null,"",route(current));
 filterRows();
}
root.addEventListener("click",e=>{
 const a=e.target.closest("a");if(!a||e.defaultPrevented||e.button!==0||e.ctrlKey||e.metaKey||e.shiftKey||e.altKey)return;
 const u=new URL(a.href,location.origin);if(u.origin!==location.origin||u.pathname!=="/admin/cs")return;
 e.preventDefault();
 if(sending){status("Balasan sedang dikirim.");return;}
 if(a.closest(".tg-inbox-tabs")){setFilter(u.searchParams.get("filter")||"all");return;}
 if(a.classList.contains("tg-mobile-back")){open("");return;}
 open(u.searchParams.get("thread")||"",true,a.classList.contains("tg-icon-button"));
});
document.addEventListener("click",e=>{
 const a=e.target.closest(".clean-profile a");if(a&&a.pathname==="/admin/cs"&&!e.ctrlKey&&!e.metaKey){e.preventDefault();open(current,false,true);}
});
root.addEventListener("submit",async e=>{
 const form=e.target;
 if(form.matches("[data-mark-read]")){e.preventDefault();markRead();return;}
 if(!form.matches('.tg-composer form[action="/admin/cs/reply"]'))return;
 e.preventDefault();if(sending)return;
 const t=form.querySelector("textarea");if(!t||!t.value.trim())return;
 const id=current,body=t.value,button=form.querySelector("button[type=submit]");
 sending=true;t.readOnly=true;button.disabled=true;status("Mengirim balasan…");
 try{
  const res=await fetch(form.action,{method:"POST",body:new FormData(form),headers:{"Accept":"application/json"},credentials:"same-origin",cache:"no-store"});
  const j=await res.json();if(!res.ok)throw Error("reply request failed");
  status(j.notice||"Status balasan belum pasti.");
  if(j.state==="SENT"){drafts.delete(id);t.value="";cache.delete(id);}
  else{drafts.set(id,body);}
  // The backend ledger remains the source of truth; no optimistic SENT status.
  if(j.state!=="SENT"&&j.state!=="FAILED"){t.readOnly=true;button.disabled=true;return;}
  sending=false;await open(id,false,true);
 }catch{status("Status pengiriman belum pasti. Jangan kirim ulang sebelum memeriksa riwayat.");t.readOnly=true;button.disabled=true;return;}
 finally{sending=false;}
});
addEventListener("popstate",()=>{if(sending)return;const u=new URL(location.href);setFilter(u.searchParams.get("filter")||"all",false);open(u.searchParams.get("thread")||"",false);});
document.addEventListener("visibilitychange",()=>{if(document.visibilityState==="visible")markRead();});
// Memory cache only, not localStorage; no personal messages persist in browser storage.
// Poll gently while visible, never replace an active draft or an in-flight send.
setInterval(()=>{if(document.visibilityState!=="visible"||sending||readPending.size||root.querySelector(".tg-composer textarea")?.value)return;open(current,false,true);},20000);
if(current)remember(current,root.querySelector(".tg-conversation"));
filterRows();markRead();
})();