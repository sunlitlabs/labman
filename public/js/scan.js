/* Scans machines for their accounts one request at a time each, showing what is happening. CSP-safe, no dependencies. */
(function () {
  'use strict';

  var root = document.querySelector('[data-scan-root]');
  if (!root) return;
  var token = root.getAttribute('data-token');
  var summary = root.querySelector('[data-scan-summary]');
  var buttons = root.querySelectorAll('[data-scan-start]');
  var PARALLEL = 4;

  // The "select all" box for the machine checkboxes.
  var all = root.querySelector('[data-pick-all]');
  if (all) {
    all.addEventListener('change', function () {
      root.querySelectorAll('[data-pick]').forEach(function (c) { c.checked = all.checked; });
    });
  }

  function note(id, text, cls) {
    root.querySelectorAll('[data-scan-state="' + id + '"]').forEach(function (el) {
      el.textContent = text;
      el.className = 'scan-state ' + (cls || 'muted');
    });
  }

  function targets(button) {
    var picks = Array.prototype.slice.call(root.querySelectorAll('[data-pick]'));
    if (button.getAttribute('data-scan-start') === 'picked') {
      picks = picks.filter(function (c) { return c.checked; });
    }
    return picks.map(function (c) { return { id: c.value, url: c.getAttribute('data-scan-url'), name: c.getAttribute('data-name') }; });
  }

  function start(button) {
    var queue = targets(button);
    var total = queue.length, done = 0, failed = 0;
    if (total === 0) { summary.textContent = 'Tick at least one machine first.'; return; }

    buttons.forEach(function (b) { b.disabled = true; });
    queue.forEach(function (t) { note(t.id, 'Waiting…'); });
    var started = Date.now();
    function progress() {
      summary.textContent = 'Scanning: ' + done + ' of ' + total + ' done (' + Math.round((Date.now() - started) / 1000) + 's)' + (failed ? ', ' + failed + ' failed' : '') + '…';
    }
    progress();
    var clock = setInterval(progress, 1000);

    function next() {
      var t = queue.shift();
      if (!t) return Promise.resolve();
      note(t.id, 'Scanning…', 'scan-busy');
      return fetch(t.url, {
        method: 'POST',
        headers: { 'X-CSRF-TOKEN': token, 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin'
      }).then(function (r) {
        return r.json().then(function (data) {
          if (!r.ok) throw new Error(data.message || 'LabMan answered ' + r.status);
          note(t.id, 'Found ' + data.accounts + ' account(s)', 'ok');
        });
      }).catch(function (e) {
        failed++;
        note(t.id, 'Failed: ' + String(e.message || e), 'warn');
      }).then(function () {
        done++;
        progress();
        return next();
      });
    }

    var workers = [];
    for (var i = 0; i < Math.min(PARALLEL, total); i++) workers.push(next());
    Promise.all(workers).then(function () {
      clearInterval(clock);
      summary.textContent = 'Done: ' + (total - failed) + ' scanned' + (failed ? ', ' + failed + ' failed (the reason is shown under the machine)' : '') + '. Refreshing…';
      // The results (and any failure reasons) are kept by LabMan, so a reload shows them in the tables.
      setTimeout(function () { window.location.reload(); }, 1200);
    });
  }

  buttons.forEach(function (b) { b.addEventListener('click', function () { start(b); }); });
})();
