<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/response.php';
require_once __DIR__ . '/../config/csrf.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/load_env.php';
require_once __DIR__ . '/../config/mailer.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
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
            jsonResponse(422, ['success' => false, 'message' => 'Please enter a valid email address.']);
        }

        $stmt = $pdo->prepare('SELECT user_id, email FROM users WHERE lower(email) = :email LIMIT 1');
        $stmt->execute(['email' => $email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($user) {
            $token = bin2hex(random_bytes(32));
            $tokenHash = hash('sha256', $token);
            $pdo->beginTransaction();
            $pdo->prepare('DELETE FROM password_reset_tokens WHERE user_id = :user_id')->execute(['user_id' => $user['user_id']]);
            $save = $pdo->prepare("INSERT INTO password_reset_tokens (user_id, token_hash, expires_at) VALUES (:user_id, :token_hash, CURRENT_TIMESTAMP + INTERVAL '1 hour')");
            $save->execute(['user_id' => $user['user_id'], 'token_hash' => $tokenHash]);
            $pdo->commit();

            $baseUrl = rtrim((string) (getenv('APP_BASE_URL') ?: ''), '/');
            if ($baseUrl === '') {
                $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
                $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                if (preg_match('/^[a-zA-Z0-9.-]+(?::[0-9]{1,5})?$/', $host) === 1) {
                    $baseUrl = $scheme . '://' . $host;
                }
            }
            if ($baseUrl === '' || filter_var($baseUrl, FILTER_VALIDATE_URL) === false || !in_array((string) parse_url($baseUrl, PHP_URL_SCHEME), ['http', 'https'], true)) {
                $pdo->prepare('DELETE FROM password_reset_tokens WHERE user_id = :user_id')->execute(['user_id' => $user['user_id']]);
                jsonResponse(500, ['success' => false, 'message' => 'Unable to generate reset link. Please check the application base URL configuration.']);
            }
            $resetUrl = $baseUrl . '/user/forgot-password.php?token=' . rawurlencode($token);
            $subject = 'Reset your Pemon Barbershop password';
            $message = "We received a request to reset your password. Open the following link within one hour:\n\n{$resetUrl}\n\nIf you did not request this, you can safely ignore this email.";
            if (!sendApplicationEmail((string) $user['email'], $subject, $message)) {
                $pdo->prepare('DELETE FROM password_reset_tokens WHERE user_id = :user_id')->execute(['user_id' => $user['user_id']]);
                error_log('Password reset email could not be sent for user ' . (int) $user['user_id']);
                jsonResponse(503, ['success' => false, 'message' => 'Unable to send email. Please check the SMTP configuration and try again.']);
            }
        }
        jsonResponse(200, ['success' => true, 'message' => 'If your email is registered, a password reset link has been sent. Please check your inbox.']);
    }

    if ($action === 'reset') {
        $token = is_string($input['token'] ?? null) ? $input['token'] : '';
        $password = is_string($input['password'] ?? null) ? $input['password'] : '';
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            jsonResponse(422, ['success' => false, 'message' => 'This reset link is invalid or has expired.']);
        }
        if (strlen($password) < 12 || strlen($password) > 72) {
            jsonResponse(422, ['success' => false, 'message' => 'Password must be between 12 and 72 characters.']);
        }
        $pdo->beginTransaction();
        $find = $pdo->prepare('SELECT reset_id, user_id FROM password_reset_tokens WHERE token_hash = :token_hash AND expires_at > CURRENT_TIMESTAMP FOR UPDATE');
        $find->execute(['token_hash' => hash('sha256', $token)]);
        $record = $find->fetch(PDO::FETCH_ASSOC);
        if (!$record) {
            $pdo->rollBack();
            jsonResponse(422, ['success' => false, 'message' => 'This reset link is invalid or has expired.']);
        }
        $update = $pdo->prepare('UPDATE users SET password_hash = :password_hash, updated_at = CURRENT_TIMESTAMP WHERE user_id = :user_id');
        $update->execute(['password_hash' => password_hash($password, PASSWORD_DEFAULT), 'user_id' => $record['user_id']]);
        $remove = $pdo->prepare('DELETE FROM password_reset_tokens WHERE user_id = :user_id');
        $remove->execute(['user_id' => $record['user_id']]);
        $pdo->commit();
        jsonResponse(200, ['success' => true, 'message' => 'Password updated successfully. Please sign in with your new password.', 'redirect' => 'login.php']);
    }

    jsonResponse(400, ['success' => false, 'message' => 'Invalid action.']);
} catch (Throwable $error) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('Password reset error: ' . $error->getMessage());
    if ($error instanceof PDOException && $error->getCode() === '42P01' && str_contains($error->getMessage(), 'password_reset_tokens')) {
        jsonResponse(503, [
            'success' => false,
            'message' => 'Password reset is not ready yet. The administrator needs to apply the database migration first.'
        ]);
    }
    jsonResponse(500, ['success' => false, 'message' => 'Unable to process your request right now.']);
}
