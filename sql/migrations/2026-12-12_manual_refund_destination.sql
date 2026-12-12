BEGIN;

-- Store customer bank or e-wallet details for manual refunds so the barbershop
-- knows where to send the money when Midtrans cannot process a gateway refund.
ALTER TABLE public.payment
    ADD COLUMN IF NOT EXISTS refund_destination_channel varchar(60),
    ADD COLUMN IF NOT EXISTS refund_destination_account varchar(100),
    ADD COLUMN IF NOT EXISTS refund_destination_name varchar(120);

COMMIT;
