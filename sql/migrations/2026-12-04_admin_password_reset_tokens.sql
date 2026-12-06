CREATE TABLE IF NOT EXISTS admin_password_reset_tokens (
    reset_id BIGSERIAL PRIMARY KEY,
    admin_id INTEGER NOT NULL REFERENCES admin(admin_id) ON DELETE CASCADE,
    token_hash CHAR(64) NOT NULL UNIQUE,
    expires_at TIMESTAMPTZ NOT NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_admin_password_reset_tokens_admin_id
    ON admin_password_reset_tokens (admin_id);
