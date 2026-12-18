-- =============================================================
-- MIGRACIÓN v2
-- Ejecutar en phpMyAdmin si ya tenías la BD del sistema instalada
-- =============================================================
-- Selecciona tu base de datos en phpMyAdmin antes de ejecutar (antes: USE gestion_pagos;)

-- Añade columna para registrar cupones / descuentos aplicados a la suscripción.
-- Texto descriptivo. Ej: "PROMO20 (-20%)" o "Cupón -5€"
ALTER TABLE suscripciones
ADD COLUMN IF NOT EXISTS descuento VARCHAR(255) NULL AFTER monto;

-- (Algunas versiones de MySQL no soportan IF NOT EXISTS en ALTER COLUMN;
--  si te da error en la línea anterior, ejecuta directamente esta:)
-- ALTER TABLE suscripciones ADD COLUMN descuento VARCHAR(255) NULL AFTER monto;
