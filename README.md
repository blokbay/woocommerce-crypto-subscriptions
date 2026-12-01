# Blokbay Crypto Subscriptions for WooCommerce

Recurring crypto payments for WooCommerce: weekly, monthly or yearly plans paid in USDT, USDC, ETH, BTC or SOL, straight to your own wallet. 1% per payment, no monthly fee. License GPL-2.0-or-later.

## How renewals work
Crypto wallets cannot be charged automatically, and this plugin never tries to. Every renewal is an invoice:
1. A few days before the due date the plugin creates the renewal order and emails the customer a **Pay now** link.
2. The customer pays on the Blokbay payment page, from a connected wallet or by address and QR code.
3. The signed webhook confirms the payment and the subscription is renewed for one more period.
4. If the customer does not pay: reminders, then the subscription is put on hold and later expires. All the delays are settings.

## What you get
- A **Crypto subscription** product type: price, period (week, month, year) and optional number of payments.
- A **Crypto subscriptions** page in the customer account: status, next payment, Pay now, Cancel.
- A list of subscriptions for the store, with *Send the payment link now* and *Cancel*.
- Works with WooCommerce Subscriptions as a payment method with manual renewals.
- Classic checkout and checkout block, HPOS, 16 languages.

## Install
1. Download the zip from [Releases](../../releases) and upload it in Plugins > Add New Plugin > Upload Plugin. WooCommerce must be active.
2. Blokbay dashboard > **Payments on your site** (https://blokbay.com/dashboard/gateway): add your wallet addresses, create the **secret key**, copy the **public key** and the **webhook signing secret**.
3. WooCommerce > Settings > Payments > **Crypto subscriptions (Blokbay)**: paste the keys and save. If the Blokbay Crypto Payment Gateway plugin is already configured, the keys can stay empty.
4. Create a product of type **Crypto subscription**.
5. Place a small real order to test (there is no test mode with fake money).

Non-custodial: Blokbay never holds the money, so it cannot freeze it. No documents required to start.

Docs: https://blokbay.com/docs/api · All plugins: https://blokbay.com/crypto-payment-gateway#plugins · Terms: https://blokbay.com/terms · Privacy: https://blokbay.com/privacy · Support: mail@blokbay.com
