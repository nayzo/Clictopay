[![CI](https://github.com/nayzo/Clictopay/actions/workflows/ci.yml/badge.svg)](https://github.com/nayzo/Clictopay/actions/workflows/ci.yml)
[![Latest release](https://img.shields.io/github/v/release/nayzo/Clictopay?include_prereleases)](https://github.com/nayzo/Clictopay/releases)
[![License](https://img.shields.io/badge/license-BSD-blue)](LICENSE)
![PrestaShop 1.7.8 | 8 | 9](https://img.shields.io/badge/PrestaShop-1.7.8%20%7C%208%20%7C%209-dc237e)

# ClicToPay for PrestaShop

<img src="logos/clic.jpg" alt="ClicToPay" height="59">

Accept card payments via Monétique Tunisie (SMT). Customers enter their card details on ClicToPay's hosted page. The module verifies the payment directly with the REST gateway before placing a paid order.

ClicToPay 2.0 provides per-shop settings, TND/EUR/USD support, English and French interfaces, an order-level gateway status check, and scheduled reconciliation for customers who close the payment page without returning. See the [changelog](CHANGELOG.md).

> **Validation:** The gateway contract is tested with simulated responses and the module is tested in real PrestaShop installations. No test merchant account was available. The live gateway contract still needs confirmation; complete a test payment and a missed-return reconciliation with your own test account before enabling production. Sanitized reports are welcome. Do not share credentials, tokens, card data or raw gateway replies.

## Installation

1. Download **`clictopay.zip`** from a [2.x release](https://github.com/nayzo/Clictopay/releases). Do not upload GitHub's auto-generated source archive.
2. In **Modules > Module Manager**, use **Upload a module** and select the ZIP. The packaged module includes its production autoloader; Composer is not needed on the store.
3. Enable HTTPS on the shop and use the PHP version supported by your PrestaShop release. The module needs the PHP cURL, JSON and OpenSSL extensions and a MySQL/MariaDB server that supports `GET_LOCK()` on the primary connection.

## Configuration

1. Open **ClicToPay > Configure**. In multistore mode, select a single shop and configure each shop separately.
2. Select **Test** and enter the REST merchant login and password from SMT. Production credentials are separate. Save first, then use **Test saved connection**. This probes a nonexistent order; it does not charge a card or create a payment session. An unrecognized gateway response is inconclusive.
3. Select the payment page language, allowed currencies, and paid order status. Enable matching currencies, countries, carriers, and customer groups in PrestaShop's native payment preferences. Confirm the currencies are enabled for your SMT merchant account. Use the correct decimal precision in PrestaShop, especially three decimals for TND. Only states marked both paid and logable are selectable.
4. Run the checkout and reconciliation in Test before setting the production account. Resolve outstanding attempts before changing the merchant login or environment. A blank password keeps the saved password when editing the same account.
5. Enable the optional debug log only while troubleshooting. It records internal events and local shop/attempt IDs in PrestaShop's logs, with no credentials, tokens, card data, gateway bodies, or raw exceptions.

| Currency | ISO numeric | Minor units |
| --- | --- | --- |
| TND | 788 | 1 TND = 1000 millimes |
| EUR | 978 | 1 EUR = 100 cents |
| USD | 840 | 1 USD = 100 cents |

## Reconciliation

Run the job every few minutes. Attempts are checked oldest-verification-first within the time window. Exit status `1` (CLI) or HTTP `503` means there was a lookup error or a payment needs review. Monitor these results and size the batch for your volume.

**PrestaShop 8/9:** From the shop root, as the shop user:

```sh
php bin/console clictopay:reconcile --hours=24 --limit=50
php bin/console clictopay:reconcile --shop=2 --hours=48 --limit=100
```

Use 1 to 168 hours and 1 to 200 attempts per shop. If the command is missing after installation, clear PrestaShop's application cache and try again.

**PrestaShop 1.7.8/8/9:** Copy the shop-specific cron URL and token from the configuration page. Use an HTTPS POST with an `X-Clictopay-Token` header, never a query parameter. Keep the header in a file readable only by the cron user (mode `600`), containing one line `X-Clictopay-Token: <token from the back office>`:

```sh
curl --fail --silent --show-error --max-time 75 \
  --header @/path/to/private/clictopay-header.txt \
  --data 'hours=24&limit=2' 'https://shop.example/module/clictopay/cron'
```

Replace the URL with the one shown in the back office. HTTP batches are limited to 5 attempts; increase the interval or the server request budget if gateway timeouts accumulate. Webhooks are not required. Keep your PrestaShop `_COOKIE_KEY_` backed up securely; changing it invalidates outstanding return/cron signatures and stored merchant passwords.

## Payment verification

- The browser return is tied to a signed attempt, shop, cart, and customer. The gateway order ID and all payment decisions come from the server-side `getOrderStatusExtended.do` call, not the browser. The current cookie cart need not be the old cart when a customer reopens the link; the signed original cart must still belong to that customer and shop.
- This integration uses BPC one-phase payments: `0` registered/unpaid, `1` pre-authorized, `2` authorized/paid, `3` cancelled, `4` refunded, `5` authentication in progress, `6` declined. Only `2` with the expected amount, currency and order number may place an order. The cart must still match the attempt.
- Merchant credentials are sent in form-encoded POST bodies to fixed HTTPS endpoints with certificate verification and no HTTP redirects. The hosted form must be on the configured gateway host. The module does not collect or store card details. Passwords are encrypted at rest with a key derived from the shop's PrestaShop secret.
- Checkout, browser returns, manual checks and cron share a DB lock per shop/cart. An existing order/payment pair is reused on recovery. Cancelled and declined attempts can be retried; uncertain attempts are kept for investigation instead of opening another ClicToPay payment on the cart. The button on an existing order verifies the gateway status; it does not capture, refund, or change the order state.

## Upgrade from 1.x

Do not use 1.x in production: it used a legacy callback that could validate unpaid orders. Reconcile old payments separately, back up the database, and disable the old module. Upgrade PrestaShop first if needed. Replace the old module files with the 2.x release on a staging shop and run the module upgrade in Module Manager. Verify that the six old PHP entry points are absent from the deployed tree and clear the PrestaShop/PHP caches before re-enabling checkout.

The upgrade removes legacy endpoints even when the ZIP is unpacked over the old module. It removes the legacy hook and transaction table; old settings cannot be reused for REST. Existing PrestaShop orders are preserved. After the upgrade, configure fresh REST credentials for each shop. Uninstalling 2.x removes its settings and attempt history, so reconcile pending payments and back up the table first.

## FAQ

**The checkout does not show ClicToPay.** Check the shop's HTTPS setup, the customer and addresses, positive cart total, saved credentials and paid order status, and both sets of payment restrictions.

**The customer paid but there is no order.** Run reconciliation. If it reports a payment for review, compare the payment attempt and the merchant portal before asking the customer to retry or refunding outside PrestaShop. The module does not automatically place an order when the cart, payment details, or merchant account no longer match. Avoid taking another payment via another method while the first is unresolved.

**An attempt is stuck after registration.** If registration timed out or returned an unusable form, the module may not have a gateway order ID. It cannot query such attempts automatically. Look up the attempt's `order_number` in the merchant portal. After confirming it cannot be paid, use a new cart if a new payment is required. For aged attempts with a gateway ID, use a longer reconciliation window where possible. The module does not expire uncertain attempts or auto-refund them.

**What do I need to confirm with SMT?** Confirm the status/error codes, required fields, enabled currencies, exact hosted form domain and the browser return behavior for your account. This module targets one-phase payments; it does not support separate capture, partial payments or refund initiation.

## Development

Run `composer update` and `vendor/bin/phpunit` on PHP 8.1+. PHPStan checks the standalone payment logic at its maximum level. Use `bash tests/e2e/run.sh` with Docker Compose, Python 3, `zip` and `unzip` to run integration tests against official PrestaShop images and MySQL 8. Build the installable archive with `bash scripts/package.sh`. No merchant credentials are needed for the tests.

## Résumé en français

ClicToPay 2.0 permet le paiement par carte sur la page sécurisée de Monétique Tunisie (SMT), avec PrestaShop 1.7.8, 8 et 9. Installez le fichier `clictopay.zip` d’une version 2.x, configurez vos identifiants REST par boutique et vérifiez le parcours en mode test avant la mise en production. Le rapprochement automatique permet de traiter les paiements confirmés lorsque le client ne revient pas sur la boutique. Le module est testé avec des réponses simulées et des installations réelles de PrestaShop ; le fonctionnement sur la passerelle SMT reste à confirmer avec un compte marchand.

## Author

**Ala Eddine Khefifi** <[alakfpro@gmail.com](mailto:alakfpro@gmail.com)> · [GitHub](https://github.com/nayzo) · [LinkedIn](https://www.linkedin.com/in/alaeddinekhefifi/)

Released under the repository's [BSD terms](LICENSE).
