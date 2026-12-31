=== Blokbay Crypto Subscriptions – Decentralized USDT & USDC Payments ===
Contributors: blokbay
Tags: crypto subscriptions, recurring payments, usdt, usdc, woocommerce subscriptions
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 7.4
Requires Plugins: woocommerce
Stable tag: 1.1.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Decentralized Crypto Payment Gateway for subscriptions: weekly, monthly or yearly plans in USDT, USDC, ETH, BTC or SOL. 1% fee.

== Description ==

Decentralized Crypto Payment Gateway. Blokbay Crypto Subscriptions adds recurring crypto payments to WooCommerce. Sell weekly, monthly or yearly plans, memberships, boxes or services and get paid in stablecoins (USDT and USDC), ETH, Bitcoin or SOL. Every payment goes from your customer directly to your own wallet.

Video: set up a crypto subscription product, step by step.

https://www.youtube.com/watch?v=1QrnXeecpEk

= How renewals work =

Crypto wallets cannot be charged automatically, and this plugin never tries to. Every renewal is an invoice:

1. A few days before the due date the plugin creates the renewal order and emails the customer a "Pay now" link.
2. The customer pays on the Blokbay payment page, from a connected wallet or by address and QR code from any wallet or exchange.
3. When the payment is confirmed (signed webhook), the order is marked as paid and the subscription is renewed for one more period.
4. If the renewal is not paid, the plugin sends reminders, suspends the subscription after the grace period and lets it expire later. A suspended customer can pay at any time and is reactivated at once.

You choose when the payment link is sent, the reminder days, the grace period and the expiry.

= Two ways to use it =

* **On its own**: create a product of type "Crypto subscription", set the price, the billing period (week, month or year) and, if you want, the number of payments. No other subscription plugin is needed.
* **With WooCommerce Subscriptions**: the payment method appears for subscription products, and at each renewal the customer receives the Blokbay payment link by email (with the same reminders). WooCommerce Subscriptions keeps managing the subscription statuses.

= Funds go directly to your wallet =

Blokbay never holds your money: there is no balance to withdraw and nothing that can be frozen. Each payment is split when the buyer pays and your share arrives in your wallet straight away.

= Simple pricing =

* 1% of each payment, withheld automatically: you receive 99%.
* No monthly fee, no setup fee.
* No documents to send: open your Blokbay account with your email, add your wallet address and paste your keys.

= Optional: a private chat button =

Give your customers a private way to write to you: turn on the chat button in Settings > Blokbay Chat, write your @nickname and a button on your store opens an end-to-end encrypted chat with you on [Blokbay Chat](https://chat.blokbay.com/). You and your customers sign in with a crypto wallet such as MetaMask: no password, no email, no phone number. The button is off by default, it is a plain link and it never appears on the cart and checkout pages. Your customers can also send you USDC or USDT in the chat; the fee is 1% and is paid by the person who receives.

= Features =

* Product type "Crypto subscription": weekly, monthly or yearly billing, optional number of payments. Month-end dates are kept (31 January, 28 February, 31 March...).
* "Crypto subscriptions" page in the customer account, with "Pay now" and "Cancel". A cancelled subscription stays active until the end of the period already paid.
* List of subscriptions under WooCommerce, with "Send payment link now" and "Cancel".
* Renewal emails, reminders, suspension and expiry emails, in the customer's language (translations through translate.wordpress.org).
* Signed webhooks (HMAC SHA-256), with a status check through the API if a webhook is late.
* Uses the keys of the Blokbay Crypto Payment Gateway plugin if it is already installed, and reads renewal payments from its webhook address.
* Classic checkout, Cart and Checkout blocks, High-Performance Order Storage (HPOS).

= Requirements =

* Store currency: USD, EUR, GBP, CHF, JPY, CAD, AUD, SGD, HKD or AED. The customer pays in crypto at the current exchange rate.
* A Blokbay account (free) and a wallet address for each coin you want to accept.
* WordPress cron running (the renewal check runs every hour).

You remain the seller: you are responsible for your store, your products and your obligations towards your customers, including taxes and invoices.

== External services ==

This plugin connects to the Blokbay payments service (https://blokbay.com), which is needed to create and confirm crypto payments.

What is sent and when:

* Opening the plugin settings page sends nothing. In the admin area the plugin contacts Blokbay only when an administrator presses one of the buttons below.
* "Connect with Blokbay" (button in the settings): the plugin first asks `https://blokbay.com/api/v1/connect/status` whether the one-click connection is available (no store or user data is sent; the answer is cached for up to 6 hours). The browser is then sent to `https://blokbay.com/connect` with the address of the store, the address to come back to, the webhook address of the store, the platform name ("wp-subscriptions"), the language of the administrator, a random state and a code challenge. After the administrator confirms on blokbay.com, the plugin sends the one-time code and its code verifier to `https://blokbay.com/api/v1/connect/token` and receives the API keys of the account, which it saves in the plugin settings.
* "Start with just a wallet" (Activate button): the plugin sends to `https://blokbay.com/api/v1/connect/express` the address of the store, its webhook address, the platform name, the language, and the email and wallet address typed in the form. Blokbay creates an account for that email and answers with the API keys.
* "Check connection" (button in the Status panel of the settings; it also runs once right after a successful "Connect with Blokbay" or "Activate"): the plugin asks `https://blokbay.com/api/v1/connect/status` (no data is sent) and `https://blokbay.com/api/v1/account` with your secret key. Blokbay answers with yes/no flags (wallet set, webhook set and its host name), the coins the account can receive and the amount and date of the last payment received. No customer data is sent. The answer is kept for one day to show the panel.
* When a customer pays an order with this method (at checkout, or with the "Pay now" link of a renewal), the plugin sends to `https://blokbay.com/api/v1/payments`, with your secret key: the order total in the store currency, the currency, the order number, a description ("Order 123"), the billing email of the customer, the address of the order received page and of the cancel or account page, and an `Idempotency-Key` header built from the order id, the order key and the amount. The customer is then redirected to the Blokbay payment page.
* When the customer returns to the order received page, and once an hour for open renewal orders, the plugin asks `https://blokbay.com/api/v1/payments/<payment id>` for the payment status (no customer data is sent).
* Blokbay sends signed webhook requests to your store (`https://your-store/?wc-api=blokbay_subs`, or the address of the Blokbay Crypto Payment Gateway plugin) when a payment is paid or expires. The plugin only reads them.

Blokbay Chat (https://chat.blokbay.com), only if you turn on the optional chat button:

* The chat button is off by default. When you turn it on in Settings > Blokbay Chat, the plugin puts on your site a link to `https://chat.blokbay.com/@your-nickname`. Blokbay Chat is a messaging service operated by Blokbay, the author of this plugin.
* The plugin itself sends no data to Blokbay Chat, neither from your site nor from your dashboard: no remote request, no script, font, image or iframe from outside, no cookie. It cannot check whether a nickname exists.
* When someone clicks the button, or a link to the chat in the settings page, their browser opens chat.blokbay.com in a new tab, as with any other link. The address contains your nickname and nothing about the visitor, the page or the product, and the button asks the browser not to tell the chat which page the visitor came from. From then on the visitor is using Blokbay Chat, under its own terms.
* Terms of use of Blokbay Chat: https://chat.blokbay.com/terms
* What Blokbay Chat stores and for how long: https://chat.blokbay.com/what-we-store

Renewal emails are sent by your own store through WordPress. No data is sent to any other service, and the plugin does not collect usage statistics.

Terms and privacy of the Blokbay payments service:

* Terms of service: https://blokbay.com/terms
* Privacy policy: https://blokbay.com/privacy
* API documentation: https://blokbay.com/docs/api

== Installation ==

1. Install and activate the plugin. WooCommerce must be active.
2. In your Blokbay dashboard (https://blokbay.com/dashboard/gateway, "Payments on your site") add your wallet addresses and create your keys.
3. In WooCommerce > Settings > Payments > Crypto subscriptions (Blokbay): paste the secret key, the public key and the webhook signing secret (or leave them empty to use the keys of the Blokbay Crypto Payment Gateway plugin), choose the renewal settings and enable the method.
4. In the Blokbay dashboard set the webhook URL shown in the settings and press "Send a test event".
5. Create a product, choose "Crypto subscription" as product type, set the price and the billing period.
6. Test it: in the Blokbay dashboard, under Payments on your site, turn on Test mode, place a subscription order and press "Simulate payment" on the payment page: no money moves. While test mode is on, real orders can also be marked as paid without any payment, so turn it off before real sales.

== Frequently Asked Questions ==

= Are renewals charged automatically? =

No. A crypto wallet cannot be charged without the owner, so every renewal is a payment link sent by email. The customer pays it in a minute from their wallet or exchange. This also means no surprise charges for your customers.

= What happens if a customer does not pay? =

Reminders are sent on the days you choose. After the grace period (7 days by default) the subscription is suspended; after the expiry period (14 more days by default) it expires and the renewal order is cancelled. The customer can pay while suspended and the subscription is reactivated at once.

= Does Blokbay hold my money? =

No. Your share goes from the customer to your wallet when the customer pays. Blokbay only withholds its 1% fee.

= Can I accept USDT and USDC subscriptions? =

Yes. USDT and USDC are accepted on Ethereum, BNB Smart Chain, Arbitrum, Polygon and Solana, and USDC also on Base. Stablecoins keep the value of the plan in US dollars.

= Do I need WooCommerce Subscriptions? =

No. The plugin has its own subscription product type. If WooCommerce Subscriptions is installed, the plugin also works as a payment method for its renewals.

= Can customers cancel? =

Yes, from the "Crypto subscriptions" page of their account. The subscription stays active until the end of the period already paid, and no further payment link is sent.

= Can I use the Blokbay Crypto Payment Gateway plugin at the same time? =

Yes. Leave the keys empty in this plugin to use the same keys, and keep the webhook URL of the gateway plugin in your Blokbay dashboard: renewal payments are read from it too.

= Is there a test mode? =

Yes. In the Blokbay dashboard (https://blokbay.com/dashboard/gateway, "Payments on your site") turn on Test mode. It is off by default and turns off on its own after 24 hours. While it is on, the payments your site creates are test payments: the payment page says TEST, shows no address or QR code and has a "Simulate payment" button, which sends your site the usual payment.paid webhook with "test": true. No money moves and no fee is charged.

Warning: while test mode is on, real orders on your site can also be marked as paid without any payment. Turn it off before you go back to real sales.

A real payment of 1 USD with USDC on Polygon or Base also stays available, for a few cents of network fee.

= Can customers write to me in private from my store? =

Yes, if you turn on the chat button. Open [chat.blokbay.com](https://chat.blokbay.com/), sign in with your crypto wallet and choose your @nickname, then go to Settings > Blokbay Chat in WordPress, write the nickname, turn the button on and save. Your customers need a crypto wallet such as MetaMask to sign in. Messages are end-to-end encrypted: only you and your customer can read them. If you also use the plugin Blokbay Chat Button, the button appears once.

== Screenshots ==

1. Product type "Crypto subscription" with billing period and number of payments.
2. Renewal settings: payment link, reminders, grace period, expiry.
3. "Crypto subscriptions" page in the customer account.
4. Renewal email with the "Pay now" button.

== Changelog ==

= 1.1.2 =
* New, optional and off by default: a chat button that opens an end-to-end encrypted chat with you on Blokbay Chat. Turn it on in Settings > Blokbay Chat with your @nickname. It is a plain link: no script, no request from your site, never on the cart and checkout pages.
* No change to how payments and renewals work. If you do not turn the button on, nothing changes on your store.
* Tested with WordPress 7.2 and WooCommerce 11.4.

= 1.1.1 =
* Privacy: opening the settings page no longer contacts Blokbay. The connection check runs only when you press "Check connection" (new button in the Status panel), "Connect with Blokbay" or "Activate".
* Translations are no longer bundled in the plugin: WordPress loads them from translate.wordpress.org. The .pot file stays in /languages.
* The "External services" section of this readme lists every request to blokbay.com, with what is sent and when.

= 1.1.0 =
* Connect with Blokbay in one click: a button in the settings signs you in to Blokbay, lets you confirm your wallet address and brings you back with the API keys and the webhook set up. Nothing to copy.
* Start with just a wallet: enter a wallet address and an email in the settings and press Activate; payments go straight to that wallet.
* New "Status" panel in the settings: connection, wallet, signed test event from Blokbay and last payment, with a link to fix what is missing.
* Customers only see the coins your account can really receive (Bitcoin and SOL only when you have added those addresses).
* Help box for store owners who do not have a wallet yet.
* Saved keys keep working: sites already set up need no action.

= 1.0.1 =
* Fix: on the product screen the price fields now show for the "Crypto subscription" type, on new and existing products.

= 1.0.0 =
* First release: product type "Crypto subscription", renewal orders with payment link by email, reminders, grace period, suspension and expiry, customer account page, WooCommerce Subscriptions support, 16 languages.

== Upgrade Notice ==

= 1.1.2 =
New optional chat button, off by default. Payments, renewals and your saved settings do not change.

= 1.1.1 =
The settings page makes no request to Blokbay until you press a button. Translations now come from translate.wordpress.org.

= 1.1.0 =
One-click setup with "Connect with Blokbay", a wallet-only start and a status panel. Saved keys keep working.

= 1.0.1 =
Shows the price fields for the "Crypto subscription" product type in the product editor.

= 1.0.0 =
First release.
