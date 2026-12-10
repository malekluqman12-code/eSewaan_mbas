<?php
require_once __DIR__ . '/includes/config.php';
header('Location: ' . (current_user() ? home_for(user_role()) : 'login.php'));
exit;
