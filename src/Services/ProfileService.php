<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use PDO;

class ProfileService
{
    public static function getOwnProfile(int $userId): ?array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('
            SELECT u.username, u.personnel_id, u.full_name, u.unit_id,
                   COALESCE(un.unit_name, \'\') AS unit_name,
                   COALESCE(p.rank, \'\') AS rank,
                   COALESCE(p.position, \'\') AS position,
                   COALESCE(p.service_number, \'\') AS service_number,
                   COALESCE(p.blood_type, \'O\') AS blood_type,
                   COALESCE(p.emergency_contact_phone, \'\') AS phone,
                   COALESCE(p.emergency_contact_name, \'\') AS emergency_contact_name,
                   COALESCE(p.allergies, \'ไม่มี\') AS allergies,
                   COALESCE(p.medical_notes, \'\') AS medical_notes,
                   COALESCE(p.address, \'\') AS address
            FROM users u
            LEFT JOIN units un ON un.id = u.unit_id
            LEFT JOIN personnel_profiles p ON p.user_id = u.id
            WHERE u.id = :user_id
            LIMIT 1
        ');
        $stmt->execute(['user_id' => $userId]);
        $profile = $stmt->fetch(PDO::FETCH_ASSOC);

        return $profile ?: null;
    }
}
