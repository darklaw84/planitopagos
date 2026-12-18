-- =============================================================
-- MIGRACIÓN v5
-- Permite que un pago no tenga suscripción asociada
-- (necesario para los pagos únicos / facturas puntuales).
-- =============================================================
-- Selecciona tu base de datos en phpMyAdmin antes de ejecutar (antes: USE gestion_pagos;)

ALTER TABLE pagos MODIFY COLUMN suscripcion_id INT NULL;
