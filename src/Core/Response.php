<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Standard HTTP JSON Response Helper.
 */
class Response
{
    public static function json(
        mixed $data = null,
        int $statusCode = 200,
        string $message = 'Success',
        array $headers = []
    ): void {
        // Enforce Security Headers
        header_remove('X-Powered-By');
        header('Content-Type: application/json; charset=UTF-8');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('X-XSS-Protection: 1; mode=block');
        header('Referrer-Policy: strict-origin-when-cross-origin');

        foreach ($headers as $name => $value) {
            header("{$name}: {$value}");
        }

        http_response_code($statusCode);

        $payload = [
            'success' => $statusCode >= 200 && $statusCode < 300,
            'status_code' => $statusCode,
            'message' => $message,
            'timestamp' => date('c'),
            'data' => $data,
        ];

        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function success(
        mixed $data = null,
        string $message = 'Success',
        int $statusCode = 200
    ): void {
        self::json(data: $data, statusCode: $statusCode, message: $message);
    }

    public static function error(
        string $message = 'Error',
        int $statusCode = 400,
        mixed $errors = null
    ): void {
        if ($statusCode >= 500) {
            $logMessage = preg_replace('/[\r\n]+/', ' ', $message);
            error_log('[API_ERROR] ' . ($logMessage ?? 'Unspecified server error.'));
            $message = 'Internal server error. Please try again later.';
            $errors = null;
        }

        self::json(
            data: $errors,
            statusCode: $statusCode,
            message: $message
        );
    }
}
