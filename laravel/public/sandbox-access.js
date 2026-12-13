'use strict';
const token=location.hash.slice(1);if(/^[a-f0-9]{64}$/.test(token)){document.getElementById('magic-token').value=token;history.replaceState(null,'',location.pathname);}
