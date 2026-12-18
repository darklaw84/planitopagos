# Sistema de Gestión de Pagos con Stripe

Plataforma web para gestionar suscripciones y pagos de clientes a través de **Stripe**.
Incluye un panel administrativo y un panel para cada cliente.

---

## 🚀 Características

- **Login** con usuario y contraseña (roles **admin** y **cliente**).
- **Panel admin**: alta de clientes, creación de suscripciones, envío de link de pago, cancelación, reset de contraseñas, sincronización con Stripe, configuración global.
- **Panel cliente**: ver pagos pasados/presentes/futuros con su estado, descargar facturas, ver suscripciones, actualizar perfil y cambiar contraseña.
- **Integración Stripe** vía cURL directo (sin necesidad de Composer).
- **Webhook** para actualización automática de estados de pago.
- **Generación de facturas** (HTML imprimible + redirección al PDF oficial de Stripe).

---

## 📋 Requisitos

- **XAMPP** (con Apache + MySQL + PHP 7.4 o superior)
- Cuenta en **Stripe** ([dashboard.stripe.com](https://dashboard.stripe.com))
- Navegador moderno

---

## 🛠️ Instalación paso a paso

### 1. Descomprimir en XAMPP

Copia la carpeta completa `sistema_pagos` dentro de `htdocs` de XAMPP:

```
C:\xampp\htdocs\sistema_pagos\
```

### 2. Iniciar XAMPP

Abre el panel de control de XAMPP y arranca:
- **Apache**
- **MySQL**

### 3. Crear la base de datos

1. Entra en phpMyAdmin: <http://localhost/phpmyadmin>
2. En la pestaña **SQL**, abre el archivo `db/schema.sql` y pega su contenido.
3. Ejecuta. Se creará la base de datos `gestion_pagos` con todas sus tablas y el usuario admin por defecto.

> 💡 Alternativa: en phpMyAdmin → pestaña **Importar** → selecciona `db/schema.sql` → **Continuar**.

### 4. Configurar la conexión a la BD (opcional)

Por defecto el sistema asume las credenciales típicas de XAMPP:

- Servidor: `localhost`
- Usuario: `root`
- Contraseña: *(vacía)*
- Base de datos: `gestion_pagos`

Si tu instalación es distinta, edita `config/database.php`.

### 5. Acceder al sistema

Visita en el navegador:

```
http://localhost/sistema_pagos/
```

**Credenciales por defecto del administrador:**

| Usuario | Contraseña |
|---------|------------|
| `admin` | `admin123` |

> ⚠️ Cambia esta contraseña tras el primer login (Configuración o BD).

### 6. Configurar Stripe

1. En el panel admin, ve a **Configuración**.
2. Pestaña **Stripe**: pega tu **Secret Key** (la encuentras en el [dashboard de Stripe](https://dashboard.stripe.com/apikeys)).
   - Usa `sk_test_...` para pruebas o `sk_live_...` para producción.
3. Pulsa **Guardar** y luego **Probar conexión**.
4. Pestaña **Empresa**: rellena los datos fiscales que aparecerán en las facturas.

### 7. (Opcional) Configurar el Webhook de Stripe

Para que los pagos se actualicen automáticamente sin tener que pulsar "Sincronizar":

1. En el dashboard de Stripe → **Developers → Webhooks → Add endpoint**.
2. Endpoint URL: `https://tu-dominio.com/sistema_pagos/stripe/webhook.php`
   - En local necesitas un túnel público (ej. **ngrok** o **Stripe CLI**).
3. Suscríbete a estos eventos:
   - `invoice.payment_succeeded`
   - `invoice.payment_failed`
   - `invoice.finalized`
   - `customer.subscription.created`
   - `customer.subscription.updated`
   - `customer.subscription.deleted`
   - `checkout.session.completed`
4. Copia el **Signing secret** que te da Stripe (`whsec_...`).
5. En tu panel → Configuración → Stripe → pega el secret en el campo correspondiente.

---

## 📖 Uso

### Como administrador

1. **Crear cliente** (`Clientes → Nuevo`): rellena nombre, email, usuario y contraseña. Se crea también el Customer en Stripe automáticamente.
2. **Crear suscripción** (`Suscripciones → Nueva`): asigna a un cliente, define nombre, importe e intervalo. Se generan en Stripe: Product + Price + Payment Link.
3. **Enviar link al cliente**: en la tabla de suscripciones, botón **Compartir**. Puedes copiar el enlace o enviarlo por correo (mailto).
4. **Sincronizar pagos** (`Pagos → Sincronizar con Stripe`): actualiza los pagos manualmente si no usas webhook.
5. **Cancelar suscripción**: botón cancelar en la tabla de suscripciones.

### Como cliente

1. Inicia sesión con el usuario que le proporcionó el administrador.
2. **Dashboard**: resumen de pagos y suscripciones.
3. **Suscripciones**: si hay alguna pendiente, aparece un botón **Iniciar pago** que abre el Payment Link de Stripe.
4. **Pagos**: histórico completo con descarga de factura.
5. **Perfil**: editar datos personales y cambiar contraseña.

---

## 🗂️ Estructura

```
sistema_pagos/
├── admin/              # Páginas del panel administrativo
├── ajax/               # Endpoints AJAX (JSON)
├── assets/
│   ├── css/styles.css  # Estilos en paleta pastel
│   └── js/             # Scripts por página
├── cliente/            # Páginas del panel cliente
├── config/             # database.php, config.php
├── db/schema.sql       # Esquema completo + datos iniciales
├── facturas/           # Carpeta para PDFs generados (opcional)
├── includes/           # auth, header, footer, sidebars
├── stripe/
│   ├── stripe_helper.php  # Cliente Stripe (cURL)
│   └── webhook.php        # Receptor de eventos
├── index.php           # Login
└── logout.php
```

---

## 🎨 Personalización

### Cambiar paleta de colores

Edita las variables CSS en `assets/css/styles.css`:

```css
:root {
    --pastel-lila:  #E0C3FC;
    --pastel-rosa:  #FFD6E0;
    --pastel-azul:  #C7E8FB;
    --pastel-verde: #C8F0D1;
    /* ... */
}
```

### Usar tu propio modelo de factura

Edita `ajax/factura_descargar.php`. Hay un bloque HTML al final (fallback) que puedes reemplazar con tu plantilla. Si quieres PDF nativo, instala [TCPDF](https://tcpdf.org/) o [FPDF](http://www.fpdf.org/) y sustituye el bloque HTML por una generación de PDF con esas librerías.

---

## 🐛 Solución de problemas

| Problema | Solución |
|----------|----------|
| "La Secret Key de Stripe no está configurada" | Ve a Configuración → Stripe y guarda tu Secret Key |
| El cliente no recibe el link | Asegúrate de que la suscripción se creó correctamente y copia el link manualmente desde la tabla de suscripciones |
| Los pagos no se actualizan | Pulsa **Sincronizar** en la sección Pagos, o configura el webhook |
| Error de conexión a BD | Revisa que MySQL esté arrancado y las credenciales en `config/database.php` |
| Webhook no llega en local | Usa Stripe CLI: `stripe listen --forward-to localhost/sistema_pagos/stripe/webhook.php` |

---

## 🔒 Seguridad

- ⚠️ El sistema está pensado para **uso en red local / servidor propio**. La Secret Key se guarda en la base de datos.
- Cambia la contraseña del admin tras el primer acceso.
- En producción usa **HTTPS** obligatoriamente.
- El webhook valida la firma con `stripe_webhook_secret` si está configurado.

---

## 📞 Soporte

Para personalizaciones o dudas, contacta con quien te entregó el sistema.
