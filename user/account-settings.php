<?php
// Account Settings content, included by dashboard.php inside its settings section.
if (!isset($userId)) exit;
$me      = db_row('SELECT full_name, email, phone, google_id FROM users WHERE user_id=?', [$userId]);
$home    = $addresses ? (current(array_filter($addresses, fn($a) => $a['isDefault'])) ?: $addresses[0]) : null;
$account = ['name' => $me['full_name'], 'email' => $me['email'], 'phone' => (string) $me['phone'],
    'street' => $home['street'] ?? '', 'city' => $home['city'] ?? '', 'address_id' => $home['address_id'] ?? 0];
$cities  = $serviceCities; // switched-off cities are not offered
require_once __DIR__ . '/../config/account_rules.php';
$verified = google_verified((int) $userId);
$icon = fn(string $d) => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $d . '</svg>';
$user = '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>';
$lock = '<rect x="4" y="10" width="16" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/>';
?>
<style>
  .as svg { width: 20px; height: 20px; flex-shrink: 0; }
  .as-head { display: flex; align-items: center; gap: 14px; margin-bottom: 16px; }
  .as-head > div { flex: 1; min-width: 0; }
  .as-head h1, .as-head h2 { margin: 0; color: var(--paila-text); }
  .as-head h1 { font-size: 24px; } .as-head h2 { font-size: 16px; }
  .as-head p { margin: 2px 0 0; font-size: 13px; color: var(--paila-text-muted); }
  .as-head > svg { width: 30px; height: 30px; color: var(--paila-blue); }
  .as .pd-card .as-head { margin-bottom: 12px; }
  .as-info { list-style: none; margin: 0; padding: 14px 0 0; border-top: 1px solid var(--paila-border); display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 240px), 1fr)); gap: 14px; }
  .as-info li { display: flex; gap: 10px; min-width: 0; }
  .as-info svg { color: var(--paila-blue); width: 18px; height: 18px; margin-top: 1px; }
  .as-info small { display: block; color: var(--paila-text-muted); font-size: 12px; }
  .as-info b { font-size: 14px; font-weight: 600; overflow-wrap: anywhere; }
  .as-pwform { max-width: 460px; }
  .as-field { margin-bottom: 12px; }
  .as-field label { display: block; font-size: 13px; font-weight: 700; margin-bottom: 5px; }
  .as-field label i { color: #dc2626; font-style: normal; }
  .as-field input, .as-field select { box-sizing: border-box; width: 100%; height: 40px; border: 1px solid #cfdaf5; border-radius: 9px; padding: 0 12px; font: inherit; font-size: 14px; color: var(--paila-text); background: #fff; }
  .as-field input:focus, .as-field select:focus { outline: 2px solid var(--paila-blue); outline-offset: 1px; }
  .as-field input[aria-invalid="true"] { border-color: #dc2626; }
  .as-field input[readonly] { background: #f3f5fa; }
  .as-pw { position: relative; display: block; }
  .as-pw input { padding-right: 44px; }
  .as-pw button { position: absolute; right: 2px; top: 2px; width: 36px; height: 36px; border: 0; background: none; cursor: pointer; color: #52679b; display: grid; place-items: center; }
  .as-pw button[aria-pressed="true"] svg path:last-child { display: none; }
  .as-msg { display: block; font-size: 12.5px; margin-top: 4px; color: #dc2626; }
  .as-msg:empty { display: none; }
  .as-msg.ok { color: #15803d; }
  .as-meter { margin-top: 8px; font-size: 12.5px; --c: #dc2626; }
  .as-meter:not([hidden]) { animation: asIn .28s cubic-bezier(.22,1,.36,1); }
  @keyframes asIn { from { opacity: 0; transform: translateY(-4px); } to { opacity: 1; transform: none; } }
  .as-meter[hidden], .as [hidden], .as-dialog [hidden] { display: none; }
  .as-bar { position: relative; height: 6px; border-radius: 6px; background: #e5eaf5; overflow: hidden; }
  .as-bar::after { content: ""; position: absolute; inset: 0; background: linear-gradient(90deg, transparent calc(33.33% - 1.5px), #fff calc(33.33% - 1.5px) calc(33.33% + 1.5px), transparent calc(33.33% + 1.5px) calc(66.66% - 1.5px), #fff calc(66.66% - 1.5px) calc(66.66% + 1.5px), transparent calc(66.66% + 1.5px)); pointer-events: none; }
  .as-bar i { position: relative; display: block; height: 100%; border-radius: 6px; background: var(--c); box-shadow: 0 0 10px color-mix(in srgb, var(--c) 45%, transparent); overflow: hidden; transition: width .5s cubic-bezier(.22,1,.36,1), background-color .35s ease, box-shadow .35s ease; }
  .as-bar i::after { content: ""; position: absolute; inset: 0; background: linear-gradient(100deg, transparent 20%, rgba(255,255,255,.55) 50%, transparent 80%); transform: translateX(-100%); animation: asShine 1.6s ease-in-out infinite; }
  @keyframes asShine { to { transform: translateX(100%); } }
  .as-meter b { display: inline-block; margin-top: 5px; color: var(--c); font-weight: 700; transition: color .35s ease; }
  .as-meter b.pop { animation: asPop .35s cubic-bezier(.34,1.56,.64,1); }
  @keyframes asPop { from { opacity: 0; transform: translateY(4px) scale(.85); } to { opacity: 1; transform: none; } }
  .as-dialog { width: min(440px, calc(100vw - 24px)); max-height: 92dvh; overflow-y: auto; border: 0; border-radius: 16px; padding: 22px; color: var(--paila-text); box-shadow: 0 30px 60px rgba(9,20,60,.3); }
  .as-dialog::backdrop { background: rgba(9,20,60,.4); }
  .as-dialog .as-actions { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-top: 16px; }
  .as-dialog .pd-btn { justify-content: center; min-height: 42px; }
  .as-x { border: 0; background: none; font-size: 26px; line-height: 1; cursor: pointer; color: var(--paila-text-muted); }
  @media (prefers-reduced-motion: reduce) { .as-bar i { transition: none; } .as-bar i::after, .as-meter:not([hidden]), .as-meter b.pop { animation: none; } }
</style>
<div class="as">
  <div class="as-head"><?= $icon($user) ?><div><h1 class="pd-title">Account Settings</h1><p>Manage your profile and change your password</p></div></div>

  <div class="pd-card">
    <div class="as-head"><?= $icon($user) ?><div><h2>Personal Information</h2><p>Your personal details</p></div>
      <button type="button" class="pd-btn pd-btn-outline" id="asEdit">Edit Profile</button></div>
    <ul class="as-info">
      <li><?= $icon($user) ?><span><small>Full Name</small><b data-as="name"></b></span></li>
      <li><?= $icon('<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>') ?><span><small>Email Address</small><b data-as="email"></b></span></li>
      <li><?= $icon('<path d="M5 4h4l2 5-2.500 1.500a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2Z"/>') ?><span><small>Phone Number</small><b data-as="phone"></b></span></li>
      <li><?= $icon('<path d="M12 21s-7-6-7-11a7 7 0 0 1 14 0c0 5-7 11-7 11Z"/><circle cx="12" cy="10" r="2.500"/>') ?><span><small>Address</small><b data-as="address"></b></span></li>
    </ul>
  </div>

  <div class="pd-card">
    <div class="as-head"><?= $icon($lock) ?><div><h2>Change Password</h2><p>Keep your account secure with a strong password</p></div></div>
    <?php if ($me['google_id'] && !$verified): ?>
    <p style="font-size:13px;margin:0 0 12px">Signed up with Google? <a href="../auth/google-login.php?verify=1">Confirm with Google</a> to set a password or change your phone without the current one.</p>
    <?php endif; ?>
    <form class="as-pwform" id="asPw" novalidate>
      <?php foreach (['current' => ['Current Password', 'Enter current password', 'current-password'], 'new' => ['New Password', 'Enter new password', 'new-password'], 'confirm' => ['Confirm New Password', 'Re-enter new password', 'new-password']] as $f => [$label, $hint, $auto]): ?>
      <div class="as-field"<?= $f === 'current' && $verified ? ' hidden' : '' ?>>
        <label for="asPw-<?= $f ?>"><?= $label ?> <i aria-hidden="true">*</i></label>
        <span class="as-pw"><input id="asPw-<?= $f ?>" name="<?= $f ?>" type="password" placeholder="<?= $hint ?>" autocomplete="<?= $auto ?>" required>
          <button type="button" aria-label="Show <?= strtolower($label) ?>" aria-pressed="false"><?= $icon('<path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/><path d="M4 20 20 4"/>') ?></button></span>
        <?php if ($f === 'new'): ?>
        <div class="as-meter" id="asMeter" hidden><div class="as-bar"><i></i></div><b aria-live="polite"></b></div>
        <?php endif; ?>
        <span class="as-msg" data-err="<?= $f ?>" aria-live="polite"></span>
      </div>
      <?php endforeach; ?>
      <span class="as-msg" data-err="form" role="alert"></span>
      <button type="submit" class="pd-btn"><?= $icon($lock) ?><span>Update Password</span></button>
    </form>
  </div>

  <dialog class="as-dialog" id="asDialog" aria-labelledby="asDialogTitle">
    <form id="asProfile" novalidate>
      <div class="as-head"><?= $icon($user) ?><div><h2 id="asDialogTitle">Edit Personal Information</h2></div><button type="button" class="as-x" aria-label="Close">&times;</button></div>
      <?php foreach (['name' => ['Full Name', 'text', 'name'], 'email' => ['Email Address', 'email', 'email'], 'phone' => ['Phone Number', 'tel', 'tel'], 'street' => ['Address', 'text', 'street-address']] as $f => [$label, $type, $auto]): ?>
      <div class="as-field"><label for="asP-<?= $f ?>"><?= $label ?><?= in_array($f, ['name', 'email'], true) ? ' <i aria-hidden="true">*</i>' : '' ?><?= $f === 'phone' ? ' (optional)' : '' ?></label>
        <input id="asP-<?= $f ?>" name="<?= $f ?>" type="<?= $type ?>" autocomplete="<?= $auto ?>"<?= $f === 'email' && $me['google_id'] ? ' readonly' : '' ?>>
        <span class="as-msg" data-err="<?= $f ?>"></span></div>
      <?php endforeach; ?>
      <div class="as-field"><label for="asP-city">City</label><select id="asP-city" name="city">
        <option value="">Choose a city</option>
        <?php foreach ($cities as $c): ?><option><?= htmlspecialchars($c) ?></option><?php endforeach; ?></select><span class="as-msg" data-err="city"></span></div>
      <div class="as-field" id="asVerify" hidden><label for="asP-password">Current Password <i aria-hidden="true">*</i></label>
        <input id="asP-password" name="password" type="password" autocomplete="current-password" placeholder="Needed to change email or phone">
        <span class="as-msg" data-err="password"></span></div>
      <span class="as-msg" data-err="form" role="alert"></span>
      <div class="as-actions"><button type="button" class="pd-btn pd-btn-cancel">Cancel</button><button type="submit" class="pd-btn">Save Changes</button></div>
    </form>
  </dialog>
</div>
<script src="../assets/js/paila-email-check.js"></script>
<script>
(function () {
  "use strict";
  var me = <?= json_encode($account, JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  var TOKEN = <?= json_encode(paila_csrf_token()) ?>;
  var GOOGLE = <?= $me['google_id'] ? 'true' : 'false' ?>, VERIFIED = <?= $verified ? 'true' : 'false' ?>;
  var root = document.querySelector(".as"), dialog = document.getElementById("asDialog");
  var profile = document.getElementById("asProfile"), pw = document.getElementById("asPw"), meter = document.getElementById("asMeter");

  function post(url, body) {
    return fetch(url, { method: "POST", credentials: "same-origin", headers: { "Content-Type": "application/json", "X-CSRF-Token": TOKEN }, body: JSON.stringify(body) })
      .then(function (r) { return r.json(); })
      .catch(function () { return { ok: false, error: "We couldn’t reach the server. Try again.", field: "form" }; });
  }
  function toast(title, message, type) { PailaToast.show({ type: type || "success", title: title, message: message }); }
  function setError(form, field, text) {
    var box = form.querySelector('[data-err="' + field + '"]') || form.querySelector('[data-err="form"]');
    box.textContent = text; box.classList.remove("ok");
    if (form.elements[field]) form.elements[field].setAttribute("aria-invalid", text ? "true" : "false");
  }
  function clearErrors(form) {
    form.querySelectorAll("[data-err]").forEach(function (e) { e.textContent = ""; });
    form.querySelectorAll("[aria-invalid]").forEach(function (e) { e.removeAttribute("aria-invalid"); });
  }
  function busy(button, label) {
    var span = button.querySelector("span") || button, old = span.textContent;
    button.disabled = true; span.textContent = label;
    return function () { button.disabled = false; span.textContent = old; };
  }

  function show() {
    var view = { name: me.name, email: me.email, phone: me.phone ? "+977 " + me.phone.replace(/^\+?977/, "") : "Not added",
      address: me.street ? me.street + (me.city ? ", " + me.city : "") : "Not added" };
    root.querySelectorAll("[data-as]").forEach(function (el) { el.textContent = view[el.dataset.as]; });
  }
  show();

  /* Edit profile */
  var FIELDS = ["name", "email", "phone", "street", "city"], opened = "";
  function values() { return JSON.stringify(FIELDS.map(function (f) { return profile.elements[f].value; })); }
  function dirty() { return dialog.open && values() !== opened; }
  function verifyNeeded() {
    document.getElementById("asVerify").hidden = VERIFIED || (profile.elements.email.value.trim().toLowerCase() === me.email.toLowerCase() && profile.elements.phone.value.trim() === me.phone);
  }
  function close() { if (!dirty() || confirm("Discard your unsaved changes?")) dialog.close(); }
  document.getElementById("asEdit").onclick = function () {
    profile.reset(); clearErrors(profile);
    FIELDS.forEach(function (f) { profile.elements[f].value = me[f]; });
    opened = values(); verifyNeeded(); dialog.showModal();
  };
  profile.querySelector(".as-x").onclick = profile.querySelector(".pd-btn-cancel").onclick = close;
  dialog.addEventListener("keydown", function (e) { if (e.key === "Escape") { e.preventDefault(); e.stopPropagation(); close(); } });
  dialog.addEventListener("cancel", function (e) { e.preventDefault(); close(); });
  window.addEventListener("beforeunload", function (e) { if (dirty()) e.preventDefault(); });
  profile.addEventListener("input", function (e) { verifyNeeded(); if (e.target.name) setError(profile, e.target.name, ""); });
  profile.addEventListener("focusout", function (e) {
    if (e.target.name !== "email") return;
    var m = e.target.value.trim() && e.target.value.trim().toLowerCase() !== me.email.toLowerCase() ? window.pailaEmailProblem(e.target.value) : "";
    if (m) setError(profile, "email", m);
  });
  profile.addEventListener("submit", function (e) {
    e.preventDefault(); clearErrors(profile);
    var body = { action: "profile" };
    FIELDS.concat("password").forEach(function (f) { body[f] = profile.elements[f].value.trim(); });
    body.password = profile.elements.password.value;
    if (!body.name) return setError(profile, "name", "Enter your full name.");
    var emailMsg = window.pailaEmailProblem(body.email);
    if (emailMsg && body.email.toLowerCase() !== me.email.toLowerCase()) return setError(profile, "email", emailMsg);
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(body.email)) return setError(profile, "email", "Enter a valid email address.");
    if (body.phone && !/^(\+?977)?9[78]\d{8}$/.test(body.phone.replace(/[\s-]/g, ""))) return setError(profile, "phone", "Enter a 10-digit number starting with 98 or 97.");
    var done = busy(profile.querySelector("[type=submit]"), "Saving...");
    post("api-account.php", body).then(function (res) {
      done();
      if (!res.ok) return setError(profile, res.field || "form", res.error || "We couldn’t save that.");
      me = res.profile; show(); dialog.close();
      var first = me.name.split(" ")[0];
      document.getElementById("pdFirstName").textContent = first;
      document.getElementById("pdAvatarInitial").textContent = first.charAt(0).toUpperCase();
      document.getElementById("pdDdName").textContent = me.name;
      document.getElementById("pdDdEmail").textContent = me.email;
      // Keep the Saved Addresses page in step without a reload.
      var list = window.PAILA_DATA.addresses, a = list.filter(function (x) { return x.address_id === me.address_id; })[0];
      if (a) { a.street = me.street; a.city = me.city; a.address = me.street + ", " + me.city; }
      else if (me.address_id) list.push({ address_id: me.address_id, type: "Home", isDefault: true, name: me.name, phone: me.phone, street: me.street, city: me.city, zip: "", address: me.street + ", " + me.city });
      toast("Profile updated successfully!");
    });
  });

  /* Change password */
  var RULES = [/.{8,}/, /[A-Z]/, /\d/, /[^A-Za-z0-9]/];
  function feedback() {
    var value = pw.elements["new"].value, confirmValue = pw.elements.confirm.value;
    var met = RULES.map(function (r) { return r.test(value); }), n = met.filter(Boolean).length;
    var level = n === 4 ? ["Strong", "#15803d", 100] : n === 3 ? ["Medium", "#b45309", 66] : ["Weak", "#dc2626", 33];
    meter.hidden = !value;
    meter.style.setProperty("--c", level[1]);
    meter.querySelector("i").style.width = level[2] + "%";
    var word = meter.querySelector("b");
    if (!value) meter.dataset.lv = "";
    else if (meter.dataset.lv !== level[0]) { meter.dataset.lv = level[0]; word.textContent = level[0]; word.classList.remove("pop"); void word.offsetWidth; word.classList.add("pop"); }
    var box = pw.querySelector('[data-err="confirm"]'), same = value === confirmValue;
    box.textContent = confirmValue ? (same ? "✓ Passwords match" : "Passwords do not match.") : "";
    box.classList.toggle("ok", same);
  }
  pw.addEventListener("input", function (e) { setError(pw, e.target.name, ""); setError(pw, "form", ""); feedback(); });
  pw.querySelectorAll(".as-pw button").forEach(function (b) {
    b.onclick = function () {
      var input = b.previousElementSibling, reveal = input.type === "password";
      input.type = reveal ? "text" : "password"; b.setAttribute("aria-pressed", reveal ? "true" : "false");
    };
  });
  pw.addEventListener("submit", function (e) {
    e.preventDefault(); clearErrors(pw);
    var cur = pw.elements.current.value, next = pw.elements["new"].value, again = pw.elements.confirm.value;
    if (!cur && !VERIFIED) setError(pw, "current", "Enter your current password.");
    if (!next) setError(pw, "new", "Enter a new password.");
    else if (!RULES.every(function (r) { return r.test(next); })) setError(pw, "new", "Password does not meet the requirements.");
    else if (next === cur) setError(pw, "new", "Use a password different from your current one.");
    if (!again) setError(pw, "confirm", "Confirm your new password.");
    else if (next !== again) setError(pw, "confirm", "Passwords do not match.");
    if (pw.querySelector('[aria-invalid="true"]')) return;
    var done = busy(pw.querySelector("[type=submit]"), "Updating...");
    post("api-change-password.php", { current_password: cur, new_password: next, confirm_password: again }).then(function (res) {
      done();
      if (!res.ok) return setError(pw, res.field || "form", res.error || "We couldn’t update your password.");
      pw.reset(); clearErrors(pw); feedback();
      pw.querySelectorAll(".as-pw input").forEach(function (i) { i.type = "password"; i.nextElementSibling.setAttribute("aria-pressed", "false"); });
      toast("Password Updated Successfully!", "Your password has been changed successfully.");
    });
  });
})();
</script>
