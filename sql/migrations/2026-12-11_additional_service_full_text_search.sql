BEGIN;

-- Add language-neutral ('simple') full-text search GIN index for additional services
-- to complement sql/migrations/2026-11-24_postgres_full_text_search.sql.
CREATE INDEX IF NOT EXISTS idx_additional_service_name_fts
    ON public.additional_service USING GIN (
        to_tsvector('simple', COALESCE(additional_service_name, ''))
    );

COMMIT;
