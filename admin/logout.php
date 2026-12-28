<?php
require_once '../config/session.php';
destroy_session();
header('Location: login.php?msg=logged_out');
exit;
