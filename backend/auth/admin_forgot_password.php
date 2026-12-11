<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/response.php';
require_once __DIR__ . '/../config/csrf.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/load_env.php';
require_once __DIR__ . '/../config/app_url.php';
require_once __DIR__ . '/../config/mailer.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    jsonResponse(405, ['success' => false, 'message' => 'Method not allowed.']);
}

requireValidCsrfToken();
$input = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($input)) {
    jsonResponse(400, ['success' => false, 'message' => 'Invalid request body.']);
}
$action = $input['action'] ?? '';

try {
    if ($action === 'request') {
        $email = strtolower(trim(is_string($input['email'] ?? null) ? $input['email'] : ''));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
            jsonResponse(422, ['success' => false, 'message' => 'Masukkan alamat email yang valid.']);
        }

        $stmt = $pdo->prepare('SELECT admin_id, email FROM admin WHERE lower(email) = :email LIMIT 1');
        $stmt->execute(['email' => $email]);
        $admin = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($admin) {
            $token = bin2hex(random_bytes(32));
            $tokenHash = hash('sha256', $token);
            $pdo->beginTransaction();
            $pdo->prepare('DELETE FROM admin_password_reset_tokens WHERE admin_id = :admin_id')
                ->execute(['admin_id' => $admin['admin_id']]);
            $save = $pdo->prepare(
                "INSERT INTO admin_password_reset_tokens (admin_id, token_hash, expires_at)
                 VALUES (:admin_id, :token_hash, CURRENT_TIMESTAMP + INTERVAL '1 hour')"
            );
            $save->execute(['admin_id' => $admin['admin_id'], 'token_hash' => $tokenHash]);
            $pdo->commit();

            $baseUrl = resolveAppBaseUrl();
            if ($baseUrl === null) {
                $pdo->prepare('DELETE FROM admin_password_reset_tokens WHERE admin_id = :admin_id')
                    ->execute(['admin_id' => $admin['admin_id']]);
                jsonResponse(500, ['success' => false, 'message' => 'Tautan reset belum dapat dibuat. Periksa konfigurasi alamat aplikasi.']);
            }

            $resetUrl = $baseUrl . '/admin/forgot-password.php?token=' . rawurlencode($token);
            $subject = 'Atur ulang kata sandi admin Pemon Barbershop';
            $message = "Kami menerima permintaan untuk mengatur ulang kata sandi akun admin Anda. Buka tautan berikut dalam satu jam:\n\n{$resetUrl}\n\nJika Anda tidak meminta ini, abaikan email ini.";
            if (!sendApplicationEmail((string) $admin['email'], $subject, $message)) {
                $pdo->prepare('DELETE FROM admin_password_reset_tokens WHERE admin_id = :admin_id')
                    ->execute(['admin_id' => $admin['admin_id']]);
                error_log('Admin password reset email could not be sent for admin ' . (int) $admin['admin_id']);
                jsonResponse(503, ['success' => false, 'message' => 'Email belum dapat dikirim. Periksa konfigurasi SMTP lalu coba lagi.']);
            }
        }

        jsonResponse(200, [
            'success' => true,
            'message' => 'Jika email terdaftar sebagai admin, tautan pengaturan ulang akan dikirim. Periksa kotak masuk Anda.'
        ]);
    }

    if ($action === 'reset') {
        $token = is_string($input['token'] ?? null) ? $input['token'] : '';
        $password = is_string($input['password'] ?? null) ? $input['password'] : '';
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            jsonResponse(422, ['success' => false, 'message' => 'Tautan pengaturan ulang tidak valid atau sudah kedaluwarsa.']);
        }
        if (strlen($password) < 12 || strlen($password) > 72) {
            jsonResponse(422, ['success' => false, 'message' => 'Kata sandi harus terdiri dari 12 sampai 72 karakter.']);
        }

        $pdo->beginTransaction();
        $find = $pdo->prepare(
            'SELECT reset_id, admin_id
             FROM admin_password_reset_tokens
             WHERE token_hash = :token_hash
               AND expires_at > CURRENT_TIMESTAMP
             FOR UPDATE'
        );
        $find->execute(['token_hash' => hash('sha256', $token)]);
        $record = $find->fetch(PDO::FETCH_ASSOC);
        if (!$record) {
            $pdo->rollBack();
            jsonResponse(422, ['success' => false, 'message' => 'Tautan pengaturan ulang tidak valid atau sudah kedaluwarsa.']);
        }

        $update = $pdo->prepare(
            'UPDATE admin
             SET password_hash = :password_hash,
                 updated_at = CURRENT_TIMESTAMP
             WHERE admin_id = :admin_id'
        );
        $update->execute([
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'admin_id' => $record['admin_id'],
        ]);

        $pdo->prepare('DELETE FROM admin_password_reset_tokens WHERE admin_id = :admin_id')
            ->execute(['admin_id' => $record['admin_id']]);
        $pdo->commit();

        jsonResponse(200, [
            'success' => true,
            'message' => 'Password admin berhasil diperbarui. Silakan masuk dengan password baru.',
            'redirect' => 'login.php',
        ]);
    }

    jsonResponse(400, ['success' => false, 'message' => 'Invalid action.']);
} catch (Throwable $error) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('Admin password reset error: ' . $error->getMessage());
    if ($error instanceof PDOException && $error->getCode() === '42P01' && str_contains($error->getMessage(), 'admin_password_reset_tokens')) {
        jsonResponse(503, [
            'success' => false,
            'message' => 'Fitur reset password admin belum siap. Terapkan migrasi database admin_password_reset_tokens terlebih dahulu.'
        ]);
    }
    jsonResponse(500, ['success' => false, 'message' => 'Permintaan tidak dapat diproses saat ini.']);
}
