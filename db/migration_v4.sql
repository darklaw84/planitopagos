-- =============================================================
-- MIGRACIÓN v4
-- Guarda el descuento estructurado para poder calcular el monto neto
-- de las suscripciones con cupón aplicado.
-- =============================================================
-- Selecciona tu base de datos en phpMyAdmin antes de ejecutar (antes: USE gestion_pagos;)

ALTER TABLE suscripciones
    ADD COLUMN descuento_porcentaje DECIMAL(5,2) NULL AFTER descuento,
    ADD COLUMN descuento_monto DECIMAL(10,2) NULL AFTER descuento_porcentaje;
