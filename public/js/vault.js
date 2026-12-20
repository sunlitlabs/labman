/* "+ New" beside a credential list: save it to the vault from a dialog and select it. Without this script the link opens the vault. */
(function () {
  'use strict';

  var dialog = document.getElementById('credential-dialog');
  if (!dialog || !dialog.showModal) return;

  var form = dialog.querySelector('form');
  var errors = dialog.querySelector('.errors');
  var userField = dialog.querySelector('[data-username]');
  var userInput = userField.querySelector('input');
  var target = null;

  document.addEventListener('click', function (event) {
    var opener = event.target.closest('[data-new-credential]');
    if (!opener) return;
    event.preventDefault();
    target = document.getElementById(opener.getAttribute('data-new-credential'));
    form.reset();
    if (window.FoundationUnsaved) window.FoundationUnsaved.saved(form);
    errors.hidden = true;
    var kind = target.getAttribute('data-credential-kind');
    userField.hidden = kind === 'token';
    userInput.required = kind === 'login';
    dialog.showModal();
  });

  dialog.querySelector('[data-close]').addEventListener('click', function () { dialog.close(); });

  // Escape closes the dialog: ask first when something was typed.
  dialog.addEventListener('cancel', function (event) {
    var guard = window.FoundationUnsaved;
    if (!guard || !guard.isDirty(form)) return;
    event.preventDefault();
    guard.confirm(form).then(function (leave) { if (leave) dialog.close(); });
  });

  form.addEventListener('submit', function (event) {
    event.preventDefault();
    var button = form.querySelector('[type=submit]');
    button.disabled = true;
    errors.hidden = true;
    fetch(form.action, { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json' }, credentials: 'same-origin' })
      .then(function (response) {
        return response.json().then(function (data) {
          if (!response.ok) throw new Error(data.errors ? Object.values(data.errors).map(function (e) { return e[0]; }).join(' ') : (data.message || 'Could not save.'));
          return data;
        });
      })
      .then(function (saved) {
        var text = saved.name + (saved.username ? ' (' + saved.username + ')' : '');
        document.querySelectorAll('select[data-credential-kind]').forEach(function (select) {
          var kind = select.getAttribute('data-credential-kind');
          if (kind === 'any' || (kind === 'login') === Boolean(saved.username)) select.add(new Option(text, saved.id));
        });
        target.value = String(saved.id);
        target.dispatchEvent(new Event('change', { bubbles: true }));
        if (window.FoundationUnsaved) window.FoundationUnsaved.saved(form);
        dialog.close();
      })
      .catch(function (error) {
        errors.textContent = error.message;
        errors.hidden = false;
      })
      .then(function () { button.disabled = false; });
  });
}());
