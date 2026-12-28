<?php
/**
 * PAILA — Google OAuth 2.0 Configuration
 *
 * TO ENABLE "Continue with Google":
 *   1. Go to https://console.cloud.google.com/
 *   2. Create/select a project → "APIs & Services" → "Credentials"
 *   3. Create an "OAuth client ID" → Application type: "Web application"
 *   4. Add this Authorized redirect URI EXACTLY:
 *        http://localhost/Paila/auth/google-login.php
 *      (change host/path to match your real domain when you deploy)
 *   5. Copy the generated Client ID and Client Secret into the two
 *      constants below.
 *   6. That's it — no Composer/library install needed, this uses
 *      plain cURL against Google's REST endpoints.
 *
 * Until both constants are filled in, the "Continue with Google"
 * button will keep showing "Google login is not configured yet."
 */

define('GOOGLE_CLIENT_ID',     '');
define('GOOGLE_CLIENT_SECRET', '');
define('GOOGLE_REDIRECT_URI',  'http://localhost/Paila/auth/google-login.php');

define('GOOGLE_AUTH_URL',  'https://accounts.google.com/o/oauth2/v2/auth');
define('GOOGLE_TOKEN_URL', 'https://oauth2.googleapis.com/token');
define('GOOGLE_USERINFO_URL', 'https://www.googleapis.com/oauth2/v3/userinfo');

function google_oauth_configured(): bool
{
    return GOOGLE_CLIENT_ID !== '' && GOOGLE_CLIENT_SECRET !== '';
}
