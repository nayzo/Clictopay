<p align="center"><img src="logos/clic.jpg" alt="ClicToPay" height="59"></p>

# ClicToPay for PrestaShop

[![CI](https://github.com/nayzo/Clictopay/actions/workflows/ci.yml/badge.svg)](https://github.com/nayzo/Clictopay/actions/workflows/ci.yml)
[![Version](https://img.shields.io/github/v/release/nayzo/Clictopay?label=version)](https://github.com/nayzo/Clictopay/releases)
![PrestaShop 1.7.8 | 8 | 9](https://img.shields.io/badge/PrestaShop-1.7.8%20%7C%208%20%7C%209-dc237e)
[![License](https://img.shields.io/badge/license-BSD-blue)](LICENSE)

🇫🇷 [Version française](README.md) · 🇬🇧 English

Online card payment module for **PrestaShop**, with **ClicToPay** by [Monétique Tunisie](https://monetiquetunisie.com) (SMT).

The customer pays on ClicToPay's secure page. The module then checks the payment with ClicToPay before confirming the order.

> [!IMPORTANT]
> **This module has not been tested on the live ClicToPay gateway yet**, because no merchant test account was available. It was tested on PrestaShop 1.7.8, 8 and 9 with a simulated gateway. Before going live, test a payment and a payment recovery with your own ClicToPay test account.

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

**PrestaShop 8 and 9** (recommended, no token needed), as the shop user:

```sh
*/5 * * * * cd /path/to/prestashop && php bin/console clictopay:reconcile
```

**PrestaShop 1.7.8**: save the token in a private file outside the web folder. Never put it in a URL or directly in the command.

1. Create `/home/shop/clictopay-header.txt` with this single line:

   ```text
   X-Clictopay-Token: YOUR_TOKEN
   ```

2. Make it readable only by the cron user:

   ```sh
   chmod 600 /home/shop/clictopay-header.txt
   ```

3. Add the cron job, using the **Cron URL** shown in the module:

   ```sh
   */5 * * * * curl --fail --silent --show-error --max-time 75 --header @/home/shop/clictopay-header.txt --data 'hours=24&limit=2' 'https://www.your-shop.tn/module/clictopay/cron'
   ```

Monitor cron errors: they can mean that a payment needs to be checked.

## Going live

1. In **Test** mode, place a complete order.
2. Make another test payment, close the page before returning to the shop, and check that the cron creates the order.
3. Check that no payment is pending, then switch the environment to **Production** and enter your production credentials.
4. Click **Test saved connection**, then make a first real payment with a small amount.

No URL needs to be declared to ClicToPay: the module sends the return addresses with each payment.

## FAQ

**ClicToPay does not show up at checkout.**
Check that the shop runs on HTTPS, that the credentials are saved and that the cart currency is one of the allowed currencies.

**A customer paid but I don't see the order.**
Wait for the next cron run. If the cart changed between the payment and the check, the module does not create the order automatically: check the payment in your ClicToPay merchant area. On an existing order, the check button shows the ClicToPay status.

**I'm upgrading from 1.x.**
Stop using 1.x, which had a security flaw. To move to version 2:

1. Check your old payments: the upgrade **deletes the old transaction table** (your orders are kept).
2. Back up the database and files, then disable the old module.
3. Upgrade a **staging shop** first: upload the new `clictopay.zip` and run the module upgrade.
4. Check that `controllers/front/smtcontrol.php` and `payment.php` are gone from the module folder, then clear the PrestaShop and PHP caches.
5. Enter your REST API credentials and test a payment before doing the same on your live shop.

## Author

**Ala Eddine Khefifi** · [alakfpro@gmail.com](mailto:alakfpro@gmail.com) · [GitHub](https://github.com/nayzo) · [LinkedIn](https://www.linkedin.com/in/alaeddinekhefifi/)

[BSD](LICENSE) license. Feedback is welcome in the [issues](https://github.com/nayzo/Clictopay/issues).
