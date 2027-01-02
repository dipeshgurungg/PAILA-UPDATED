/* One email check for every PAILA form (rider form, sign-up, customer profile).
   Returns '' when the email looks real, otherwise the message to show. The server repeats the same check. */
(function () {
  function lev(a, b) {
    var d = [], i, j;
    for (i = 0; i <= a.length; i++) d[i] = [i];
    for (j = 1; j <= b.length; j++) d[0][j] = j;
    for (i = 1; i <= a.length; i++) for (j = 1; j <= b.length; j++)
      d[i][j] = Math.min(d[i - 1][j] + 1, d[i][j - 1] + 1, d[i - 1][j - 1] + (a[i - 1] === b[j - 1] ? 0 : 1));
    return d[a.length][b.length];
  }
  window.pailaEmailProblem = function (em) {
    em = String(em || "").trim();
    var at = em.lastIndexOf("@"), lo = em.slice(0, at), dm = em.slice(at + 1).toLowerCase();
    if (!/^[A-Za-z0-9._%+\-]+@([A-Za-z0-9\-]+\.)+[A-Za-z]{2,24}$/.test(em) || em.indexOf("..") > -1 || lo[0] === "." || lo.slice(-1) === ".")
      return "Enter a valid email address, like name@gmail.com.";
    var known = ["gmail.com", "yahoo.com", "hotmail.com", "outlook.com", "icloud.com", "live.com"];
    for (var i = 0; i < known.length; i++)
      if (dm !== known[i] && lev(dm, known[i]) <= 2) return "Did you mean " + lo + "@" + known[i] + '? "' + dm + '" is not a real email provider.';
    return "";
  };
})();
