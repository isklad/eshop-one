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

$app = new IskladApp(
    IskladEnv::fromIniFile(__DIR__ . '/../env.ini')
);

$cart = $app->getSigned((array) CartRepository::getCart());
// The session is filled from the request in index.php: never print it as it is.
$theme = 'light' === ($_SESSION['theme'] ?? null) ? 'light' : 'dark';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>Title</title>
    <script src="<?= $app->env()->getWidgetJsUrl() ?>"></script>
    <script>

        /**
         * @typedef {object} TWidgetUserIdentityEvent
         * @property {boolean | null} userIdentityFetched
         * @property {boolean} userHasIdentity
         * @property {string} widgetOpenStrategy
         */

        window.addEventListener('DOMContentLoaded', () => {

            const myorderEl = document.querySelector('isklad-myorder:first-of-type')
            const identifyDeviceBtn = document.getElementById('identifyDeviceBtn')
            const openWidgetBtn = document.getElementById('openWidgetBtn')

            myorderEl.addEventListener('widgetChange', (event) => {
                console.log('EVENT: widgetChange', event.detail[0])
            })

            identifyDeviceBtn.addEventListener('click', () => {
                myorderEl.identifyDevice()
            })
            openWidgetBtn.addEventListener('click', () => {
                myorderEl.openWidget()
            })

            myorderEl.addEventListener('widgetUserIdentity', (event) => {
                /** @type {TWidgetUserIdentityEvent} */
                let widgetUserIdentityEvent = event.detail[0]
                console.log('EVENT: widgetUserIdentity', widgetUserIdentityEvent)

                openWidgetBtn.disabled = widgetUserIdentityEvent.userIdentityFetched === null
                switch (widgetUserIdentityEvent.userIdentityFetched) {
                    case true:
                        openWidgetBtn.textContent = 'Open widget (user has identity)'
                        break
                    case false:
                        openWidgetBtn.textContent = 'Open widget (user identity not found)'
                        break
                    case null:
                        openWidgetBtn.textContent = 'Open widget (identifying...)'
                }
            })

            myorderEl.addEventListener('widgetInitialized', () => {
                console.log('EVENT: widgetInitialized')
            })
        })
    </script>
</head>
<body>
<h1>Welcome to eshop utilizing widget-open-strategy.</h1>
    <isklad-myorder
        isklad-middleware-url="<?= $app->env()->getMiddlewareUrl() ?>"
        csrf-token="<?= $app->getCsrfToken() ?>"
        shop-id="<?= $app->env()->getEshopId() ?>"
        role="empty"
        device-id="<?= $app->getDeviceId() ?>"
        country-code="SK"
        locale="sk"
        order-weight="1652"
        order-price="2198"
        currency-code="EUR"
        theme="dark"
        cart="<?= $cart->toString() ?>"
        order-type="fulfillment"
        external-payment-gate="false"
    ></isklad-myorder>

    <button id="identifyDeviceBtn">Some button that triggers widget identify</button>
    <hr>
    <button id="openWidgetBtn" disabled>
        Open widget (disabled)
    </button>

    <hr>
    <h3>Debug</h3>
    <isklad-myorder role="debug" theme="<?= $theme ?>"></isklad-myorder>
</body>
</html>
