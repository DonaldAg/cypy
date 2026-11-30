/* Cypy Martins Workspace — progressive enhancements. Everything works without JavaScript. */
(function () {
  'use strict';
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  var num = function (v) { var n = parseFloat(String(v || '').replace(/[^0-9.\-]/g, '')); return isNaN(n) ? 0 : n; };
  var ksh = function (n) { return 'KSh ' + n.toLocaleString('en-KE', { minimumFractionDigits: n % 1 ? 2 : 0, maximumFractionDigits: 2 }); };

  /* Navigation drawer on small screens */
  document.addEventListener('click', function (e) {
    if (e.target.closest('[data-open-nav]')) { document.body.classList.add('nav-open'); }
    else if (e.target.closest('[data-close-nav]')) { document.body.classList.remove('nav-open'); }
  });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { document.body.classList.remove('nav-open'); } });

  /* Clickable table rows */
  document.addEventListener('click', function (e) {
    var tr = e.target.closest('tr[data-href]');
    if (!tr || e.target.closest('a, button, input, select, form')) { return; }
    window.location.href = tr.getAttribute('data-href');
  });

  /* Toggle sections */
  $$('[data-toggle]').forEach(function (b) {
    b.addEventListener('click', function () {
      var t = document.getElementById(b.getAttribute('data-toggle'));
      if (!t) { return; }
      t.classList.toggle('is-hidden');
      if (!t.classList.contains('is-hidden')) { var f = t.querySelector('input:not([type=hidden]), select'); if (f) { f.focus(); } }
    });
  });

  /* Filters that submit on change */
  $$('[data-autosubmit]').forEach(function (el) { el.addEventListener('change', function () { el.form.submit(); }); });

  /* Print */
  $$('[data-print]').forEach(function (b) { b.addEventListener('click', function () { window.print(); }); });

  /* Confirm before important submits */
  $$('[data-confirm]').forEach(function (b) {
    b.addEventListener('click', function (e) { if (!window.confirm(b.getAttribute('data-confirm'))) { e.preventDefault(); } });
  });

  /* Prevent double submission */
  $$('form').forEach(function (f) {
    f.addEventListener('submit', function () {
      setTimeout(function () { $$('button[type=submit], button:not([type])', f).forEach(function (b) { b.disabled = true; }); }, 0);
    });
  });

  /* Shared void dialog */
  var dlg = $('#void-dialog');
  if (dlg && typeof dlg.showModal === 'function') {
    $$('[data-void]').forEach(function (b) {
      b.addEventListener('click', function () {
        var f = dlg.querySelector('form');
        f.elements.action.value = b.getAttribute('data-void');
        f.elements.id.value = b.getAttribute('data-id');
        f.elements._return.value = b.getAttribute('data-return') || '';
        dlg.querySelector('.dlg-what').textContent = b.getAttribute('data-what');
        var reverse = b.getAttribute('data-void') === 'reverse_requisition';
        dlg.querySelector('h2').textContent = reverse ? b.textContent.trim() : (b.textContent.trim() === 'Reject' ? 'Reject claim' : 'Void entry');
        f.querySelector('button.danger').textContent = reverse ? 'Reverse and return the money' : (b.textContent.trim() === 'Reject' ? 'Reject claim' : 'Void it');
        f.elements.reason.value = '';
        $$('button', f).forEach(function (x) { x.disabled = false; });
        dlg.showModal();
        f.elements.reason.focus();
      });
    });
    $$('[data-close]', dlg).forEach(function (b) { b.addEventListener('click', function () { dlg.close(); }); });
  }

  /* Expense form: total = quantity × unit price */
  $$('[data-expense-form]').forEach(function (f) {
    var q = $('[data-qty]', f), p = $('[data-price]', f), a = $('[data-amount]', f);
    var touched = a.value !== '';
    a.addEventListener('input', function () { touched = a.value !== ''; });
    function calc() {
      if (touched && a.dataset.auto !== '1') { return; }
      var t = num(q.value) * num(p.value);
      if (q.value && p.value && t > 0) { a.value = (Math.round(t * 100) / 100).toFixed(2); a.dataset.auto = '1'; touched = true; }
    }
    q.addEventListener('input', calc); p.addEventListener('input', calc);
  });

  /* Line editors: totals, add and remove lines */
  $$('[data-lines]').forEach(function (box) {
    var form = box.closest('form');
    var grand = form ? $('[data-grand]', form) : null;
    var avail = form ? $('[data-available]', form) : null;
    function totals() {
      var sum = 0;
      $$('[data-line]', box).forEach(function (line) {
        var q = $('[data-qty]', line), p = $('[data-price]', line), out = $('[data-line-total]', line);
        if (!q || !p || !out) { return; }
        var t = num(q.value) * num(p.value);
        sum += t;
        out.textContent = t > 0 ? ksh(Math.round(t * 100) / 100) : '—';
      });
      if (grand) { grand.textContent = ksh(Math.round(sum * 100) / 100); }
      if (avail) { avail.classList.toggle('over', sum > num(avail.getAttribute('data-available'))); }
    }
    box.addEventListener('input', totals);
    totals();
    var counter = 1000;
    var next = box.nextElementSibling;
    var add = next ? (next.matches('[data-add-line]') ? next : $('[data-add-line]', next)) : null;
    if (add) {
      add.addEventListener('click', function () {
        var tpl = box.getAttribute('data-template');
        var node;
        if (tpl) {
          var wrap = document.createElement('div');
          wrap.innerHTML = tpl;
          node = wrap.firstElementChild;
        } else {
          var lines = $$('[data-line]', box);
          node = lines[lines.length - 1].cloneNode(true);
          $$('input', node).forEach(function (i) { i.value = ''; });
          $$('select', node).forEach(function (s) { s.selectedIndex = 0; });
        }
        counter++;
        $$('[name]', node).forEach(function (el) { el.name = el.name.replace(/\[\d+\]/, '[' + counter + ']'); });
        box.appendChild(node);
        var first = $('input', node); if (first) { first.focus(); }
        totals();
      });
    }
    box.addEventListener('click', function (e) {
      var rm = e.target.closest('[data-remove-line]');
      if (!rm) { return; }
      var lines = $$('[data-line]', box);
      var line = rm.closest('[data-line]');
      if (lines.length > 1) { line.remove(); } else { $$('input', line).forEach(function (i) { i.value = ''; }); }
      totals();
    });
  });

  /* Users: partner select only matters for partner logins */
  var roleSel = $('[data-role-select]');
  if (roleSel) {
    var pf = $('[data-partner-field]');
    var sync = function () { pf.style.display = roleSel.value === 'partner' ? '' : 'none'; };
    roleSel.addEventListener('change', sync); sync();
  }
})();
