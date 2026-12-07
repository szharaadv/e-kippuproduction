/* /admin — feature switches */
(function () {
  'use strict';
  const { api, esc, poll, toast, successPop } = App;

  const $ = (id) => document.getElementById(id);
  $('pin-form').addEventListener('submit', (e) => e.preventDefault());

  let saving = false;

  function rowHtml(s) {
    const meta = s.updated ? 'Changed ' + esc(s.updated) + (s.updated_by ? ' by ' + esc(s.updated_by) : '') : 'Never changed (default)';
    return (
      '<li class="admin-row">' +
        '<div class="admin-text">' +
          '<b>' + esc(s.label) + '</b>' +
          '<p>' + esc(s.help) + '</p>' +
          '<small>' + meta + '</small>' +
        '</div>' +
        '<button type="button" class="switch" role="switch" aria-checked="' + s.on + '" data-name="' + esc(s.name) + '">' +
          '<span class="switch-knob"></span><span class="switch-text">' + (s.on ? 'ON' : 'OFF') + '</span>' +
        '</button>' +
      '</li>'
    );
  }

  function render(d) {
    $('settings').innerHTML = d.settings.map(rowHtml).join('');
    if (!d.pin_set) {
      $('pin-note').textContent = 'Admin PIN is not set on the server — add ADMIN_PIN to config/.env.php.';
      $('pin-note').classList.add('is-warn');
    }
  }

  async function load() {
    if (saving) return;
    render((await api('settings.php')).data);
  }

  $('settings').addEventListener('click', async (e) => {
    const b = e.target.closest('button.switch');
    if (!b || saving) return;
    const pin = $('pin').value.trim();
    if (!pin) { toast('Enter the admin PIN first.'); $('pin').focus(); return; }
    const on = b.getAttribute('aria-checked') !== 'true';
    saving = true;
    b.disabled = true;
    try {
      const res = await api('settings.php', { data: { name: b.dataset.name, value: on ? '1' : '0', pin } });
      render(res.data);
      successPop(on ? 'Switched ON' : 'Switched OFF', res.message);
    } catch (err) {
      toast(err.message);
      b.disabled = false;
    } finally {
      saving = false;
      $('pin').value = '';   // every change needs the PIN again
    }
  });

  poll(load);
})();
