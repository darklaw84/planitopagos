-- =============================================================
-- MIGRACIÓN v6 — Corrección integración Stripe
-- -------------------------------------------------------------
-- Requiere haber ejecutado antes migration_multi_stripe_customers.sql.
-- Selecciona TU base de datos en phpMyAdmin antes de ejecutarla
-- (no lleva USE para no ejecutarse en una BD equivocada).
-- Ejecutar UNA SOLA VEZ. Haz backup antes.
-- =============================================================

-- 1) Registro de eventos del webhook ya procesados (evita procesar
--    dos veces el mismo evento cuando Stripe lo reenvía).
CREATE TABLE IF NOT EXISTS stripe_eventos (
    event_id    VARCHAR(255) NOT NULL,
    tipo        VARCHAR(100) NOT NULL,
    recibido_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (event_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 2) Vinculación única: todos los Customers guardados en usuarios.stripe_customer_id
--    pasan a la tabla cliente_stripe_customers (los clientes creados después de la
--    migración multi-customer solo estaban en usuarios y el webhook no los encontraba).
INSERT IGNORE INTO cliente_stripe_customers (cliente_id, stripe_customer_id, es_principal)
SELECT u.id, u.stripe_customer_id,
       CASE WHEN EXISTS (SELECT 1 FROM cliente_stripe_customers c2
                         WHERE c2.cliente_id = u.id AND c2.es_principal = 1)
            THEN 0 ELSE 1 END
FROM usuarios u
WHERE u.rol = 'cliente' AND u.stripe_customer_id IS NOT NULL AND u.stripe_customer_id <> '';

-- 3) Reparar pagos y suscripciones que quedaron sin cliente pero cuyo
--    Customer de Stripe sí está asignado.
UPDATE pagos p
JOIN cliente_stripe_customers c ON c.stripe_customer_id = p.stripe_customer_id
SET p.cliente_id = c.cliente_id
WHERE p.cliente_id IS NULL;

UPDATE suscripciones s
JOIN cliente_stripe_customers c ON c.stripe_customer_id = s.stripe_customer_id
SET s.cliente_id = c.cliente_id
WHERE s.cliente_id IS NULL;

-- 4) Índices para las búsquedas del webhook y la sincronización.
ALTER TABLE pagos
    ADD KEY idx_pagos_invoice (stripe_invoice_id),
    ADD KEY idx_pagos_pi (stripe_payment_intent_id),
    ADD KEY idx_pagos_charge (stripe_charge_id);

ALTER TABLE suscripciones
    ADD KEY idx_suscripciones_sub (stripe_subscription_id);

-- 5) Solo si tu tabla suscripciones NO tiene la columna `intervalo`
--    (instalaciones hechas con el schema.sql antiguo), descomenta y ejecuta:
-- ALTER TABLE suscripciones ADD COLUMN intervalo VARCHAR(10) NOT NULL DEFAULT 'month' AFTER moneda;
