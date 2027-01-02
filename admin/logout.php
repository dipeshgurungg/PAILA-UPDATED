<?php
require_once '../config/session.php';
if (($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') === 'cross-site') { header('Location: index.php'); exit; }
destroy_session();
header('Location: login.php?msg=logged_out');
exit;
