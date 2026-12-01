<?php
declare(strict_types=1);

require_once __DIR__ . '/load_env.php';

function getAppEnvValue(string $key): string
{
    $value = getenv($key);
    if ($value === false || $value === '') {
        $value = $_ENV[$key] ?? $_SERVER[$key] ?? '';
    }

    return is_string($value) ? trim($value) : '';
}

function isLocalHostname(string $host): bool
{
    $normalized = strtolower(trim($host, '[]'));
    return in_array($normalized, ['localhost', '127.0.0.1', '::1'], true);
}

function getRequestHostHeader(): string
{
    $candidates = [];
    if (getAppEnvValue('VERCEL') !== '') {
        $candidates[] = $_SERVER['HTTP_X_FORWARDED_HOST'] ?? '';
    }
    $candidates[] = $_SERVER['HTTP_HOST'] ?? '';

    foreach ($candidates as $candidate) {
        if (!is_string($candidate) || trim($candidate) === '') {
            continue;
        }
        $first = trim(explode(',', $candidate)[0]);
        if (preg_match('/^[a-zA-Z0-9.-]+(?::[0-9]{1,5})?$/', $first) === 1) {
            return $first;
        }
    }

    return '';
}

function isDeployedEnvironment(): bool
{
    $vercel = getAppEnvValue('VERCEL');
    $vercelEnv = strtolower(getAppEnvValue('VERCEL_ENV'));
    $render = getAppEnvValue('RENDER');

    if ($vercel !== '' && $vercelEnv !== 'development') {
        return true;
    }

    if ($vercelEnv === 'production' || $vercelEnv === 'preview') {
        return true;
    }

    if ($render !== '') {
        return true;
    }

    $requestHost = getRequestHostHeader();
    if ($requestHost !== '') {
        $hostOnly = parse_url('http://' . $requestHost, PHP_URL_HOST);
        if (is_string($hostOnly) && $hostOnly !== '' && !isLocalHostname($hostOnly)) {
            return true;
        }
    }

    return false;
}

function isHttpsRequest(): bool
{
    $forwardedProto = strtolower(trim(explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))[0]));
    if ($forwardedProto === 'https') {
        return true;
    }

    $https = strtolower((string) ($_SERVER['HTTPS'] ?? ''));
    return $https !== '' && $https !== 'off';
}

function normalizeAppBaseUrl(string $rawUrl): ?string
{
    $url = rtrim(trim($rawUrl), '/');
    if ($url === '' || filter_var($url, FILTER_VALIDATE_URL) === false) {
        return null;
    }

    $parts = parse_url($url);
    if (!is_array($parts)) {
        return null;
    }

    $scheme = strtolower((string) ($parts['scheme'] ?? ''));
    $host = (string) ($parts['host'] ?? '');
    if (
        !in_array($scheme, ['http', 'https'], true) ||
        $host === '' ||
        !empty($parts['user']) ||
        !empty($parts['pass']) ||
        !empty($parts['query']) ||
        !empty($parts['fragment'])
    ) {
        return null;
    }

    if (!isLocalHostname($host) && $scheme !== 'https') {
        return null;
    }

    return $url;
}

/**
 * Resolve the application base URL without a trailing slash.
 *
 * Priority:
 * 1. APP_URL environment variable.
 * 2. APP_BASE_URL environment variable (legacy fallback).
 * 3. Vercel automatic deployment URL variables (VERCEL_PROJECT_PRODUCTION_URL / VERCEL_URL).
 * 4. Request host (respecting reverse-proxy HTTPS headers).
 * 5. Local development default (http://localhost:8080) when not in a deployed environment.
 *
 * Localhost URLs are never returned in deployed environments.
 */
function resolveAppBaseUrl(): ?string
{
    $deployed = isDeployedEnvironment();

    foreach (['APP_URL', 'APP_BASE_URL'] as $envKey) {
        $raw = getAppEnvValue($envKey);
        if ($raw === '') {
            continue;
        }

        $normalized = normalizeAppBaseUrl($raw);
        if ($normalized === null) {
            error_log("Invalid {$envKey} value configured.");
            continue;
        }

        $host = (string) parse_url($normalized, PHP_URL_HOST);
        if ($deployed && isLocalHostname($host)) {
            error_log("Ignoring localhost {$envKey} in deployed environment.");
            continue;
        }

        return $normalized;
    }

    $vercelEnv = strtolower(getAppEnvValue('VERCEL_ENV'));
    $vercelHostCandidates = $vercelEnv === 'production'
        ? ['VERCEL_PROJECT_PRODUCTION_URL', 'VERCEL_URL']
        : ['VERCEL_URL', 'VERCEL_PROJECT_PRODUCTION_URL'];

    foreach ($vercelHostCandidates as $vercelKey) {
        $vercelHost = getAppEnvValue($vercelKey);
        if ($vercelHost === '') {
            continue;
        }

        $candidate = (str_starts_with($vercelHost, 'http://') || str_starts_with($vercelHost, 'https://'))
            ? $vercelHost
            : 'https://' . $vercelHost;

        $normalized = normalizeAppBaseUrl($candidate);
        if ($normalized !== null) {
            $host = (string) parse_url($normalized, PHP_URL_HOST);
            if (!$deployed || !isLocalHostname($host)) {
                return $normalized;
            }
        }
    }

    $requestHost = getRequestHostHeader();
    if ($requestHost !== '') {
        $hostOnly = (string) parse_url('http://' . $requestHost, PHP_URL_HOST);
        if ($hostOnly !== '' && (!$deployed || !isLocalHostname($hostOnly))) {
            $scheme = isLocalHostname($hostOnly)
                ? (isHttpsRequest() ? 'https' : 'http')
                : 'https';
            $normalized = normalizeAppBaseUrl($scheme . '://' . $requestHost);
            if ($normalized !== null) {
                return $normalized;
            }
        }
    }

    if (!$deployed) {
        return 'http://localhost:8080';
    }

    return null;
}
