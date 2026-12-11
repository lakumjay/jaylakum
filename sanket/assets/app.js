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
      steps.innerHTML = '<span><b>1</b> Fill the details</span><span><b>2</b> Check once</span><span><b>3</b> Tap Save</span>';
      form.insertBefore(steps, form.firstChild);
    });
    document.querySelectorAll('button.btn-danger, button').forEach(function (btn) {
      var label = (btn.textContent || '').trim();
      var form = btn.closest('form');
      if (!form || form.getAttribute('onsubmit')) return; // delete forms already ask
      var question = '';
      if (/cancel receipt/i.test(label)) question = 'Cancel this receipt? The receipt will stay in the list, marked cancelled.';
      else if (/^suspend$/i.test(label)) question = 'Stop this login? This person will not be able to login until you start it again.';
      if (!question) return;
      btn.addEventListener('click', function (e) { if (!confirm(question)) e.preventDefault(); });
    });
    // Tapping outside the phone menu closes it, like a normal app.
    document.addEventListener('click', function (e) {
      var side = document.getElementById('sidebar');
      if (side && side.classList.contains('open') && !e.target.closest('#sidebar') && !e.target.closest('.iconbtn')) side.classList.remove('open');
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', ready); else ready();
})();
