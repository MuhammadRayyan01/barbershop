BEGIN;

ALTER TABLE public.users
    ADD COLUMN IF NOT EXISTS dashboard_tour_completed boolean NOT NULL DEFAULT false,
    ADD COLUMN IF NOT EXISTS dashboard_tour_completed_at timestamp without time zone;

COMMIT;
