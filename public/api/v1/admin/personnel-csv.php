<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../../src/init.php';

use App\Core\Request;
use App\Core\Response;
use App\Middleware\AuthMiddleware;
use App\Services\PersonnelService;

try {
    $method = Request::getMethod();

    if ($method === 'GET') {
        $user = AuthMiddleware::requirePermission('PERSONNEL_EXPORT');
        $unitId = Request::query('unit_id') ? (int)Request::query('unit_id') : null;
        $csvData = PersonnelService::exportToCsv($unitId);

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="personnel_export_' . date('Ymd_His') . '.csv"');
        echo "\xEF\xBB\xBF"; // UTF-8 BOM
        echo $csvData;
        exit;
    } elseif ($method === 'POST') {
        $user = AuthMiddleware::requirePermission('PERSONNEL_IMPORT');
        
        $csvContent = '';
        if (isset($_FILES['csv_file']) && is_uploaded_file($_FILES['csv_file']['tmp_name'])) {
            $csvContent = file_get_contents($_FILES['csv_file']['tmp_name']);
        } else {
            $body = Request::json();
            $csvContent = $body['csv_content'] ?? '';
        }

        if (empty($csvContent)) {
            Response::error('ไม่พบไฟล์หรือเนื้อหา CSV', 400);
        }

        $res = PersonnelService::importFromCsv($csvContent, (int)$user['id']);
        Response::success($res, "นำเข้าข้อมูลสำเร็จ {$res['imported']} รายการ");
    } else {
        Response::error('Method not allowed', 405);
    }
} catch (\Throwable $e) {
    Response::error($e->getMessage(), 400);
}
