<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Database;
use App\Core\ErrorHandler;
use App\Core\Session;

/**
 * Authentication and Granular RBAC Middleware.
 */
class AuthMiddleware
{
    private static array $permissionCache = [];

    public static function authenticate(bool $redirectOnFail = false): array
    {
        Session::start();
        $user = Session::get('user');

        if (!$user || empty($user['id'])) {
            if ($redirectOnFail) {
                header('Location: /login.php');
                exit;
            }
            ErrorHandler::renderHttpError(401, 'Unauthorized. Please log in.');
        }

        return $user;
    }

    public static function requireRoles(array $allowedRoles, bool $redirectOnFail = false): array
    {
        $user = self::authenticate($redirectOnFail);
        $roleName = $user['role_name'] ?? '';

        if (!in_array($roleName, $allowedRoles, true)) {
            if ($redirectOnFail) {
                header('Location: /dashboard.php?error=forbidden');
                exit;
            }
            ErrorHandler::renderHttpError(403, 'Forbidden. Insufficient permissions for this resource.');
        }

        return $user;
    }

    public static function requirePermission(string $permissionCode, bool $redirectOnFail = false): array
    {
        $user = self::authenticate($redirectOnFail);
        $roleId = (int)($user['role_id'] ?? 0);

        if ($roleId === 1) {
            // Super Admin has all permissions
            return $user;
        }

        if (!self::hasPermission($roleId, $permissionCode)) {
            if ($redirectOnFail) {
                header('Location: /dashboard.php?error=forbidden');
                exit;
            }
            ErrorHandler::renderHttpError(403, "Forbidden. Missing required permission: {$permissionCode}");
        }

        return $user;
    }

    public static function hasPermission(int $roleId, string $permissionCode): bool
    {
        if ($roleId === 1) return true;

        $cacheKey = "{$roleId}_{$permissionCode}";
        if (isset(self::$permissionCache[$cacheKey])) {
            return self::$permissionCache[$cacheKey];
        }

        try {
            $pdo = Database::getConnection();
            $permCol = Database::isPostgreSQL() ? 'p.permission_code' : 'p.code';
            $stmt = $pdo->prepare("
                SELECT COUNT(*) FROM role_permissions rp
                JOIN permissions p ON rp.permission_id = p.id
                WHERE rp.role_id = :role_id AND {$permCol} = :perm_code
            ");
            $stmt->execute(['role_id' => $roleId, 'perm_code' => $permissionCode]);
            $has = ((int)$stmt->fetchColumn()) > 0;
            self::$permissionCache[$cacheKey] = $has;
            return $has;
        } catch (\Throwable $e) {
            error_log("[RBAC] Permission check error: " . $e->getMessage());
            throw $e;
        }
    }
}
