/* Follows deployments while a page is open: every chip and the progress panel. No dependencies, no inline code (CSP-safe). */
(function () {
  'use strict';

  var chips = document.querySelectorAll('[data-deploy]');
  if (!chips.length) return;

  var feed = chips[0].getAttribute('data-feed');
  var elapsed = document.querySelector('[data-elapsed]');
  var seconds = elapsed ? Number(elapsed.getAttribute('data-elapsed')) : 0;
  var timer = null;

  function clock(total) {
    var m = Math.floor(total / 60);
    var s = total % 60;
    return m + ':' + (s < 10 ? '0' : '') + s;
  }

  function tick() {
    if (elapsed) elapsed.textContent = clock(seconds);
    seconds += 1;
  }

  function paint(chip, app) {
    chip.className = 'depchip depchip-' + app.tone;
    chip.textContent = app.running ? app.text + ' ' + clock(app.running.seconds) : app.text;
    if (chip.hasAttribute('data-quiet')) {
      chip.parentNode.hidden = app.tone === 'up' || app.tone === 'unknown';
    }
  }

  function panel(app) {
    var box = document.querySelector('[data-deploy-panel="' + app.id + '"]');
    if (!box || !app.running) return;
    seconds = app.running.seconds;
    var queued = app.running.status === 'queued';
    box.querySelector('[data-step="queued"]').className = queued ? 'active' : 'done';
    box.querySelector('[data-step="in_progress"]').className = queued ? '' : 'active';
    var log = box.querySelector('[data-deploy-log]');
    if (app.running.url && /^https?:\/\//i.test(app.running.url)) {
      log.href = app.running.url;
      log.hidden = false;
    }
  }

  function apply(apps) {
    var busy = false;
    apps.forEach(function (app) {
      if (app.running) busy = true;
      panel(app);
      document.querySelectorAll('[data-deploy="' + app.id + '"]').forEach(function (chip) {
        // The app's own page shows history and results: load it again when a deployment starts or ends.
        var reload = chip.getAttribute('data-reload');
        if ((reload === 'done' && !app.running) || (reload === 'start' && app.running)) {
          window.location.reload();
          return;
        }
        paint(chip, app);
      });
    });
    return busy;
  }

  function later(ms) {
    clearTimeout(timer);
    timer = setTimeout(poll, ms);
  }

  function poll() {
    if (document.hidden) return later(3000);
    fetch(feed, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
      .then(function (response) {
        if (response.status === 401 || response.status === 403) return null; // signed out: stop asking
        if (!response.ok) throw new Error('status ' + response.status);
        return response.json();
      })
      .then(function (data) {
        if (data) later(apply(data.apps) ? 3000 : 15000);
      })
      .catch(function () { later(15000); });
  }

  if (elapsed) {
    tick();
    setInterval(tick, 1000);
  }
  poll();
})();
