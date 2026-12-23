'use strict';
const $ = id => document.getElementById(id);
const store = {
  get: k => { try { return localStorage.getItem(k); } catch { return null; } },
  set: (k, v) => { try { localStorage.setItem(k, v); } catch {} },
  del: k => { try { localStorage.removeItem(k); } catch {} },
};
let token = store.get('token');
let me = null;
const el = (tag, cls, text) => { const n = document.createElement(tag); if (cls) n.className = cls; if (text != null) n.textContent = text; return n; };

async function api(path, opts = {}) {
  let res;
  try {
    res = await fetch('/api' + path, {
      ...opts,
      headers: { ...(opts.body instanceof FormData ? {} : { 'Content-Type': 'application/json' }), ...(token ? { Authorization: 'Bearer ' + token } : {}) },
    });
  } catch { return { ok: false, status: 0, data: {} }; }   // no network
  let data = {}; try { data = await res.json(); } catch {}
  if (res.status === 401 && token && !path.startsWith('/auth/otp')) { await signOut(); }
  return { ok: res.ok, status: res.status, data };
}

// ---- offline catalogue (IndexedDB) + authorization lease ----
const DB = {
  open: () => new Promise((ok, no) => {
    const r = indexedDB.open('natro', 1);
    r.onupgradeneeded = () => { r.result.createObjectStore('products', { keyPath: 'barcode' }); r.result.createObjectStore('meta'); };
    r.onsuccess = () => ok(r.result); r.onerror = () => no(r.error);
  }),
  async tx(stores, mode, fn) {
    const db = await DB.open();
    return new Promise((ok, no) => { const t = db.transaction(stores, mode); const out = fn(t); t.oncomplete = () => ok(out); t.onerror = () => no(t.error); });
  },
  put: (items, meta) => DB.tx(['products', 'meta'], 'readwrite', t => {
    t.objectStore('products').clear(); items.forEach(i => t.objectStore('products').put(i));
    Object.entries(meta).forEach(([k, v]) => t.objectStore('meta').put(v, k));
  }),
  setMeta: meta => DB.tx(['meta'], 'readwrite', t => Object.entries(meta).forEach(([k, v]) => t.objectStore('meta').put(v, k))),
  getAll: () => new Promise(async (ok, no) => { try { const db = await DB.open(); const r = db.transaction('products').objectStore('products').getAll(); r.onsuccess = () => ok(r.result); r.onerror = () => no(r.error); } catch (e) { no(e); } }),
  getMeta: k => new Promise(async (ok, no) => { try { const db = await DB.open(); const r = db.transaction('meta').objectStore('meta').get(k); r.onsuccess = () => ok(r.result); r.onerror = () => no(r.error); } catch (e) { no(e); } }),
  wipe: () => DB.tx(['products', 'meta'], 'readwrite', t => { t.objectStore('products').clear(); t.objectStore('meta').clear(); }).catch(() => {}),
};

async function syncCatalogue() {
  if (!token || !navigator.onLine) return;
  let have = null; try { have = await DB.getMeta('version'); } catch {}
  const r = await api('/catalogue' + (have ? '?ifVersion=' + encodeURIComponent(have) : ''));
  if (!r.ok) return;   // 401 already signed the user out and wiped local data
  try {
    if (r.data.unchanged) await DB.setMeta({ leaseExpiresAt: r.data.leaseExpiresAt, syncedAt: new Date().toISOString() });
    else await DB.put(r.data.items, { version: r.data.version, leaseExpiresAt: r.data.leaseExpiresAt, syncedAt: new Date().toISOString() });
  } catch {}
}

/** Answers from the phone's own copy. Always labelled saved/offline, never live. */
async function offlineLookup(type, text) {
  let lease, synced, items;
  try { lease = await DB.getMeta('leaseExpiresAt'); synced = await DB.getMeta('syncedAt'); items = await DB.getAll(); } catch { items = []; }
  if (!lease || !items.length) return { error: 'No offline data on this phone yet. Connect to the internet once to download it.' };
  if (new Date(lease) < new Date()) return { error: 'Offline access has expired. Connect to the internet to renew it.' };
  const res = NatroMatch.lookup(type, text, items);
  return { ok: true, offline: true, status: res.status, mode: 'saved', outdated: true, syncedAt: synced, lastFetchedAt: synced,
    warning: 'No internet. Showing data saved on this phone, last synced ' + when(synced) + '. Prices may have changed.', items: res.items };
}

function show(view) { $('login').hidden = view !== 'login'; $('app').hidden = view !== 'app'; }
async function signOut() { token = null; store.del('token'); store.del('me'); await DB.wipe(); show('login'); }

// ---- login ----
$('emailForm').addEventListener('submit', async e => {
  e.preventDefault();
  const r = await api('/auth/otp/request', { method: 'POST', body: JSON.stringify({ email: $('email').value }) });
  $('loginMsg').textContent = r.status === 429 ? 'Too many tries. Wait a few minutes.' : 'If this email has an account, a code is on its way.';
  if (r.status !== 429) { $('codeForm').hidden = false; $('code').focus(); }
});
$('codeForm').addEventListener('submit', async e => {
  e.preventDefault();
  const r = await api('/auth/otp/verify', { method: 'POST', body: JSON.stringify({ email: $('email').value, code: $('code').value, deviceLabel: navigator.platform || 'Device' }) });
  if (r.ok) { token = r.data.token; store.set('token', token); await start(); }
  else $('loginMsg').textContent = r.data.message || (r.status === 429 ? 'Too many tries.' : 'That code did not work.');
});
$('logout').addEventListener('click', async () => { await api('/auth/logout', { method: 'POST' }); await signOut(); });

// ---- lookup ----
function fmt(v) { return v == null ? '—' : '₹' + Number(v).toFixed(2); }
function when(iso) { return iso ? new Date(iso).toLocaleString() : 'unknown'; }

function renderProduct(p, res) {
  const c = el('article', 'card product');
  c.append(el('h2', null, p.name));
  c.append(el('div', 'price', fmt(p.sellingPrice)));
  if (p.mrp != null) c.append(el('div', 'mrp', 'MRP ' + fmt(p.mrp) + (p.unit ? ' · ' + p.unit : '')));
  // Stock: null is "unknown", never shown as zero.
  c.append(el('div', 'mrp', 'Stock: ' + (p.stock == null ? 'unknown' : p.stock)));
  c.append(el('div', 'mrp', 'Barcode ' + p.barcode));
  const live = res.mode === 'live';
  if (p.sourceAsOf) c.append(el('div', 'mrp', 'Source data as of ' + when(p.sourceAsOf)));
  c.append(el('span', 'badge ' + (live ? 'live' : 'saved'),
    live ? 'LIVE · ' + when(p.fetchedAt) : res.offline ? 'OFFLINE · saved on this phone, synced ' + when(res.syncedAt) : 'SAVED · last fetched ' + when(p.fetchedAt)));
  if (!res.offline) loadImage(c, p.barcode);
  if (me && !res.offline) {
    const b = el('button', 'link', 'Suggest another name for this product');
    b.onclick = async () => {
      const alias = prompt('Name people use for this product (any language):'); if (!alias) return;
      const r = await api('/aliases', { method: 'POST', body: JSON.stringify({ barcode: p.barcode, alias }) });
      $('status').textContent = r.ok ? (me.role === 'ROLE_STAFF' ? 'Thanks. The owner will review this name.' : 'Name added.') : 'Could not save the name.';
    };
    c.append(b);
  }
  return c;
}
async function loadImage(card, barcode) {
  try {
    const r = await fetch('/api/products/' + encodeURIComponent(barcode) + '/image', { headers: { Authorization: 'Bearer ' + token } });
    if (r.status !== 200) return;
    const img = el('img', 'pimg'); img.alt = ''; img.src = URL.createObjectURL(await r.blob()); card.prepend(img);
  } catch {}
}

async function lookup(text, via = 'typed') {
  text = text.trim(); if (!text) return;
  const type = /^\d{6,}$/.test(text) ? 'barcode' : 'text';
  $('results').replaceChildren(); $('reqBox').hidden = true; $('status').textContent = 'Checking…';
  let r = navigator.onLine ? await api('/lookup?type=' + type + '&via=' + via + '&q=' + encodeURIComponent(text)) : { ok: false, status: 0 };
  if (r.status === 0 && token) {   // no network: use the phone's own copy
    const o = await offlineLookup(type, text);
    if (o.error) { $('status').textContent = o.error; return; }
    r = { ok: true, data: o };
  }
  if (!r.ok) { $('status').textContent = r.status === 400 ? 'Type or scan something first.' : 'Could not check. Try again.'; return; }
  const d = r.data; $('status').textContent = '';
  if (d.outdated) $('results').append(el('div', 'outdated', '⚠ OUTDATED — ' + d.warning + ' Last fetched: ' + when(d.lastFetchedAt)));
  if (d.status === 'not_found') {
    $('status').textContent = 'Not found. Do not guess a price.';
    $('reqName').value = type === 'text' ? text : ''; $('reqBarcode').value = type === 'barcode' ? text : '';
    $('reqBox').hidden = false; return;
  }
  if (d.status === 'multiple') {
    $('status').textContent = 'Several matches. Tap the right one.';
    d.items.forEach(p => { const b = el('button', 'pick', p.name + ' — ' + fmt(p.sellingPrice)); b.onclick = () => { $('results').replaceChildren(...(d.outdated ? [el('div', 'outdated', '⚠ OUTDATED — ' + d.warning)] : []), renderProduct(p, d)); }; $('results').append(b); });
    return;
  }
  $('results').append(renderProduct(d.items[0], d));
}
$('searchForm').addEventListener('submit', e => { e.preventDefault(); lookup($('q').value); $('q').select(); });

// ---- product request ----
$('reqForm').addEventListener('submit', async e => {
  e.preventDefault();
  const r = await api('/product-requests', { method: 'POST', body: JSON.stringify({ name: $('reqName').value, barcode: $('reqBarcode').value, note: $('reqNote').value }) });
  $('status').textContent = r.ok ? 'Request sent to the owner.' : 'Could not send the request.';
  if (r.ok) $('reqBox').hidden = true;
});

// ---- voice (browser speech only if the tenant enabled it) ----
function setupServerVoice() {
  if (!navigator.mediaDevices || !window.MediaRecorder) return;
  $('mic').hidden = false; $('lang').hidden = false;
  let rec = null;
  $('mic').onclick = async () => {
    if (rec) { rec.stop(); return; }
    let stream; try { stream = await navigator.mediaDevices.getUserMedia({ audio: true }); } catch { $('status').textContent = 'Microphone not allowed.'; return; }
    const chunks = []; rec = new MediaRecorder(stream);
    rec.ondataavailable = e => chunks.push(e.data);
    rec.onstop = async () => {
      stream.getTracks().forEach(t => t.stop()); clearTimeout(timer); rec = null; $('mic').textContent = '🎤';
      const blob = new Blob(chunks, { type: chunks[0]?.type || 'audio/webm' });
      const fd = new FormData(); fd.append('audio', blob, 'speech'); fd.append('language', $('lang').value.slice(0, 2));
      $('status').textContent = 'Understanding…';
      const r = await api('/voice/transcribe', { method: 'POST', body: fd });
      if (!r.ok || !r.data.text) { $('status').textContent = r.data.message || 'Could not hear that. Type instead.'; return; }
      $('q').value = r.data.text; $('status').textContent = 'Heard: “' + r.data.text + '”'; lookup(r.data.text, 'voice');   // the user sees exactly what was heard
    };
    rec.start(); $('mic').textContent = '⏹'; $('status').textContent = 'Listening… tap again to stop.';
    const timer = setTimeout(() => rec && rec.stop(), 6000);
  };
}

function setupVoice() {
  if (me.settings.serverVoice) { setupServerVoice(); return; }
  const SR = window.SpeechRecognition || window.webkitSpeechRecognition;
  if (!me.settings.browserSpeech || !SR) return;
  $('mic').hidden = false; $('lang').hidden = false;
  $('mic').onclick = () => {
    const rec = new SR(); rec.lang = $('lang').value; rec.interimResults = false;
    rec.onresult = ev => { $('q').value = ev.results[0][0].transcript; lookup($('q').value, 'voice'); };  // transcript shown, user sees what was heard
    rec.onerror = () => { $('status').textContent = 'Could not hear that. Type instead.'; };
    rec.start(); $('status').textContent = 'Listening…';
  };
}

// ---- camera barcode (BarcodeDetector; not on iPhone Safari, where a bluetooth scanner or typing is used) ----
function setupCamera() {
  if (!('BarcodeDetector' in window) || !navigator.mediaDevices) return;
  $('camBtn').hidden = false;
  $('camBtn').onclick = async () => {
    const v = $('cam'); const det = new BarcodeDetector({ formats: ['ean_13', 'ean_8', 'upc_a', 'upc_e', 'code_128'] });
    const stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
    v.srcObject = stream; v.hidden = false; await v.play();
    const stop = () => { stream.getTracks().forEach(t => t.stop()); v.hidden = true; };
    const tick = async () => {
      if (v.hidden) return;
      try { const codes = await det.detect(v); if (codes.length) { stop(); $('q').value = codes[0].rawValue; lookup(codes[0].rawValue, 'scan'); return; } } catch {}
      requestAnimationFrame(tick);
    };
    v.onclick = stop; tick();
  };
}

let syncTimer = null;
async function start() {
  let r = await api('/me');
  if (r.status === 0) {   // launched with no internet: allow only while the offline lease is valid
    let lease = null; try { lease = await DB.getMeta('leaseExpiresAt'); } catch {}
    let cached = null; try { cached = JSON.parse(store.get('me') || 'null'); } catch {}
    if (token && cached && lease && new Date(lease) > new Date()) r = { ok: true, data: cached };
    else { show('login'); $('loginMsg').textContent = 'No internet and no valid offline access. Connect and sign in.'; return; }
  }
  if (!r.ok) { show('login'); return; }
  me = r.data; store.set('me', JSON.stringify(me)); $('tenant').textContent = me.tenant || ''; show('app');
  $('manage').hidden = me.role === 'ROLE_STAFF';
  setupVoice(); setupCamera(); $('q').focus();
  syncCatalogue();
  clearInterval(syncTimer); syncTimer = setInterval(syncCatalogue, 15 * 60 * 1000);
}
function net() { $('offline').hidden = navigator.onLine; }
addEventListener('online', () => { net(); syncCatalogue(); }); addEventListener('offline', net); net();
if ('serviceWorker' in navigator) navigator.serviceWorker.register('sw.js', { scope: '/app/' }).catch(() => {});
token ? start() : show('login');
