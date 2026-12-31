# Blokbay Crypto Subscriptions – Decentralized USDT & USDC Payments

> **Decentralized crypto payment gateway** by [Blokbay](https://blokbay.com/crypto-payment-gateway): non-custodial, each payment is settled on the blockchain and goes straight to your own wallet, never to a Blokbay wallet. The 1% fee is withheld in the same transaction.


**Full guide, FAQ and setup in 16 languages: [Crypto subscriptions for WooCommerce](https://blokbay.com/crypto-payment-gateway/crypto-subscriptions)**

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
5. Test it: in the Blokbay dashboard, under Payments on your site, turn on Test mode, place a subscription order and press "Simulate payment" on the payment page: no money moves. While test mode is on, real orders can also be marked as paid without any payment, so turn it off before real sales.

## Test mode

In the Blokbay dashboard ([Payments on your site](https://blokbay.com/dashboard/gateway)) turn on Test mode. It is off by default and turns off on its own after 24 hours. While it is on, the payments your site creates are test payments: the payment page says TEST, shows no address or QR code and has a "Simulate payment" button, which sends your site the usual payment.paid webhook with "test": true. No money moves and no fee is charged.

Warning: while test mode is on, real orders on your site can also be marked as paid without any payment. Turn it off before you go back to real sales.

A real payment of 1 USD with USDC on Polygon or Base also stays available, for a few cents of network fee.

## Facts
| | |
|---|---|
| What it is | WordPress plugin that adds crypto subscriptions (recurring crypto payments) to WooCommerce |
| Coins | USDT, USDC, ETH, BTC, SOL |
| Networks | Ethereum, Polygon, BNB Chain, Base, Arbitrum, Bitcoin, Solana |
| Fee | 1% per payment, no monthly fee, no setup fee |
| Custody | Non-custodial: each payment goes from the customer to the merchant's own wallet |
| Documents | None required to start |
| Renewal model | Invoice with a Pay now link at every due date (no automatic wallet charge) |
| Requirements | WordPress 6.6+, WooCommerce, PHP 7.4+ |
| License | GPL-2.0-or-later |
| Version | 1.1.2 |

## Optional chat button (since 1.1.2)
Off by default. In **Settings > Blokbay Chat** write your @nickname and turn the button on: your store shows a plain link that opens an end-to-end encrypted chat with you on [Blokbay Chat](https://chat.blokbay.com/). You and your customers sign in with a crypto wallet such as MetaMask: no password, no email, no phone number. No script and no request from your site; never on the cart and checkout pages.

## FAQ
**How do I accept recurring crypto payments in WooCommerce?**
Install this plugin, connect it to a Blokbay account with your wallet addresses, and create a product of type *Crypto subscription* with a price and a period. Customers pay each renewal from an emailed Pay now link.

**Can a crypto wallet be charged automatically every month?**
No. A wallet only moves funds when its owner signs. This plugin sends a payment link before each due date, with reminders, a grace period and automatic suspension if the renewal is not paid.

**Which stablecoins can customers use for a subscription?**
USDT and USDC on the supported networks, plus ETH, Bitcoin and SOL.

**Does it work with WooCommerce Subscriptions?**
Yes, as a payment method with manual renewals. It also works on its own, without WooCommerce Subscriptions.

**Who holds the money?**
The merchant. Payments go straight to the merchant's wallet; Blokbay never holds them.

Non-custodial: Blokbay never holds the money, so it cannot freeze it. No documents required to start.

Docs: https://blokbay.com/docs/api · All plugins: https://blokbay.com/crypto-payment-gateway#plugins · Terms: https://blokbay.com/terms · Privacy: https://blokbay.com/privacy · Support: mail@blokbay.com
