# Example widget implementation
Example implementation of myorder-cart-**widget** and myorder-cart-widget-**middleware**.

## How it works
```
 Browser (your e-shop page)                Your server                         iSklad
┌──────────────────────────┐        ┌──────────────────────────┐        ┌──────────────────┐
│ <isklad-myorder> widget  │ ─────► │ middleware endpoint      │ ─────► │ MyOrder          │
│ (loaded from MyOrder)    │  CSRF  │ (e.g. /iskladApi.php)    │  JWT   │ Egon API         │
└──────────────────────────┘ token  └──────────────────────────┘        │ Auth             │
                                                                        └──────────────────┘
```
- The widget never talks to iSklad services directly. Every request goes through the middleware endpoint on your website.
- The middleware attaches your secret client JWT to the requests, so it is never exposed to the browser.
- The cart (fast checkout) is passed to the widget as a JWT signed with your private key, so it cannot be altered by the customer.

## Before you start
You will need:
- `clientId`, `clientSecret` and `eshopId` - provided by iSklad.
- RSA private/public key pair - the public key must be saved in Egon (see [signing data](https://github.com/isklad/myorder-cart-widget-middleware#signing-data-with-private-key)). Required only when using the `cart` (fast checkout).
- Your website's domain(s) allowed by iSklad for the map - see [Google Maps](#google-maps).
- PHP >= 8.2 (required by `lcobucci/jwt` used by the middleware) with `curl`, `json` and sessions enabled.

## Add middleware
The myorder-cart-widget-middleware service is required for secure communication with isklad services.  
**The examples below expect the middleware instance `$app`.**  
To set up the middleware correctly, follow the documentation on https://github.com/isklad/myorder-cart-widget-middleware.

Example of the middleware endpoint: [public/iskladApi.php](public/iskladApi.php).

> **The middleware endpoint must be on the same origin (scheme + domain + port) as the pages with the widget.**
> The widget calls it with `fetch` without cross-origin credentials, so the PHP session cookie (CSRF token, device-id) is only sent on same-origin requests.

## Load widget
```html
<script src="<?= $app->env()->getWidgetJsUrl() ?>"></script>
```

## Place widget on the page
Full configuration:
```html
<isklad-myorder
        isklad-middleware-url="<?= $app->env()->getMiddlewareUrl() ?>"
        csrf-token="<?= $app->getCsrfToken() ?>"
        shop-id="<?= $app->env()->getEshopId() ?>"
        role="shippingBtn"
        login-mode="device"
        custom-request="yourCustomHttpRequestFunction"
        device-id="<?= $app->getDeviceId() ?>"
        country-code="sk"
        locale="sk"
        order-weight="1652"
        order-price="2198"
        vat="23"
        currency-code="EUR"
        cart="<?= $app->getSigned($cartData)->toString() ?>"
        theme="light"
        platform="web"
        lead-time="24"
        order-type="fulfillment"
></isklad-myorder>
```

### Multiple widgets on one page
You may place more `<isklad-myorder>` elements on one page (i.e. a shipping button and a shipping detail).
**Only the first `<isklad-myorder>` element on the page is configured and renders the widget app.**
The other elements only display their `role` (and use their `theme`), all other attributes are ignored on them.
Therefore, put the full configuration on the first element, see [public/index.php](public/index.php):

```html
<isklad-myorder role="shippingBtn" isklad-middleware-url="..." csrf-token="..." ...></isklad-myorder>
<isklad-myorder role="shippingDetail" theme="light"></isklad-myorder>
<isklad-myorder role="checkoutBtn" theme="light"></isklad-myorder>
```

The widget is not initialized at all (no error is shown) if the first element is missing `isklad-middleware-url`
or `csrf-token` (when `login-mode="device"` is set explicitly). Watch the browser console for errors.

## Google Maps
The map, the address search and the pickup point markers use iSklad's Google API key and Map ID, which are part of the
widget. You do not need your own Google Cloud project or API key, and the map cannot be replaced with your own.

The key works only on domains allowed by iSklad. Send iSklad every domain the widget will run on (including test
and staging domains), otherwise the map and the address search will not load there.

The `google-api-key` and `google-map-id` attributes of older versions are no longer used, remove them from your page
(they are ignored).

## Configuration options
`isklad-middleware-url` - (required) This is the URL to the middleware endpoint. 
All requests from the widget (GET, POST, PUT, PATCH, DELETE) are made through this endpoint.

`csrf-token` - (required in `device` login mode) This is the token used for communication with the middleware.
All requests to the middleware must have it.

`shop-id` - This is the id of the shop used by myorder.
Ignored when `cart` is set, the shop id is then taken from the signed cart.

`role` - (optional) Defaults to `shippingBtn`. This determines the type of widget to display. 
Possible values:
- `shippingBtn` - button that opens the shipping flow (selection of delivery option, point or address).
- `shippingDetail` - summary of the selected delivery, with a button to change it (opens the shipping flow).
- `checkoutBtn` - button that opens the checkout flow (fast checkout, requires `cart`).
- `empty` - renders nothing, open the widget with own button or logic, see [Methods](#methods).
- `debug` - displays the widget's internal state, for development only.

`login-mode` - (optional) Defaults to `device`, which will auto-detect user's `device-id` and store it in session via middleware.
There is also `user` mode, where we do not detect the device-id, but instead use user's MyOrder UUID via `device-id` parameter.
The `user` mode is intended for MyOrder applications, use `device` on websites.

`custom-request` - (optional) Method that will be used to make http requests (i.e. wrapper for CapacitorHTTP.request). 
Type: `(method: string, url: string, payload?: object) => Promise<object|null>`  
Note: when set, the widget does not attach the CSRF token header, your method is responsible for authorizing the request.

`device-id` - This is the device UUID stored in session by the middleware (`$app->getDeviceId()`), it is empty until the device is identified.
It is used to retrieve and store user's addresses and favorites via API. It can be replaced with user's MyOrder UUID if using `user` mode.

`country-code` - If the country code is set, the widget will preselect this country of delivery and skip the step for selecting it.

`locale` - Will determine the language of the widget. Defaults to `en`. 
Possible values: `ar`, `bg`, `Zh-CN`, `hr`, `cs`, `da`, `nl`, `en`, `et`, `fi`, `fr`, `de`, `el`, `hu`, `it`, `ja`, `lv`, `lt`, `lb`, `no`, `pl`, `pt`, `ro`, `ru`, `sk`, `sl`, `es`, `sv`, `tr`, `uk`.

`order-weight` - If the weight of the order is set (grams), it will be used to determine the delivery price according to the myorder price settings.
If it is not set, the average package weight of the shop is used.
Ignored when `cart` is set, the weight is then taken from the signed cart (`weight`).

`order-price` - If the price of the order is set (in the order currency), it will be used to determine the delivery price according to the myorder price settings
(i.e. free delivery above an amount).
Ignored when `cart` is set, the price is then the sum of the signed cart products (`price` × `quantity`).

`vat` - (optional) Defaults to `0`. VAT percentage (i.e. `23`) added to the delivery prices, unless the delivery price is set as fixed in the price settings.
Ignored when `cart` is set, the VAT is then taken from the signed cart (`vat`), and the order is created with it.

`currency-code` - If the currency is set (3-letter ISO code, i.e. `EUR`), it will be used for the prices in the widget.
If it is not set, the currency of the country defined via `country-code` will be used.
Ignored when `cart` is set, the currency is then taken from the signed cart.
An invalid or unknown code stops the widget initialization.

`cart` - This is a JWToken signed with private key, containing cart data. Required for the checkout flow (fast checkout).
See [signing section for middleware](https://github.com/isklad/myorder-cart-widget-middleware#signing-data-with-private-key)
See [cart data format](https://github.com/isklad/myorder-cart-widget-middleware#cart-data-format)
See example cart data in [CartRepository.php](src/Repository/CartRepository.php), [ProductRepository.php](src/Repository/ProductRepository.php),
[PersonRepository.php](src/Repository/PersonRepository.php) and [AddressRepository.php](src/Repository/AddressRepository.php).

Example usage: 
```php
$cart = $app->getSigned((array) CartRepository::getCart());
```
```html
<isklad-myorder cart="<?= $cart->toString() ?>" ...></isklad-myorder>
```
The signed cart expires (see `tokenExpireInterval` in the middleware), so generate it on every page load, do not cache it.
MyOrder accepts the cart only with the `iat`, `nbf` and `exp` claims. `getSigned()` sets all three; if you sign the cart with your own code, set them too.

`theme` - (optional) Defaults to `dark`. Possible values: `light`, `dark`.

`platform` - (optional) Defaults to `web`. Possible values: `web`, `android`, `ios`.

`lead-time` - (optional) Defaults to `0`. This is the lead time for the order in hours. Widget will calculate delivery times from now plus this value.
It can also be specified in the `cart` for each product, in which case the max value will be used.

`order-type` - (optional) If defined, widget will create an order in myorder/egon. Possible values: `fulfillment`, `virtual`, `c2c`.

`external-payment-gate` - (optional) Defaults to `true`. Applies to orders created by the widget (`order-type`): the order is paid in your e-shop's payment gateway and the widget waits for its outcome, see [Payment of the order](#payment-of-the-order).
Set it to `false` if you do not launch a payment gateway: the widget then shows the thank-you page right after the order is created. The value is saved with the order.

## Events
`widgetInitialized` - This event is triggered when the widget is fully initialized and ready to use.  
`widgetChange` - This event is triggered when the widget is closed, contains all data selected by user. See details here: [widget_change.md](widget_change.md)
```typescript
interface TWidgetChangeEvent {
    deliveryCountry?: Object
    deliveryOption?: Object
    deliveryPoint?: Object
    packetaPoint?: Object
    deliveryAddress?: Object
    paymentMethod?: Object
    checkoutExtras?: Object[]
    mainAddress?: Object
    shoppingCartPrice?: number
    currency: Object
    order?: Object
}
```

`widgetOrderSubmitted` - This event is triggered when the order has been submitted, contains all data selected by user just like `widgetChange` but also contains order.
Unless the payment method is cash on delivery, the widget now shows "Waiting for the payment": launch your payment gateway and report its outcome, see [Payment of the order](#payment-of-the-order).  
`widgetPaymentRetry` - This event is triggered when the customer wants to pay the submitted order again after a failed or cancelled payment (possibly with another `paymentMethod`). Same data as `widgetOrderSubmitted`. Launch your payment gateway again.  
`widgetUserIdentity` - This event is triggered when user identity is either found, not found or fetching. See `TWidgetUserIdentityEvent` below.

```typescript
interface TWidgetUserIdentityEvent {
  userIdentityFetched: boolean|null // null if fetching, true if found, false if not found
  userHasIdentity: boolean // true if user has identity
  widgetOpenStrategy: string // the strategy used to open the widget (you may change this in egon)
}
```

The event data is in `event.detail[0]`. Example usage:
```js
document.querySelector('isklad-myorder').addEventListener('widgetOrderSubmitted', (event) => {
    console.log('EVENT: widgetOrderSubmitted', event.detail[0])
})
```
You may also use in Vue for example like this: `<isklad-myorder @widgetOrderSubmitted="onOrderSubmittedDoSomething"`

Listen to the events on the first `<isklad-myorder>` element (see [Multiple widgets on one page](#multiple-widgets-on-one-page)).

> **Do not trust the event data on your server.** The events are emitted in the browser and can be modified by the customer.
> Use them to update your UI (i.e. selected delivery and its price), but verify prices and the created order on your server.

### Verifying the prices on your server
Take only the ids and codes from the event data (`deliveryCountry.code`, `currency.code`, `deliveryOption.id`, `paymentMethod.id`, ...)
and ask MyOrder for the prices from your server, with the order values you know on the server (never the ones sent by the browser):

```
GET /api/sys/shop-country-setting/shop/{eshopId}/country/{countryCode}/order/weight/{weight}/price/{price}/currency/{currencyCode}/lead-time/{leadTime}/vat/{vat}
```

- `eshopId` - your `eshopId`.
- `countryCode` - 2-letter ISO code of the delivery country in uppercase (i.e. `SK`), `deliveryCountry.code` from the event data.
- `currencyCode` - 3-letter ISO code of the order currency in uppercase (i.e. `EUR`), the same as the widget's `currency-code`.
- `weight`, `price`, `vat` - the same values as the widget's `order-weight` (grams), `order-price` and `vat`, or as in the signed `cart`.
- `leadTime` - lead time of the order in hours, `0` if there is none.

The request must be authorized by the client JWT, so make it with the middleware's API client:
```php
$url = sprintf(
    '%s/api/sys/shop-country-setting/shop/%d/country/%s/order/weight/%d/price/%s/currency/%s/lead-time/%d/vat/%s',
    $app->env()->getMyorderDomain(),
    $app->env()->getEshopId(),
    $countryCode,
    $orderWeight,
    $orderPrice,
    $currencyCode,
    $leadTime,
    $vat,
);
$shopCountrySetting = $app->getApiClient()->get($url);

// Find the delivery option selected in the widget, it is missing when it is not offered for this shop, country and order.
$deliveryPrice = null;
foreach ($shopCountrySetting['deliveryOptions'] as $deliveryOption) {
    if ($deliveryOption['id'] === $deliveryOptionId) {
        $deliveryPrice = $deliveryOption['price'];
    }
}
```

The response is the same as the one the widget gets for the country: `deliveryOptions` offered for the order with their `price`
calculated for it (in the requested currency), `paymentMethods` and `checkoutExtras` with their prices. Find the selected ones by `id`.
A `404` means the country or the currency is unknown, or the shop has no settings for the country.

## Payment of the order
> The outcome of the payment is only shown by the widget, it is not stored with the order in MyOrder yet.

In the checkout flow the order is created by MyOrder, but (unless you set `external-payment-gate="false"`) it is paid in your e-shop's payment gateway:
1. The customer confirms the order, the widget creates it and emits `widgetOrderSubmitted` (the order is in `event.detail[0].order`).
2. The widget shows the "Waiting for the payment" screen. With a cash on delivery payment method (`paymentMethod.variant === 'cashOnDelivery'`) it shows the thank-you page right away and waits for nothing.
3. Your e-shop launches its payment gateway.
4. When the gateway ends, call `setPaymentResult(result)` on the first `<isklad-myorder>` element:

| `result` | The widget shows |
|---|---|
| `{paid: true}` | the thank-you page |
| `{paid: false, reason: 'bankDeclined'}` | "Payment didn't go through" |
| `{paid: false, reason: 'bankTimeout'}` | "The bank check timed out" |
| `{paid: false, reason: 'userCancelled'}` | "Payment cancelled" |

On the three failure screens the customer can pay again (optionally after choosing another payment method). The widget then shows
"Waiting for the payment" again and emits `widgetPaymentRetry`: launch the gateway again and report the new outcome the same way.

```js
const myorderWidget = document.querySelector('isklad-myorder')
const pay = async (event) => {
    const change = event.detail[0]
    if (change.paymentMethod?.variant === 'cashOnDelivery') {
        return
    }
    // yourPaymentGateway() is your code: it resolves with the outcome of the payment
    const outcome = await yourPaymentGateway(change.order, change.paymentMethod)
    myorderWidget.setPaymentResult(outcome.paid ? {paid: true} : {paid: false, reason: outcome.reason})
}
myorderWidget.addEventListener('widgetOrderSubmitted', pay)
myorderWidget.addEventListener('widgetPaymentRetry', pay)
```

## Methods
`openWidget('shipping' | 'checkout' | undefined, route?)` - opens the widget programmatically in selected flow, or undefined for cases when using [Widget open strategy](#widget-open-strategy). Tip: combine with `role="empty"` to open the widget with own button or logic.
The optional `route` opens a specific screen instead of the flow's first one, i.e. `delivery_option-select`, `delivery_point-select`, `packeta-widget`, `delivery_address-select`, `delivery_address-edit`. An unknown route opens the flow's first screen.  
`openDeliveryDestination()` - opens the shipping flow on the screen where the destination of the selected delivery option is chosen:
the map of delivery points, the Packeta widget, or the addresses (a new address when the customer has none). Without a selected delivery option it opens the delivery options.
The "back" button on that screen closes the widget (the customer did not come through the previous screens).  
`getDeliveryOptions()` - returns the delivery options offered for the shop and the current delivery country (and the `order-type`), as shown by the widget:
`id`, `name`, `image`, `price` (in the order currency), `deliveryMode` (`point`, `packeta`, `address`), `deliveryDate`, ...
It is empty until the widget is initialized (`widgetInitialized` event); the list changes when the customer changes the delivery country (`widgetChange` event).  
`getDeliveryCountries()` - returns the countries the shop has at least one delivery option configured for: `id`, `name`, `code`, `intlLocale`, ...
It is empty until the widget is initialized (`widgetInitialized` event). A listed country can still have no delivery option offered for a particular order (`getDeliveryOptions()`), i.e. when there is no delivery price for it.  
`setDeliveryOption(id)` - selects the delivery option by its `id` from `getDeliveryOptions()`. Returns `false` (and logs the reason to the console) when the option is not offered or the widget is not initialized.
The already chosen destination is kept only when it belongs to the new delivery option (a delivery point of its carriers, an address for an address delivery option), otherwise it is removed and the customer chooses it again.
The `widgetChange` event is emitted.  
`setPaymentResult(result)` - reports the outcome of your payment gateway for the submitted order, see [Payment of the order](#payment-of-the-order). Returns `false` (and logs the reason to the console) when the widget is not waiting for a payment or the result is not valid.  
`closeWidget()` - closes the widget programmatically.  
`identifyDevice()` - attempts to identify the device and stores the deviceId in session. This method is called automatically when the widget is opened.  
It opens a small popup window (see [device identification](https://github.com/isklad/myorder-cart-widget-middleware#device-identification-request)), 
so call it only from a user action (i.e. click), otherwise the browser will block the popup.

Example usage:
```js
const myorderWidget = document.querySelector('isklad-myorder')
      myorderWidget.openWidget('checkout')
```

Own delivery option selection (with `role="empty"`), see the example in [public/index.php](public/index.php):
```js
const myorderWidget = document.querySelector('isklad-myorder')
myorderWidget.addEventListener('widgetInitialized', () => {
    const deliveryOptions = myorderWidget.getDeliveryOptions()
    // ... render own selection of deliveryOptions
})
// on the customer's choice:
if (myorderWidget.setDeliveryOption(deliveryOptionId)) {
    myorderWidget.openDeliveryDestination() // the map, the Packeta widget or the addresses
}
```

### Widget open strategy
If you want to open the widget in a specific flow based on the fact that the user has identity, you can set this strategy in egon settings.  
The strategy is applied whenever the widget is opened (by the role buttons or by `openWidget()`) and overrides the requested flow.

`none` - opens the widget in the flow requested by the button or by `openWidget()` parameter.  
`shipping` - always opens shipping flow.  
`checkout` - opens checkout flow in both cases (when user has identity, the data is already preset).  
`checkoutOrShipping` - opens checkout flow if user has identity, shipping flow otherwise.  
`checkoutOrNothing` - opens checkout flow if user has identity, otherwise do nothing.  
`disabled` - the widget is never opened.  

See example in [public/strategy.php](public/strategy.php).

## Running this example
1. `composer install`
2. Copy `env.dist.ini` to `env.ini` (outside the public directory) and fill in your values.
3. Point your web server's document root to the `public` directory.

The docker setup in this repository (`docker-compose.yml`) is intended for iSklad's local development environment.
