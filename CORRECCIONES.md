# Revisión y correcciones — versión actual

Resumen de los problemas encontrados en la revisión completa del proyecto y
cómo se han corregido.

---

## 🐛 Bugs corregidos

### 1. Los pagos únicos no aparecían en el Panel de administración
**Archivo:** `admin/index.php`
La consulta de "Últimos pagos" usaba `JOIN suscripciones` (INNER JOIN), por lo
que cualquier pago sin suscripción quedaba excluido de la lista.
**Corregido:** cambiado a `LEFT JOIN` + etiqueta "Pago único: [concepto]".
También se ordena ahora por fecha de pago real en lugar de fecha de creación.

### 2. El webhook podía devolver un pago cobrado a "pendiente"
**Archivo:** `stripe/webhook.php`
El evento `invoice.finalized` forzaba el estado a `pendiente`. Como Stripe no
garantiza el orden de entrega de los eventos, si `invoice.finalized` llegaba
después de `invoice.payment_succeeded`, el pago volvía a pendiente.
**Corregido:** el estado se deduce ahora del contenido real de la factura
(`status`, `paid`, `amount_remaining`), no del tipo de evento.

### 3. Los pagos cancelados se mostraban sin color
**Archivo:** `assets/css/styles.css`
Existía `.badge-cancelada` (femenino, para suscripciones) pero faltaba
`.badge-cancelado` (masculino, que es el estado de los pagos).
**Corregido:** añadida la clase.

### 4. El botón "Reset contraseña" de la ficha del cliente nunca funcionaba
**Archivo:** `admin/cliente_detalle.php`
El JavaScript no enviaba el campo `password`, pero el endpoint lo exige
(mínimo 4 caracteres). Resultado: siempre devolvía error.
**Corregido:** ahora pide la contraseña con un input, igual que en la lista
de clientes.

### 5. El botón "Editar" de la ficha del cliente no abría nada
**Archivos:** `admin/cliente_detalle.php`, `admin/clientes.php`
Redirigía a `clientes.php?edit=ID` pero esa página ignoraba el parámetro.
**Corregido:** `clientes.php` detecta `?edit=ID` y abre el modal de edición
automáticamente.

### 6. El cliente veía el precio SIN descuento
**Archivo:** `cliente/suscripciones.php`
El panel del administrador mostraba el precio con el cupón aplicado, pero el
panel del cliente mostraba el precio bruto. Información contradictoria.
**Corregido:** el cliente ve ahora el precio neto, el precio original tachado
y la etiqueta del cupón.

### 7. La tabla de pagos del cliente mostraba el ID interno de la base de datos
**Archivo:** `cliente/pagos.php`
**Corregido:** esa columna es ahora el Nº de Factura, que es lo que el cliente
necesita para su contabilidad.

### 8. Los errores de sincronización se ocultaban
**Archivo:** `ajax/pagos_sincronizar.php`
Un `catch { continue; }` se tragaba todos los errores, así que la
sincronización siempre decía "completada" aunque hubiese fallado con todos los
clientes.
**Corregido:** los errores se recogen y se muestran en el mensaje final.
Además ahora avisa de cuántos clientes no tienen `stripe_customer_id`
(esos nunca se sincronizan).

### 9. Se enviaban los hashes de contraseña al navegador
**Archivo:** `ajax/clientes_listar.php`
La consulta `SELECT u.*` incluía la columna `password`, que viajaba al
navegador en cada carga de la tabla de clientes.
**Corregido:** se seleccionan solo las columnas necesarias.

### 10. Líneas de factura huérfanas en Stripe (riesgo de importes incorrectos)
**Archivos:** `ajax/pago_unico_crear.php`, `stripe/stripe_helper.php`
Si un intento de crear un pago único falló a medias, quedaba un `invoiceitem`
suelto en Stripe que se adjuntaría automáticamente a la SIGUIENTE factura de
ese cliente, inflando el importe.
**Corregido:** antes de crear la factura se limpian los items pendientes sin
factura asignada. El mensaje de confirmación avisa si ha limpiado alguno.

---

## ✅ Cómo comprobar que todo funciona

1. **Panel admin** → los pagos únicos deben aparecer ahora en "Últimos pagos".
2. **Pagos** → un pago cancelado debe verse con fondo gris, no en blanco.
3. **Clientes → clic en un nombre** → ficha completa del cliente.
4. En la ficha: **Editar** abre el modal, **Reset contraseña** pide la nueva
   contraseña y la guarda.
5. **Sincronizar con Stripe** → el mensaje debe indicar cuántos clientes se han
   procesado y avisar de los que no tienen Stripe vinculado.
6. **Panel del cliente → Mis Suscripciones** → si tiene cupón, debe verse el
   precio con descuento y el original tachado.

---

## ⚠️ Recordatorios de configuración

- Las migraciones SQL (`db/migration_v2.sql` … `migration_v5.sql`) deben estar
  todas ejecutadas. La v5 es imprescindible para los pagos únicos:
  `ALTER TABLE pagos MODIFY COLUMN suscripcion_id INT NULL;`
- En producción, edita `config/config.php` y pon:
  `ini_set('display_errors', 0);`
  para no mostrar rutas ni errores internos a los visitantes.
- Borra `setup_admin.php` del servidor cuando ya no lo necesites.
- El webhook debe apuntar a la URL pública (no a localhost) y tener el
  `whsec_...` guardado en Configuración → Stripe.
