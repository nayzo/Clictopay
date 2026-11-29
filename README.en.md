<p align="center"><img src="logos/clic.jpg" alt="ClicToPay" height="59"></p>

# ClicToPay for PrestaShop

[![CI](https://github.com/nayzo/Clictopay/actions/workflows/ci.yml/badge.svg)](https://github.com/nayzo/Clictopay/actions/workflows/ci.yml)
[![Version](https://img.shields.io/github/v/release/nayzo/Clictopay?label=version)](https://github.com/nayzo/Clictopay/releases)
![PrestaShop 1.7.8 | 8 | 9](https://img.shields.io/badge/PrestaShop-1.7.8%20%7C%208%20%7C%209-dc237e)
[![License](https://img.shields.io/badge/license-BSD-blue)](LICENSE)

🇫🇷 [Version française](README.md) · 🇬🇧 English

Online card payment module for **PrestaShop**, with **[ClicToPay](https://www.clictopay.com)** by Société Monétique Tunisie (SMT).

The customer pays on ClicToPay's secure page. The module then checks the payment with ClicToPay before confirming the order.

## Features

- Works with **PrestaShop 1.7.8, 8 and 9**
- Payments in **TND, EUR and USD**, local and international cards (depending on your contract)
- **Test** and **Production** modes
- Orders are confirmed **only** after ClicToPay confirms the payment
- Automatic recovery of payments when the customer does not come back to the shop
- **French** and **English** interface, multistore
- Free and open source

## Before you start

- A **ClicToPay contract** with your bank, and your **REST API** merchant credentials (one for test, one for production)
- A shop running on **HTTPS**

## Installation

1. Download **`clictopay.zip`** from the [latest release](https://github.com/nayzo/Clictopay/releases/latest).
2. In the PrestaShop back office, open **Modules > Module Manager**.
3. Click **Upload a module** and choose `clictopay.zip`.
4. Click **Configure**.

## Configuration

Fill in the form, then click **Save**:

| Field | Example |
|---|---|
| Environment | `Test` to start |
| Merchant login | `0000123456` (provided by ClicToPay) |
| Merchant password | `••••••••` (provided by ClicToPay) |
| Payment page language | `French` |
| Allowed currencies | `TND` |
| Paid order status | `Payment accepted` |

Then click **Test saved connection**: the module checks your credentials without charging anything.

> For TND, set the currency to **3 decimals** in **International > Localization > Currencies**.

## Payment recovery (cron)

If a customer pays and closes the page before coming back to the shop, the module finds the payment and creates the order. Schedule this check every 5 minutes. The **Cron URL** and **Cron token** are shown in the **Reconciliation** section of the configuration.

Example cron job:

```sh
*/5 * * * * curl -s -X POST -H "X-Clictopay-Token: YOUR_TOKEN" https://www.your-shop.tn/module/clictopay/cron
```

On PrestaShop 8 and 9, you can also use the command:

```sh
*/5 * * * * cd /path/to/prestashop && php bin/console clictopay:reconcile
```

## Going live

1. Place a complete test order in **Test** mode.
2. Switch the environment to **Production** and enter your production credentials.
3. Click **Test saved connection**, then make a first real payment with a small amount.

No URL needs to be declared to ClicToPay: the module sends the return addresses with each payment.

## FAQ

**ClicToPay does not show up at checkout.**
Check that the shop runs on HTTPS, that the credentials are saved and that the cart currency is one of the allowed currencies.

**A customer paid but I don't see the order.**
Wait for the next cron run. If the cart changed between the payment and the check, the module does not create the order automatically: check the payment in your ClicToPay merchant area. On an existing order, the check button shows the ClicToPay status.

**I'm upgrading from 1.x.**
Upload the new `clictopay.zip` over the old module: the upgrade removes the old code. Then enter your REST API credentials. Stop using 1.x, which had a security flaw.

## Author

**Ala Eddine Khefifi** · [alakfpro@gmail.com](mailto:alakfpro@gmail.com) · [GitHub](https://github.com/nayzo) · [LinkedIn](https://www.linkedin.com/in/alaeddinekhefifi/)

[BSD](LICENSE) license. Feedback is welcome in the [issues](https://github.com/nayzo/Clictopay/issues).
