ALTER TABLE public.additional_service
    ADD COLUMN IF NOT EXISTS status public.service_status NOT NULL DEFAULT 'active';

CREATE INDEX IF NOT EXISTS idx_additional_service_service_status
    ON public.additional_service (service_id, status);
