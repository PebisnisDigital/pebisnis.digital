'use strict';
const f=location.hash.slice(1), token=new URLSearchParams(f).get('token'), input=document.getElementById('setup-token');
if(f)history.replaceState(null,'',location.pathname);
if(input&&typeof token==='string'&&/^[a-f0-9]{64}$/.test(token))input.value=token;
