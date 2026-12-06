BEGIN;

ALTER TABLE public.service
    ADD COLUMN IF NOT EXISTS image_data text;

ALTER TABLE public.additional_service
    ADD COLUMN IF NOT EXISTS image_data text;

COMMIT;
