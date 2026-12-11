// Sanket SaaS - small UI helpers: quick-add menu, More drawer, offline banner, PWA.
function toggleQuickAdd() {
  var m = document.getElementById('quickmenu');
  if (m) m.hidden = !m.hidden;
}
function openMore(e) { e.preventDefault(); var d = document.getElementById('moredrawer'); if (d) d.hidden = false; }
function closeMore() { var d = document.getElementById('moredrawer'); if (d) d.hidden = true; }
document.addEventListener('click', function (e) {
  var q = document.getElementById('quickmenu');
  if (q && !q.hidden && !e.target.closest('.quickadd')) q.hidden = true;
  var d = document.getElementById('moredrawer');
  if (!d || d.hidden) return;
  // A link inside Everything closes it before the next page opens.
  if (e.target.closest('#moredrawer a')) { d.hidden = true; return; }
  // Tapping anywhere outside closes it. The More button itself opens it.
  if (!e.target.closest('#moredrawer') && !e.target.closest('#morebtn')) d.hidden = true;
});
document.addEventListener('keydown', function (e) {
  if (e.key !== 'Escape') return;
  closeMore();
  var q = document.getElementById('quickmenu'); if (q) q.hidden = true;
  var side = document.getElementById('sidebar'); if (side) side.classList.remove('open');
});
function updateOnline() {
  var b = document.getElementById('offlineBanner');
  if (b) b.hidden = navigator.onLine;
}
window.addEventListener('online', updateOnline);
window.addEventListener('offline', updateOnline);
updateOnline();
if ('serviceWorker' in navigator) {
  navigator.serviceWorker.register('sw.js').catch(function () {});
}
// Attendance bulk: mark all present / set one status for all rows
function attSetAll(status) {
  document.querySelectorAll('select.att-status').forEach(function (s) { s.value = status; });
  attCount();
}
function attCount() {
  var counts = { present: 0, absent: 0, late: 0, leave: 0 };
  document.querySelectorAll('select.att-status').forEach(function (s) { if (counts[s.value] !== undefined) counts[s.value]++; });
  var el = document.getElementById('attSummary');
  if (el) el.textContent = 'Present ' + counts.present + ' · Absent ' + counts.absent + ' · Late ' + counts.late + ' · Leave ' + counts.leave;
}
document.addEventListener('change', function (e) { if (e.target.classList.contains('att-status')) attCount(); });
if (document.readyState !== 'loading') attCount(); else document.addEventListener('DOMContentLoaded', attCount);

// Easy use for non-technical people: clear steps on long forms, and a clear
// question before anything that cannot be undone easily. Display only, no
// form field, name or submit route is changed.
(function () {
  function ready() {
    document.querySelectorAll('form').forEach(function (form) {
      var grid = form.querySelector('.formgrid');
      if (!grid || form.querySelector('.formsteps')) return;
      var steps = document.createElement('div');
      steps.className = 'formsteps';
      steps.innerHTML = '<span><b>1</b> Enter details</span><span><b>2</b> Review</span><span><b>3</b> Save</span>';
      form.insertBefore(steps, form.firstChild);
    });
    document.querySelectorAll('button.btn-danger, button').forEach(function (btn) {
      var label = (btn.textContent || '').trim();
      var form = btn.closest('form');
      if (!form || form.getAttribute('onsubmit')) return; // delete forms already ask
      var question = '';
      if (/cancel receipt/i.test(label)) question = 'Cancel this receipt? It will remain in the list as cancelled.';
      else if (/^suspend$/i.test(label)) question = 'Suspend this login? The user will no longer be able to sign in.';
      if (!question) return;
      btn.addEventListener('click', function (e) { if (!confirm(question)) e.preventDefault(); });
    });
    // Tapping outside the phone menu closes it, like a normal app.
    document.addEventListener('click', function (e) {
      var side = document.getElementById('sidebar');
      if (side && side.classList.contains('open') && !e.target.closest('#sidebar') && !e.target.closest('.iconbtn')) side.classList.remove('open');
    });
  }
  window.sanketEnhanceForms = ready;
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', ready); else ready();
})();


// Professional English labels: display words only. Database values, field names, routes and
// saved data are never changed.
(function () {
  var exact = {
    'Dashboard':'Dashboard','Student Attendance':'Mark Attendance','Staff & Teachers':'Teachers and Staff',
    'Classes & Subjects':'Classes and Subjects','Exams & Results':'Exams and Marks','Payments & Receipts':'Receipts',
    'Inst.':'Instalment','Tenant (class) ID':'Class ID','Who Can Use What':'Roles and Permissions',
    'Confirm payment & generate receipt':'Collect Fee and Create Receipt','Print / PDF':'Print',
    'Standard Id':'Standard','Stream Id':'Stream','Batch Id':'Batch','Room Id':'Room','Subject Id':'Subject',
    'Fee Head Id':'Fee Head','Branch Id':'Branch','Tenant Id':'Class','Plan Id':'Plan','Assigned To':'Assigned To',
    'Is Current':'Current Year','Is Active':'Active','Is Required':'Required','Is Published':'Published',
    'Rows Count':'Rows','Cols Count':'Columns','Expense Date':'Date','Activity Date':'Date','Exam Type':'Exam Type',
    'Field Key':'Field Key','Field Type':'Field Type','Collect':'Collect Fee','Pay':'Pay Salary'
  };
  var phrases = [];
  function simple(text) {
    var trimmed = text.trim();
    if (!trimmed) return text;
    var star = /\s\*$/.test(trimmed);
    var key = trimmed.replace(/\s\*$/,'');
    var out = exact[key] || key;
    phrases.forEach(function (r) { out = out.replace(r[0], r[1]); });
    return text.replace(trimmed, out + (star ? ' *' : ''));
  }
  var hints = {
    full_name:'Example: Aarav Patel', parent_name:'Mother or father name',
    parent_mobile:'10 digit mobile. Example: 9876543210', mobile:'10 digit mobile. Example: 9876543210',
    email:'Example: name@example.com', amount:'Numbers only. Example: 3000', total_amount:'Total fee. Example: 12000',
    installments_count:'Example: 4 means the fee is paid in 4 parts', capacity:'Example: 30',
    discount:'Enter 0 if there is no discount', late_fee:'Enter 0 if there is no late fee',
    total_marks:'Example: 100', passing_marks:'Example: 35', reference_no:'Leave blank for cash',
    sort_order:'Smaller numbers appear first'
  };
  function ready() {
    var walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
    var nodes = [];
    while (walker.nextNode()) {
      var parent = walker.currentNode.parentElement;
      if (!parent || /^(SCRIPT|STYLE|TEXTAREA)$/.test(parent.tagName)) continue;
      // Names and saved table data stay exactly as entered.
      if (parent.closest('tbody') && !parent.closest('button,a,.badge')) continue;
      nodes.push(walker.currentNode);
    }
    nodes.forEach(function (n) { n.nodeValue = simple(n.nodeValue); });
    document.querySelectorAll('input[placeholder]').forEach(function (el) { el.placeholder = simple(el.placeholder); });
    document.querySelectorAll('.field input,.field select,.field textarea').forEach(function (el) {
      var field = el.closest('.field');
      var hint = hints[el.name];
      if (field && hint && !field.querySelector('.field-help')) {
        var small = document.createElement('small'); small.className = 'field-help'; small.textContent = hint; field.appendChild(small);
        if (!el.placeholder && /Example:/.test(hint)) el.placeholder = hint.replace(/^.*Example:\s*/,'');
      }
      el.addEventListener('invalid', function () {
        var label = field && field.querySelector('label') ? field.querySelector('label').textContent.replace('*','').trim() : 'This field';
        el.setCustomValidity(el.validity.valueMissing ? label + ' is required.' :
          el.type === 'email' ? 'Enter a valid email. Example: name@example.com' :
          el.type === 'number' ? label + ' must be a number.' : label + ' is not valid.');
      });
      el.addEventListener('input', function () { el.setCustomValidity(''); });
      el.addEventListener('change', function () { el.setCustomValidity(''); });
    });
  }
  window.sanketSimpleLanguage = ready;
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', ready); else ready();
})();


// Smart phone UI: lists become compact Grid cards or full Details cards.
// This is display only. The same table cells, inputs, buttons, form names and
// submit routes stay in place, so fees, attendance and marks cannot lose data.
(function () {
  var KEY = 'sanket-list-view';
  function savedView() {
    try { var v = localStorage.getItem(KEY); if (v === 'grid' || v === 'details') return v; } catch (e) {}
    return window.innerWidth <= 760 ? 'grid' : 'details';
  }
  function clean(s) { return (s || '').replace(/\s+/g, ' ').trim(); }
  function keyboard(el) {
    var n = (el.name || '').toLowerCase();
    if (n === 'q') { el.type = 'search'; el.setAttribute('enterkeyhint', 'search'); return; }
    if (el.type !== 'text' && el.type !== '') return;
    if (/mobile|phone|whatsapp/.test(n)) { el.type = 'tel'; el.inputMode = 'tel'; el.autocomplete = 'tel'; }
    else if (/email/.test(n)) { el.type = 'email'; el.inputMode = 'email'; el.autocomplete = 'email'; }
    else if (/otp|pin/.test(n)) { el.inputMode = 'numeric'; el.autocomplete = 'one-time-code'; }
    else if (/amount|fee|price|cost|salary|wage|marks|discount|bonus|advance|deduction|rate|min_value|max_value/.test(n)) el.inputMode = 'decimal';
    else if (/capacity|count|seats|rows|columns|limit|duration|sort/.test(n)) el.inputMode = 'numeric';
    else if (/url|link/.test(n)) { el.type = 'url'; el.inputMode = 'url'; }
  }
  function listUI(wrap) {
    if (wrap.dataset.smartList) return;
    var table = wrap.querySelector('table');
    var heads = table ? Array.from(table.querySelectorAll('thead th')) : [];
    var rows = table ? Array.from(table.querySelectorAll('tbody tr')) : [];
    if (!table || heads.length < 2 || !rows.length) return;
    wrap.dataset.smartList = '1'; wrap.classList.add('smart-list');
    var labels = heads.map(function (h) { return clean(h.textContent); });
    var actionAt = labels.findIndex(function (x) { return /kya karna hai|actions?/i.test(x); });
    var titleAt = labels.findIndex(function (x) { return /^(naam|student|teacher|name|title|rasid|class|batch|room|subject|exam|homework|suchna|notice|bench|time|date)$/i.test(x); });
    if (titleAt < 0) titleAt = labels.findIndex(function (x) { return /naam|student|teacher|name|title|rasid|batch|room|subject|exam|topic|cheez/i.test(x); });
    if (titleAt < 0 || titleAt === actionAt) titleAt = 0;
    // Smart summary: name first, then money/status/date, not random columns.
    var rank = labels.map(function (x, i) {
      var s = 50;
      if (/bacha|pending|pending hai/i.test(x)) s = 1;
      else if (/haal|status/i.test(x)) s = 2;
      else if (/paise|amount|fees|salary|marks/i.test(x)) s = 3;
      else if (/aakhri date|due|date|time/i.test(x)) s = 4;
      else if (/batch|std|class|mobile|type/i.test(x)) s = 5;
      return [s, i];
    }).filter(function (x) { return x[1] !== titleAt && x[1] !== actionAt; })
      .sort(function (a, b) { return a[0] - b[0] || a[1] - b[1]; });
    var summary = rank.slice(0, 3).map(function (x) { return x[1]; });
    var hasWork = !!table.querySelector('tbody input:not([type=hidden]),tbody select,tbody textarea');
    if (hasWork) wrap.classList.add('work-list');
    rows.forEach(function (row) {
      var cells = Array.from(row.children);
      cells.forEach(function (cell, i) {
        cell.dataset.label = labels[i] || '';
        var cellText = clean(cell.textContent);
        if (/^(Rs|₹)\s*[\d,]+(\.\d+)?$/.test(cellText) || /^\d{2}[-\/]\d{2}[-\/]\d{4}$/.test(cellText) || /^\d{4}-\d{2}-\d{2}/.test(cellText) || /amount|paid|pending|salary|gross|net pay|price|cost|due|date|expiry|mobile|status|inst/i.test(labels[i] || '') || cell.querySelector('.badge')) cell.classList.add('cell-nowrap');
        if (!clean(cell.textContent) && !cell.querySelector('input,select,textarea,button,a,img')) cell.classList.add('card-empty');
        if (i === titleAt) cell.classList.add('card-title');
        else if (i === actionAt) cell.classList.add('card-actions');
        else if (summary.indexOf(i) >= 0 || cell.querySelector('input:not([type=hidden]),select,textarea')) cell.classList.add('card-summary');
        else cell.classList.add('card-extra');
      });
      var more = document.createElement('td');
      more.className = 'card-more no-print';
      more.innerHTML = '<button type="button" class="details-btn" aria-expanded="false">Details <span aria-hidden="true">›</span></button>';
      row.appendChild(more);
      more.querySelector('button').addEventListener('click', function () {
        var open = row.classList.toggle('card-open');
        this.setAttribute('aria-expanded', open ? 'true' : 'false');
        this.innerHTML = open ? 'Close <span aria-hidden="true">‹</span>' : 'Details <span aria-hidden="true">›</span>';
      });
    });
    var bar = document.createElement('div');
    bar.className = 'list-tools no-print';
    bar.innerHTML = '<span class="list-count">' + rows.length + (rows.length === 1 ? ' item' : ' items') + '</span>' +
      '<div class="view-switch" role="group" aria-label="List view">' +
      '<button type="button" data-view="grid" aria-pressed="false">▦ Grid</button>' +
      '<button type="button" data-view="details" aria-pressed="false">☰ Details</button></div>';
    wrap.parentNode.insertBefore(bar, wrap);
    function apply(view) {
      wrap.classList.toggle('view-grid', view === 'grid');
      wrap.classList.toggle('view-details', view === 'details');
      bar.querySelectorAll('button').forEach(function (b) {
        var on = b.dataset.view === view;
        b.classList.toggle('active', on); b.setAttribute('aria-pressed', on ? 'true' : 'false');
      });
    }
    wrap._sanketApplyView = apply;
    bar.addEventListener('click', function (e) {
      var b = e.target.closest('button[data-view]'); if (!b) return;
      try { localStorage.setItem(KEY, b.dataset.view); } catch (err) {}
      document.querySelectorAll('.smart-list').forEach(function (w) { if (w._sanketApplyView) w._sanketApplyView(b.dataset.view); });
    });
    apply(savedView());
  }
  function ready() {
    document.querySelectorAll('input').forEach(keyboard);
    document.querySelectorAll('.tablewrap').forEach(listUI);
    // Long save forms: the real save button stays above the bottom menu.
    if (window.innerWidth > 760) return; // desktop: save stays beside Cancel
    document.querySelectorAll('form[method="post" i]').forEach(function (form) {
      if (form.dataset.savebar || form.closest('.logincard')) return;
      if (!form.querySelector('.formgrid,.smart-list,.field')) return;
      var btn = form.querySelector('button.btn-primary:not([type=button])');
      if (!btn || btn.closest('table')) return;
      form.dataset.savebar = '1';
      var bar = document.createElement('div'); bar.className = 'savebar no-print';
      form.appendChild(bar); bar.appendChild(btn);
    });
  }
  window.sanketPhoneUI = ready;
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', ready); else ready();
})();

// Professional SVG icons on actions and card headings (text always stays).
(function () {
  var P = {
    add:'<path d="M12 5v14M5 12h14"/>', save:'<path d="M5 3h12l4 4v14H5zM8 3v5h8V3M8 21v-7h8v7"/>',
    edit:'<path d="M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/>',
    del:'<path d="M3 6h18M8 6V3h8v3M6 6l1 15h10l1-15M10 11v6M14 11v6"/>',
    print:'<path d="M6 9V3h12v6M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2M6 14h12v7H6z"/>',
    search:'<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
    att:'<rect x="3" y="4" width="18" height="18" rx="3"/><path d="M8 2v4M16 2v4M3 10h18M8 16l3 3 5-6"/>',
    fee:'<circle cx="12" cy="12" r="9"/><path d="M8 7h8M8 10h8M15 7c0 4-3 5-7 5l6 6"/>',
    student:'<path d="M2 9l10-5 10 5-10 5zM6 11v5c0 2 3 4 6 4s6-2 6-4v-5M22 9v6"/>',
    notice:'<path d="m3 11 15-6v14L3 13zM3 11v2a2 2 0 0 0 2 2h2l2 6h3l-2-6"/>',
    report:'<path d="M4 20V10M10 20V4M16 20v-8M22 20H2"/>',
    back:'<path d="M19 12H5M11 6l-6 6 6 6"/>', view:'<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7z"/><circle cx="12" cy="12" r="3"/>',
    download:'<path d="M12 3v12M6 10l6 6 6-6M4 21h16"/>', cancel:'<circle cx="12" cy="12" r="9"/><path d="m6 6 12 12"/>',
    check:'<path d="m4 12 5 5L20 6"/>', calc:'<rect x="5" y="2" width="14" height="20" rx="2"/><path d="M8 6h8M8 11h.01M12 11h.01M16 11h.01M8 15h.01M12 15h.01M16 15h.01"/>',
    exam:'<path d="M6 2h9l5 5v15H6zM15 2v5h5M9 15l2 2 4-5"/>',
    book:'<path d="M4 19V5a2 2 0 0 1 2-2h14v16H6a2 2 0 0 0-2 2zm0 0a2 2 0 0 0 2 2h14"/>',
    staff:'<circle cx="9" cy="8" r="4"/><path d="M2 21c0-4 3-6 7-6s7 2 7 6M16 4a4 4 0 0 1 0 8M18 15c2 1 4 3 4 6"/>',
    settings:'<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M4.5 4.5l2 2M17.5 17.5l2 2M19.5 4.5l-2 2M6.5 17.5l-2 2"/>',
    receipt:'<path d="M6 2h12v20l-3-2-3 2-3-2-3 2zM9 7h6M9 11h6"/>'
  };
  function iconFor(t) {
    t = t.toLowerCase();
    if (/delete|suspend/.test(t)) return 'del';
    if (/cancel|close/.test(t)) return 'cancel';
    if (/print/.test(t)) return 'print';
    if (/export|download|csv/.test(t)) return 'download';
    if (/search|filter|find/.test(t)) return 'search';
    if (/^back|←/.test(t)) return 'back';
    if (/attendance|present|absent/.test(t)) return 'att';
    if (/receipt/.test(t)) return 'receipt';
    if (/fee|collect|pay|salary|expense|payment/.test(t)) return 'fee';
    if (/exam|mark|result/.test(t)) return 'exam';
    if (/homework|material|notes|planner|subject/.test(t)) return 'book';
    if (/report|chart|seating/.test(t)) return 'report';
    if (/notice|notification|message/.test(t)) return 'notice';
    if (/teacher|staff|role|user|login/.test(t)) return 'staff';
    if (/student|admission|inquiry/.test(t)) return 'student';
    if (/setting|permission|custom field/.test(t)) return 'settings';
    if (/calculate|generate|auto-assign/.test(t)) return 'calc';
    if (/save|create|mark as|activate|done|publish/.test(t)) return 'save';
    if (/edit|change/.test(t)) return 'edit';
    if (/details|view|open|load|show|run/.test(t)) return 'view';
    if (/add|new|\+/.test(t)) return 'add';
    return null;
  }
  function ready() {
    document.querySelectorAll('.content .btn,.content button:not(.iconbtn),.quickmenu a,.card h2').forEach(function (el) {
      if (el.dataset.iconDone || el.querySelector('svg') || el.closest('.view-switch')) return;
      var key = iconFor((el.textContent || '').trim());
      el.dataset.iconDone = '1';
      if (!key) return;
      el.insertAdjacentHTML('afterbegin', '<svg class="btn-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + P[key] + '</svg>');
      if (el.tagName === 'H2') el.classList.add('card-title-icon');
    });
  }
  window.sanketIcons = ready;
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', ready); else ready();
})();

// Language: English (default), Hindi (Devanagari), Gujarati.
// UI text only. Saved names and database data in table cells are not changed.
(function () {
  var KEY = 'sanket-lang';
  function lang() { try { return localStorage.getItem(KEY) || 'en'; } catch (e) { return 'en'; } }
  function tr(text, l) {
    var d = window.SANKET_I18N || {}, i = l === 'hi' ? 0 : 1;
    var t = text.trim().replace(/\s+/g, ' ');
    if (!t) return text;
    if (d[t]) return text.replace(text.trim(), d[t][i]);
    // Dynamic UI lines: keep numbers, dates and names, translate the words.
    var out = t, changed = false;
    var extra = {'Hello':['नमस्ते','નમસ્તે'],'present':['उपस्थित','હાજર'],'fees collected':['फीस मिली','ફી મળી'],'overdue instalments':['बकाया किस्तें','બાકી હપ્તા'],'Search results for':['खोज परिणाम','શોધ પરિણામો'],'Total collection':['कुल संग्रह','કુલ વસૂલાત'],'payments':['भुगतान','ચુકવણી'],'benches':['बेंच','બેન્ચ'],'rows':['पंक्तियाँ','હરોળ'],'cols':['स्तंभ','સ્તંભ'],'seats/bench':['सीट/बेंच','બેઠક/બેન્ચ'],'Monday':['सोमवार','સોમવાર'],'Tuesday':['मंगलवार','મંગળવાર'],'Wednesday':['बुधवार','બુધવાર'],'Thursday':['गुरुवार','ગુરુવાર'],'Friday':['शुक्रवार','શુક્રવાર'],'Saturday':['शनिवार','શનિવાર'],'Sunday':['रविवार','રવિવાર'],'January':['जनवरी','જાન્યુઆરી'],'February':['फ़रवरी','ફેબ્રુઆરી'],'March':['मार्च','માર્ચ'],'April':['अप्रैल','એપ્રિલ'],'May':['मई','મે'],'June':['जून','જૂન'],'July':['जुलाई','જુલાઈ'],'August':['अगस्त','ઓગસ્ટ'],'September':['सितंबर','સપ્ટેમ્બર'],'October':['अक्टूबर','ઓક્ટોબર'],'November':['नवंबर','નવેમ્બર'],'December':['दिसंबर','ડિસેમ્બર']};
    var words = Object.keys(extra).concat(['batches','students','Absent','Present','Late','Leave','Morning','Afternoon','Evening','Due','item','Student']);
    words.sort(function(a,b){return b.length-a.length}).forEach(function (w) {
      var key = w === 'item' ? 'Item' : w === 'batches' ? 'Batches' : w === 'students' ? 'Students' : w;
      var v = (extra[w] || d[key] || [])[i];
      if (v && out.indexOf(w) >= 0 && /^(\d|Hello|Present|Due|Total|Search|—|Monday|Tuesday|Wednesday|Thursday|Friday|Saturday|Sunday)/.test(t)) { out = out.split(w).join(v); changed = true; }
    });
    return changed ? text.replace(text.trim(), out) : text;
  }
  function ready() {
    var l = lang();
    document.documentElement.lang = l;
    var sel = document.getElementById('languageSelect');
    if (sel) {
      sel.value = l;
      if (!sel.dataset.bound) {
        sel.dataset.bound = '1';
        sel.addEventListener('change', function () {
          try { localStorage.setItem(KEY, sel.value); } catch (e) {}
          location.reload();
        });
      }
    }
    if (l === 'en') return;
    var walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT), nodes = [];
    while (walker.nextNode()) {
      var e = walker.currentNode.parentElement;
      if (!e || /^(SCRIPT|STYLE|TEXTAREA)$/.test(e.tagName)) continue;
      if (e.closest('tbody') && !e.closest('button,a,.badge,select')) continue; // saved data
      if (e.closest('#languageSelect')) continue;
      nodes.push(walker.currentNode);
    }
    nodes.forEach(function (n) { n.nodeValue = tr(n.nodeValue, l); });
    document.querySelectorAll('[placeholder]').forEach(function (e) { e.placeholder = tr(e.placeholder, l); });
    document.querySelectorAll('[data-label]').forEach(function (e) { e.dataset.label = tr(e.dataset.label, l); });
    document.querySelectorAll('[title]').forEach(function (e) { e.title = tr(e.title, l); });
  }
  window.sanketLanguage = ready;
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', ready); else ready();
})();

// React SPA shell, honestly scoped: React controls in-app navigation and the
// loading bar. PHP still renders each page and owns login, database and all
// saves. Safe GET pages load without a full refresh; POST saves, print pages,
// downloads, logout and data-changing GET actions keep normal navigation.
(function () {
  if (!window.React || !window.ReactDOM || !document.querySelector('.content')) return;
  var e = React.createElement;
  function SpaShell() {
    var state = React.useState(false), loading = state[0], setLoading = state[1];
    React.useEffect(function () {
      var current = 0;
      function pageOf(url) { return new URL(url, location.href).searchParams.get('page') || 'dashboard'; }
      function safe(url) {
        var u;
        try { u = new URL(url, location.href); } catch (err) { return false; }
        if (u.origin !== location.origin || u.pathname !== location.pathname) return false;
        if (!u.searchParams.get('page') || u.searchParams.get('export')) return false;
        if (['logout','login','forgot'].indexOf(u.searchParams.get('page')) >= 0) return false;
        if (['delete','generate','publish','unpublish','read','receipt','slip','marksheet','idcard','print'].indexOf(u.searchParams.get('action') || '') >= 0) return false;
        return true;
      }
      function markActive(url) {
        var page = pageOf(url);
        document.querySelectorAll('.navitem,.bottomnav a,.drawer-body a').forEach(function (a) {
          var href = a.getAttribute('href') || '';
          a.classList.toggle('active', href.indexOf('?page=') === 0 && pageOf(href) === page);
        });
      }
      function load(url, push) {
        var ticket = ++current;
        setLoading(true);
        return fetch(url, { credentials: 'same-origin', headers: { 'X-Requested-With': 'SanketReactShell' } })
          .then(function (r) { if (!r.ok) throw new Error('load'); return r.text(); })
          .then(function (html) {
            if (ticket !== current) return;
            var doc = new DOMParser().parseFromString(html, 'text/html');
            var next = doc.querySelector('.content'), here = document.querySelector('.content');
            if (!next || !here) { location.href = url; return; }
            here.replaceWith(next);
            document.title = doc.title;
            var title = document.querySelector('.crumb strong'), nextTitle = doc.querySelector('.crumb strong');
            if (title && nextTitle) title.textContent = nextTitle.textContent;
            if (push) history.pushState({ sanket: true }, '', url);
            markActive(url);
            closeMore();
            var side = document.getElementById('sidebar'); if (side) side.classList.remove('open');
            var q = document.getElementById('quickmenu'); if (q) q.hidden = true;
            if (window.sanketEnhanceForms) window.sanketEnhanceForms();
            if (window.sanketSimpleLanguage) window.sanketSimpleLanguage();
            if (window.sanketPhoneUI) window.sanketPhoneUI();
            if (window.sanketIcons) window.sanketIcons();
            if (window.sanketLanguage) window.sanketLanguage();
            attCount();
            window.scrollTo(0, 0);
          })
          .catch(function () { if (ticket === current) location.href = url; })
          .finally(function () { if (ticket === current) setLoading(false); });
      }
      window.sanketNavigate = function (url) { return load(url, true); };
      function onClick(ev) {
        if (ev.defaultPrevented || ev.button !== 0 || ev.metaKey || ev.ctrlKey || ev.shiftKey || ev.altKey) return;
        var a = ev.target.closest('a[href]');
        if (!a || a.target || a.hasAttribute('download') || a.getAttribute('onclick')) return;
        var href = a.getAttribute('href');
        if (!href || href.charAt(0) === '#' || !safe(href)) return;
        ev.preventDefault(); load(a.href, true);
      }
      function onSubmit(ev) {
        var form = ev.target;
        if ((form.method || 'get').toLowerCase() !== 'get') return; // saves stay normal PHP POST
        var url = new URL(form.action || location.href, location.href);
        url.search = new URLSearchParams(new FormData(form)).toString();
        if (!safe(url.href)) return;
        ev.preventDefault(); load(url.href, true);
      }
      function onPop() { if (safe(location.href)) load(location.href, false); else location.reload(); }
      document.addEventListener('click', onClick);
      document.addEventListener('submit', onSubmit);
      window.addEventListener('popstate', onPop);
      return function () {
        document.removeEventListener('click', onClick);
        document.removeEventListener('submit', onSubmit);
        window.removeEventListener('popstate', onPop);
      };
    }, []);
    return e('div', { className: 'react-loading' + (loading ? ' show' : ''), 'aria-hidden': 'true' }, e('span'));
  }
  ReactDOM.createRoot(document.getElementById('react-shell')).render(e(SpaShell));
})();

// Staff salary type: the one rate field says exactly what it means.
(function () {
  var words = {
    hourly: ['Hourly rate (Rs per hour) *', function (r) { return 'Per Hour: Rs ' + r + ' for every check in/out hour.'; }],
    daily: ['Full day rate (Rs per day) *', function (r) { return 'Per Day: Rs ' + r + ' full day, Rs ' + (r / 2) + ' half day.'; }],
    monthly: ['Monthly salary (Rs per month) *', function (r) { return 'Monthly: fixed Rs ' + r + ' every month.'; }],
    lecture: ['Lecture rate (Rs) *', function (r) { return 'Per Lecture: Rs ' + r + '.'; }]
  };
  function update(box) {
    if (!box) return;
    var picked = box.querySelector('input[name="salary_type"]:checked');
    var rate = box.querySelector('input[name="rate"]');
    var label = box.querySelector('[data-salary-rate-label]');
    var summary = box.querySelector('[data-salary-summary]');
    if (!picked || !words[picked.value]) return;
    if (label) label.textContent = words[picked.value][0];
    if (summary) summary.textContent = Number(rate.value) > 0 ? words[picked.value][1](Number(rate.value)) : 'Now enter the amount.';
  }
  document.addEventListener('change', function (e) { if (e.target.name === 'salary_type') update(e.target.closest('.salary-box')); });
  document.addEventListener('input', function (e) { if (e.target.name === 'rate') update(e.target.closest('.salary-box')); });
})();
