/**
 * PAILA — Register Page JavaScript
 * Handles: show/hide password (x2 fields), client-side validation
 */
(function () {
  "use strict";

  document.addEventListener("DOMContentLoaded", function () {

    /* ── Show / hide password (works for both pw fields) ──── */
    document.querySelectorAll(".toggle-pw").forEach(function (btn) {
      btn.addEventListener("click", function () {
        var targetId = btn.getAttribute("data-target");
        var input = document.getElementById(targetId);
        if (!input) return;

        var isHidden = input.type === "password";
        input.type = isHidden ? "text" : "password";

        var eyeOpen   = btn.querySelector(".eye-open");
        var eyeClosed = btn.querySelector(".eye-closed");
        if (eyeOpen && eyeClosed) {
          eyeOpen.style.display   = isHidden ? "none"  : "block";
          eyeClosed.style.display = isHidden ? "block" : "none";
        }
      });
    });

    /* ── Password strength meter (Weak / Medium / Strong) ───── */
    var pwInput = document.getElementById("password");
    var meter   = document.getElementById("pwStrength");
    var pwLabel = document.getElementById("pwLabel");
    var pwHint  = document.getElementById("pwHint");
    var LABELS  = { 1: "Weak", 2: "Medium", 3: "Strong" };

    function rate(pw) {
      var hasCase = /[a-z]/.test(pw) && /[A-Z]/.test(pw);
      var hasNum  = /\d/.test(pw);
      var hasSym  = /[^A-Za-z0-9]/.test(pw);
      var points  = (pw.length >= 8 ? 1 : 0) + (pw.length >= 12 ? 1 : 0) + (hasCase ? 1 : 0) + (hasNum ? 1 : 0) + (hasSym ? 1 : 0);
      var repeated = /^(.)\1+$/.test(pw) || /^(password|12345678|qwertyui|11111111)/i.test(pw);
      var level = pw.length < 8 || repeated || points <= 2 ? 1 : (points === 3 ? 2 : 3);

      var hint = "";
      if (pw.length < 8)      hint = "Use at least 8 characters";
      else if (repeated)      hint = "Avoid common or repeated patterns";
      else if (!hasCase)      hint = "Mix upper & lower case";
      else if (!hasNum)       hint = "Add a number";
      else if (!hasSym)       hint = "Add a symbol (e.g. ! @ #)";
      else if (pw.length < 12) hint = "Make it 12+ characters";
      else                    hint = "Great password!";
      return { level: level, hint: level === 3 && pw.length >= 8 && hasCase && hasNum && hasSym ? "Great password!" : hint };
    }

    if (pwInput && meter) {
      pwInput.addEventListener("input", function () {
        var pw = pwInput.value;
        if (!pw) { meter.classList.remove("show"); meter.dataset.level = "0"; return; }
        var r = rate(pw);
        var changed = meter.dataset.level !== String(r.level);
        meter.classList.add("show");
        meter.dataset.level = String(r.level);
        pwLabel.textContent = LABELS[r.level];
        pwHint.textContent = r.hint;
        if (changed) { pwLabel.classList.remove("pop"); void pwLabel.offsetWidth; pwLabel.classList.add("pop"); }
      });
    }

    /* ── Client-side validation ────────────────────────────── */
    var form = document.getElementById("registerForm");
    var submitBtn = document.getElementById("registerSubmitBtn");

    if (form) {
      form.addEventListener("submit", function (e) {
        var name     = document.getElementById("full_name");
        var email    = document.getElementById("email");
        var password = document.getElementById("password");
        var confirm  = document.getElementById("confirm");
        var terms    = document.getElementById("terms");

        var valid = true;
        var emailRe = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

        toggleInvalid("nameField",    !name.value.trim());
        toggleInvalid("emailField",   !emailRe.test(email.value.trim()));
        toggleInvalid("passwordField", password.value.length < 8);
        toggleInvalid("confirmField",  confirm.value !== password.value || !confirm.value);

        function toggleInvalid(id, isInvalid) {
          var field = document.getElementById(id);
          field.classList.toggle("invalid", isInvalid);
          if (isInvalid) valid = false;
        }

        if (!terms.checked) {
          alert("Please agree to the Terms of Service and Privacy Policy to continue.");
          valid = false;
        }

        if (!valid) {
          e.preventDefault();
          return;
        }

        submitBtn.disabled = true;
        submitBtn.textContent = "Creating account...";
      });

      ["full_name", "email", "password", "confirm"].forEach(function (id) {
        var el = document.getElementById(id);
        el.addEventListener("input", function () {
          el.closest(".field").classList.remove("invalid");
        });
      });
    }

  });
})();
