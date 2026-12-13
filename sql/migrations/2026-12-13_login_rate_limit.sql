-- Login rate-limiting table to mitigate brute-force login attempts.
CREATE TABLE IF NOT EXISTS public.login_rate_limit (
    rate_key CHAR(64) PRIMARY KEY,
    attempt_count INTEGER NOT NULL DEFAULT 0,
    window_expires_at TIMESTAMPTZ NOT NULL,
    locked_until TIMESTAMPTZ NULL,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS idx_login_rate_limit_window_expires
    ON public.login_rate_limit (window_expires_at);
