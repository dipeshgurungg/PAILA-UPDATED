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

    // Same four rules the server enforces (config/account_rules.php).
    var RULES = [[/.{8,}/, "Use at least 8 characters"], [/[A-Z]/, "Add an uppercase letter"], [/\d/, "Add a number"], [/[^A-Za-z0-9]/, "Add a special character"]];
    function unmet(pw) { return RULES.filter(function (r) { return !r[0].test(pw); }); }
    function rate(pw) {
      var left = unmet(pw);
      return { level: !left.length ? 3 : left.length === 1 ? 2 : 1, hint: left.length ? left[0][1] : "Great password!" };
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
        var emailMsg = window.pailaEmailProblem ? window.pailaEmailProblem(email.value) : (emailRe.test(email.value.trim()) ? "" : "Please enter a valid email address.");
        document.querySelector("#emailField .field-error").textContent = emailMsg || "Please enter a valid email address.";
        toggleInvalid("emailField",   !!emailMsg);
        toggleInvalid("passwordField", unmet(password.value).length > 0);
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

      // Show the email problem as soon as the person leaves the box.
      document.getElementById("email").addEventListener("blur", function () {
        var v = this.value.trim(), m = v && window.pailaEmailProblem ? window.pailaEmailProblem(v) : "";
        if (m) { document.querySelector("#emailField .field-error").textContent = m; document.getElementById("emailField").classList.add("invalid"); }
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
