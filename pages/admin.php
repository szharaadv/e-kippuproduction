<?php
declare(strict_types=1);

/** /admin — feature switches (api/settings.php). Changing a switch needs the ADMIN_PIN from config/.env.php. */

require __DIR__ . '/_layout.php';

page_start('Admin Settings', [['Feature switches — changes apply to every tablet within ~1 s', false]], 'neutral');
?>

<main class="wrap page-main stack admin" id="admin">
  <form class="card admin-pin" id="pin-form" autocomplete="off">
    <label class="lf">
      <span>Admin PIN</span>
      <input type="password" id="pin" inputmode="numeric" placeholder="Enter PIN to change settings" autocomplete="new-password">
    </label>
    <p class="admin-note" id="pin-note">The PIN is cleared after every change — type it again for the next one.</p>
  </form>

  <section class="panel">
    <div class="panel-head"><h2>Switches</h2></div>
    <ul class="admin-list" id="settings">
      <li class="r-empty">Loading…</li>
    </ul>
  </section>
</main>

<?php page_end(['assets/js/admin.js']); ?>
