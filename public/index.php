<?php
require __DIR__ . '/../vendor/autoload.php';

// Errors are logged, never shown to visitors (they reveal server paths and stack traces). For local debugging set
// displayErrors=true in env.ini, the middleware then turns the display on.
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
error_reporting(E_ALL);

use App\Repository\CartRepository;
use Isklad\MyorderCartWidgetMiddleware\IskladApp;
use Isklad\MyorderCartWidgetMiddleware\IskladEnv;

// "Drop session and reload": a new visitor. Done before the app starts, which would request a new device identity
// into the old session. The browser storage is cleared by the button itself.
if ('POST' === $_SERVER['REQUEST_METHOD'] && 'drop-session' === ($_POST['action'] ?? null)) {
    session_start();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $params['path'],
            'domain' => $params['domain'],
            'secure' => $params['secure'],
            'httponly' => $params['httponly'],
            'samesite' => $params['samesite'] ?: 'Lax',
        ]);
    }
    session_destroy();
    header('Location: index.php', true, 303);
    exit;
}

$app = new IskladApp(
    IskladEnv::fromIniFile(__DIR__ . '/../env.ini')
);

/**
 * Escapes a value for HTML output. Everything that comes from the request (or from the session, which is filled
 * from the request) must go through it before it is printed, otherwise the page is open to XSS.
 */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Widget config value from the query string, falling back to the session. Anything that is not a string matching
 * the pattern (including a value stored in the session earlier) is replaced by the default.
 */
function configString(string $key, string $pattern, string $default): string
{
    $value = $_GET[$key] ?? $_SESSION[$key] ?? $default;

    return is_string($value) && 1 === preg_match($pattern, $value) ? $value : $default;
}

function configNumber(string $key, float $default): float
{
    $value = $_GET[$key] ?? $_SESSION[$key] ?? $default;

    return is_numeric($value) && is_finite((float) $value) ? (float) $value : $default;
}

$_SESSION['flow'] = configString('flow', '/^(shipping|checkout)$/D', 'shipping');
$isCheckoutFlow = $_SESSION['flow'] === 'checkout';
$_SESSION['external-payment-gate'] = configString('external-payment-gate', '/^(true|false)$/D', 'true');
$_SESSION['theme'] = configString('theme', '/^(light|dark)$/D', 'dark');
$_SESSION['order-price'] = configNumber('order-price', 2198);
$_SESSION['order-weight'] = (int) configNumber('order-weight', 1652);
$_SESSION['vat'] = configNumber('vat', 23);
$_SESSION['order-currency'] = configString('order-currency', '/^[A-Za-z]{3}$/D', 'EUR');
$_SESSION['country-code'] = configString('country-code', '/^[A-Za-z]{2}$/D', 'sk');
$_SESSION['locale'] = configString('locale', '/^[A-Za-z]{2,3}([-_][A-Za-z0-9]{2,4})?$/D', 'sk');

$cart = $app->getSigned((array) CartRepository::getCart(
    $_SESSION['vat'],
    $_SESSION['order-currency'],
    $_SESSION['order-price'],
    $_SESSION['order-weight'],
));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>Title</title>
    <script src="<?= $app->env()->getWidgetJsUrl() ?>"></script>
    <script>
        window.addEventListener('DOMContentLoaded', () => {

            const myorderEl = document.querySelector('isklad-myorder:first-of-type')
            const identifyDeviceBtn = document.getElementById('identifyDeviceBtn')
            const openCheckoutBtn = document.getElementById('openCheckoutBtn')

            myorderEl.addEventListener('widgetChange', (event) => {
                console.log('EVENT: widgetChange', event.detail[0])
            })
            // Demo payment gateway. A real e-shop launches its own gateway here; this overlay only lets you pick
            // how the payment ends, and reports it back to the widget with setPaymentResult().
            const gatewayEl = document.getElementById('demoGateway')
            const launchPaymentGateway = (change) => {
                // Without the external payment gate, or with cash on delivery (paid to the courier), the widget does
                // not wait for a payment.
                if (!gatewayEl
                    || myorderEl.getAttribute('external-payment-gate') === 'false'
                    || change.paymentMethod?.variant === 'cashOnDelivery'
                ) {
                    return
                }
                document.getElementById('demoGatewayOrder').textContent = change.order?.id ?? ''
                document.getElementById('demoGatewayMethod').textContent = change.paymentMethod?.name ?? ''
                gatewayEl.hidden = false
            }
            gatewayEl?.addEventListener('click', (event) => {
                const btn = event.target.closest('button[data-paid]')
                if (!btn) {
                    return
                }
                gatewayEl.hidden = true
                const result = btn.dataset.paid === 'true'
                    ? {paid: true}
                    : {paid: false, reason: btn.dataset.reason}
                console.log('setPaymentResult', result, myorderEl.setPaymentResult(result))
            })
            myorderEl.addEventListener('widgetOrderSubmitted', (event) => {
                console.log('EVENT: widgetOrderSubmitted', event.detail[0])
                launchPaymentGateway(event.detail[0])
            })
            // The customer wants to pay the same order again (after a failed or cancelled payment).
            myorderEl.addEventListener('widgetPaymentRetry', (event) => {
                console.log('EVENT: widgetPaymentRetry', event.detail[0])
                launchPaymentGateway(event.detail[0])
            })
            identifyDeviceBtn?.addEventListener('click', () => {
                myorderEl.identifyDevice()
            })
            openCheckoutBtn?.addEventListener('click', () => {
                myorderEl.openWidget()
            })

            // Own delivery option select (role="empty"): the options come from the widget, the chosen one is set
            // back into it and the widget opens where its destination is picked (map, Packeta widget, addresses).
            const ownSelect = document.getElementById('ownDeliveryOptionSelect')
            const ownSetBtn = document.getElementById('ownDeliveryOptionSetBtn')
            const fillOwnSelect = (selectedId) => {
                if (!ownSelect || typeof myorderEl.getDeliveryOptions !== 'function') {
                    return
                }
                const deliveryOptions = myorderEl.getDeliveryOptions()
                ownSelect.replaceChildren(...deliveryOptions.map((deliveryOption) => new Option(
                    deliveryOption.name + ' (' + deliveryOption.deliveryMode + ', ' + deliveryOption.price + ')',
                    String(deliveryOption.id),
                    false,
                    deliveryOption.id === selectedId,
                )))
                ownSelect.disabled = ownSetBtn.disabled = deliveryOptions.length === 0
            }
            myorderEl.addEventListener('widgetInitialized', () => fillOwnSelect())
            fillOwnSelect() // in case the widget was initialized before this listener
            // The options depend on the delivery country, which the customer may change in the widget.
            myorderEl.addEventListener('widgetChange', (event) => fillOwnSelect(event.detail[0].deliveryOption?.id))
            ownSetBtn?.addEventListener('click', () => {
                if (myorderEl.setDeliveryOption(Number(ownSelect.value))) {
                    myorderEl.openDeliveryDestination()
                }
            })

            myorderEl.addEventListener('widgetUserIdentity', (event) => {
                console.log('EVENT: widgetUserIdentity', event.detail[0])
                if (openCheckoutBtn) {
                    openCheckoutBtn.disabled = false
                }
            })
        })
    </script>
    <style>
        /* Demo payment gateway: over the widget (its window is z-index 999). */
        #demoGateway {
            position: fixed;
            inset: 0;
            z-index: 10000;
            display: grid;
            place-items: center;
            background: rgb(0 0 0 / 55%);
            font-family: system-ui, sans-serif;
        }
        #demoGateway[hidden] {
            display: none;
        }
        #demoGateway .gateway {
            width: min(360px, calc(100vw - 32px));
            padding: 24px;
            border-radius: 16px;
            background: #fff;
            color: #111;
            box-shadow: 0 20px 60px rgb(0 0 0 / 40%);
        }
        #demoGateway h2 {
            margin: 0 0 4px;
            font-size: 20px;
        }
        #demoGateway p {
            margin: 0 0 16px;
            font-size: 14px;
            color: #555;
        }
        #demoGateway button {
            display: block;
            width: 100%;
            margin-top: 8px;
            padding: 12px;
            border: 1px solid #ccc;
            border-radius: 10px;
            background: #f4f4f6;
            font-size: 15px;
            text-align: left;
            cursor: pointer;
        }
        #demoGateway button[data-paid="true"] {
            border-color: #15803d;
            background: #15803d;
            color: #fff;
        }
        #demoGateway code {
            float: right;
            font-size: 12px;
            opacity: 0.7;
        }
    </style>
</head>
<body>
<div id="demoGateway" hidden role="dialog" aria-modal="true" aria-labelledby="demoGatewayTitle">
    <div class="gateway">
        <h2 id="demoGatewayTitle">Payment gateway (demo)</h2>
        <p>
            Order <b id="demoGatewayOrder"></b>, paying with <b id="demoGatewayMethod"></b>.<br>
            A real e-shop opens its own gateway here. Choose how the payment ends:
        </p>
        <button type="button" data-paid="true">Paid <code>paid: true</code></button>
        <button type="button" data-paid="false" data-reason="bankDeclined">Bank declined <code>bankDeclined</code></button>
        <button type="button" data-paid="false" data-reason="bankTimeout">Bank check timed out <code>bankTimeout</code></button>
        <button type="button" data-paid="false" data-reason="userCancelled">Cancelled by the customer <code>userCancelled</code></button>
    </div>
</div>
<h5>Widget config</h5>
<form action="index.php" method="get">
    <table>
        <tr>
            <td>Flow</td>
            <td>
                <select name="flow"
                        onchange="document.getElementById('external-payment-gate-row').hidden = this.value !== 'checkout'">
                    <option value="shipping" <?= !$isCheckoutFlow ? 'selected' : '' ?>>shipping</option>
                    <option value="checkout" <?= $isCheckoutFlow ? 'selected' : '' ?>>checkout</option>
                </select>
            </td>
        </tr>
        <!-- Applies only to the checkout flow, where the widget creates the order. -->
        <tr id="external-payment-gate-row" <?= $isCheckoutFlow ? '' : 'hidden' ?>>
            <td>External payment gate</td>
            <td>
                <select name="external-payment-gate">
                    <option value="true" <?= $_SESSION['external-payment-gate'] === 'true' ? 'selected' : '' ?>>true</option>
                    <option value="false" <?= $_SESSION['external-payment-gate'] === 'false' ? 'selected' : '' ?>>false</option>
                </select>
            </td>
        </tr>
        <tr>
            <td>Theme</td>
            <td>
                <select name="theme">
                    <option value="light" <?= $_SESSION['theme'] === 'light' ? 'selected' : '' ?>>light</option>
                    <option value="dark" <?= $_SESSION['theme'] === 'dark' ? 'selected' : '' ?>>dark</option>
                </select>
            </td>
        </tr>
        <tr>
            <td>Currency</td>
            <td><input type="text" name="order-currency" value="<?= e($_SESSION['order-currency']) ?>"></td>
        </tr>
        <tr>
            <td>Country code</td>
            <td><input type="text" name="country-code" value="<?= e($_SESSION['country-code']) ?>"></td>
        </tr>
        <tr>
            <td>Locale</td>
            <td><input type="text" name="locale" value="<?= e($_SESSION['locale']) ?>"></td>
        </tr>
        <tr>
            <td>Order price</td>
            <td><input type="number" name="order-price" value="<?= e($_SESSION['order-price']) ?>"></td>
        </tr>
        <tr>
            <td>Order weight</td>
            <td><input type="number" name="order-weight" value="<?= e($_SESSION['order-weight']) ?>"></td>
        </tr>
        <tr>
            <td>VAT %</td>
            <td><input type="number" step="0.01" name="vat" value="<?= e($_SESSION['vat']) ?>"></td>
        </tr>
        <tr>
            <td colspan="2">
                <input type="submit"/>
            </td>
        </tr>
    </table>
</form>
<form action="index.php" method="post" onsubmit="localStorage.clear(); sessionStorage.clear()">
    <input type="hidden" name="action" value="drop-session">
    <button type="submit">Drop session and reload</button>
</form>
<hr>
<!-- The first widget on the page carries the configuration and renders the app, the others are just its roles. -->
<h5><?= $isCheckoutFlow ? 'Fast checkout (checkoutBtn)' : 'Button (shippingBtn)' ?></h5>
<isklad-myorder
        isklad-middleware-url="<?= $app->env()->getMiddlewareUrl() ?>"
        csrf-token="<?= $app->getCsrfToken() ?>"
        shop-id="<?= $app->env()->getEshopId() ?>"
        role="<?= $isCheckoutFlow ? 'checkoutBtn' : 'shippingBtn' ?>"
        device-id="<?= $app->getDeviceId() ?>"
        country-code="<?= e($_SESSION['country-code']) ?>"
        locale="<?= e($_SESSION['locale']) ?>"
        order-weight="<?= e($_SESSION['order-weight']) ?>"
        order-price="<?= e($_SESSION['order-price']) ?>"
        vat="<?= e($_SESSION['vat']) ?>"
        currency-code="<?= e($_SESSION['order-currency']) ?>"
        theme="<?= e($_SESSION['theme']) ?>"
        cart="<?= $cart->toString() ?>"
        order-type="fulfillment"
<?php if ($isCheckoutFlow): ?>
        external-payment-gate="<?= e($_SESSION['external-payment-gate']) ?>"
<?php endif; ?>
></isklad-myorder>
<?php if ($isCheckoutFlow): ?>
<hr>
<h5>Fast checkout - custom buttons (empty)</h5>
<isklad-myorder role="empty" theme="<?= e($_SESSION['theme']) ?>"></isklad-myorder>
<button id="identifyDeviceBtn">Identity device</button>
<button id="openCheckoutBtn" disabled>Open checkout</button>
<?php else: ?>
<hr>
<h5>Detail (shippingDetail)</h5>
<isklad-myorder role="shippingDetail" theme="<?= e($_SESSION['theme']) ?>"></isklad-myorder>
<hr>
<h5>Compact (shippingCompact)</h5>
<isklad-myorder role="shippingCompact" theme="<?= e($_SESSION['theme']) ?>"></isklad-myorder>
<hr>
<h5>Delivery options (shippingDelivery)</h5>
<isklad-myorder role="shippingDelivery" theme="<?= e($_SESSION['theme']) ?>"></isklad-myorder>
<hr>
<h5>Delivery options - small (shippingDeliveryCompact)</h5>
<isklad-myorder role="shippingDeliveryCompact" theme="<?= e($_SESSION['theme']) ?>"></isklad-myorder>
<hr>
<h5>Delivery tile (shippingDeliveryTiles)</h5>
<isklad-myorder role="shippingDeliveryTiles" theme="<?= e($_SESSION['theme']) ?>"></isklad-myorder>
<hr>
<h5>Own delivery option select (empty + getDeliveryOptions / setDeliveryOption / openDeliveryDestination)</h5>
<isklad-myorder role="empty" theme="<?= e($_SESSION['theme']) ?>"></isklad-myorder>
<select id="ownDeliveryOptionSelect" disabled></select>
<button id="ownDeliveryOptionSetBtn" disabled>Set and choose the destination</button>
<?php endif; ?>
<hr>
<h5>Debug</h5>
<div style="max-height: 300px; overflow-y: auto; border: 1px solid #ddd">
    <isklad-myorder role="debug" theme="<?= e($_SESSION['theme']) ?>"></isklad-myorder>
</div>
</body>
</html>
