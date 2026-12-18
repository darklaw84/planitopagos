-- =============================================================
-- MIGRACIÓN v3
-- Añade soporte para numeración correlativa de facturas propia.
-- Ejecutar en phpMyAdmin si ya tenías la BD del sistema instalada.
-- =============================================================
-- Selecciona tu base de datos en phpMyAdmin antes de ejecutar (antes: USE gestion_pagos;)

-- Próximo número de factura a usar (se irá auto-incrementando)
INSERT INTO configuracion (clave, valor) VALUES ('factura_proximo_numero', '1')
ON DUPLICATE KEY UPDATE clave = clave;

-- Nº de dígitos para el padding del número (ej. 4 → 0001, 0002...)
INSERT INTO configuracion (clave, valor) VALUES ('factura_digitos', '4')
ON DUPLICATE KEY UPDATE clave = clave;
