<?php
declare(strict_types=1);

namespace App\Core;

/**
 * HTTP Request Handler and Parser.
 */
class Request
{
    private static ?array $jsonBody = null;

    public static function getMethod(): string
    {
        return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    }

    public static function getJsonBody(): array
    {
        if (self::$jsonBody === null) {
            $contentType = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '', 2)[0]));
            $isJsonRequest = $contentType === ''
                || $contentType === 'application/json'
                || str_ends_with($contentType, '+json');
            if (!$isJsonRequest) {
                self::$jsonBody = [];
                return self::$jsonBody;
            }

            $raw = file_get_contents('php://input');
            if (empty($raw)) {
                self::$jsonBody = [];
            } else {
                $decoded = json_decode($raw, true);
                if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
                    ErrorHandler::renderHttpError(400, 'Malformed JSON request body.');
                }
                self::$jsonBody = $decoded;
            }
        }
        return self::$jsonBody;
    }

    public static function json(): array
    {
        return self::getJsonBody();
    }

    public static function query(string $key, mixed $default = null): mixed
    {
        return $_GET[$key] ?? $default;
    }

    public static function input(string $key, mixed $default = null): mixed
    {
        $body = self::getJsonBody();
        if (array_key_exists($key, $body)) {
            return $body[$key];
        }
        if (array_key_exists($key, $_POST)) {
            return $_POST[$key];
        }
        if (array_key_exists($key, $_GET)) {
            return $_GET[$key];
        }
        return $default;
    }

    public static function getHeader(string $name): ?string
    {
        $normalized = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
        return $_SERVER[$normalized] ?? null;
    }

    public static function getClientIp(): string
    {
        $headers = [
            'HTTP_CF_CONNECTING_IP',
            'HTTP_X_FORWARDED_FOR',
            'HTTP_X_REAL_IP',
            'REMOTE_ADDR',
        ];

        foreach ($headers as $header) {
            if (!empty($_SERVER[$header])) {
                $ipList = explode(',', $_SERVER[$header]);
                $ip = trim($ipList[0]);
                if (filter_var($ip, FILTER_VALIDATE_IP)) {
                    return $ip;
                }
            }
        }

        return '127.0.0.1';
    }

    public static function getUserAgent(): string
    {
        return substr($_SERVER['HTTP_USER_AGENT'] ?? 'Unknown', 0, 255);
    }
}
