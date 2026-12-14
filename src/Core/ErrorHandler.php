<?php
declare(strict_types=1);

namespace App\Core;

use Throwable;

final class ErrorHandler
{
    private static bool $handlingError = false;

    public static function register(): void
    {
        set_exception_handler([self::class, 'handleException']);
        register_shutdown_function([self::class, 'handleShutdown']);
    }

    public static function handleException(Throwable $exception): void
    {
        $message = preg_replace('/[\r\n]+/', ' ', $exception->getMessage());
        error_log(sprintf(
            '[UNHANDLED_EXCEPTION] %s: %s in %s:%d',
            get_class($exception),
            $message ?? 'Unspecified exception.',
            $exception->getFile(),
            $exception->getLine()
        ));
        error_log($exception->getTraceAsString());

        if (headers_sent()) {
            return;
        }

        self::renderHttpError(500);
    }

    public static function handleShutdown(): void
    {
        $error = error_get_last();
        if (
            $error === null
            || !in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)
        ) {
            return;
        }

        $message = preg_replace('/[\r\n]+/', ' ', $error['message']);
        error_log(sprintf(
            '[FATAL_ERROR] %s in %s:%d',
            $message ?? 'Unspecified fatal error.',
            $error['file'],
            $error['line']
        ));

        if (self::$handlingError || headers_sent()) {
            return;
        }

        self::renderHttpError(500);
    }

    public static function renderHttpError(int $statusCode, ?string $message = null): void
    {
        if ($statusCode < 400 || $statusCode > 599) {
            $statusCode = 500;
        }

        if (self::$handlingError) {
            exit;
        }
        self::$handlingError = true;

        if (self::isApiRequest()) {
            Response::json(
                null,
                $statusCode,
                $message ?? self::apiMessage($statusCode)
            );
        }

        $titles = [
            400 => 'คำขอไม่ถูกต้อง',
            401 => 'กรุณาเข้าสู่ระบบ',
            403 => 'ไม่มีสิทธิ์เข้าถึงหน้านี้',
            404 => 'ไม่พบหน้าที่ต้องการ',
            500 => 'เกิดข้อผิดพลาดภายในระบบ',
        ];
        $descriptions = [
            400 => 'ตรวจสอบข้อมูลที่ส่งมาแล้วลองอีกครั้ง',
            401 => 'กรุณาเข้าสู่ระบบเพื่อดำเนินการต่อ',
            403 => 'บัญชีนี้ไม่ได้รับอนุญาตให้เข้าถึงเนื้อหานี้',
            404 => 'ลิงก์อาจไม่ถูกต้อง หรือเนื้อหานี้ถูกย้ายไปแล้ว',
            500 => 'ระบบพบข้อผิดพลาดที่ไม่คาดคิด กรุณาลองใหม่ภายหลัง',
        ];
        $title = $titles[$statusCode] ?? 'เกิดข้อผิดพลาด';
        $description = $descriptions[$statusCode] ?? 'ไม่สามารถดำเนินการตามคำขอได้';
        $safeTitle = htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeDescription = htmlspecialchars($description, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        if (!headers_sent()) {
            header_remove('X-Powered-By');
            header('Content-Type: text/html; charset=UTF-8');
            header('X-Content-Type-Options: nosniff');
            header('X-Frame-Options: DENY');
            header('Referrer-Policy: strict-origin-when-cross-origin');
            http_response_code($statusCode);
        }

        $appBase = self::getAppBaseUrl();
        $loginUrl = $appBase . 'login.php';
        $homeUrl = $appBase;
        $primaryHref = htmlspecialchars($statusCode === 401 ? $loginUrl : $homeUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $primaryText = $statusCode === 401 ? 'ไปหน้าเข้าสู่ระบบ' : 'กลับหน้าหลัก';
        $secondaryHref = htmlspecialchars($statusCode === 401 ? $homeUrl : $loginUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $secondaryText = $statusCode === 401 ? 'กลับหน้าหลัก' : 'เข้าสู่ระบบ';

        echo '<!doctype html><html lang="th"><head><meta charset="utf-8">';
        echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
        echo '<title>HTTP ' . $statusCode . ' - ' . $safeTitle . '</title>';
        echo '<style>
            :root{color-scheme:light}
            *{box-sizing:border-box}
            body{margin:0;min-height:100vh;display:grid;place-items:center;padding:24px;background:#f1f5f9;color:#1e293b;font-family:system-ui,-apple-system,"Segoe UI",sans-serif}
            main{width:min(100%,560px);padding:36px;border:1px solid #e2e8f0;border-radius:16px;background:#fff;box-shadow:0 12px 32px #0f172a12}
            .code{margin:0 0 12px;color:#64748b;font-size:.9rem;font-weight:700;letter-spacing:.08em}
            h1{margin:0 0 12px;font-size:1.75rem}
            p{margin:0 0 24px;color:#475569;line-height:1.7}
            nav{display:flex;flex-wrap:wrap;gap:12px}
            a{display:inline-block;padding:10px 16px;border:1px solid #cbd5e1;border-radius:8px;color:#0f172a;text-decoration:none;font-weight:600}
            a.primary{border-color:#2563eb;background:#2563eb;color:#fff}
            a:focus-visible{outline:3px solid #93c5fd;outline-offset:2px}
        </style></head><body><main>';
        echo '<p class="code">HTTP ' . $statusCode . '</p>';
        echo '<h1>' . $safeTitle . '</h1>';
        echo '<p>' . $safeDescription . '</p>';
        echo '<nav><a class="primary" href="' . $primaryHref . '">' . $primaryText . '</a>';
        echo '<a href="' . $secondaryHref . '">' . $secondaryText . '</a></nav>';
        echo '</main></body></html>';
        exit;
    }

    private static function getAppBaseUrl(): string
    {
        $scriptName = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
        $dir = rtrim(dirname($scriptName), '/');
        $dir = preg_replace('#/(admin|api|public)(/.*)?$#', '', $dir) ?? $dir;
        $dir = rtrim($dir, '/');
        return $dir === '' ? '/' : $dir . '/';
    }

    private static function isApiRequest(): bool
    {
        foreach (['REDIRECT_URL', 'ORIG_PATH_INFO', 'REQUEST_URI', 'PATH_INFO'] as $key) {
            $requestPath = $_SERVER[$key] ?? '';
            if (!is_string($requestPath) || $requestPath === '') {
                continue;
            }

            $path = parse_url($requestPath, PHP_URL_PATH);
            if (is_string($path) && preg_match('~(?:^|/)api(?:/|$)~i', $path) === 1) {
                return true;
            }
        }

        return false;
    }

    private static function apiMessage(int $statusCode): string
    {
        return match ($statusCode) {
            400 => 'Bad request.',
            401 => 'Unauthorized. Please log in.',
            403 => 'Forbidden.',
            404 => 'The requested resource was not found.',
            default => 'Internal server error. Please try again later.',
        };
    }
}
