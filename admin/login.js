/**
 * PAILA — Login Page JavaScript
 * Handles: show/hide password, client-side validation, forgot-password stub
 */
(function () {
  "use strict";

  document.addEventListener("DOMContentLoaded", function () {

    /* ── Show / hide password ─────────────────────────────── */
    var toggleBtn = document.querySelector(".toggle-pw");
    var pwInput   = document.getElementById("password");

    if (toggleBtn && pwInput) {
      toggleBtn.addEventListener("click", function () {
        var isHidden = pwInput.type === "password";
        pwInput.type = isHidden ? "text" : "password";

        var eyeOpen   = toggleBtn.querySelector(".eye-open");
        var eyeClosed = toggleBtn.querySelector(".eye-closed");
        if (eyeOpen && eyeClosed) {
          eyeOpen.style.display   = isHidden ? "none"  : "block";
          eyeClosed.style.display = isHidden ? "block" : "none";
        }
        toggleBtn.setAttribute(
          "aria-label",
          isHidden ? "Hide password" : "Show password"
        );
      });
    }

    /* ── Client-side validation before submit ─────────────── */
    var form = document.getElementById("loginForm");
    var submitBtn = document.getElementById("loginSubmitBtn");

    if (form) {
      form.addEventListener("submit", function (e) {
        var identifier = document.getElementById("identifier");
        var password   = document.getElementById("password");
        var idField     = document.getElementById("identifierField");
        var pwField     = document.getElementById("passwordField");

        var valid = true;

        if (!identifier.value.trim()) {
          idField.classList.add("invalid");
          valid = false;
        } else {
          idField.classList.remove("invalid");
        }

        if (!password.value.trim()) {
          pwField.classList.add("invalid");
          valid = false;
        } else {
          pwField.classList.remove("invalid");
        }

        if (!valid) {
          e.preventDefault();
          return;
        }

        /* Prevent double-submit */
        submitBtn.disabled = true;
        submitBtn.textContent = "Logging in...";
      });

      /* Clear invalid state as the user types */
      ["identifier", "password"].forEach(function (id) {
        var el = document.getElementById(id);
        el.addEventListener("input", function () {
          el.closest(".field").classList.remove("invalid");
        });
      });
    }

    /* ── Forgot password (placeholder until email infra exists) */
    var forgotLink = document.getElementById("forgotLink");
    if (forgotLink) {
      forgotLink.addEventListener("click", function (e) {
        e.preventDefault();
        alert(
          "Password reset is not yet configured.\n\n" +
          "This will send a secure reset link to your email once " +
          "the mail server is set up in a future phase."
        );
      });
    }

  });
})();
