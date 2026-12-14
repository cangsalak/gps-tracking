<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../src/init.php';

use App\Core\Response;
use App\Core\Session;

// Provide fresh CSRF token for the frontend
Response::json([
    'csrf_token' => Session::getCsrfToken(),
], 200, 'CSRF token issued');
