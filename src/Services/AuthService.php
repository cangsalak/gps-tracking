<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Session;
use App\Middleware\RateLimiter;
use PDO;

/**
 * Authentication Service (SQLite Edition).
 */
class AuthService
{
    public static function login(string $username, string $password): array
    {
        // Rate limiting per account (10 attempts / 5 minutes)
        $loginIdentifier = trim($username);
        $cleanUsername = strtolower($loginIdentifier);
        RateLimiter::check('login_' . $cleanUsername, maxAttempts: 10, decaySeconds: 300);

        $pdo = Database::getConnection();
        $userQuery = '
            SELECT u.id, u.username, u.password_hash, u.personnel_id, u.full_name,
                   u.unit_id, un.unit_name, un.unit_code,
                   u.role_id, r.role_name, u.status, p.rank, p.address
            FROM users u
            JOIN roles r ON u.role_id = r.id
            JOIN units un ON u.unit_id = un.id
            LEFT JOIN personnel_profiles p ON p.user_id = u.id
        ';
        $stmt = $pdo->prepare($userQuery . ' WHERE u.username = :identifier LIMIT 1');
        $stmt->execute(['identifier' => $loginIdentifier]);
        $user = $stmt->fetch();

        if (!$user) {
            $stmt = $pdo->prepare($userQuery . ' WHERE LOWER(u.personnel_id) = LOWER(:identifier) LIMIT 1');
            $stmt->execute(['identifier' => $loginIdentifier]);
            $user = $stmt->fetch();
        }

        if (!$user || !password_verify($password, $user['password_hash'])) {
            AuditService::log('AUTH_LOGIN_FAILED', null, 'USER', $loginIdentifier);
            throw new \InvalidArgumentException('ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง');
        }

        if ($user['status'] !== 'ACTIVE') {
            AuditService::log('AUTH_LOGIN_SUSPENDED', (int)$user['id'], 'USER', (string)$user['id']);
            throw new \DomainException('บัญชีผู้ใช้งานนี้ถูกระงับหรือไม่อยู่ในสถานะใช้งาน');
        }

        RateLimiter::clear('login_' . $cleanUsername);
        Session::regenerate();

        $sessionUser = [
            'id' => (int)$user['id'],
            'username' => $user['username'],
            'personnel_id' => $user['personnel_id'],
            'rank' => $user['rank'] ?? '',
            'full_name' => $user['full_name'],
            'unit_id' => (int)$user['unit_id'],
            'unit_name' => $user['unit_name'],
            'unit_code' => $user['unit_code'],
            'role_id' => (int)$user['role_id'],
            'role_name' => $user['role_name'],
            'address' => $user['address'] ?? '',
        ];

        Session::set('user', $sessionUser);

        // Update last login timestamp
        $updateStmt = $pdo->prepare('UPDATE users SET last_login_at = CURRENT_TIMESTAMP WHERE id = :id');
        $updateStmt->execute(['id' => $user['id']]);

        AuditService::log('AUTH_LOGIN_SUCCESS', (int)$user['id'], 'USER', (string)$user['id']);
        ActivityLogService::record((int)$user['id'], 'LOGIN', [
            'username' => $user['username'],
            'role'     => $user['role_name'],
        ]);

        // Clear logout_at if user had previously logged out
        $pdo->prepare("UPDATE live_locations SET logout_at = NULL, logout_reason = NULL WHERE user_id = :id")
            ->execute(['id' => $user['id']]);

        return $sessionUser;
    }

    public static function logout(): void
    {
        $user = Session::get('user');
        if ($user) {
            $userId = (int)$user['id'];
            $pdo = Database::getConnection();

            // 1. Update tracking_session to STOPPED
            $stmt = $pdo->prepare("
                UPDATE tracking_sessions 
                SET tracking_status = 'STOPPED', ended_at = CURRENT_TIMESTAMP
                WHERE user_id = :user_id AND tracking_status = 'ACTIVE'
            ");
            $stmt->execute(['user_id' => $userId]);

            // 2. Mark live_locations status to LOGOUT
            $liveStmt = $pdo->prepare("
                UPDATE live_locations 
                SET connection_status = 'LOGOUT',
                    logout_at = COALESCE(logout_at, CLOCK_TIMESTAMP()),
                    logout_reason = COALESCE(logout_reason, 'USER_LOGOUT'),
                    heartbeat_at = NULL
                WHERE user_id = :user_id
            ");
            $liveStmt->execute(['user_id' => $userId]);

            AuditService::log('AUTH_LOGOUT', $userId, 'USER', (string)$userId);
            ActivityLogService::record($userId, 'LOGOUT', ['reason' => 'USER_LOGOUT']);
        }

        Session::destroy();
    }
}
