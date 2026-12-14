<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/init.php';

use App\Core\Session;

$user = Session::get('user');

if (!$user) {
    header('Location: login.php');
    exit;
}

if ($user['role_name'] === 'TRAINEE') {
    header('Location: tracker.php');
} else {
    header('Location: dashboard.php');
}
exit;
