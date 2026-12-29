<?php
// Log out
// Address: /logout

if (!is_post()) show_error(404);
check_csrf();
$_SESSION = [];
session_regenerate_id(true);
redirect('/');
