<?php
// The customer sign-in page lives in login/.
header('Location: login/index.php' . (empty($_SERVER['QUERY_STRING']) ? '' : '?' . $_SERVER['QUERY_STRING']));
