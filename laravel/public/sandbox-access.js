'use strict';
const fragment=location.hash.slice(1);
const token=/^[a-f0-9]{64}$/.test(fragment)?fragment:new URLSearchParams(fragment).get('token');
const input=document.getElementById('magic-token');
if(fragment)history.replaceState(null,'',location.pathname+location.search);
if(input&&typeof token==='string'&&/^[a-f0-9]{64}$/.test(token))input.value=token;
