<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;

/**
 * CSRF Token Protection Middleware.
 */
class CsrfMiddleware
{
    public static function handle(): void
    {
        $method = Request::getMethod();
        // Safe HTTP methods do not require CSRF
        if (in_array($method, ['GET', 'HEAD', 'OPTIONS'], true)) {
            return;
        }

        $token = Request::getHeader('X-CSRF-Token') 
            ?? Request::input('csrf_token');

        if (!Session::validateCsrfToken($token)) {
            Response::error('Invalid or missing CSRF token.', 403);
        }
    }
}
