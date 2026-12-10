/* Checks SSH access one server at a time after the page has loaded: each row fills in as its answer arrives. CSP-safe, no dependencies. */
(function () {
  'use strict';

  var root = document.getElementById('ssh-check');
  if (!root) return;
  var button = root.querySelector('[data-check-all]');
  var summary = root.querySelector('[data-check-summary]');
  var rows = Array.prototype.slice.call(root.querySelectorAll('[data-check-url]'));
  var token = root.getAttribute('data-token');
  var PARALLEL = 4;
  if (!button || rows.length === 0) return;

  function show(row, state, text, detail) {
    var s = row.querySelector('[data-state]');
    s.textContent = text;
    s.className = state === 'bad' ? 'warn' : (state === 'ok' ? 'ok' : 'muted');
    row.querySelector('[data-detail]').textContent = detail || '';
  }

  function checkOne(row) {
    show(row, 'wait', 'Checking…', '');
    return fetch(row.getAttribute('data-check-url'), {
      method: 'POST',
      headers: { 'X-CSRF-TOKEN': token, 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      credentials: 'same-origin'
    }).then(function (r) {
      if (!r.ok) throw new Error('LabMan answered ' + r.status);
      return r.json();
    }).then(function (c) {
      show(row, c.ok ? 'ok' : 'bad', c.ok ? (c.sudo ? 'OK' : 'OK, no sudo') : 'Cannot log in', c.message);
      return c.ok;
    }).catch(function (e) {
      show(row, 'bad', 'Check failed', String(e.message || e));
      return false;
    });
  }

  button.addEventListener('click', function () {
    button.disabled = true;
    var queue = rows.slice();
    var done = 0, good = 0;
    rows.forEach(function (r) { show(r, 'wait', 'Waiting…', ''); });
    summary.textContent = 'Checking ' + rows.length + ' server(s)…';

    function next() {
      var row = queue.shift();
      if (!row) return Promise.resolve();
      return checkOne(row).then(function (ok) {
        done++; if (ok) good++;
        summary.textContent = done < rows.length ? 'Checked ' + done + ' of ' + rows.length + '…' : good + ' of ' + rows.length + ' servers can be reached.';
        return next();
      });
    }

    var workers = [];
    for (var i = 0; i < Math.min(PARALLEL, rows.length); i++) workers.push(next());
    Promise.all(workers).then(function () { button.disabled = false; });
  });
})();
