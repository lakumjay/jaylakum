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
