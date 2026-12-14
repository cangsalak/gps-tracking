<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../../src/init.php';

use App\Core\Request;
use App\Core\Response;
use App\Middleware\AuthMiddleware;
use App\Services\TrainingService;

try {
    $method = Request::getMethod();

    if ($method === 'GET') {
        $user = AuthMiddleware::requirePermission('SESSION_VIEW');
        $sessionId = Request::query('session_id') ? (int)Request::query('session_id') : null;

        if ($sessionId && Request::query('action') === 'members') {
            $members = TrainingService::getSessionMembers($sessionId);
            Response::success($members);
        } else {
            $status = Request::query('status');
            $sessions = TrainingService::listSessions($status);
            Response::success($sessions);
        }
    } elseif ($method === 'POST') {
        $user = AuthMiddleware::requirePermission('SESSION_MANAGE');
        $body = Request::json();
        $action = $body['action'] ?? 'create';

        if ($action === 'create') {
            $id = TrainingService::createSession($body, (int)$user['id']);
            Response::success(['id' => $id], 'สร้างรอบการฝึกสำเร็จ', 201);
        } elseif ($action === 'update') {
            $id = (int)($body['id'] ?? 0);
            TrainingService::updateSession($id, $body, (int)$user['id']);
            Response::success(null, 'แก้ไขรอบการฝึกสำเร็จ');
        } elseif ($action === 'toggle_status') {
            $id = (int)($body['id'] ?? 0);
            $status = $body['status'] ?? 'ACTIVE';
            TrainingService::toggleStatus($id, $status, (int)$user['id']);
            Response::success(null, "เปลี่ยนสถานะรอบการฝึกเป็น {$status} สำเร็จ");
        } elseif ($action === 'bulk_assign') {
            AuthMiddleware::requirePermission('SESSION_ASSIGN');
            $id = (int)($body['id'] ?? 0);
            $userIds = $body['user_ids'] ?? [];
            $phaseLabel = isset($body['phase_label']) ? (string)$body['phase_label'] : null;
            $assigned = TrainingService::bulkAssignMembers($id, $userIds, (int)$user['id'], $phaseLabel);
            Response::success(['assigned' => $assigned], "มอบหมายกำลังพล {$assigned} นายเรียบร้อยแล้ว");
        } elseif ($action === 'set_active_phase') {
            AuthMiddleware::requirePermission('SESSION_MANAGE');
            $id = (int)($body['id'] ?? 0);
            $phaseLabel = isset($body['phase_label']) ? (string)$body['phase_label'] : null;
            TrainingService::setActivePhase($id, $phaseLabel, (int)$user['id']);
            Response::success(null, $phaseLabel ? "เปิดแสดงเฉพาะ {$phaseLabel} บนแผนที่สดแล้ว" : 'แสดงทุกห้วงที่กำลังฝึกแล้ว');
        } elseif ($action === 'update_member_phase') {
            AuthMiddleware::requirePermission('SESSION_ASSIGN');
            $id = (int)($body['id'] ?? 0);
            $userId = (int)($body['user_id'] ?? 0);
            $phaseLabel = array_key_exists('phase_label', $body) ? (string)($body['phase_label'] ?? '') : null;
            $status = isset($body['participation_status']) ? (string)$body['participation_status'] : null;
            TrainingService::updateMemberPhaseStatus($id, $userId, $phaseLabel, $status, (int)$user['id']);
            Response::success(null, 'อัปเดตห้วง/สถานะกำลังพลเรียบร้อยแล้ว');
        } elseif ($action === 'complete_phase') {
            AuthMiddleware::requirePermission('SESSION_MANAGE');
            $id = (int)($body['id'] ?? 0);
            $phaseLabel = (string)($body['phase_label'] ?? '');
            $cnt = TrainingService::completePhase($id, $phaseLabel, (int)$user['id']);
            Response::success(['completed' => $cnt], "ปิดการฝึก {$phaseLabel} เรียบร้อย ({$cnt} นาย)");
        } elseif ($action === 'remove_member') {
            AuthMiddleware::requirePermission('SESSION_ASSIGN');
            $id = (int)($body['id'] ?? 0);
            $userId = (int)($body['user_id'] ?? 0);
            TrainingService::removeMember($id, $userId, (int)$user['id']);
            Response::success(null, 'นำกำลังพลออกจากรอบการฝึกเรียบร้อยแล้ว');
        } elseif ($action === 'delete') {
            $id = (int)($body['id'] ?? 0);
            TrainingService::deleteSession($id, (int)$user['id']);
            Response::success(null, 'ลบรอบการฝึกสำเร็จ');
        } else {
            Response::error('คำสั่งไม่ถูกต้อง', 400);
        }
    } else {
        Response::error('Method not allowed', 405);
    }
} catch (\Throwable $e) {
    Response::error($e->getMessage(), 400);
}
