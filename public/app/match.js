/* Offline matching: a port of the server's TextNormalizer + Similarity + SearchRanker (same thresholds). */
(function (root) {
  'use strict';
  function normalize(s) {
    s = String(s).normalize('NFKC').toLowerCase();
    s = s.replace(/[​-‍⁠﻿]/g, '');
    s = s.replace(/[^\p{L}\p{M}\p{N}\s]/gu, ' ');
    return s.replace(/\s+/g, ' ').trim();
  }
  function tokens(s) { const n = normalize(s); return n ? n.split(' ') : []; }
  function graphemes(s) {
    if (typeof Intl !== 'undefined' && Intl.Segmenter) return Array.from(new Intl.Segmenter(undefined, { granularity: 'grapheme' }).segment(s), x => x.segment);
    return Array.from(s);
  }
  function distance(x, y) {
    const n = x.length, m = y.length; if (!n) return m; if (!m) return n;
    let prev = Array.from({ length: m + 1 }, (_, i) => i);
    for (let i = 1; i <= n; i++) {
      const cur = [i];
      for (let j = 1; j <= m; j++) cur[j] = Math.min(prev[j] + 1, cur[j - 1] + 1, prev[j - 1] + (x[i - 1] === y[j - 1] ? 0 : 1));
      prev = cur;
    }
    return prev[m];
  }
  function similarity(a, b) {
    const x = graphemes(a), y = graphemes(b), max = Math.max(x.length, y.length);
    return max === 0 ? 1 : 1 - distance(x, y) / max;
  }
  const MIN = 0.72, AUTO = 0.90, MARGIN = 0.15;
  function scoreLabel(qn, qt, label) {
    const ln = normalize(label); if (!ln) return 0;
    if (ln === qn) return 1; if (ln.startsWith(qn)) return 0.93; if (ln.includes(qn)) return 0.85;
    const lt = tokens(label); let sum = 0;
    for (const q of qt) { let best = 0; for (const t of lt) best = Math.max(best, t.startsWith(q) ? 0.92 : similarity(q, t)); sum += best; }
    return Math.min(0.89, (sum / qt.length) * 0.95);
  }
  function rank(query, products, limit) {
    const qn = normalize(query), qt = tokens(query); if (!qn) return [];
    const out = [];
    for (const p of products) {
      let best = 0;
      for (const l of [p.name].concat(p.aliases || [])) best = Math.max(best, scoreLabel(qn, qt, l));
      if (best >= MIN) out.push({ product: p, score: best });
    }
    out.sort((a, b) => b.score - a.score || a.product.name.localeCompare(b.product.name));
    return out.slice(0, limit || 8);
  }
  function canAutoSelect(r) {
    if (r.length === 1) return r[0].score >= AUTO;
    return r.length > 1 && r[0].score >= AUTO && r[0].score - r[1].score >= MARGIN;
  }
  /** Same decision as the server: found / multiple / not_found. Barcodes are exact string matches. */
  function lookup(type, q, products) {
    if (type === 'barcode') { const p = products.find(x => x.barcode === q); return p ? { status: 'found', items: [p] } : { status: 'not_found', items: [] }; }
    const r = rank(q, products, 8);
    if (!r.length) return { status: 'not_found', items: [] };
    if (canAutoSelect(r)) return { status: 'found', items: [r[0].product] };
    return { status: 'multiple', items: r.map(x => x.product) };
  }
  const api = { normalize, similarity, rank, canAutoSelect, lookup };
  if (typeof module !== 'undefined' && module.exports) module.exports = api; else root.NatroMatch = api;
})(typeof self !== 'undefined' ? self : this);
