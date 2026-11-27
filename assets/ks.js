/* ks.js — vẽ & lưu 2 phiếu khảo sát từ schema (window.KS). Không phụ thuộc thư viện. */
(function () {
  'use strict';
  var K = window.KS, L = K.lists, D = K.data || {};
  if (Array.isArray(D)) D = {};
  var app = document.getElementById('ks-app');
  var CSRF = document.querySelector('meta[name=csrf]').content;
  var dirty = false, saving = false, timer = null, hideRows = [];

  // ---------------------------------------------------------------- tiện ích
  function el(tag, attrs, kids) {
    var e = document.createElement(tag);
    for (var k in (attrs || {})) {
      var v = attrs[k];
      if (v == null || v === false) continue;
      if (k === 'class') e.className = v; else if (k === 'text') e.textContent = v;
      else if (k.slice(0, 2) === 'on') e.addEventListener(k.slice(2), v); else e.setAttribute(k, v);
    }
    [].concat(kids || []).forEach(function (c) { if (c != null) e.appendChild(typeof c === 'string' ? document.createTextNode(c) : c); });
    return e;
  }
  function norm(s) { return String(s).toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/đ/g, 'd'); }
  function opts(o) { return typeof o === 'string' ? (L[o] || []) : (o || []); }
  function gv(v) { return v && typeof v === 'object' && !Array.isArray(v) ? v.v : v; }
  function changed() { dirty = true; setState('Chưa lưu…'); clearTimeout(timer); timer = setTimeout(function () { save(false); }, 2500); refreshHide(); }

  // ô ghi ngắn khi chọn "Khác"
  function otherBox(cur, onText) {
    return el('input', { class: 'ks-other', maxlength: 100, placeholder: 'Ghi rõ…', value: cur || '', oninput: function (e) { onText(e.target.value); } });
  }

  // ---------------------------------------------------------------- combobox chọn 1 (tìm kiếm không dấu)
  // items: chuỗi hoặc {v, l, g(nhóm)}
  function combo(items, val, onPick, ph) {
    items = items.map(function (x) { return typeof x === 'string' ? { v: x, l: x } : x; });
    var label = function (v) { var f = items.filter(function (x) { return x.v === v; })[0]; return f ? f.l : ''; };
    var wrap = el('div', { class: 'cb' });
    var inp = el('input', { class: 'cb-in', placeholder: ph || 'Chọn hoặc gõ để tìm…', value: label(val), autocomplete: 'off' });
    var list = el('div', { class: 'cb-list' });
    var hi = -1, shown = [];
    function render(q) {
      list.innerHTML = ''; shown = []; hi = -1;
      var nq = norm(q || ''), lastG = null;
      if (val && !q) list.appendChild(el('div', { class: 'cb-opt clear', text: '— Bỏ chọn —', onmousedown: function (e) { e.preventDefault(); pick(null); } }));
      items.forEach(function (x) {
        if (nq && norm(x.l).indexOf(nq) < 0) return;
        if (x.g && x.g !== lastG) { lastG = x.g; list.appendChild(el('div', { class: 'cb-hdr', text: x.g })); }
        var o = el('div', { class: 'cb-opt' + (x.v === val ? ' sel' : ''), text: x.l, onmousedown: function (e) { e.preventDefault(); pick(x.v); } });
        shown.push({ x: x, e: o }); list.appendChild(o);
      });
      if (!shown.length) list.appendChild(el('div', { class: 'cb-empty', text: 'Không tìm thấy' }));
    }
    function open() { render(''); wrap.classList.add('open'); inp.select(); }
    function close() { wrap.classList.remove('open'); inp.value = label(val); }
    function pick(v) { val = v; inp.value = label(v); wrap.classList.remove('open'); inp.blur(); onPick(v); }
    function move(d) {
      if (!shown.length) return;
      if (hi >= 0) shown[hi].e.classList.remove('hi');
      hi = (hi + d + shown.length) % shown.length; shown[hi].e.classList.add('hi'); shown[hi].e.scrollIntoView({ block: 'nearest' });
    }
    inp.addEventListener('focus', open);
    inp.addEventListener('input', function () { render(inp.value); wrap.classList.add('open'); if (shown.length === 1) move(1); });
    inp.addEventListener('blur', close);
    inp.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowDown') { e.preventDefault(); move(1); } else if (e.key === 'ArrowUp') { e.preventDefault(); move(-1); }
      else if (e.key === 'Enter') { e.preventDefault(); if (hi >= 0) pick(shown[hi].x.v); } else if (e.key === 'Escape') inp.blur();
    });
    wrap.append(inp, list);
    wrap.reset = function () { val = null; inp.value = ''; };
    return wrap;
  }

  // ---------------------------------------------------------------- chọn 1: nút (ít lựa chọn) hoặc combobox
  function choice(o, val, onChange, forceCombo) {
    var list = opts(o), box = el('div', { class: 'ch' }), cur = gv(val), oth = val && typeof val === 'object' ? val.o : '';
    var otherEl = null;
    function emit() { onChange(cur == null ? null : (cur === 'Khác' ? { v: 'Khác', o: oth } : cur)); }
    function syncOther() {
      if (cur === 'Khác' && !otherEl) { otherEl = otherBox(oth, function (t) { oth = t; emit(); }); box.appendChild(otherEl); }
      if (cur !== 'Khác' && otherEl) { otherEl.remove(); otherEl = null; }
    }
    var useSeg = !forceCombo && list.length <= 6 && list.join('').length <= 90;
    if (useSeg) {
      var seg = el('div', { class: 'seg' });
      list.forEach(function (x) {
        var b = el('button', { type: 'button', class: x === cur ? 'on' : '', text: x, onclick: function () {
          cur = cur === x ? null : x;                     // bấm lại để bỏ chọn
          [].forEach.call(seg.children, function (c) { c.classList.toggle('on', c.textContent === cur); });
          syncOther(); emit();
        } });
        seg.appendChild(b);
      });
      box.appendChild(seg);
    } else {
      box.appendChild(combo(list, cur, function (v) { cur = v; syncOther(); emit(); }));
    }
    syncOther();
    return box;
  }

  // ---------------------------------------------------------------- chọn nhiều: thẻ (ít) hoặc combobox có thẻ đã chọn
  function multi(o, val, onChange) {
    var list = opts(o), sel = (val && val.v) ? val.v.slice() : [], oth = (val && val.o) || '';
    var box = el('div', { class: 'ch' }), otherEl = null;
    function emit() { onChange(sel.length ? (sel.indexOf('Khác') >= 0 ? { v: sel.slice(), o: oth } : { v: sel.slice() }) : null); }
    function syncOther() {
      var has = sel.indexOf('Khác') >= 0;
      if (has && !otherEl) { otherEl = otherBox(oth, function (t) { oth = t; emit(); }); box.appendChild(otherEl); }
      if (!has && otherEl) { otherEl.remove(); otherEl = null; }
    }
    if (list.length <= 8) {
      var chips = el('div', { class: 'chips' });
      list.forEach(function (x) {
        chips.appendChild(el('button', { type: 'button', class: 'chip' + (sel.indexOf(x) >= 0 ? ' on' : ''), text: x, onclick: function (e) {
          var i = sel.indexOf(x); if (i >= 0) sel.splice(i, 1); else sel.push(x);
          e.target.classList.toggle('on', i < 0); syncOther(); emit();
        } }));
      });
      box.appendChild(chips);
    } else {
      var tags = el('div', { class: 'chips' }), cb;
      function draw() {
        tags.innerHTML = '';
        sel.forEach(function (x) {
          tags.appendChild(el('span', { class: 'chip on' }, [x, el('button', { type: 'button', class: 'x', title: 'Bỏ', text: '×', onclick: function () {
            sel.splice(sel.indexOf(x), 1); draw(); syncOther(); emit();
          } })]));
        });
      }
      cb = combo(list, null, function (v) {
        if (v && sel.indexOf(v) < 0) sel.push(v);
        cb.reset(); draw(); syncOther(); emit();
      }, 'Gõ để tìm, chọn nhiều…');
      draw(); box.append(tags, cb);
    }
    syncOther();
    return box;
  }

  function numIn(val, onChange, dec, ph) {
    return el('input', { class: 'num', inputmode: dec ? 'decimal' : 'numeric', placeholder: ph || '', value: val == null ? '' : val,
      oninput: function (e) {
        var t = e.target.value.replace(dec ? /[^0-9.,]/g : /[^0-9]/g, '');
        if (t !== e.target.value) e.target.value = t;
        onChange(t === '' ? null : (dec ? parseFloat(t.replace(',', '.')) : parseInt(t, 10)));
      } });
  }
  function yearSel(val, onChange) {
    var s = el('select', { onchange: function (e) { onChange(e.target.value || null); } }, [el('option', { value: '', text: '— Năm —' })]);
    K.years.forEach(function (y) { s.appendChild(el('option', { value: y, text: y, selected: y === val ? 'selected' : null })); });
    return s;
  }

  // widget theo kiểu trường; obj[key] là nơi lưu
  function widget(f, obj, key) {
    var set = function (v) { if (v == null) delete obj[key]; else obj[key] = v; changed(); };
    var v = obj[key];
    switch (f.t) {
      case 'int': case 'num': return el('div', { class: 'ch' }, [numIn(v, set, f.t === 'num'), f.u ? el('span', { class: 'unit', text: f.u }) : null]);
      case 'ints': case 'nums':
        var arr = Array.isArray(v) ? v.slice() : [];
        return el('div', { class: 'parts' }, f.parts.map(function (p, i) {
          return el('label', { class: 'part' }, [el('span', { text: p }), numIn(arr[i], function (x) {
            arr[i] = x; set(arr.some(function (y) { return y != null; }) ? arr.map(function (y) { return y == null ? null : y; }) : null);
          }, f.t === 'nums')]);
        }));
      case 'yn': return choice(['Có', 'Không'], v, set);
      case 'sel': return choice(f.o, v, set);
      case 'combo': return choice(f.o, v, set, true);
      case 'multi': return multi(f.o, v, set);
      case 'year': return yearSel(v, set);
      case 'text': return el('textarea', { maxlength: 500, rows: 2, oninput: function (e) { set(e.target.value || null); } }, [v || '']);
    }
    return el('span');
  }

  function applies(x) {
    var ap = x.ap || 'all', n = K.unit.nhom;
    return ap === 'all' || (ap === 'kcb' && (n === 'bv' || n === 'ttyt')) || (ap === 'ttyt_cdc' && (n === 'ttyt' || n === 'cdc'));
  }
  function refreshHide() {
    hideRows.forEach(function (h) { h.row.hidden = h.f.hide[1].indexOf(gv(D[h.f.hide[0]])) >= 0; });
  }

  // ---------------------------------------------------------------- người điền
  function contactCard() {
    D.contact = D.contact || {};
    var c = D.contact;
    var card = el('section', { class: 'ks-card' }, [el('h2', { text: 'Người điền phiếu' })]);
    var g = el('div', { class: 'grid3' });
    g.appendChild(el('label', { class: 'fld' }, [el('span', { text: 'Họ và tên *' }),
      el('input', { maxlength: 100, value: c.nguoi || '', oninput: function (e) { c.nguoi = e.target.value; changed(); } })]));
    g.appendChild(el('div', { class: 'fld' }, [el('span', { text: 'Chức vụ' }), choice('CHUC_VU', c.chucvu, function (v) { if (v == null) delete c.chucvu; else c.chucvu = v; changed(); }, true)]));
    g.appendChild(el('label', { class: 'fld' }, [el('span', { text: 'Điện thoại *' }),
      el('input', { type: 'tel', maxlength: 20, value: c.dienthoai || '', oninput: function (e) { c.dienthoai = e.target.value; changed(); } })]));
    card.appendChild(g);
    return card;
  }

  // ---------------------------------------------------------------- Phiếu 1
  function cdhaGrid() {
    D.grid = D.grid || {};
    var cols = K.grid.cols, tbl = el('table', { class: 'ks-table grid' }), hr = el('tr', {}, [el('th', { text: 'Loại máy' })]);
    Object.keys(cols).forEach(function (ck) { if (ck !== 'lat' && ck !== 'tesla') hr.appendChild(el('th', { text: cols[ck].l })); });
    hr.appendChild(el('th', { text: 'Số lát CT / từ lực MRI' }));
    tbl.appendChild(el('thead', {}, [hr]));
    var tb = el('tbody');
    Object.keys(K.grid.rows).forEach(function (rk) {
      var row = D.grid[rk] = D.grid[rk] || {};
      var tr = el('tr', {}, [el('th', { text: K.grid.rows[rk] })]);
      Object.keys(cols).forEach(function (ck) {
        var c = cols[ck];
        if (ck === 'lat' || ck === 'tesla') return;
        tr.appendChild(el('td', { 'data-l': c.l }, [widget(c, row, ck)]));
      });
      var ex = rk === 'ct' ? widget(Object.assign({}, cols.lat, { t: 'combo' }), row, 'lat') : rk === 'mri' ? widget(Object.assign({}, cols.tesla, { t: 'combo' }), row, 'tesla') : el('span', { class: 'muted', text: '—' });
      tr.appendChild(el('td', { 'data-l': 'Thông số' }, [ex]));
      tb.appendChild(tr);
    });
    tbl.appendChild(tb);
    return el('div', { class: 'ks-scroll' }, [tbl]);
  }

  function renderHientrang() {
    app.appendChild(contactCard());
    K.sections.forEach(function (s) {
      if (!applies(s)) return;
      var card = el('section', { class: 'ks-card' }, [el('h2', { text: s.n + '. ' + s.l })]);
      if (s.grid) {
        card.appendChild(el('p', { class: 'small muted', text: 'Thiết bị chẩn đoán hình ảnh, thăm dò chức năng đang sử dụng (bỏ trống loại máy không có).' }));
        card.appendChild(cdhaGrid());
      }
      s.fields.forEach(function (f) {
        if (!applies(f)) return;
        var row = el('div', { class: 'row' }, [el('div', { class: 'lbl' }, [el('b', { text: f.n }), ' ' + f.l]), el('div', { class: 'val' }, [widget(f, D, f.k)])]);
        if (f.hide) hideRows.push({ row: row, f: f });
        card.appendChild(row);
      });
      app.appendChild(card);
    });
    refreshHide();
  }

  // ---------------------------------------------------------------- Phiếu 2
  var ITEMS = {};
  (K.catalog || []).forEach(function (g) { g.items.forEach(function (it) { it.g = g.g; it.gl = g.l; ITEMS[it.c] = it; }); });

  function renderMuasam() {
    D.lines = D.lines || [];
    app.appendChild(contactCard());
    var none = el('label', { class: 'ks-card ks-none' }, [el('input', { type: 'checkbox', checked: D.khong_nhu_cau ? 'checked' : null, onchange: function (e) {
      D.khong_nhu_cau = e.target.checked; body.hidden = e.target.checked; changed();
    } }), ' Đơn vị không có nhu cầu mua sắm']);
    app.appendChild(none);
    var body = el('div', { hidden: D.khong_nhu_cau ? 'hidden' : null });
    app.appendChild(body);

    var items = [];
    K.catalog.forEach(function (g) { g.items.forEach(function (it) { items.push({ v: it.c, l: it.c + ' · ' + it.l, g: g.g + '. ' + g.l }); }); });
    var adder = combo(items, null, function (c) {
      if (!c) return;
      D.lines.push({ c: c, a: {} }); adder.reset(); draw(); changed();
      var cards = body.querySelectorAll('.line[data-c="' + c + '"]'); var last = cards[cards.length - 1];
      if (last) { last.scrollIntoView({ behavior: 'smooth', block: 'center' }); var q = last.querySelector('.num'); if (q) q.focus(); }
    }, 'Gõ tên thiết bị để thêm (vd: ổ cứng, switch, máy tính…)');
    body.appendChild(el('section', { class: 'ks-card ks-adder' }, [el('h2', { text: 'Thêm hạng mục' }), adder,
      el('p', { class: 'small muted', text: 'Cùng một thiết bị nhưng khác thông số (vd ổ 960 GB và ổ 8 TB): thêm 2 lần.' })]));
    var lines = el('div'); body.appendChild(lines);
    var foot = el('p', { class: 'small muted ks-sum' }); body.appendChild(foot);

    function lineCard(l, idx) {
      var it = ITEMS[l.c];
      var head = el('div', { class: 'line-h' }, [el('b', { text: it.c }), ' ', el('span', { text: it.other ? 'Thiết bị khác' : it.l }),
        it.u ? el('span', { class: 'muted small', text: ' (' + it.u + ')' }) : null,
        el('button', { type: 'button', class: 'ks-link del', text: 'Xoá', onclick: function () { D.lines.splice(idx, 1); draw(); changed(); } })]);
      var card = el('div', { class: 'ks-card line', 'data-c': it.c }, [head]);
      if (it.s) card.appendChild(el('p', { class: 'small muted', text: 'Tham khảo: ' + it.s }));
      var g = el('div', { class: 'grid3' });
      if (it.other) {
        g.appendChild(el('label', { class: 'fld wide' }, [el('span', { text: 'Tên thiết bị *' }),
          el('input', { maxlength: 150, value: l.ten || '', oninput: function (e) { l.ten = e.target.value; changed(); } })]));
        g.appendChild(el('div', { class: 'fld' }, [el('span', { text: 'Đơn vị tính' }), choice('DVT', l.dvt, function (v) { if (v == null) delete l.dvt; else l.dvt = v; changed(); }, true)]));
      }
      (it.a || []).forEach(function (a) {
        l.a = l.a || {};
        g.appendChild(el('div', { class: 'fld' }, [el('span', { text: a.l + (a.req ? ' *' : '') }),
          choice(a.o, l.a[a.k], function (v) { if (v == null) delete l.a[a.k]; else l.a[a.k] = v; changed(); }, opts(a.o).length > 4)]));
      });
      g.appendChild(el('label', { class: 'fld' }, [el('span', { text: 'Số lượng đề xuất *' }), numIn(l.qty, function (v) { l.qty = v; changed(); summary(); })]));
      g.appendChild(el('div', { class: 'fld wide' }, [el('span', { text: 'Mục đích' }), choice('MUC_DICH', l.md, function (v) { l.md = v; changed(); })]));
      g.appendChild(el('div', { class: 'fld wide' }, [el('span', { text: 'Mức ưu tiên *' }), choice('UU_TIEN', l.ut, function (v) { l.ut = v; changed(); summary(); })]));
      g.appendChild(el('div', { class: 'fld' }, [el('span', { text: 'Vị trí lắp đặt' }), choice('VI_TRI', l.vt, function (v) { l.vt = v; changed(); }, true)]));
      g.appendChild(el('label', { class: 'fld wide' }, [el('span', { text: 'Ghi chú (nếu cần)' }),
        el('input', { maxlength: 150, value: l.note || '', oninput: function (e) { l.note = e.target.value; changed(); } })]));
      card.appendChild(g);
      return card;
    }
    function summary() {
      var n = D.lines.length, u1 = D.lines.filter(function (l) { return l.ut && l.ut[0] === '1'; }).length;
      foot.textContent = n ? n + ' hạng mục · ' + u1 + ' cấp bách' : 'Chưa có hạng mục nào.';
    }
    function draw() {
      lines.innerHTML = '';
      K.catalog.forEach(function (g) {
        var idxs = []; D.lines.forEach(function (l, i) { if (ITEMS[l.c] && ITEMS[l.c].g === g.g) idxs.push(i); });
        if (!idxs.length) return;
        lines.appendChild(el('h2', { class: 'grp', text: g.g + '. ' + g.l }));
        idxs.forEach(function (i) { lines.appendChild(lineCard(D.lines[i], i)); });
      });
      summary();
    }
    draw();
  }

  // ---------------------------------------------------------------- lưu
  var stateEl = document.getElementById('ks-state');
  function setState(t) { stateEl.textContent = t; }
  function hhmm(s) { var d = s ? new Date(s.replace(' ', 'T')) : new Date(); return ('0' + d.getHours()).slice(-2) + ':' + ('0' + d.getMinutes()).slice(-2); }
  function payload() {
    var d = JSON.parse(JSON.stringify(D));
    hideRows.forEach(function (h) { if (h.row.hidden) delete d[h.f.k]; });   // bỏ giá trị của trường đang ẩn
    return d;
  }
  function showErr(msgs) {
    var box = document.getElementById('ks-err') || el('div', { id: 'ks-err', class: 'ks-alert err' });
    box.innerHTML = ''; msgs.forEach(function (m) { box.appendChild(el('div', { text: m })); });
    app.prepend(box); box.scrollIntoView({ behavior: 'smooth', block: 'center' });
  }
  function save(submit) {
    if (saving) { clearTimeout(timer); timer = setTimeout(function () { save(submit); }, 800); return Promise.resolve(); }
    clearTimeout(timer); saving = true; setState(submit ? 'Đang gửi…' : 'Đang lưu…');
    var body = { action: submit ? 'submit' : 'save', form: K.form, unit_id: K.unit.id, data: payload() };
    var wasDirty = dirty; dirty = false;
    return fetch(K.api, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF }, body: JSON.stringify(body) })
      .then(function (r) { return r.json().then(function (j) { j._s = r.status; return j; }); })
      .then(function (j) {
        saving = false;
        if (!j.ok) {
          if (j._s !== 422) dirty = wasDirty || dirty;
          setState(j.error || 'Lỗi lưu'); if (j.errors) showErr(j.errors); else if (submit) showErr([j.error || 'Lỗi']);
          return;
        }
        var e = document.getElementById('ks-err'); if (e) e.remove();
        K.status = j.status;
        setState((j.status === 'submitted' ? 'Đã gửi · ' : 'Đã lưu nháp · ') + 'lưu lúc ' + hhmm(j.updated));
        if (submit) { alert('Đã gửi phiếu. Có thể sửa tiếp, dữ liệu tự lưu.'); }
      })
      .catch(function () { saving = false; dirty = true; setState('Mất kết nối — chưa lưu, thử lại sau'); });
  }
  document.getElementById('ks-save').addEventListener('click', function () { save(false); });
  document.getElementById('ks-print').addEventListener('click', function (e) {   // lưu trước khi mở bản in
    if (!dirty && !saving) return;
    e.preventDefault(); var w = window.open('', '_blank'), href = this.href;
    save(false).then(function () { if (w) w.location = href; else location = href; });
  });
  document.getElementById('ks-submit').addEventListener('click', function () { save(true); });
  window.addEventListener('beforeunload', function (e) { if (dirty) { e.preventDefault(); e.returnValue = ''; } });

  if (K.form === 'hientrang') renderHientrang(); else renderMuasam();
  setState(K.updated ? (K.status === 'submitted' ? 'Đã gửi · ' : 'Đã lưu nháp · ') + 'lưu lúc ' + hhmm(K.updated) : 'Chưa lưu');
})();
