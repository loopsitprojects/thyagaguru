<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(405, ['message' => 'Method not allowed.']);
}

$body = getJsonBody();
$id = trim((string)($body['id'] ?? ''));
$registrationId = trim((string)($body['registrationId'] ?? ''));
$name = trim((string)($body['name'] ?? ''));
$giftGiver = trim((string)($body['giftGiver'] ?? ''));
$previousGift = trim((string)($body['previousGift'] ?? ''));

if ($id === '' || strlen($id) > 36 || $registrationId === '' || strlen($registrationId) > 36) {
    jsonResponse(400, ['message' => 'Invalid request identifier.']);
}

if ($name === '' || mb_strlen($name) > 15 || $giftGiver === '' || mb_strlen($giftGiver) > 15 || $previousGift === '' || mb_strlen($previousGift) > 20) {
    jsonResponse(400, ['message' => 'Please fill in all fields within the character limits.']);
}

try {
    $pdo = getDb();

    // Ensure gift_giver column exists
    $colCheck = $pdo->query("SHOW COLUMNS FROM video_requests LIKE 'gift_giver'")->fetch();
    if (!$colCheck) {
        $pdo->exec("ALTER TABLE video_requests ADD COLUMN gift_giver VARCHAR(15) NULL AFTER visitor_name");
    }

    $checkStmt = $pdo->prepare('SELECT id FROM registrations WHERE id = :id LIMIT 1');
    $checkStmt->execute([':id' => $registrationId]);
    if (!$checkStmt->fetch()) {
        jsonResponse(404, ['message' => 'Registration not found.']);
    }

    $reference = $id;
    $stmt = $pdo->prepare(
        'INSERT INTO video_requests (id, registration_id, reference_code, visitor_name, gift_giver, previous_gift)
         VALUES (:id, :registration_id, :reference_code, :visitor_name, :gift_giver, :previous_gift)
         ON DUPLICATE KEY UPDATE
           visitor_name = VALUES(visitor_name),
           gift_giver = VALUES(gift_giver),
           previous_gift = VALUES(previous_gift)'
    );
    $stmt->execute([
        ':id' => $id,
        ':registration_id' => $registrationId,
        ':reference_code' => $reference,
        ':visitor_name' => $name,
        ':gift_giver' => $giftGiver,
        ':previous_gift' => $previousGift,
    ]);

    jsonResponse(200, [
        'ok' => true,
        'reference' => $reference,
    ]);
} catch (Throwable $e) {
    jsonResponse(500, ['message' => 'We couldn’t save your request. Try again.']);
}
