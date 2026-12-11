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
      steps.innerHTML = '<span><b>1</b> Details bharo</span><span><b>2</b> Ek baar dekho</span><span><b>3</b> Neeche wala button dabao</span>';
      form.insertBefore(steps, form.firstChild);
    });
    document.querySelectorAll('button.btn-danger, button').forEach(function (btn) {
      var label = (btn.textContent || '').trim();
      var form = btn.closest('form');
      if (!form || form.getAttribute('onsubmit')) return; // delete forms already ask
      var question = '';
      if (/cancel receipt/i.test(label)) question = 'Kya ye rasid cancel kar du? Rasid list me rahegi, par cancel likha aayega.';
      else if (/^suspend$/i.test(label)) question = 'Kya iska login band kar du? Phir ye login nahi kar payega.';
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


// Roz ki bhasha: display words only. Database values, field names, routes and
// saved data are never changed.
(function () {
  var exact = {
    'Dashboard':'Home','Student Attendance':'Attendance lagao','Staff Attendance':'Teacher attendance',
    'Classes & Subjects':'Class aur subjects','Batches':'Batch aur time','Rooms & Benches':'Room aur bench',
    'New Admissions':'Naya admission','Staff & Teachers':'Teachers aur staff','Who Can Use What':'Kaun kya dekh sakta hai',
    'Fees':'Fees lo','Fee Amounts':'Fees kitni hai','Payments & Receipts':'Receipts · Rasid','Staff Salary':'Staff ki salary',
    'Expenses':'Class ka kharcha','Monthly Plan':'Mahine me kya padhana hai','Notes & Files':'Notes aur files',
    'Exams & Results':'Exam aur marks','Notices':'Notice · Suchna','Activities':'Function aur activity','Tours & Visits':'Tour aur visit',
    'Bench Seating':'Kaun kahan baithega','Repairs & Work':'Repair aur bacha kaam','Reports':'Report dekho',
    'Recent Activity':'Kisne kya kiya','Notifications':'Parents ke messages','Settings':'Class ki settings','Logins':'Login band ya chalu karo',
    'Academic Year':'Padhai ka saal','Academic year':'Padhai ka saal','Branch':'Class ki jagah','Branch name':'Jagah ka naam',
    'Medium':'Kis bhasha me padhai','Standard':'Class · Std','Stream':'Arts, Commerce ya Science','Subject':'Subject · Vishay',
    'Fee Head':'Fees kis cheez ki hai','Fee head':'Fees kis cheez ki hai','Fee head name':'Fees kis cheez ki hai','Fee Plan':'Poori fees',
    'Installments':'Fees ke hisse','Installments count':'Kitne hisso me fees denge','Installment':'Fees ka hissa','Inst.':'Hissa',
    'Maintenance Ticket':'Repair ka kaam','Custom Field':'Form me extra sawal','Tenant (class) ID':'Class ka number',
    'Tuition Class':'Tuition class','Subscription':'Class ka payment','Subscriptions':'Class ka payment','Permissions':'Kya kar sakta hai',
    'Role':'Kaam kya hai','Role name':'Naam','New role':'Naya kaam banao','Module':'Page','Activity Logs':'Kisne kya kiya',
    'Danger zone':'Dhyaan se','Capacity':'Kitne student aa sakte hain','Sort order':'List me kaun sa number','Code':'Chhota naam',
    'Subject code':'Subject ka chhota naam','Current year (1 = yes)':'Kya ye is saal hai? 1 matlab haan','Active (1 = yes)':'Chalu hai? 1 matlab haan',
    'Audience':'Kiske liye hai','Batch (for class audience)':'Kaun sa batch','Category (rent, electricity, printing...)':'Kharcha kis cheez ka hai',
    'Category (sports, cultural, academic...)':'Activity kis type ki hai','Source (walk-in, referral...)':'Parent ko class ka kaise pata chala',
    'Reference no (required unless Cash)':'UPI ya bank ka number, cash ho to khali chhodo','Discount reason (required if discount > 0)':'Discount kyun diya',
    'Subjects / classes (teacher: required, hold Ctrl to pick many)':'Teacher kya padhayega','Photo (jpg/png, max 2 MB)':'Photo chuno',
    'Class code / subdomain (a-z, 0-9, hyphen)':'Class ka chhota English naam','Options (comma separated, for select/radio, min 2)':'Jawab ke options, comma laga kar',
    'Label':'Sawal','Default value':'Pehle se kya likha aaye','Min value':'Sabse kam','Max value':'Sabse zyada','Section':'Form ka hissa',
    'Gross':'Poori salary','Net Pay':'Haath me dene wali salary','Deduction (Rs)':'Kaate hue paise (Rs)','Advance (Rs)':'Pehle diye paise (Rs)',
    'Bonus (Rs)':'Extra paise (Rs)','Mode':'Paise kaise mile','Type / Rate':'Salary kaise milegi','Daily wage':'Roz ke paise','Per lecture':'Har lecture ke paise',
    'Obtained marks':'Kitne marks mile','Total marks':'Poore marks','Passing marks':'Pass hone ke marks','Publish date':'Dikhane ki date',
    'Assign date':'Dene ki date','Due date':'Aakhri date','Due':'Aakhri date','Expiry date':'Khatm hone ki date','Expiry':'Khatm hone ki date',
    'Start date':'Shuru ki date','End date':'Khatm ki date','Start time':'Shuru ka time','End time':'Khatm ka time','Joining date':'Judne ki date',
    'Check in':'Aane ka time','Check out':'Jaane ka time','Session':'Subah ya shaam','Priority':'Kitna zaroori hai','Assigned to (staff)':'Kaam kisko diya',
    'Issue':'Kya kharab hai','Item':'Kaun si cheez','Cost (Rs)':'Kitna kharcha hua (Rs)','Venue':'Jagah','Place':'Jagah','Consent':'Parent ki haan',
    'Members':'Jaane wale students','Submissions':'Kisne homework kiya','Submitted':'Kar diya','Checked':'Dekh liya','Remark':'Note',
    'Result / winner / remark':'Result ya note','Vehicle / transport':'Gaadi','Fee per student (Rs)':'Ek student ke paise (Rs)',
    'Seats':'Kitni jagah hai','Seats per bench (1-4)':'Ek bench par kitne student','Rows (1-30)':'Kitni line','Columns (1-30)':'Har line me kitne bench',
    'Benches per room':'Room me bench','Assign rule':'Baithane ka tareeka','Auto-assign seats':'Baithne ki list banao','Load seating chart':'Baithne ki list dekho',
    'Load students':'Students lao','Load staff':'Teachers lao','Load month':'Mahina dekho','All Present':'Sab present kar do','All Absent':'Sab absent kar do',
    'Save':'Save kar do','Save attendance':'Attendance save karo','Save staff attendance':'Teacher attendance save karo','Save student':'Student save karo',
    'Save staff':'Teacher save karo','Save marks':'Marks save karo','Save installments':'Fees ke hisse save karo','Save payroll':'Salary save karo',
    'Save permissions':'Ye setting save karo','Save field':'Sawal jod do','Save submissions':'Homework ki list save karo',
    'Confirm payment & generate receipt':'Paise mil gaye, rasid banao','Cancel receipt':'Rasid cancel karo','Mark as paid':'Paise de diye',
    'Run report':'Report dikhao','Print / PDF':'Print karo','Print list':'List print karo','Print receipt':'Rasid print karo',
    'Print slip':'Salary slip print karo','Print marksheet':'Marksheet print karo','Print ID Card':'ID card print karo','Print chart':'List print karo',
    'Create role':'Naya kaam banao','Edit permissions':'Badlo','Suspend':'Login band karo','Activate':'Login chalu karo','Edit':'Badlo','Delete':'Hata do',
    'Actions':'Kya karna hai','Action':'Kya kiya','Detail':'Jaankari','Details':'Jaankari','Status':'Haal','User':'Aadmi','Time':'Time',
    'Name':'Naam','Student name':'Student ka naam','Parent name':'Parent ka naam','Owner name':'Malik ka naam','Class name':'Class ka naam',
    'Room name':'Room ka naam','Subject name':'Subject ka naam','Exam name':'Exam ka naam','Plan name':'Naam','Activity name':'Activity ka naam',
    'Mobile':'Mobile number','Mobile (10 digit)':'Mobile number, 10 ank','Address':'Pata','Email':'Email','Date':'Date','Amount':'Paise',
    'Amount (Rs)':'Paise (Rs)','Total amount (Rs)':'Poore paise (Rs)','Fee paid (Rs)':'Diye hue paise (Rs)','Expense total (Rs)':'Kul kharcha (Rs)',
    'Discount':'Discount · Kam kiye paise','Late Fee':'Late fees','Paid':'Paise mil gaye','Pending':'Bacha hai','Cancelled':'Cancel',
    'Active':'Chalu','Inactive':'Band','Open':'Bacha hai','Closed':'Band','Done':'Ho gaya','In progress':'Chal raha hai','New':'Naya',
    'High':'Bahut zaroori','Low':'Kam zaroori','Male':'Ladka','Female':'Ladki','Morning':'Subah','Afternoon':'Dopahar','Evening':'Shaam',
    'Full day':'Poora din','Half day':'Aadha din','Daily':'Roz','Weekly':'Har hafte','Monthly':'Har mahine','Hourly':'Har ghante',
    'Teacher':'Teacher','Student':'Student','Parent':'Parent','Class teacher':'Batch ka teacher','Admission No':'Admission number',
    'Last login':'Aakhri baar login','Login ID':'Login naam','Current password':'Abhi wala password','New password (min 8)':'Naya password, kam se kam 8 akshar',
    'Change password':'Password badlo','Forgot password':'Password bhool gaye?','Reset password':'Naya password rakho','Send OTP':'OTP bhejo',
    'Search':'Dhundho','Filter':'Dikhao','All':'Sab','From':'Kab se','To':'Kab tak','From date':'Kab se','To date':'Kab tak',
    'Report':'Kya dekhna hai','Title':'Naam','Topic':'Kya padhana hai','Chapter':'Chapter','Note':'Note','Message':'Message',
    'Reminder text':'Parent ko kya likhna hai','Overdue fee reminders (auto list)':'Jinki fees late hai','Study Material':'Notes aur files',
    'Planner Topic':'Padhane ka topic','Inquiry':'Naya admission','Expense':'Kharcha','Notice':'Suchna','Homework':'Homework','Tour':'Tour',
    'Exam':'Exam','Grade':'Grade','Marksheet':'Marksheet','Receipt':'Rasid','Receipts':'Rasidein','Salary':'Salary','Final':'Aakhri',
    'Left':'Chhod gaya','Admitted':'Admission ho gaya','Follow-up':'Phir baat karni hai','Expired':'Date nikal gayi','Suspended':'Band hai',
    'Attended':'Aaya tha','Present':'Present','Absent':'Absent','Late':'Late','Leave':'Chhutti','Other':'Kuch aur','Office':'Office ka kaam',
    'Text':'Chhota jawab','Textarea':'Lamba jawab','Number':'Number','Select':'List se chuno','Checkbox':'Tick karo','Radio':'Ek chuno',
    'Multi-select':'Kai chuno','File':'File','Image':'Photo','Document':'File','Video link':'Video ka link','Video / file URL (if no upload)':'Video ya file ka link',
    'Features':'Kya kya milega','Student limit':'Kitne student rakh sakte hain','Duration (days)':'Kitne din','Price (Rs)':'Price (Rs)',
    'Month (YYYY-MM)':'Mahina','Pay date':'Paise dene ki date','Reason':'Wajah','Type':'Type','Class':'Class','Bench':'Bench','Seat':'Jagah',
    'Tenant Id':'Class','Plan Id':'Plan','Standard Id':'Class','Stream Id':'Arts, Commerce ya Science','Batch Id':'Batch','Room Id':'Room',
    'Fee Head Id':'Fees kis cheez ki hai','Installments Count':'Fees ke hisse','Total Amount':'Poore paise','Is Current':'Is saal','Sort Order':'Number',
    'Start Time':'Shuru ka time','End Time':'Khatm ka time','Expiry Date':'Khatm hone ki date','Owner Name':'Malik ka naam','Start Date':'Shuru ki date','End Date':'Khatm ki date'
  };
  var phrases = [
    [/installments/gi,'fees ke hisse'],[/installment/gi,'fees ka hissa'],[/payroll/gi,'salary'],
    [/maintenance ticket/gi,'repair ka kaam'],[/maintenance/gi,'repair'],[/permissions/gi,'kya kar sakta hai'],
    [/permission/gi,'ijazat'],[/activity logs/gi,'kisne kya kiya'],[/audit trail/gi,'kisne kya kiya'],
    [/tenant/gi,'class'],[/masters/gi,'class aur subjects'],[/custom fields/gi,'form ke extra sawal'],
    [/custom field/gi,'form ka extra sawal'],[/server-side checks apply on every request\.?/gi,''],
    [/module\.action/gi,'page ka kaam'],[/soft delete: records are hidden, not wiped/gi,'jaankari chhup jayegi, poori mitegi nahi']
  ];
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
    full_name:'Example: Aarav Patel', name:'Poora naam likho', parent_name:'Mummy ya papa ka naam',
    parent_mobile:'10 ank ka mobile. Example: 9876543210', mobile:'10 ank ka mobile. Example: 9876543210',
    email:'Example: naam@example.com', amount:'Sirf number likho. Example: 3000', total_amount:'Poori fees. Example: 12000',
    installments_count:'Example: 4 matlab fees 4 hisso me', capacity:'Example: 30', address:'Ghar ya class ka pata',
    dob:'Student ki janm date', joining_date:'Class me aane ki date', due_date:'Is date tak paise ya kaam hona hai',
    start_time:'Example: subah 7 baje', end_time:'Example: subah 9 baje', rate:'Sirf number likho',
    discount:'Discount nahi hai to 0 rakho', late_fee:'Late fees nahi hai to 0 rakho', bonus:'Extra paise nahi hain to 0 rakho',
    deduction:'Paise nahi kaatne to 0 rakho', advance:'Pehle paise nahi diye to 0 rakho', total_marks:'Example: 100',
    passing_marks:'Example: 35', title:'Chhota aur saaf naam likho', message:'Parent ko samajh aaye, itni simple bhasha rakho',
    issue:'Example: Fan nahi chal raha', item:'Example: Room 2 ka fan', category:'Example: Kiraya ya light bill',
    reference_no:'Cash ho to khali chhodo', sort_order:'Chhota number pehle dikhega', code:'Chhota English naam. Example: maths'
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
        var label = field && field.querySelector('label') ? field.querySelector('label').textContent.replace('*','').trim() : 'Ye';
        el.setCustomValidity(el.validity.valueMissing ? label + ' bharna zaroori hai.' :
          el.type === 'email' ? 'Email sahi likho. Example: naam@example.com' :
          el.type === 'number' ? label + ' me sirf number likho.' : label + ' phir se dekho, kuch galat hai.');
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
        this.innerHTML = open ? 'Band karo <span aria-hidden="true">‹</span>' : 'Details <span aria-hidden="true">›</span>';
      });
    });
    var bar = document.createElement('div');
    bar.className = 'list-tools no-print';
    bar.innerHTML = '<span class="list-count">' + rows.length + ' item</span>' +
      '<div class="view-switch" role="group" aria-label="List kaise dikhe">' +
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
