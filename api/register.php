<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(405, ['message' => 'Method not allowed.']);
}

$body = getJsonBody();
$id = trim((string)($body['id'] ?? ''));
$name = trim((string)($body['name'] ?? ''));
$email = trim((string)($body['email'] ?? ''));

if ($id === '' || strlen($id) > 36) {
    jsonResponse(400, ['message' => 'Invalid registration ID.']);
}

if ($name === '' || mb_strlen($name) > 100) {
    jsonResponse(400, ['message' => 'Enter your name to continue.']);
}

if ($email !== '') {
    $isEmail = filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    $isPhone = preg_match('/^[+\d\s().-]{6,30}$/', $email) === 1;
    if ((!$isEmail && !$isPhone) || mb_strlen($email) > 254) {
        jsonResponse(400, ['message' => 'Enter a valid phone number or email address.']);
    }
}

try {
    $pdo = getDb();
    $stmt = $pdo->prepare(
        'INSERT INTO registrations (id, name, email)
         VALUES (:id, :name, :email)
         ON DUPLICATE KEY UPDATE name = VALUES(name), email = VALUES(email)'
    );
    $stmt->execute([
        ':id' => $id,
        ':name' => $name,
        ':email' => $email !== '' ? $email : null,
    ]);

    jsonResponse(200, [
        'ok' => true,
        'id' => $id,
        'name' => $name,
    ]);
} catch (Throwable $e) {
    jsonResponse(500, ['message' => 'We couldn’t save your sign-up. Try again.']);
}
