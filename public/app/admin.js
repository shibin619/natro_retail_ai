'use strict';
const $ = id => document.getElementById(id);
const token = (() => { try { return localStorage.getItem('token'); } catch { return null; } })();
const el = (tag, cls, text) => { const n = document.createElement(tag); if (cls) n.className = cls; if (text != null) n.textContent = text; return n; };
const when = iso => iso ? new Date(iso).toLocaleString() : '—';
let me = null;

async function api(path, opts = {}) {
  try {
    const res = await fetch('/api' + path, { ...opts, headers: { ...(opts.body instanceof FormData ? {} : { 'Content-Type': 'application/json' }), Authorization: 'Bearer ' + token } });
    let data = {}; try { data = await res.json(); } catch {}
    if (res.status === 401) { location.href = './'; }
    return { ok: res.ok, status: res.status, data };
  } catch { return { ok: false, status: 0, data: {} }; }
}
const say = (t, bad) => { $('msg').textContent = t || ''; $('msg').className = 'status' + (bad ? ' err' : ''); };
function table(headers, rows) {
  const t = el('table'); const h = el('tr'); headers.forEach(x => h.append(el('th', null, x))); t.append(h);
  rows.forEach(r => { const tr = el('tr'); r.forEach(c => { const td = el('td'); c instanceof Node ? td.append(c) : (td.textContent = c ?? '—'); tr.append(td); }); t.append(tr); });
  return t;
}
function btn(label, fn, cls = 'small') { const b = el('button', cls, label); b.onclick = fn; return b; }

const TABS = {
  async Requests(p) {
    const r = await api('/product-requests'); p.append(el('h2', null, 'Product requests'));
    p.append(table(['Product', 'Note', 'Status', ''], (r.data.items || []).map(i => [(i.name || '') + ' ' + (i.barcode || ''), i.note, i.status,
      i.status === 'open' ? (() => { const s = el('span'); s.append(btn('Done', () => setReq(i.id, 'done')), btn('Reject', () => setReq(i.id, 'rejected'))); return s; })() : ''])));
  },
  async Alerts(p) {
    const r = await api('/notifications'); p.append(el('h2', null, 'Notifications (' + (r.data.unread ?? 0) + ' unread)'));
    p.append(btn('Mark all read', async () => { await api('/notifications/read-all', { method: 'POST' }); show('Alerts'); }));
    p.append(table(['When', 'Message'], (r.data.items || []).map(i => [when(i.createdAt), (i.read ? '' : '● ') + i.message])));
  },
  async Report(p) {
    const r = await api('/reports/summary?days=7'); const d = r.data; p.append(el('h2', null, 'Last 7 days'));
    if (!r.ok) { p.append(el('p', 'err', 'Could not load the report.')); return; }
    p.append(table(['Measure', 'Value'], [['Searches', d.totalSearches], ['Answered live', d.liveRatePct + '%'], ['Answered from saved data (source down)', d.savedFallbackRatePct + '%'],
      ['Not found', d.notFoundRatePct + '%'], ['Average / slowest-5% response', d.avgLatencyMs + ' ms / ' + d.p95LatencyMs + ' ms']]));
    p.append(el('h3', null, 'Most searched but not found (consider adding these)'));
    p.append(table(['Search', 'Times'], (d.topNotFound || []).map(x => [x.query, x.count])));
    p.append(el('h3', null, 'Most searched'));
    p.append(table(['Search', 'Times'], (d.topSearched || []).map(x => [x.query, x.count])));
  },
  async Import(p) {
    p.append(el('h2', null, 'Import products from Excel or CSV'));
    p.append(el('p', 'muted', 'Choose a .xlsx or .csv file. Format the barcode column as Text so leading zeros are kept. Formulas are not accepted.'));
    const file = el('input'); file.type = 'file'; file.accept = '.csv,.xlsx,.txt'; p.append(file);
    const area = el('div'); p.append(area);
    file.onchange = async () => {
      area.replaceChildren(); const fd = new FormData(); fd.append('file', file.files[0]);
      const r = await api('/imports', { method: 'POST', body: fd });
      if (!r.ok) { say(r.data.message || 'Upload failed.', true); return; } say('');
      const fields = ['barcode', 'name', 'sellingPrice', 'mrp', 'unit', 'stock', 'aliases']; const sel = {};
      const box = el('div', 'card'); box.append(el('p', null, 'Match the file columns. Only mapped columns are used; nothing is guessed.'));
      fields.forEach(f => { const l = el('label', null, f + (f === 'barcode' || f === 'name' ? ' (required)' : '')); const s = el('select'); s.append(new Option('— not in file —', ''));
        r.data.headers.forEach(h => s.append(new Option(h, h))); s.value = r.data.suggestedMapping[f] || ''; sel[f] = s; box.append(l, s); });
      const out = el('div'); const mapping = () => Object.fromEntries(fields.filter(f => sel[f].value).map(f => [f, sel[f].value]));
      box.append(btn('Check file', async () => {
        const f2 = new FormData(); f2.append('file', file.files[0]); f2.append('mapping', JSON.stringify(mapping()));
        const c = await api('/imports', { method: 'POST', body: f2 }); out.replaceChildren();
        if (!c.ok) { say(c.data.message || 'Check failed.', true); return; } say('');
        const rep = c.data.report; out.append(el('p', null, rep.accepted + ' products ready, ' + rep.errors.length + ' rows with errors, ' + rep.conflicts.length + ' barcode conflicts, ' + rep.warnings.length + ' warnings.'));
        [...rep.errors.slice(0, 20).map(e => 'Row ' + e.row + ': ' + e.message), ...rep.warnings.slice(0, 10).map(e => 'Row ' + e.row + ': ' + e.message)].forEach(t => out.append(el('div', 'muted', t)));
        out.append(btn('Import ' + rep.accepted + ' products', async () => {
          const a = await api('/imports/' + c.data.jobId + '/apply', { method: 'POST', body: JSON.stringify({ mapping: mapping() }) });
          say(a.ok ? 'Imported ' + a.data.accepted + ' products.' : (a.data.message || 'Import failed.'), !a.ok); show('Import');
        }, 'primary'));
      }));
      area.append(box, out);
    };
    const jobs = await api('/imports'); p.append(el('h3', null, 'Earlier imports'));
    p.append(table(['File', 'Status', 'When', ''], (jobs.data.items || []).map(j => [j.filename, j.status, when(j.createdAt),
      j.status === 'applied' ? btn('Undo', async () => { if (!confirm('Undo this import? Products edited since will be left alone.')) return; const r2 = await api('/imports/' + j.id + '/rollback', { method: 'POST' }); say(r2.ok ? r2.data.restored + ' restored, ' + r2.data.skipped + ' left because they changed since.' : 'Could not undo.', !r2.ok); show('Import'); }) : ''])));
    const cf = await api('/imports/conflicts'); p.append(el('h3', null, 'Same barcode, different product'));
    p.append(table(['Barcode', 'In shop now', 'In file', ''], (cf.data.items || []).map(c => [c.barcode, c.existingName, c.incomingName,
      (() => { const s = el('span'); s.append(btn('Keep current', () => resolve(c.id, 'keep')), btn('Use file', () => resolve(c.id, 'replace'))); return s; })()])));
  },
  async Names(p) {
    const r = await api('/aliases'); p.append(el('h2', null, 'Suggested names to approve'));
    p.append(el('p', 'muted', 'People type names in Tamil, Malayalam or English. Approve the ones that are correct so search finds the right product.'));
    p.append(table(['Barcode', 'Name', 'From', ''], (r.data.items || []).map(a => [a.barcode, a.alias, a.origin,
      (() => { const s = el('span'); s.append(btn('Approve', () => alias(a.id, 'approve')), btn('Reject', () => alias(a.id, 'reject'))); return s; })()])));
  },
  async People(p) {
    const u = await api('/users'); p.append(el('h2', null, 'People'));
    p.append(table(['Email', 'Role', ''], (u.data.items || []).map(x => [x.email, x.role.replace('ROLE_', '').toLowerCase() + (x.active ? '' : ' (disabled)'),
      x.role !== 'ROLE_OWNER' && x.active ? btn('Disable', async () => { if (!confirm('Disable ' + x.email + ' and sign out their devices?')) return; await api('/users/' + x.id + '/disable', { method: 'POST' }); show('People'); }) : ''])));
    const f = el('form', 'card'); const em = el('input'); em.type = 'email'; em.placeholder = 'Email'; em.required = true;
    const ro = el('select'); ro.append(new Option('Staff', 'staff')); if (me.role === 'ROLE_OWNER') ro.append(new Option('Manager', 'manager'));
    f.append(el('label', null, 'Add a person'), em, ro, btn('Add', () => {}, 'primary'));
    f.onsubmit = async e => { e.preventDefault(); const r2 = await api('/users', { method: 'POST', body: JSON.stringify({ email: em.value, role: ro.value }) }); say(r2.ok ? 'Added.' : (r2.data.error || 'Could not add.'), !r2.ok); show('People'); };
    p.append(f);
    const d = await api('/devices'); p.append(el('h3', null, 'Devices (staff can use up to 3)'));
    p.append(table(['Device', 'Active', ''], (d.data.items || []).map(x => [x.label + ' (user ' + x.userId + ')', x.active ? 'yes' : 'no', x.active ? btn('Remove', async () => { await api('/devices/' + x.id, { method: 'DELETE' }); show('People'); }) : ''])));
  },
};
async function setReq(id, status) { await api('/product-requests/' + id, { method: 'PATCH', body: JSON.stringify({ status }) }); show('Requests'); }
async function resolve(id, action) { await api('/imports/conflicts/' + id, { method: 'POST', body: JSON.stringify({ action }) }); show('Import'); }
async function alias(id, action) { await api('/aliases/' + id, { method: 'POST', body: JSON.stringify({ action }) }); show('Names'); }

async function show(name) {
  [...$('tabs').children].forEach(b => b.setAttribute('aria-selected', b.textContent === name));
  const p = $('panel'); p.replaceChildren(); await TABS[name](p);
}
(async () => {
  if (!token) { location.href = './'; return; }
  const r = await api('/me'); if (!r.ok) { location.href = './'; return; }
  me = r.data; if (me.role === 'ROLE_STAFF') { location.href = './'; return; }
  Object.keys(TABS).forEach(n => { const b = el('button', null, n); b.setAttribute('role', 'tab'); b.onclick = () => { say(''); show(n); }; $('tabs').append(b); });
  show('Requests');
})();
