<?php
// Customer and rider sign-out. Admins use admin/logout.php.
require_once '../config/session.php';
if (($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') === 'cross-site') { header('Location: ../login/index.php'); exit; }
destroy_session();
header('Location: ../login/index.php?msg=logged_out');
exit;
