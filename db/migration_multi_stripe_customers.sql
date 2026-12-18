-- MIGRACIÓN: varios Stripe Customers por cliente + objetos Stripe sin asignar
-- Ejecutar UNA VEZ sobre la BD actual. Hacer backup antes.

START TRANSACTION;

CREATE TABLE IF NOT EXISTS cliente_stripe_customers (
    id INT NOT NULL AUTO_INCREMENT,
    cliente_id INT NOT NULL,
    stripe_customer_id VARCHAR(100) NOT NULL,
    email_stripe VARCHAR(190) DEFAULT NULL,
    nombre_stripe VARCHAR(190) DEFAULT NULL,
    es_principal TINYINT(1) NOT NULL DEFAULT 0,
    fecha_asignacion TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_cliente_stripe_customer (cliente_id, stripe_customer_id),
    UNIQUE KEY uq_stripe_customer (stripe_customer_id),
    KEY idx_csc_cliente (cliente_id),
    CONSTRAINT fk_csc_cliente FOREIGN KEY (cliente_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Migrar las vinculaciones antiguas sin perderlas.
INSERT IGNORE INTO cliente_stripe_customers (cliente_id, stripe_customer_id, es_principal)
SELECT id, stripe_customer_id, 1
FROM usuarios
WHERE rol = 'cliente' AND stripe_customer_id IS NOT NULL AND stripe_customer_id <> '';

-- Quitar FKs actuales para poder hacer cliente/suscripción opcionales.
ALTER TABLE pagos DROP FOREIGN KEY pagos_ibfk_1;
ALTER TABLE pagos DROP FOREIGN KEY pagos_ibfk_2;
ALTER TABLE suscripciones DROP FOREIGN KEY suscripciones_ibfk_1;

ALTER TABLE pagos
    MODIFY suscripcion_id INT NULL,
    MODIFY cliente_id INT NULL,
    ADD COLUMN stripe_customer_id VARCHAR(100) NULL AFTER cliente_id,
    MODIFY estado ENUM('pendiente','pagado','fallido','reembolsado','vencido','cancelado') DEFAULT 'pendiente',
    ADD KEY idx_pagos_stripe_customer (stripe_customer_id);

ALTER TABLE suscripciones
    MODIFY cliente_id INT NULL,
    ADD COLUMN stripe_customer_id VARCHAR(100) NULL AFTER cliente_id,
    ADD KEY idx_suscripciones_stripe_customer (stripe_customer_id);

-- Rellenar el customer de registros históricos usando la vinculación principal antigua.
UPDATE pagos p
JOIN usuarios u ON u.id = p.cliente_id
SET p.stripe_customer_id = u.stripe_customer_id
WHERE p.stripe_customer_id IS NULL AND u.stripe_customer_id IS NOT NULL AND u.stripe_customer_id <> '';

UPDATE suscripciones s
JOIN usuarios u ON u.id = s.cliente_id
SET s.stripe_customer_id = u.stripe_customer_id
WHERE s.stripe_customer_id IS NULL AND u.stripe_customer_id IS NOT NULL AND u.stripe_customer_id <> '';

ALTER TABLE pagos
    ADD CONSTRAINT pagos_ibfk_1 FOREIGN KEY (suscripcion_id) REFERENCES suscripciones(id) ON DELETE SET NULL,
    ADD CONSTRAINT pagos_ibfk_2 FOREIGN KEY (cliente_id) REFERENCES usuarios(id) ON DELETE SET NULL;

ALTER TABLE suscripciones
    ADD CONSTRAINT suscripciones_ibfk_1 FOREIGN KEY (cliente_id) REFERENCES usuarios(id) ON DELETE SET NULL;

COMMIT;
