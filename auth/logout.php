<?php
// Customer and rider sign-out. Admins use admin/logout.php.
require_once '../config/session.php';
destroy_session();
header('Location: ../login/index.php?msg=logged_out');
exit;
