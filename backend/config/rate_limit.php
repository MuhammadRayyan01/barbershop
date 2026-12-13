<?php
declare(strict_types=1);

require_once __DIR__ . '/app_url.php';

const LOGIN_RATE_LIMIT_MAX_ATTEMPTS = 5;
const LOGIN_RATE_LIMIT_WINDOW_SECONDS = 900; // 15 minutes

function getLoginRateLimitClientIp(): string
{
    if (isDeployedEnvironment() && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $parts = explode(',', (string) $_SERVER['HTTP_X_FORWARDED_FOR']);
        $candidate = trim($parts[0]);
        if (filter_var($candidate, FILTER_VALIDATE_IP) !== false) {
            return $candidate;
        }
    }

    $remote = trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
    if ($remote !== '' && filter_var($remote, FILTER_VALIDATE_IP) !== false) {
        return $remote;
    }

    return 'unknown';
}

function buildLoginRateLimitKey(string $scope, string $identifier): string
{
    $normalizedScope = strtolower(trim($scope));
    $normalizedIdentifier = strtolower(trim($identifier));
    $ip = getLoginRateLimitClientIp();

    return hash('sha256', $normalizedScope . '|' . $ip . '|' . $normalizedIdentifier);
}

function ensureLoginRateLimitTable(PDO $pdo): void
{
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS login_rate_limit (
            rate_key CHAR(64) PRIMARY KEY,
            attempt_count INTEGER NOT NULL DEFAULT 0,
            window_expires_at TIMESTAMPTZ NOT NULL,
            locked_until TIMESTAMPTZ NULL,
            updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
         )'
    );
    $pdo->exec(
        'CREATE INDEX IF NOT EXISTS idx_login_rate_limit_window_expires
         ON login_rate_limit (window_expires_at)'
    );
}

function runLoginRateLimitQuery(PDO $pdo, string $sql, array $params = []): PDOStatement
{
    static $tableEnsured = false;

    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    } catch (PDOException $e) {
        if ($tableEnsured || $e->getCode() !== '42P01') {
            throw $e;
        }
        $tableEnsured = true;
        ensureLoginRateLimitTable($pdo);

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }
}

/**
 * Check whether the current login attempt is allowed.
 *
 * @return array{allowed: bool, retry_after: int, attempts: int}
 */
function checkLoginRateLimit(PDO $pdo, string $scope, string $identifier): array
{
    $key = buildLoginRateLimitKey($scope, $identifier);

    try {
        $stmt = runLoginRateLimitQuery(
            $pdo,
            'SELECT
                attempt_count,
                EXTRACT(EPOCH FROM (locked_until - NOW())) AS lock_remaining_seconds
             FROM login_rate_limit
             WHERE rate_key = :rate_key
             LIMIT 1',
            ['rate_key' => $key]
        );
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            return ['allowed' => true, 'retry_after' => 0, 'attempts' => 0];
        }

        $lockRemaining = $row['lock_remaining_seconds'] !== null
            ? (int) ceil((float) $row['lock_remaining_seconds'])
            : 0;

        if ($lockRemaining > 0) {
            return [
                'allowed' => false,
                'retry_after' => $lockRemaining,
                'attempts' => (int) $row['attempt_count'],
            ];
        }

        return [
            'allowed' => true,
            'retry_after' => 0,
            'attempts' => (int) $row['attempt_count'],
        ];
    } catch (Throwable $e) {
        error_log('Login rate limit check error: ' . $e->getMessage());
        return ['allowed' => true, 'retry_after' => 0, 'attempts' => 0];
    }
}

/**
 * Record a failed login attempt and lock after LOGIN_RATE_LIMIT_MAX_ATTEMPTS failures.
 *
 * @return array{attempts: int, remaining: int, locked: bool, retry_after: int}
 */
function recordFailedLoginAttempt(PDO $pdo, string $scope, string $identifier): array
{
    $key = buildLoginRateLimitKey($scope, $identifier);

    try {
        $stmt = runLoginRateLimitQuery(
            $pdo,
            "INSERT INTO login_rate_limit (
                rate_key,
                attempt_count,
                window_expires_at,
                locked_until,
                updated_at
             ) VALUES (
                :rate_key,
                1,
                NOW() + make_interval(secs => :window_seconds),
                CASE WHEN 1 >= :max_attempts THEN NOW() + make_interval(secs => :lock_seconds) ELSE NULL END,
                NOW()
             )
             ON CONFLICT (rate_key) DO UPDATE SET
                attempt_count = CASE
                    WHEN login_rate_limit.window_expires_at <= NOW()
                         AND (login_rate_limit.locked_until IS NULL OR login_rate_limit.locked_until <= NOW())
                    THEN 1
                    ELSE login_rate_limit.attempt_count + 1
                END,
                window_expires_at = CASE
                    WHEN login_rate_limit.window_expires_at <= NOW()
                         AND (login_rate_limit.locked_until IS NULL OR login_rate_limit.locked_until <= NOW())
                    THEN NOW() + make_interval(secs => :window_seconds_update)
                    ELSE login_rate_limit.window_expires_at
                END,
                locked_until = CASE
                    WHEN (
                        CASE
                            WHEN login_rate_limit.window_expires_at <= NOW()
                                 AND (login_rate_limit.locked_until IS NULL OR login_rate_limit.locked_until <= NOW())
                            THEN 1
                            ELSE login_rate_limit.attempt_count + 1
                        END
                    ) >= :max_attempts_update
                    THEN NOW() + make_interval(secs => :lock_seconds_update)
                    ELSE NULL
                END,
                updated_at = NOW()
             RETURNING
                attempt_count,
                EXTRACT(EPOCH FROM (locked_until - NOW())) AS lock_remaining_seconds",
            [
                'rate_key' => $key,
                'window_seconds' => LOGIN_RATE_LIMIT_WINDOW_SECONDS,
                'max_attempts' => LOGIN_RATE_LIMIT_MAX_ATTEMPTS,
                'lock_seconds' => LOGIN_RATE_LIMIT_WINDOW_SECONDS,
                'window_seconds_update' => LOGIN_RATE_LIMIT_WINDOW_SECONDS,
                'max_attempts_update' => LOGIN_RATE_LIMIT_MAX_ATTEMPTS,
                'lock_seconds_update' => LOGIN_RATE_LIMIT_WINDOW_SECONDS,
            ]
        );

        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $attempts = (int) ($row['attempt_count'] ?? 1);
        $lockRemaining = isset($row['lock_remaining_seconds']) && $row['lock_remaining_seconds'] !== null
            ? max(0, (int) ceil((float) $row['lock_remaining_seconds']))
            : 0;

        // Periodically remove expired rate-limit entries.
        if (random_int(1, 50) === 1) {
            runLoginRateLimitQuery(
                $pdo,
                'DELETE FROM login_rate_limit
                 WHERE window_expires_at <= NOW()
                   AND (locked_until IS NULL OR locked_until <= NOW())'
            );
        }

        return [
            'attempts' => $attempts,
            'remaining' => max(0, LOGIN_RATE_LIMIT_MAX_ATTEMPTS - $attempts),
            'locked' => $lockRemaining > 0,
            'retry_after' => $lockRemaining,
        ];
    } catch (Throwable $e) {
        error_log('Login rate limit record error: ' . $e->getMessage());
        return [
            'attempts' => 0,
            'remaining' => LOGIN_RATE_LIMIT_MAX_ATTEMPTS,
            'locked' => false,
            'retry_after' => 0,
        ];
    }
}

function clearLoginRateLimit(PDO $pdo, string $scope, string $identifier): void
{
    $key = buildLoginRateLimitKey($scope, $identifier);

    try {
        runLoginRateLimitQuery(
            $pdo,
            'DELETE FROM login_rate_limit WHERE rate_key = :rate_key',
            ['rate_key' => $key]
        );
    } catch (Throwable $e) {
        error_log('Login rate limit clear error: ' . $e->getMessage());
    }
}

function formatRateLimitWaitMessage(int $retryAfterSeconds): string
{
    $minutes = max(1, (int) ceil($retryAfterSeconds / 60));
    return "Terlalu banyak percobaan login gagal. Coba lagi dalam {$minutes} menit.";
}
