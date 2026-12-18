-- ============================================
-- BASE DE DATOS: gestion_pagos
-- ============================================
-- Ejecutar este script desde phpMyAdmin (XAMPP)
-- ============================================

CREATE DATABASE IF NOT EXISTS gestion_pagos
    DEFAULT CHARACTER SET utf8mb4
    DEFAULT COLLATE utf8mb4_unicode_ci;

USE gestion_pagos;

-- --------------------------------------------
-- Tabla: usuarios (admin y clientes)
-- --------------------------------------------
CREATE TABLE IF NOT EXISTS usuarios (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    nombre VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL,
    telefono VARCHAR(20),
    direccion VARCHAR(255),
    cif_nif VARCHAR(20),
    rol ENUM('admin', 'cliente') NOT NULL DEFAULT 'cliente',
    stripe_customer_id VARCHAR(100) DEFAULT NULL,
    activo TINYINT(1) DEFAULT 1,
    fecha_creacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    fecha_actualizacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------
-- Tabla: suscripciones
-- --------------------------------------------
CREATE TABLE IF NOT EXISTS suscripciones (
    id INT AUTO_INCREMENT PRIMARY KEY,
    cliente_id INT NOT NULL,
    nombre VARCHAR(150) NOT NULL,
    descripcion TEXT,
    monto DECIMAL(10,2) NOT NULL,
    descuento VARCHAR(255) DEFAULT NULL,
    descuento_porcentaje DECIMAL(5,2) DEFAULT NULL,
    descuento_monto DECIMAL(10,2) DEFAULT NULL,
    moneda VARCHAR(3) DEFAULT 'EUR',
    intervalo VARCHAR(10) NOT NULL DEFAULT 'month',
    intervalo_count INT DEFAULT 1,
    stripe_product_id VARCHAR(100) DEFAULT NULL,
    stripe_price_id VARCHAR(100) DEFAULT NULL,
    stripe_subscription_id VARCHAR(100) DEFAULT NULL,
    stripe_payment_link VARCHAR(500) DEFAULT NULL,
    estado ENUM('pendiente','activa','cancelada','pausada','incomplete') DEFAULT 'pendiente',
    fecha_inicio DATE DEFAULT NULL,
    fecha_proximo_pago DATE DEFAULT NULL,
    fecha_cancelacion DATETIME DEFAULT NULL,
    fecha_creacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (cliente_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------
-- Tabla: pagos
-- --------------------------------------------
CREATE TABLE IF NOT EXISTS pagos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    suscripcion_id INT NULL,
    cliente_id INT NOT NULL,
    stripe_invoice_id VARCHAR(100) DEFAULT NULL,
    stripe_payment_intent_id VARCHAR(100) DEFAULT NULL,
    stripe_charge_id VARCHAR(100) DEFAULT NULL,
    numero_factura VARCHAR(50) DEFAULT NULL,
    monto DECIMAL(10,2) NOT NULL,
    moneda VARCHAR(3) DEFAULT 'EUR',
    estado ENUM('pendiente','pagado','fallido','reembolsado','vencido','cancelado') DEFAULT 'pendiente',
    fecha_pago DATETIME DEFAULT NULL,
    fecha_vencimiento DATETIME DEFAULT NULL,
    hosted_invoice_url VARCHAR(500) DEFAULT NULL,
    invoice_pdf_url VARCHAR(500) DEFAULT NULL,
    descripcion VARCHAR(255) DEFAULT NULL,
    fecha_creacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (suscripcion_id) REFERENCES suscripciones(id) ON DELETE SET NULL,
    FOREIGN KEY (cliente_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------
-- Tabla: configuracion (Stripe + datos empresa)
-- --------------------------------------------
CREATE TABLE IF NOT EXISTS configuracion (
    id INT AUTO_INCREMENT PRIMARY KEY,
    clave VARCHAR(60) UNIQUE NOT NULL,
    valor TEXT,
    fecha_actualizacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------
-- Tabla: log de actividad (auditoría)
-- --------------------------------------------
CREATE TABLE IF NOT EXISTS log_actividad (
    id INT AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT DEFAULT NULL,
    accion VARCHAR(100) NOT NULL,
    descripcion TEXT,
    ip VARCHAR(45),
    fecha TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================
-- DATOS INICIALES
-- ============================================

-- Usuario administrador por defecto
-- Usuario: admin   Contraseña: admin123
--
-- ⚠️  IMPORTANTE: Si no puedes acceder con admin/admin123 después de importar
-- este SQL, visita una vez en el navegador:
--    php tools/reset_admin.php admin --crear   (desde la línea de comandos)
-- Ese script regenera el hash bcrypt usando tu propio PHP (compatible al 100%)
-- y restablece la contraseña a admin123. Bórralo después de usarlo.
--
-- El hash de abajo es generado con PHP password_hash('admin123', PASSWORD_BCRYPT).
INSERT INTO usuarios (username, password, nombre, email, rol)
VALUES ('admin',
        '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
        'Administrador',
        'admin@miempresa.com',
        'admin')
ON DUPLICATE KEY UPDATE id=id;

-- Configuración inicial
INSERT INTO configuracion (clave, valor) VALUES
('stripe_secret_key', ''),
('stripe_publishable_key', ''),
('stripe_webhook_secret', ''),
('stripe_mode', 'test'),
('empresa_nombre', 'Mi Empresa'),
('empresa_cif', ''),
('empresa_direccion', ''),
('empresa_ciudad', ''),
('empresa_cp', ''),
('empresa_telefono', ''),
('empresa_email', ''),
('empresa_web', ''),
('factura_prefijo', 'FAC-'),
('factura_iva', '21'),
('factura_proximo_numero', '1'),
('factura_digitos', '4')
ON DUPLICATE KEY UPDATE clave=clave;
