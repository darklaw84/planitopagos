<?php
/**
 * Helper para integración con Stripe
 * Usa cURL para no necesitar Composer en XAMPP
 *
 * Documentación oficial: https://stripe.com/docs/api
 *
 * Las llamadas a la API van fijadas a API_VERSION. Los eventos del webhook, en
 * cambio, llegan con la versión configurada en el endpoint del Dashboard, así
 * que los lectores de campos (invoiceSubscriptionId, invoicePaymentIntentId...)
 * entienden tanto el formato antiguo como el de 2025-03-31.basil y posteriores.
 */

require_once __DIR__ . '/../includes/app_funciones.php';

class StripeHelper {

    const API_VERSION  = '2023-10-16';
    const MAX_INTENTOS = 3;

    /** Estado de suscripción en Stripe → estado local */
    const ESTADOS_SUSCRIPCION = [
        'active'             => 'activa',
        'trialing'           => 'activa',
        'past_due'           => 'activa',
        'canceled'           => 'cancelada',
        'incomplete'         => 'incomplete',
        'incomplete_expired' => 'cancelada',
        'unpaid'             => 'pausada',
        'paused'             => 'pausada'
    ];

    private $secretKey;
    private $apiUrl = 'https://api.stripe.com/v1/';

    public function __construct() {
        $this->secretKey = getConfig('stripe_secret_key');
        if (empty($this->secretKey)) {
            throw new Exception('La Secret Key de Stripe no está configurada. Configúrala en Configuración.');
        }
    }

    /** Stripe espera "true"/"false" en texto y no admite valores null en form-encoding. */
    private static function normalizarParams($params) {
        foreach ($params as $k => $v) {
            if ($v === null)        unset($params[$k]);
            elseif (is_bool($v))    $params[$k] = $v ? 'true' : 'false';
            elseif (is_array($v))   $params[$k] = self::normalizarParams($v);
        }
        return $params;
    }

    /**
     * Llamada genérica a la API de Stripe.
     * - Los POST llevan Idempotency-Key: si hay que reintentar por un corte de red,
     *   Stripe no duplica el objeto (cliente, factura, precio...).
     * - Reintenta hasta MAX_INTENTOS ante errores de red, 429 o 5xx.
     */
    private function request($method, $endpoint, $params = [], $idempotencyKey = null) {
        $params = self::normalizarParams($params);
        $url    = $this->apiUrl . $endpoint;
        if ($method === 'GET' && !empty($params)) {
            $url .= '?' . http_build_query($params);
        }

        $headers = [
            'Authorization: Bearer ' . $this->secretKey,
            'Stripe-Version: ' . self::API_VERSION
        ];
        if ($method === 'POST') {
            $headers[] = 'Idempotency-Key: ' . ($idempotencyKey ?: 'planito-' . bin2hex(random_bytes(16)));
        }

        $intento = 0;
        do {
            $intento++;
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
            curl_setopt($ch, CURLOPT_TIMEOUT, 40);
            if ($method === 'POST') {
                curl_setopt($ch, CURLOPT_POST, true);
                curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($params));
            } elseif ($method === 'DELETE') {
                curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'DELETE');
            }

            $response = curl_exec($ch);
            $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $error    = curl_error($ch);
            curl_close($ch);

            $reintentar = ($error !== '' || $httpCode === 429 || $httpCode >= 500) && $intento < self::MAX_INTENTOS;
            if ($reintentar) usleep(500000 * $intento);
        } while ($reintentar);

        if ($error !== '') {
            throw new Exception('Error de conexión con Stripe: ' . $error);
        }

        $data = json_decode((string)$response, true);
        if ($httpCode >= 400 || !is_array($data)) {
            $msg = $data['error']['message'] ?? ('Error de Stripe (HTTP ' . $httpCode . ')');
            throw new Exception($msg);
        }

        return $data;
    }

    /** Importe decimal → céntimos, sin errores de coma flotante (19.99 → 1999). */
    public static function aCentimos($amount) {
        return (int)round(((float)$amount) * 100);
    }

    // -----------------------------
    // CUSTOMERS (clientes)
    // -----------------------------
    public function createCustomer($nombre, $email, $telefono = '', $metadata = []) {
        $params = ['name' => $nombre, 'email' => $email];
        if (trim((string)$telefono) !== '') $params['phone'] = $telefono;
        if (!empty($metadata)) $params['metadata'] = $metadata;
        return $this->request('POST', 'customers', $params);
    }

    public function getCustomer($customerId) {
        return $this->request('GET', "customers/{$customerId}");
    }

    public function deleteCustomer($customerId) {
        return $this->request('DELETE', "customers/{$customerId}");
    }

    /**
     * Actualizar datos de un Customer existente en Stripe.
     * $data acepta: name, email, phone, address (array con line1, city, postal_code, country...)
     */
    public function updateCustomer($customerId, $data) {
        return $this->request('POST', "customers/{$customerId}", $data);
    }

    /**
     * Devuelve el Customer principal del cliente local; si no tiene, lo crea en
     * Stripe y lo vincula como principal. Es la ÚNICA forma de obtener el Customer
     * de un cliente para cobrarle.
     */
    public function asegurarCustomer(array $cliente) {
        $existente = self::customerPrincipal($cliente['id']);
        if ($existente) return $existente;

        $cust = $this->createCustomer(
            $cliente['nombre'],
            $cliente['email'],
            $cliente['telefono'] ?? '',
            ['cliente_id' => (string)$cliente['id']]
        );
        self::vincularCustomer($cliente['id'], $cust['id'], true, $cliente['email'] ?? null, $cliente['nombre'] ?? null);
        return $cust['id'];
    }

    // -----------------------------
    // PRODUCTS & PRICES
    // -----------------------------
    public function createProduct($nombre, $descripcion = '') {
        $params = ['name' => $nombre];
        if (trim((string)$descripcion) !== '') $params['description'] = $descripcion;
        return $this->request('POST', 'products', $params);
    }

    public function getProduct($productId) {
        return $this->request('GET', "products/{$productId}");
    }

    public function createPrice($productId, $amount, $currency = 'eur', $interval = 'month', $intervalCount = 1) {
        return $this->request('POST', 'prices', [
            'product'     => $productId,
            'unit_amount' => self::aCentimos($amount), // Stripe usa céntimos
            'currency'    => $currency,
            'recurring'   => [
                'interval'       => $interval,
                'interval_count' => (int)$intervalCount
            ]
        ]);
    }

    // -----------------------------
    // CHECKOUT (pago de suscripciones)
    // -----------------------------

    /**
     * Crea una Checkout Session de suscripción para el Customer del cliente.
     * A diferencia de un Payment Link, aquí el pago queda en SU Customer y la
     * suscripción lleva en metadata el cliente y la suscripción local.
     */
    public function createCheckoutSuscripcion($customerId, $priceId, $clienteId, $suscripcionId, $successUrl, $cancelUrl) {
        $meta = [
            'cliente_id'     => (string)(int)$clienteId,
            'suscripcion_id' => (string)(int)$suscripcionId
        ];
        return $this->request('POST', 'checkout/sessions', [
            'mode'                => 'subscription',
            'customer'            => $customerId,
            'line_items'          => [['price' => $priceId, 'quantity' => 1]],
            'client_reference_id' => (string)(int)$clienteId,
            'metadata'            => $meta,
            'subscription_data'   => ['metadata' => $meta],
            'locale'              => 'es',
            'success_url'         => $successUrl,
            'cancel_url'          => $cancelUrl
        ]);
    }

    // -----------------------------
    // PAYMENT LINKS (ya no se usan para suscripciones nuevas; se conserva por compatibilidad)
    // -----------------------------
    public function createPaymentLink($priceId, $cantidad = 1) {
        return $this->request('POST', 'payment_links', [
            'line_items' => [['price' => $priceId, 'quantity' => $cantidad]]
        ]);
    }

    // -----------------------------
    // SUBSCRIPTIONS
    // -----------------------------
    public function getSubscription($subscriptionId) {
        return $this->request('GET', "subscriptions/{$subscriptionId}", [
            'expand' => ['customer', 'discount.coupon', 'customer.discount.coupon']
        ]);
    }

    public function cancelSubscription($subscriptionId) {
        return $this->request('DELETE', "subscriptions/{$subscriptionId}");
    }

    public function listSubscriptionsByCustomer($customerId) {
        return $this->request('GET', 'subscriptions', [
            'customer' => $customerId,
            'status'   => 'all',
            'limit'    => 100
        ]);
    }

    /**
     * Listar TODAS las suscripciones de la cuenta de Stripe (todos los estados),
     * con el customer y el price ya expandidos.
     *
     * NOTA: Stripe limita a 4 niveles de profundidad en `expand`, por eso el
     * producto NO se expande aquí y se recupera por separado.
     */
    public function listAllSubscriptions($status = 'all', $limit = 100, $startingAfter = null) {
        $params = [
            'limit'    => $limit,
            'status'   => $status,
            'expand'   => [
                'data.customer',
                'data.items.data.price',
                'data.discount.coupon',
                'data.customer.discount.coupon'
            ]
        ];
        if ($startingAfter) $params['starting_after'] = $startingAfter;
        return $this->request('GET', 'subscriptions', $params);
    }

    // -----------------------------
    // INVOICES (facturas / pagos)
    // -----------------------------
    public function listInvoices($customerId = null, $subscriptionId = null, $startingAfter = null) {
        $params = ['limit' => 100];
        if ($customerId)     $params['customer']     = $customerId;
        if ($subscriptionId) $params['subscription'] = $subscriptionId;
        if ($startingAfter)  $params['starting_after'] = $startingAfter;
        return $this->request('GET', 'invoices', $params);
    }

    public function getInvoice($invoiceId) {
        return $this->request('GET', "invoices/{$invoiceId}");
    }

    // -----------------------------
    // INVOICES ÚNICAS (pagos sueltos)
    // -----------------------------

    /**
     * Añade una línea a la próxima factura de un customer (o a una invoice draft concreta).
     */
    public function createInvoiceItem($customerId, $amount, $description = '', $currency = 'eur', $invoiceId = null) {
        $params = [
            'customer'    => $customerId,
            'amount'      => self::aCentimos($amount),
            'currency'    => $currency,
            'description' => $description
        ];
        if ($invoiceId) $params['invoice'] = $invoiceId;
        return $this->request('POST', 'invoiceitems', $params);
    }

    /**
     * Crea una factura para un customer en modo "send_invoice" para que
     * Stripe genere un hosted_invoice_url que el cliente puede pagar.
     *
     * $metodos: métodos de pago permitidos. Valores válidos: card, sepa_debit,
     *           customer_balance, link... (deben estar activos en tu cuenta Stripe).
     */
    public function createInvoiceUnica($customerId, $diasVencimiento = 7, $descripcion = '', $metodos = ['card']) {
        $params = [
            'customer'          => $customerId,
            'collection_method' => 'send_invoice',
            'days_until_due'    => $diasVencimiento,
            'description'       => $descripcion,
            'auto_advance'      => false,
            'payment_settings'  => [
                'payment_method_types' => array_values($metodos)
            ]
        ];
        return $this->request('POST', 'invoices', $params);
    }

    /** Finaliza la factura (deja de ser borrador). A partir de aquí ya tiene hosted_invoice_url. */
    public function finalizeInvoice($invoiceId) {
        return $this->request('POST', "invoices/{$invoiceId}/finalize");
    }

    /** Envía la factura por email al cliente (Stripe usa el email del customer). */
    public function sendInvoice($invoiceId) {
        return $this->request('POST', "invoices/{$invoiceId}/send");
    }

    /** Marca la factura como void (cancelada). */
    public function voidInvoice($invoiceId) {
        return $this->request('POST', "invoices/{$invoiceId}/void");
    }

    /**
     * Listar invoice items pendientes (no asociados a ninguna factura) de un customer.
     * Estos "huérfanos" se adjuntarían automáticamente a la próxima factura que se cree,
     * provocando importes incorrectos. Conviene limpiarlos antes de facturar.
     */
    public function listPendingInvoiceItems($customerId) {
        return $this->request('GET', 'invoiceitems', [
            'customer' => $customerId,
            'pending'  => true,
            'limit'    => 100
        ]);
    }

    /** Eliminar un invoice item (solo posible si aún no está en una factura finalizada). */
    public function deleteInvoiceItem($itemId) {
        return $this->request('DELETE', "invoiceitems/{$itemId}");
    }

    /**
     * Listar TODAS las invoices recientes de la cuenta de Stripe.
     * Por defecto las últimas 100. Para más, paginar con starting_after.
     */
    public function listAllInvoices($limit = 100, $startingAfter = null) {
        $params = [
            'limit'  => $limit,
            'expand' => ['data.customer']
        ];
        if ($startingAfter) $params['starting_after'] = $startingAfter;
        return $this->request('GET', 'invoices', $params);
    }

    /** Lista PaymentIntents de toda la cuenta, paginados. */
    public function listAllPaymentIntents($limit = 100, $startingAfter = null) {
        $params = ['limit' => $limit];
        if ($startingAfter) $params['starting_after'] = $startingAfter;
        return $this->request('GET', 'payment_intents', $params);
    }

    /** Lista Charges de toda la cuenta, paginados. Se usa como respaldo para cobros antiguos. */
    public function listAllCharges($limit = 100, $startingAfter = null) {
        $params = ['limit' => $limit];
        if ($startingAfter) $params['starting_after'] = $startingAfter;
        return $this->request('GET', 'charges', $params);
    }

    // =================================================================
    // LECTURA DE CAMPOS (compatible con API antigua y 2025-03-31.basil+)
    // =================================================================

    /**
     * '' → null. Se usa para pasar a SQL `COALESCE(?, columna)` en vez de `NULLIF(?, '')`:
     * comparar en SQL un parámetro con un texto fijo falla en servidores con colaciones
     * mezcladas (utf8mb4_general_ci / utf8mb4_unicode_ci), como el de producción.
     */
    public static function nuloSiVacio($v) {
        return ($v === null || $v === '') ? null : $v;
    }

    /** Devuelve el ID tanto si el campo viene como texto como si viene expandido. */
    public static function idDe($v) {
        if (is_array($v)) return (string)($v['id'] ?? '');
        return (string)($v ?? '');
    }

    public static function invoiceSubscriptionId(array $inv) {
        $s = self::idDe($inv['subscription'] ?? '');
        if ($s === '') $s = self::idDe($inv['parent']['subscription_details']['subscription'] ?? '');
        if ($s === '') {
            foreach (($inv['lines']['data'] ?? []) as $l) {
                $x = self::idDe($l['subscription'] ?? ($l['parent']['subscription_item_details']['subscription'] ?? ''));
                if ($x !== '') return $x;
            }
        }
        return $s;
    }

    /** Metadata de la suscripción copiada en la factura (aquí viajan cliente_id / suscripcion_id). */
    public static function invoiceMetadataSuscripcion(array $inv) {
        $m = $inv['parent']['subscription_details']['metadata'] ?? ($inv['subscription_details']['metadata'] ?? []);
        return is_array($m) ? $m : [];
    }

    public static function invoicePriceId(array $inv) {
        $l = $inv['lines']['data'][0] ?? [];
        $p = self::idDe($l['price'] ?? '');
        if ($p === '') $p = self::idDe($l['pricing']['price_details']['price'] ?? '');
        return $p;
    }

    public static function invoicePaymentIntentId(array $inv) {
        $pi = self::idDe($inv['payment_intent'] ?? '');
        if ($pi !== '') return $pi;
        $primero = '';
        foreach (($inv['payments']['data'] ?? []) as $p) {
            $x = self::idDe($p['payment']['payment_intent'] ?? '');
            if ($x === '') continue;
            if (($p['status'] ?? '') === 'paid') return $x;
            if ($primero === '') $primero = $x;
        }
        return $primero;
    }

    public static function invoiceChargeId(array $inv) {
        $ch = self::idDe($inv['charge'] ?? '');
        if ($ch !== '') return $ch;
        foreach (($inv['payments']['data'] ?? []) as $p) {
            $x = self::idDe($p['payment']['charge'] ?? '');
            if ($x !== '') return $x;
        }
        return '';
    }

    /** Fin del periodo actual (en basil+ está en los items de la suscripción). */
    public static function subscriptionPeriodEnd(array $s) {
        $ts = $s['current_period_end'] ?? ($s['items']['data'][0]['current_period_end'] ?? null);
        return $ts ? (int)$ts : null;
    }

    /**
     * Estado local de un pago a partir de la factura de Stripe.
     * Devuelve null para borradores (aún no son un cobro real y Stripe puede borrarlos).
     */
    public static function estadoInvoice(array $inv, $eventoFallido = false) {
        $status = $inv['status'] ?? '';
        if ($status === 'draft' || $status === '') return null;
        if ($status === 'paid' || ($inv['paid'] ?? false) === true) return 'pagado';
        if ($status === 'void')          return 'cancelado';
        if ($status === 'uncollectible') return 'fallido';
        if ($eventoFallido)              return 'fallido';
        if (($inv['collection_method'] ?? '') === 'charge_automatically' && (int)($inv['attempt_count'] ?? 0) > 0) {
            return 'fallido';
        }
        if (!empty($inv['due_date']) && (int)$inv['due_date'] < time()) return 'vencido';
        return 'pendiente';
    }

    // =================================================================
    // VINCULACIÓN CLIENTE LOCAL ⇄ CUSTOMER STRIPE (tabla cliente_stripe_customers)
    // =================================================================

    public static function clienteIdPorCustomer($stripeCustomerId) {
        global $pdo;
        if (!$stripeCustomerId) return null;
        $st = $pdo->prepare("SELECT cliente_id FROM cliente_stripe_customers WHERE stripe_customer_id=? LIMIT 1");
        $st->execute([$stripeCustomerId]);
        $r = $st->fetch();
        return $r ? (int)$r['cliente_id'] : null;
    }

    /** Devuelve el ID si existe un cliente local con ese ID; si no, null. */
    private static function clienteExiste($clienteId) {
        global $pdo;
        $clienteId = (int)$clienteId;
        if ($clienteId <= 0) return null;
        $st = $pdo->prepare("SELECT id FROM usuarios WHERE id=? AND rol='cliente'");
        $st->execute([$clienteId]);
        return $st->fetch() ? $clienteId : null;
    }

    /**
     * Customer principal de un cliente local. Si solo existe en la columna antigua
     * usuarios.stripe_customer_id, lo pasa a la tabla de vinculación.
     */
    public static function customerPrincipal($clienteId) {
        global $pdo;
        $st = $pdo->prepare("SELECT stripe_customer_id FROM cliente_stripe_customers WHERE cliente_id=? ORDER BY es_principal DESC, id ASC LIMIT 1");
        $st->execute([(int)$clienteId]);
        $c = $st->fetchColumn();
        if ($c) return $c;

        $st = $pdo->prepare("SELECT stripe_customer_id FROM usuarios WHERE id=?");
        $st->execute([(int)$clienteId]);
        $c = $st->fetchColumn();
        if ($c) {
            try {
                self::vincularCustomer($clienteId, $c, true);
                return $c;
            } catch (Exception $e) {
                return null; // estaba asignado a otro cliente: no lo usamos
            }
        }
        return null;
    }

    /**
     * Vincula un Customer de Stripe a un cliente local.
     *  - Si el Customer ya pertenece a OTRO cliente, lanza excepción (no se mueve en silencio).
     *  - $principal = true lo marca como principal y actualiza usuarios.stripe_customer_id.
     *  - Asigna al cliente los pagos/suscripciones de ese Customer que estaban sin cliente.
     */
    public static function vincularCustomer($clienteId, $customerId, $principal = false, $email = null, $nombre = null) {
        global $pdo;
        $clienteId  = (int)$clienteId;
        $customerId = trim((string)$customerId);
        if ($clienteId <= 0 || strpos($customerId, 'cus_') !== 0) {
            throw new Exception('Datos de vinculación con Stripe no válidos.');
        }

        $st = $pdo->prepare("SELECT id, cliente_id FROM cliente_stripe_customers WHERE stripe_customer_id=? LIMIT 1");
        $st->execute([$customerId]);
        $map = $st->fetch();
        if ($map && (int)$map['cliente_id'] !== $clienteId) {
            throw new Exception("El Customer $customerId ya está asignado a otro cliente. Desasígnalo primero.");
        }

        $propia = !$pdo->inTransaction();
        if ($propia) $pdo->beginTransaction();
        try {
            if (!$map) {
                $st = $pdo->prepare("SELECT COUNT(*) FROM cliente_stripe_customers WHERE cliente_id=? AND es_principal=1");
                $st->execute([$clienteId]);
                if ((int)$st->fetchColumn() === 0) $principal = true;

                $pdo->prepare("INSERT INTO cliente_stripe_customers (cliente_id, stripe_customer_id, email_stripe, nombre_stripe, es_principal)
                               VALUES (?, ?, ?, ?, 0)")
                    ->execute([$clienteId, $customerId, $email, $nombre]);
            } elseif ($email !== null || $nombre !== null) {
                $pdo->prepare("UPDATE cliente_stripe_customers SET email_stripe=COALESCE(?,email_stripe), nombre_stripe=COALESCE(?,nombre_stripe)
                               WHERE stripe_customer_id=?")
                    ->execute([$email, $nombre, $customerId]);
            }

            if ($principal) {
                $pdo->prepare("UPDATE cliente_stripe_customers SET es_principal = (stripe_customer_id = ?) WHERE cliente_id=?")
                    ->execute([$customerId, $clienteId]);
                $pdo->prepare("UPDATE usuarios SET stripe_customer_id=? WHERE id=?")
                    ->execute([$customerId, $clienteId]);
            }

            $pdo->prepare("UPDATE pagos SET cliente_id=? WHERE stripe_customer_id=? AND cliente_id IS NULL")
                ->execute([$clienteId, $customerId]);
            $pdo->prepare("UPDATE suscripciones SET cliente_id=? WHERE stripe_customer_id=? AND cliente_id IS NULL")
                ->execute([$clienteId, $customerId]);

            if ($propia) $pdo->commit();
        } catch (Exception $e) {
            if ($propia && $pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    /** Obtiene todos los Customers Stripe vinculados a un cliente local. */
    public function getCustomerIdsCliente($clienteId) {
        global $pdo;
        $stmt = $pdo->prepare("SELECT stripe_customer_id FROM cliente_stripe_customers WHERE cliente_id=? ORDER BY es_principal DESC,id ASC");
        $stmt->execute([(int)$clienteId]);
        $ids = [];
        foreach ($stmt->fetchAll() as $r) if (!empty($r['stripe_customer_id'])) $ids[] = $r['stripe_customer_id'];
        return array_values(array_unique($ids));
    }

    // =================================================================
    // GUARDADO EN BD (usado por webhook y sincronizaciones)
    // =================================================================

    /**
     * Localiza la suscripción local que corresponde a una de Stripe:
     *  1) por stripe_subscription_id;
     *  2) por metadata.suscripcion_id (pagos hechos con el Checkout propio);
     *  3) compatibilidad Payment Links antiguos: única suscripción pendiente con ese precio.
     * En los casos 2 y 3 deja guardado el stripe_subscription_id.
     */
    public static function localizarSuscripcionLocal($subId, array $meta = [], $priceId = '', $customerId = '') {
        global $pdo;
        if ($subId === '' || $subId === null) return null;

        $st = $pdo->prepare("SELECT id, cliente_id, nombre FROM suscripciones WHERE stripe_subscription_id=? LIMIT 1");
        $st->execute([$subId]);
        $row = $st->fetch();
        if ($row) return $row;

        $candidato = null;
        if (!empty($meta['suscripcion_id'])) {
            $st = $pdo->prepare("SELECT id, cliente_id, nombre FROM suscripciones
                                 WHERE id=? AND (stripe_subscription_id IS NULL OR stripe_subscription_id='')");
            $st->execute([(int)$meta['suscripcion_id']]);
            $candidato = $st->fetch() ?: null;
        }

        if (!$candidato && $priceId !== '') {
            $clienteHint = self::clienteIdPorCustomer($customerId);
            $sql = "SELECT id, cliente_id, nombre FROM suscripciones
                    WHERE stripe_price_id=? AND (stripe_subscription_id IS NULL OR stripe_subscription_id='')
                      AND estado IN ('pendiente','incomplete')";
            $args = [$priceId];
            if ($clienteHint) { $sql .= " AND cliente_id=?"; $args[] = $clienteHint; }
            $st = $pdo->prepare($sql . " LIMIT 2");
            $st->execute($args);
            $rows = $st->fetchAll();
            if (count($rows) === 1) $candidato = $rows[0];
        }

        if ($candidato) {
            $pdo->prepare("UPDATE suscripciones SET stripe_subscription_id=? WHERE id=?")
                ->execute([$subId, $candidato['id']]);
        }
        return $candidato;
    }

    /**
     * Crea/actualiza la suscripción local a partir de un objeto Subscription de Stripe.
     * $op['crear_si_no_existe'] → si no hay suscripción local, la crea (sin cliente si no se conoce).
     * Devuelve el ID local o 0.
     */
    public static function guardarSuscripcion(array $s, array $op = []) {
        global $pdo;
        $subId = $s['id'] ?? '';
        if ($subId === '') return 0;

        $customerId = self::idDe($s['customer'] ?? '');
        $item       = $s['items']['data'][0] ?? [];
        $price      = is_array($item['price'] ?? null) ? $item['price'] : [];
        $priceId    = self::idDe($item['price'] ?? '');
        $meta       = is_array($s['metadata'] ?? null) ? $s['metadata'] : [];
        $estado     = self::ESTADOS_SUSCRIPCION[$s['status'] ?? ''] ?? 'pendiente';
        $inicio     = !empty($s['start_date']) ? date('Y-m-d', (int)$s['start_date']) : null;
        $finPeriodo = self::subscriptionPeriodEnd($s);
        $proximo    = ($finPeriodo && $estado !== 'cancelada') ? date('Y-m-d', $finPeriodo) : null;

        $local = self::localizarSuscripcionLocal($subId, $meta, $priceId, $customerId);

        if ($local) {
            // Nota: nada de comparar en SQL un parámetro con un texto fijo (NULLIF(?,''), ? = '...'):
            // en servidores con colaciones mezcladas da "Illegal mix of collations". Se resuelve en PHP.
            $pdo->prepare("UPDATE suscripciones SET
                               stripe_subscription_id = ?,
                               stripe_customer_id = COALESCE(?, stripe_customer_id),
                               estado = ?,
                               fecha_inicio = COALESCE(?, fecha_inicio),
                               fecha_proximo_pago = ?,
                               fecha_cancelacion = CASE WHEN ? = 1 THEN COALESCE(fecha_cancelacion, NOW()) ELSE fecha_cancelacion END
                           WHERE id = ?")
                ->execute([$subId, self::nuloSiVacio($customerId), $estado, $inicio, $proximo,
                           $estado === 'cancelada' ? 1 : 0, $local['id']]);

            if ($local['cliente_id'] === null) {
                $cli = self::clienteIdPorCustomer($customerId) ?: self::clienteExiste($meta['cliente_id'] ?? 0);
                if ($cli) $pdo->prepare("UPDATE suscripciones SET cliente_id=? WHERE id=?")->execute([$cli, $local['id']]);
            } elseif ($customerId !== '' && self::clienteIdPorCustomer($customerId) === null) {
                // Pago hecho con un Payment Link antiguo: Stripe creó un Customer nuevo.
                // Lo vinculamos al cliente de la suscripción para que sus pagos le lleguen.
                try { self::vincularCustomer($local['cliente_id'], $customerId); } catch (Exception $e) {}
            }
            return (int)$local['id'];
        }

        if (empty($op['crear_si_no_existe'])) return 0;

        $clienteId = self::clienteIdPorCustomer($customerId) ?: self::clienteExiste($meta['cliente_id'] ?? 0);
        $nombre    = $op['nombre'] ?? (($price['nickname'] ?? '') ?: 'Suscripción Stripe');
        $pdo->prepare("INSERT INTO suscripciones
                           (cliente_id, stripe_customer_id, nombre, descripcion, monto, moneda, intervalo, intervalo_count,
                            stripe_product_id, stripe_price_id, stripe_subscription_id, estado, fecha_inicio, fecha_proximo_pago)
                       VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)")
            ->execute([
                $clienteId, $customerId ?: null, $nombre, 'Importada desde Stripe',
                ((int)($price['unit_amount'] ?? 0)) / 100,
                strtoupper($price['currency'] ?? 'EUR'),
                $price['recurring']['interval'] ?? 'month',
                (int)($price['recurring']['interval_count'] ?? 1),
                self::idDe($price['product'] ?? '') ?: null,
                $priceId ?: null, $subId, $estado, $inicio, $proximo
            ]);
        return (int)$pdo->lastInsertId();
    }

    /**
     * Crea o actualiza el pago local de una factura de Stripe.
     *
     * $op:
     *   cliente_id      → fuerza el cliente (asignación manual / sincronizar un cliente)
     *   suscripcion_id  → fuerza la suscripción local
     *   evento_fallido  → la factura llega de invoice.payment_failed
     *
     * Nunca borra un cliente ya asignado (si no se sabe el cliente, se conserva el que había).
     * Devuelve el ID del pago, o 0 si la factura es un borrador.
     */
    public static function guardarInvoice(array $inv, array $op = []) {
        global $pdo;
        $invoiceId = $inv['id'] ?? '';
        if ($invoiceId === '') return 0;

        $estado = self::estadoInvoice($inv, !empty($op['evento_fallido']));
        if ($estado === null) return 0;

        $customerId = self::idDe($inv['customer'] ?? '');
        $subId      = self::invoiceSubscriptionId($inv);
        $piId       = self::invoicePaymentIntentId($inv);
        $chargeId   = self::invoiceChargeId($inv);
        $meta       = self::invoiceMetadataSuscripcion($inv);

        // Suscripción local
        $sus = null;
        if (!empty($op['suscripcion_id'])) {
            $st = $pdo->prepare("SELECT id, cliente_id, nombre FROM suscripciones WHERE id=?");
            $st->execute([(int)$op['suscripcion_id']]);
            $sus = $st->fetch() ?: null;
        } elseif ($subId !== '') {
            $sus = self::localizarSuscripcionLocal($subId, $meta, self::invoicePriceId($inv), $customerId);
        }

        // Cliente local
        $clienteId = !empty($op['cliente_id']) ? (int)$op['cliente_id'] : null;
        if (!$clienteId) $clienteId = self::clienteIdPorCustomer($customerId);
        if (!$clienteId && $sus && $sus['cliente_id'] !== null) $clienteId = (int)$sus['cliente_id'];
        if (!$clienteId && !empty($meta['cliente_id'])) $clienteId = self::clienteExiste($meta['cliente_id']);

        if ($clienteId && $customerId !== '' && self::clienteIdPorCustomer($customerId) === null) {
            try { self::vincularCustomer($clienteId, $customerId); } catch (Exception $e) {}
        }

        $pagado    = ($estado === 'pagado');
        $monto     = ((int)($pagado ? ($inv['amount_paid'] ?? 0) : ($inv['amount_due'] ?? 0))) / 100;
        $moneda    = strtoupper($inv['currency'] ?? 'EUR');
        $fechaPago = null;
        if ($pagado) {
            $ts = $inv['status_transitions']['paid_at'] ?? null;
            if (!$ts) $ts = $inv['created'] ?? null;
            if ($ts) $fechaPago = date('Y-m-d H:i:s', (int)$ts);
        }
        $fechaVenc   = !empty($inv['due_date']) ? date('Y-m-d H:i:s', (int)$inv['due_date']) : null;
        $numero      = (string)($inv['number'] ?? '');
        $hosted      = (string)($inv['hosted_invoice_url'] ?? '');
        $pdf         = (string)($inv['invoice_pdf'] ?? '');
        $descripcion = trim((string)($inv['description'] ?? ''));
        if ($descripcion === '') $descripcion = trim((string)($inv['lines']['data'][0]['description'] ?? ''));
        if ($descripcion === '') $descripcion = $sus ? $sus['nombre'] : 'Pago Stripe';
        $suscripcionId = $sus ? (int)$sus['id'] : null;

        // ¿Existe ya? Primero por factura; si no, por PaymentIntent (pago importado antes sin factura).
        $st = $pdo->prepare("SELECT id, estado FROM pagos WHERE stripe_invoice_id=? LIMIT 1");
        $st->execute([$invoiceId]);
        $row = $st->fetch();
        if (!$row && $piId !== '') {
            $st = $pdo->prepare("SELECT id, estado FROM pagos WHERE stripe_payment_intent_id=? AND (stripe_invoice_id IS NULL OR stripe_invoice_id='') LIMIT 1");
            $st->execute([$piId]);
            $row = $st->fetch();
        }

        // Una factura pagada en Stripe no vuelve a abrirse: si llega tarde un evento
        // antiguo (open / payment_failed), no devolvemos el pago a pendiente.
        if ($row && $row['estado'] === 'pagado' && in_array($estado, ['pendiente', 'vencido', 'fallido'], true)) {
            return (int)$row['id'];
        }

        if ($row) {
            $pdo->prepare("UPDATE pagos SET
                    suscripcion_id = COALESCE(?, suscripcion_id),
                    cliente_id = COALESCE(?, cliente_id),
                    stripe_customer_id = COALESCE(?, stripe_customer_id),
                    stripe_invoice_id = ?,
                    stripe_payment_intent_id = COALESCE(?, stripe_payment_intent_id),
                    stripe_charge_id = COALESCE(?, stripe_charge_id),
                    numero_factura = COALESCE(NULLIF(numero_factura,''), ?),
                    monto = ?, moneda = ?,
                    estado = CASE WHEN estado = 'reembolsado' THEN estado ELSE ? END,
                    fecha_pago = ?,
                    fecha_vencimiento = COALESCE(?, fecha_vencimiento),
                    hosted_invoice_url = COALESCE(?, hosted_invoice_url),
                    invoice_pdf_url = COALESCE(?, invoice_pdf_url),
                    descripcion = CASE WHEN descripcion IS NULL OR descripcion IN ('','Pago Stripe','Cobro Stripe') THEN ? ELSE descripcion END
                WHERE id = ?")
                ->execute([$suscripcionId, $clienteId, self::nuloSiVacio($customerId), $invoiceId,
                           self::nuloSiVacio($piId), self::nuloSiVacio($chargeId), self::nuloSiVacio($numero),
                           $monto, $moneda, $estado, $fechaPago, $fechaVenc,
                           self::nuloSiVacio($hosted), self::nuloSiVacio($pdf), $descripcion, $row['id']]);
            $pagoId = (int)$row['id'];
        } else {
            $pdo->prepare("INSERT INTO pagos
                    (suscripcion_id, cliente_id, stripe_customer_id, stripe_invoice_id, stripe_payment_intent_id, stripe_charge_id,
                     numero_factura, monto, moneda, estado, fecha_pago, fecha_vencimiento, hosted_invoice_url, invoice_pdf_url, descripcion)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)")
                ->execute([$suscripcionId, $clienteId, $customerId ?: null, $invoiceId, $piId ?: null, $chargeId ?: null,
                           $numero ?: null, $monto, $moneda, $estado, $fechaPago, $fechaVenc, $hosted ?: null, $pdf ?: null, $descripcion]);
            $pagoId = (int)$pdo->lastInsertId();
        }

        if ($pagado && $pagoId) {
            try { asignarNumeroFacturaSiPagado($pagoId); } catch (Exception $e) {
                error_log("Planito: no se pudo numerar la factura del pago $pagoId: " . $e->getMessage());
            }
        }
        return $pagoId;
    }

    /**
     * Guarda un PaymentIntent aunque no tenga invoice, suscripción ni cliente local.
     *
     * Los PaymentIntents ABANDONADOS (alguien abrió el pago y no lo completó, o la sesión
     * de Checkout caducó) no son pagos: no se guardan y, si una sincronización anterior
     * los guardó como "fallido", se eliminan.
     */
    public function guardarPaymentIntent(array $pi) {
        global $pdo;
        $piId = $pi['id'] ?? '';
        if (!$piId) return 0;

        $status     = $pi['status'] ?? '';
        $conError   = !empty($pi['last_payment_error']);
        $abandonado = !$conError && in_array($status, ['requires_payment_method', 'requires_confirmation', 'requires_action', 'canceled'], true);

        $st = $pdo->prepare("SELECT id, stripe_invoice_id, estado FROM pagos WHERE stripe_payment_intent_id=? LIMIT 1");
        $st->execute([$piId]);
        $row = $st->fetch();

        if ($abandonado) {
            if ($row && empty($row['stripe_invoice_id']) && in_array($row['estado'], ['fallido', 'pendiente', 'cancelado'], true)) {
                $pdo->prepare("DELETE FROM pagos WHERE id=?")->execute([$row['id']]);
            }
            return 0;
        }

        $customerId = self::idDe($pi['customer'] ?? '');
        $clienteId  = self::clienteIdPorCustomer($customerId);
        if ($status === 'succeeded') $estado = 'pagado';
        elseif ($conError)           $estado = 'fallido';
        else                         $estado = 'pendiente'; // processing / requires_capture
        $montoCent   = $status === 'succeeded' ? ($pi['amount_received'] ?? $pi['amount'] ?? 0) : ($pi['amount'] ?? 0);
        $monto       = $montoCent / 100;
        $fechaPago   = ($estado === 'pagado' && !empty($pi['created'])) ? date('Y-m-d H:i:s', (int)$pi['created']) : null;
        $charge      = self::idDe($pi['latest_charge'] ?? '');
        $descripcion = trim((string)($pi['description'] ?? '')) ?: 'Pago Stripe';
        $moneda      = strtoupper($pi['currency'] ?? 'EUR');

        if ($row) {
            $pdo->prepare("UPDATE pagos SET cliente_id=COALESCE(?,cliente_id), stripe_customer_id=COALESCE(?,stripe_customer_id),
                               stripe_charge_id=COALESCE(NULLIF(stripe_charge_id,''),?), monto=?, moneda=?,
                               estado=CASE WHEN estado='reembolsado' THEN estado ELSE ? END,
                               fecha_pago=COALESCE(fecha_pago,?),
                               descripcion=CASE WHEN descripcion IS NULL OR descripcion='' OR descripcion='Pago Stripe' THEN ? ELSE descripcion END
                           WHERE id=?")
                ->execute([$clienteId, self::nuloSiVacio($customerId), $charge ?: null, $monto, $moneda, $estado, $fechaPago, $descripcion, $row['id']]);
            return 1;
        }
        $pdo->prepare("INSERT INTO pagos (suscripcion_id,cliente_id,stripe_customer_id,stripe_invoice_id,stripe_payment_intent_id,stripe_charge_id,numero_factura,monto,moneda,estado,fecha_pago,fecha_vencimiento,hosted_invoice_url,invoice_pdf_url,descripcion)
                       VALUES (NULL,?,?,NULL,?,?,NULL,?,?,?,?,NULL,NULL,NULL,?)")
            ->execute([$clienteId, $customerId ?: null, $piId, $charge ?: null, $monto, $moneda, $estado, $fechaPago, $descripcion]);
        return 1;
    }

    /** Guarda Charges antiguos que no tengan PaymentIntent. */
    public function guardarChargeSinPaymentIntent(array $ch) {
        global $pdo;
        $chargeId = $ch['id'] ?? '';
        if (!$chargeId || !empty($ch['payment_intent'])) return 0;
        $customerId = self::idDe($ch['customer'] ?? '');
        $clienteId  = self::clienteIdPorCustomer($customerId);
        $st = $pdo->prepare("SELECT id FROM pagos WHERE stripe_charge_id=? LIMIT 1");
        $st->execute([$chargeId]);
        $row = $st->fetch();
        $estado = !empty($ch['refunded']) ? 'reembolsado' : (!empty($ch['paid']) ? 'pagado' : (!empty($ch['failure_code']) ? 'fallido' : 'pendiente'));
        $monto  = ($ch['amount'] ?? 0) / 100;
        $fecha  = !empty($ch['created']) ? date('Y-m-d H:i:s', (int)$ch['created']) : null;
        $desc   = trim((string)($ch['description'] ?? '')) ?: 'Cobro Stripe';
        $moneda = strtoupper($ch['currency'] ?? 'EUR');
        if ($row) {
            $pdo->prepare("UPDATE pagos SET cliente_id=COALESCE(?,cliente_id), stripe_customer_id=COALESCE(?,stripe_customer_id),
                               monto=?, moneda=?, estado=?, fecha_pago=?, descripcion=? WHERE id=?")
                ->execute([$clienteId, self::nuloSiVacio($customerId), $monto, $moneda, $estado, $fecha, $desc, $row['id']]);
        } else {
            $pdo->prepare("INSERT INTO pagos (suscripcion_id,cliente_id,stripe_customer_id,stripe_invoice_id,stripe_payment_intent_id,stripe_charge_id,numero_factura,monto,moneda,estado,fecha_pago,fecha_vencimiento,hosted_invoice_url,invoice_pdf_url,descripcion)
                           VALUES (NULL,?,?,NULL,NULL,?,NULL,?,?,?,?,NULL,NULL,NULL,?)")
                ->execute([$clienteId, $customerId ?: null, $chargeId, $monto, $moneda, $estado, $fecha, $desc]);
        }
        return 1;
    }

    /**
     * Sincroniza todas las invoices de un Customer (de suscripción o pagos únicos).
     * Si se pasa $clienteId, los pagos se asignan a ese cliente; si no, se conserva
     * el cliente que ya tuvieran.
     */
    public function sincronizarPagosCustomer($stripeCustomerId, $clienteId = null) {
        $count = 0;
        $startingAfter = null;
        do {
            $params = ['customer' => $stripeCustomerId, 'limit' => 100];
            if ($startingAfter) $params['starting_after'] = $startingAfter;
            $invoices = $this->request('GET', 'invoices', $params);
            $data = $invoices['data'] ?? [];
            foreach ($data as $inv) {
                if (self::guardarInvoice($inv, ['cliente_id' => $clienteId])) $count++;
            }
            $startingAfter = !empty($data) ? $data[count($data) - 1]['id'] : null;
        } while (!empty($invoices['has_more']) && $startingAfter);
        return $count;
    }

    /** Compatibilidad: ahora usa el sincronizador multi-customer. */
    public function sincronizarPagosCliente($clienteId, $stripeCustomerId) {
        return $this->sincronizarPagosCustomer($stripeCustomerId, (int)$clienteId);
    }

    /** Probar conexión con Stripe */
    public function testConnection() {
        try {
            $this->request('GET', 'balance');
            return true;
        } catch (Exception $e) {
            return false;
        }
    }

    /**
     * Devuelve un texto legible para describir el cupón aplicado a una suscripción.
     * Busca en: subscription.discount, subscription.discounts[0],
     *           customer.discount, customer.discounts[0].
     */
    public static function describirCupon($sub) {
        $discount = self::_obtenerDiscount($sub);
        if (!$discount) return null;

        $coupon = $discount['coupon'] ?? null;
        if (!$coupon) return 'Cupón aplicado';

        $codigo = $coupon['name'] ?? $coupon['id'] ?? 'Cupón';
        $partes = [];

        if (!empty($coupon['percent_off'])) {
            $partes[] = '-' . rtrim(rtrim(number_format($coupon['percent_off'], 2), '0'), '.') . '%';
        } elseif (!empty($coupon['amount_off'])) {
            $partes[] = '-' . number_format($coupon['amount_off'] / 100, 2, ',', '.')
                       . ' ' . strtoupper($coupon['currency'] ?? 'EUR');
        }

        if (!empty($coupon['duration'])) {
            if ($coupon['duration'] === 'once')    $partes[] = 'una vez';
            if ($coupon['duration'] === 'forever') $partes[] = 'permanente';
            if ($coupon['duration'] === 'repeating' && !empty($coupon['duration_in_months'])) {
                $partes[] = 'por ' . $coupon['duration_in_months'] . ' meses';
            }
        }

        return $codigo . (count($partes) ? ' (' . implode(' · ', $partes) . ')' : '');
    }

    /**
     * Devuelve los valores numéricos del cupón aplicado a una suscripción
     * (busca también en el customer).
     */
    public static function valoresCupon($sub) {
        $resultado = ['porcentaje' => null, 'monto' => null];

        $discount = self::_obtenerDiscount($sub);
        if (!$discount) return $resultado;

        $coupon = $discount['coupon'] ?? null;
        if (!$coupon) return $resultado;

        if (isset($coupon['percent_off']) && $coupon['percent_off'] !== null) {
            $resultado['porcentaje'] = (float)$coupon['percent_off'];
        }
        if (isset($coupon['amount_off']) && $coupon['amount_off'] !== null) {
            $resultado['monto'] = ((float)$coupon['amount_off']) / 100;
        }
        return $resultado;
    }

    /**
     * Helper interno: localiza el discount activo de una suscripción.
     * Orden de búsqueda: subscription.discount → subscription.discounts[0]
     *                  → customer.discount   → customer.discounts[0]
     */
    private static function _obtenerDiscount($sub) {
        if (!empty($sub['discount']) && is_array($sub['discount'])) {
            return $sub['discount'];
        }
        if (!empty($sub['discounts']) && is_array($sub['discounts'])) {
            $d0 = $sub['discounts'][0];
            if (is_array($d0)) return $d0;
        }
        $cust = $sub['customer'] ?? null;
        if (is_array($cust)) {
            if (!empty($cust['discount']) && is_array($cust['discount'])) {
                return $cust['discount'];
            }
            if (!empty($cust['discounts']) && is_array($cust['discounts'])) {
                $d0 = $cust['discounts'][0];
                if (is_array($d0)) return $d0;
            }
        }
        return null;
    }
}
