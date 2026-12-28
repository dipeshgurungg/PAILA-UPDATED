// Blue loading screen once per browser session: sets the flag the approved pages already read (top.__booted).
// Load first in <head> on every admin page that has the #preloader.
try{if(sessionStorage.getItem('paila.booted'))window.__booted=true;else sessionStorage.setItem('paila.booted','1')}catch(e){}
// signing out ends the session, so the next sign-in shows it once again
document.addEventListener('click',function(e){if(e.target.closest('a[href="logout.php"]'))try{sessionStorage.removeItem('paila.booted')}catch(x){}},true);
