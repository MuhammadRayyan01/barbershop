BEGIN;

UPDATE public.service
SET duration_minutes = 60
WHERE duration_minutes > 60;

UPDATE public.service
SET duration_minutes = 15
WHERE duration_minutes < 15;

ALTER TABLE public.service
    DROP CONSTRAINT IF EXISTS check_service_duration_minutes,
    DROP CONSTRAINT IF EXISTS service_duration_minutes_range;

ALTER TABLE public.service
    ADD CONSTRAINT check_service_duration_minutes
    CHECK (duration_minutes BETWEEN 15 AND 60);

COMMIT;
