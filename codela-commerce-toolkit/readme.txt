=== Codela – Checkout, Shipping & Notifications for WooCommerce ===
Contributors: codela
Tags: woocommerce, checkout, shipment tracking, whatsapp, abandoned cart
Requires at least: 6.5
Tested up to: 7.2
Stable tag: 1.2.67
Requires PHP: 8.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Manage checkout, shipping, notifications, invoices, customer accounts and conversion tools for WooCommerce in one modular toolkit.

== Description ==

**Run checkout, shipping, notifications and the customer experience of your WooCommerce store from one plugin.**

Codela Commerce Toolkit is a modular WooCommerce plugin for every step an order takes, from the cart to the customer's door: a tidier checkout, shipping and order notifications for customers, agreements and communication consent, invoices, and after-sales support. Every module starts switched off; you turn on what you need, and the rest is never loaded.

= Modules at a glance =

* 👤 **Customer Portal:** a mobile-friendly layout for My Account and order pages, plus a swipe gallery and a sticky cart bar on product pages
* 🗂️ **Projects in My Account (optional):** customers see their private assigned projects, delivery approvals and revision requests when the global Projects switch is enabled in the theme's My Account settings. The same setting applies to all installed site experiences.
* 🛒 **Smart Checkout**
    * 🗂️ **Advanced Checkout:** saved address cards, individual/company billing fields
    * 📍 **Regional Address Layer:** province, district and neighbourhood selection
    * 🎁 **Gift Wrap & Note:** wrapping fee and gift message
* 📈 **Conversion Tools**
    * 🕒 **Delivery Estimate:** "ships today", delivery date and a live countdown
    * 🚚 **Shipping Progress:** amount left for free shipping, with progress; warns if a paid rate is picked at the threshold
    * 👀 **Live Visitor Counter:** real number of people viewing the product
    * 🔥 **Urgency Badge:** stock-based low-stock notice and campaign countdown
    * ✅ **Trust Badges:** payment, returns and delivery assurances
    * 📞 **WhatsApp Chat Button:** "Ask on WhatsApp" with the product name and link ready
* 🔔 **Notification Center**
    * ✉️ **Email Notifications:** order summaries and alerts for store managers
    * 📱 **SMS Notifications:** order messages via Twilio
    * 📲 **WhatsApp Alerts:** order messages via Twilio
* 📦 **Shipment Tracking**
    * 🔎 **Cargo Tracking:** tracking number and carrier tracking link
    * ⏱️ **Cargo Delay Monitor:** finds shipments past your time limit
    * 📉 **Stock Alert:** low-stock and out-of-stock notices
* 🏦 **Payment Collection**
    * 📥 **Bank Transfer Notification Form:** payment details and receipt from the customer
    * ⏰ **Payment Reminder:** reminders for unpaid bank transfer orders
* 📄 **Documents & Reports**
    * 🧾 **Invoice PDF:** attach invoices to orders and deliver them securely
    * 📝 **Quote & PDF:** quote requests, quote documents and catalog mode
    * 📊 **Accounting Export:** Excel-compatible CSV reports
* 💳 **Payment Plans:** instalment tables on product, cart and checkout pages
* 🛍️ **Cart Recovery:** reminders and single-use coupons for abandoned carts
* ⭐ **Review Collector:** product review requests after delivery
* 📜 **Privacy & Consent:** agreements, PDF archive and communication consent
* 🛡️ **Order Protection:** flags suspicious orders that match your rules
* 💬 **Support Inbox:** order-linked customer messaging
* 🔄 **Stock & Price Sync:** stock and price updates from an external list
* ⚡ **Flowboard:** visual automation flows driven by store events

= Why Codela =

* **See it before you turn it on.** Every module has a preview on the Modules screen: product page badges, checkout cards, WhatsApp/SMS messages, the email summary and accounting rows are drawn with your own settings and a sample order. Previews never create records or send messages.
* **Fits your theme.** Codela detects your theme's corner style once and saves it, so every storefront component looks the same on every page; you can change it manually at any time. The font follows your theme. The rest of the product page stays with your theme; Codela only draws the components it adds.
* **Ready for Turkey.** Province, district and neighbourhood selection, individual/company billing fields, Turkish agreement templates and a Turkish interface. All fields can also be configured for other countries.
* **Keep track of setup.** Codela Brain shows which modules are ready to use and what needs attention in your store (pending payment notices, quote requests, support tickets, orders to review) on one screen.

= Customer Portal =

Give customers a My Account area that works like an app on their phone, where they can follow their orders and account details. The latest-order card, order list and details, addresses and account pages share one layout. Depending on the modules you enable, shipment tracking, support tickets, quotes and invoices appear there too.

Product pages get two optional components: a full-width gallery customers can swipe on their phones, and a sticky "Add to cart" bar that appears as the page scrolls. The bar takes the colour and style of your theme's own button. If your theme does not use the standard WooCommerce gallery, the theme's gallery stays in place. My Account and the gallery can be switched on and off independently.

= Smart Checkout =

* **Advanced Checkout:** shows saved addresses as summary cards; customers pick or edit them in a dialog. The individual/company choice, company name, tax number and tax office fields and the number of saved addresses are configurable.
* **Regional Address Layer:** adds province, district and neighbourhood selection to checkout and address forms.
* **Gift Wrap & Note:** adds a gift wrap option with your fee and saves the customer's gift message with the order.

All three work with both the classic and the block-based WooCommerce checkout.

= Conversion Tools =

Show the information customers need to decide, based on real data:

* **Delivery Estimate:** shows "ships today" and the estimated delivery date from your last order time, working days, holidays and transit time. The time left until the last order time updates as a live countdown.
* **Shipping Progress:** shows how much is left for free shipping, with a progress bar, on the product page and in the cart and checkout order summary. The threshold is read from your WooCommerce shipping settings and the amount is calculated the way WooCommerce decides free shipping. Display only — it never changes rates, prices or the selected method. When the cart qualifies for free shipping but a paid rate is selected, the bar can turn into a warning so the customer can switch.
* **Live Visitor Counter:** shows how many real visitors are viewing the product right now. You set the minimum number before it appears.
* **Urgency Badge:** a "only 3 left" notice based on real stock, and a campaign countdown.
* **Trust Badges:** short labels for your services such as secure payment, cash on delivery, returns and fast shipping.
* **WhatsApp Chat Button:** an "Ask on WhatsApp" button on the product page, and optionally a floating button on every page. It opens the customer's own WhatsApp with a message that already names the product and its link; no external service is used.

Where the components appear on the product page is set under Conversion Tools. How they look is set once under General settings › Storefront design: the corner style is detected from your theme automatically, or you choose it yourself.

= Notification Center =

Decide which message goes to whom, and through which channel, for each order event.

* **Email Notifications:** sends order summaries and alerts to store managers through WordPress email.
* **SMS Notifications** and **WhatsApp Alerts:** send order messages to customers and managers through your Twilio account.

Templates for each event and channel can be personalised with order and customer details, and the delivery log shows which messages were sent.

= Shipment Tracking =

* **Cargo Tracking:** add the carrier and tracking number to an order. Customers reach the tracking link from My Account and from the notification channels you enable; the link opens the carrier's tracking page.
* **Cargo Delay Monitor:** finds orders that exceed your day limit after shipping, notifies managers and adds an order note. The check is based on the order's shipping details; it does not receive live location data from carriers.
* **Stock Alert:** notifies managers when products reach low stock or run out.

= Payment Collection and Payment Plans =

* **Bank Transfer Notification Form:** customers send their payment details and receipt from the order; you review the notices in the admin.
* **Payment Reminder:** sends email, SMS or WhatsApp reminders at the times you set for bank transfer orders awaiting payment.
* **Payment Plans:** define instalment counts and rates per bank or card and show the calculated amounts on product, cart and checkout pages. The tables are informational; instalment payments are processed by your payment provider.

= Cart Recovery =

Send email, SMS or WhatsApp reminders to customers who did not finish their order, at the times you choose and up to the number you set. Define discount tiers by cart value to create single-use WooCommerce coupons. Messages respect each customer's communication consent, and the retention period of records is configurable.

= Review Collector =

Invite customers to review the products they bought after their order is completed. You set when the first request is sent, the interval between requests and the maximum number of requests, and can limit requests to selected categories.

= Documents & Reports =

* **Invoice PDF:** upload the invoice PDF you prepared to the order, or import it from an HTTPS address you allow. Files are kept in a private location; customers can only download the invoice of their own order from My Account or receive it as an email attachment. Official e-invoice and e-ledger processes stay in your accounting system.
* **Quote & PDF:** receive quote requests for products and manage their amount and status. Customers follow their quotes in My Account and can print or save a quote document with your company details and validity period as PDF. Catalog mode applies the quote flow to all products, selected products or out-of-stock products, and can hide prices.
* **Accounting Export:** prepares Excel-compatible CSV reports by date range and order status, either line by line or summarised by day, payment method and tax.

= Privacy & Consent =

Edit the distance sales agreement and the pre-information form for your store; seller, buyer, product and order details are placed into the documents with variables. An order-specific PDF copy of the accepted document is archived and can be attached to the emails you choose.

Manage email, SMS and WhatsApp consent by purpose and channel. Customers change their preferences in My Account, and marketing messages follow them. The module works with WordPress personal data export and erasure tools. For the Turkish İYS registry a separate adapter is required.

Consent checkboxes work with both the classic and the block-based checkout.

= Order Protection =

Define risk thresholds, blocked customer details and trusted customer lists. Orders that match your rules are flagged or moved to the order status you choose, and managers are notified. The final decision stays with you.

= Support Inbox =

Customers open support requests linked to their orders. Your team answers them from a single inbox, and each conversation stays next to its order. Notification channels for new requests and replies can be chosen separately.

= Stock & Price Sync =

Bring stock and price data from your supplier's or your own list into WooCommerce. Upload a CSV file or set an HTTPS address that is checked every hour. Products are matched by SKU and you choose which columns hold stock and price. For manual uploads you see the products that will change and the unmatched rows before you confirm.

= Flowboard =

Connect repeated tasks in a visual flow. Start from order, notification, support and module events, and add conditions and wait steps. For example, add an order note, change the order status, send a notification or post data to an HTTPS address you set. The run log shows which steps ran and which were skipped.

= Requirements and compatibility =

* WordPress 6.5 or later, PHP 8.0 or later, WooCommerce 9.0 or later.
* Compatible with WooCommerce High-Performance Order Storage (HPOS).
* Cart and checkout components work with classic and block-based pages.
* Includes English and Turkish interfaces.
* Connects to external services only when you configure them, for example Twilio for SMS and WhatsApp; those services may charge their own fees.
* Deactivating or deleting the plugin keeps your Codela settings and records by default.

Completely free: every module is included, with no subscription or licence key. Third-party services you connect, such as Twilio, may charge their own fees.

== Installation ==

1. Install and activate WooCommerce.
2. Install Codela Commerce Toolkit from the WordPress plugin directory, or upload its ZIP from **Plugins > Add New Plugin > Upload Plugin**.
3. Activate Codela Commerce Toolkit.
4. Open **Codela > Modules** and enable only the modules you want to use.
5. Open each enabled module's settings and complete its configuration.

To use the optional customer area layout, enable **Customer Portal** under **Codela > Modules**, then open **Codela > Settings > Customer Portal**. My Account can use the theme or Codela layout; product galleries can stay with the theme or use the full-width swipe gallery.

WhatsApp delivery requires a Twilio account with valid WhatsApp credentials; Twilio may charge usage fees. Other modules can be used without Twilio.

== Frequently Asked Questions ==

= Is Codela Commerce Toolkit completely free? =

Yes. All included modules are free. There is no Pro edition, paid feature lock, subscription or trial. Optional external services such as Twilio may charge for their own services; those fees are separate from Codela.

= Does this plugin require WooCommerce? =

WooCommerce is required for commerce modules. Shared account, theme and management services can run without it. Commerce module selections are preserved while WooCommerce is inactive.

= Does the plugin send messages or data immediately after activation? =

No. The related module, event, and delivery option must be enabled first. Twilio messages also require valid credentials, and external Flowboard deliveries require an HTTPS endpoint entered by an administrator.

= Which service sends WhatsApp messages? =

The optional WhatsApp module uses Twilio's WhatsApp API. Enter a Twilio Account SID, authentication token, and an approved WhatsApp sender or sandbox number in the module settings.

= Does shipment tracking connect to carrier APIs? =

No. Built-in carriers are tracking URL templates. Saving or displaying a tracking number does not contact a carrier; a request is made only when someone opens its link. You can add a carrier name and HTTPS tracking URL template in the module settings.

= Can I keep my theme's WooCommerce product and My Account designs? =

Yes. Customer Portal is optional, and each part defaults to the active theme. My Account and the product gallery can be switched independently, and Codela does not restyle the rest of the product page. Disable the module at any time to return immediately to your theme's WooCommerce appearance; saved Codela preferences are retained for later use.

= Which product gallery layouts are available? =

**Theme / WooCommerce** leaves the active theme's gallery untouched. **Full-width swipe** turns the standard WooCommerce gallery into a mobile-first horizontal gallery with arrows and an image counter; if a theme or page builder does not use the standard gallery, the theme's own gallery stays in place. The setting does not replace WooCommerce product data, variation selection, zoom/lightbox ownership or extension hooks. Stores that used the retired editorial flow are moved to the swipe gallery automatically.

= Which third-party libraries are bundled? =

Flowboard includes unmodified distribution files from the libraries below. Exact license texts and source references are also included in `modules/webhooks/THIRD-PARTY-NOTICES.md`.

* **React Flow:** `@xyflow/react` 12.10.2, MIT. Source: https://www.npmjs.com/package/@xyflow/react/v/12.10.2
* **ELK.js:** `elkjs` 0.12.0, EPL-2.0 OR GPL-3.0-or-later. Codela uses the GPL-3.0-or-later option for WordPress.org distribution. Source: https://www.npmjs.com/package/elkjs/v/0.12.0

Agreements and Consent includes namespace-prefixed PDF runtime libraries. Exact
license texts and source references are included in
`modules/kvkk/THIRD-PARTY-NOTICES.md`.

* **Dompdf:** 3.1.6, LGPL-2.1. Source: https://github.com/dompdf/dompdf
* **Dompdf PHP Font Lib:** 1.0.2, LGPL-2.1-or-later. Source: https://github.com/dompdf/php-font-lib
* **Dompdf PHP SVG Lib:** 1.0.2, LGPL-3.0-or-later. Source: https://github.com/dompdf/php-svg-lib
* **Masterminds HTML5:** 2.10.1, MIT. Source: https://github.com/Masterminds/html5-php
* **PHP CSS Parser:** 9.4.0, MIT. Source: https://github.com/MyIntervals/PHP-CSS-Parser
* **Safe:** 2.5.0, MIT. Source: https://github.com/thecodingmachine/safe

= Which external services can Codela connect to? =

Codela connects to external services for the enabled features described below. Storefront update checks also run through the native WordPress updater when that theme is installed.

The plugin uses the following external services only in the circumstances described below.

= GitHub — Storefront updates and optional demo =

For sites where Codela Storefront is already installed, native WordPress update checks retrieve the stable release manifest from raw.githubusercontent.com/muhammetdkaya/codela-storefront/stable/manifest.json. A requested theme update downloads its verified release ZIP from github.com/muhammetdkaya/codela-storefront/releases. Codela does not currently offer public theme discovery or installation from its Modules and Settings screens. Successful metadata checks are cached for 12 hours.

Only after an administrator clicks the demo installation button, the installer downloads the ten example product images from the same repository's versioned demos directory on raw.githubusercontent.com. Images are stored in the site's own media library. Ordinary visitors do not contact GitHub for demo images or management scripts. These requests send ordinary HTTP request information; no order, customer, credential or payment payload is submitted to GitHub.

* Service: https://github.com/muhammetdkaya/codela-storefront
* Terms: https://docs.github.com/en/site-policy/github-terms/github-terms-of-service
* Privacy: https://docs.github.com/en/site-policy/privacy-policies/github-general-privacy-statement

= Twilio WhatsApp API =

When the optional WhatsApp module sends a test or an enabled notification, it calls Twilio's API with the configured credentials, sender and recipient numbers, and message text. The text can contain order or customer details selected by the administrator. No request is made before credentials and delivery options are configured.

* Service: https://www.twilio.com/whatsapp
* Terms: https://www.twilio.com/legal/tos
* Privacy: https://www.twilio.com/legal/privacy

= Gravatar =

The optional My Account layout uses WordPress's `get_avatar()` function when avatars are enabled. Unless the site or another avatar plugin supplies a local image, the browser may request it from Gravatar using a hash of the account email and ordinary request data such as IP address and browser details.

* Service: https://gravatar.com/
* Terms: https://wordpress.com/tos/
* Privacy: https://automattic.com/privacy/

= Administrator-configured HTTPS endpoints =

Flowboard can send order, customer, notification, support, or operational event data to an HTTPS webhook entered and enabled by an administrator.

The optional consent adapter can send email or phone details, consent status, channel, source, order ID, timestamp, and configured site metadata to an administrator-configured HTTPS endpoint.

The optional stock synchronization module can retrieve a CSV from an administrator-configured HTTPS URL. The server receives ordinary request metadata such as the site's IP address; no customer or order data is included in that request.

The optional Invoice PDF module can retrieve a PDF only from an HTTPS host explicitly allow-listed by an administrator. The remote server receives ordinary request metadata such as the site's IP address. The retrieved document is validated and stored as authenticated ciphertext; its source URL is not shown to customers.

No request is sent to these endpoints until the administrator configures and enables the related feature. The receiving provider and its terms and privacy policy are selected by the administrator.

= Carrier tracking pages =

The shipment module creates links to public carrier tracking pages. It does not contact a carrier merely by saving or displaying shipment information. When someone opens a tracking link, their browser sends the tracking number in the URL and ordinary request information, such as their IP address and browser details, to that carrier.

Built-in templates can link to the providers below. The linked privacy notices are maintained by each provider:

* **Türkiye:** [Yurtiçi Kargo](https://www.yurticikargo.com/tr/gizlilik-ve-guvenlik), [Aras Kargo](https://www.araskargo.com.tr/aydinlatma-metni/giris), [MNG Kargo](https://www.dhlecommerce.com.tr/genel-aydinlatma-metni), [Sürat Kargo](https://www.suratkargo.com.tr/BilgiHizmetleri/BilgiGuvenligi/KVKKKapsamindaAydinlatmaMetni), [PTT Kargo](https://www.ptt.gov.tr/gizlilik), [HepsiJET](https://www.hepsijet.com/kvkk), and [Kolay Gelsin](https://www.kolaygelsin.com/privacy-policy).
* **Europe and global:** [DHL](https://www.dhl.com/global-en/footer/privacy-notice.html), [DPD](https://www.dpd.com/de/en/datenschutz/), [GLS](https://gls-group.com/GROUP/en/privacy-policy/), [UPS](https://www.ups.com/tr/en/support/shipping-support/legal-terms-conditions/privacy-notice), and [FedEx](https://www.fedex.com/en-us/trust-center/privacy.html).
* **United States:** [USPS](https://about.usps.com/who/legal/privacy-policy/welcome.htm), UPS, FedEx, and DHL.

Administrators can add or replace carrier URLs. The terms and privacy policy for a custom carrier endpoint depend on the provider selected by the administrator.

= iyzico and PayTR — card payments =

Only when the store owner connects their own iyzico or PayTR account, and only when a customer chooses to pay by card, the site calls that firm: iyzico (api.iyzipay.com, or sandbox-api.iyzipay.com with practice keys) or PayTR (www.paytr.com). It sends what a payment needs: the buyer's name, email, phone, address and IP address, the names and prices of the goods, the order number, the total and the site address. The customer writes the card on the firm's own page; for PayTR that page and its small resizing script are shown inside the store's payment page. The card number never reaches the site. The site then asks the firm whether the payment has been made, and asks it to send money back when the store owner makes a refund. The money goes straight to the store owner's account at that firm.

* iyzico: [service](https://www.iyzico.com/), [terms](https://www.iyzico.com/en/general-conditions), [privacy](https://www.iyzico.com/en/privacy-policy)
* PayTR: [service](https://www.paytr.com/), [privacy](https://www.paytr.com/en?p=12848)

= Codela account =

Only when an administrator of the site says yes on a page that asks it, the store is added to the owner's account at codela.dev. The site itself sends nothing there: the administrator's browser returns to codela.dev, which then asks the site once for its name and the address of its store app. codela.dev opens the store's front page from time to time to see whether it answers. Orders and customers stay on the site.

* Codela: [service](https://codela.dev/)

= Shopier — bringing products =

Only when a store manager starts it in the store app and pastes their own Shopier access key, the site reads that shop's product list from Shopier (api.shopier.com) and copies the products into the store. Nothing is sent but the key. The key is kept encrypted while the products are coming in and deleted when they are in. Whether they come from Shopier or from a file the manager has chosen, the products' pictures are downloaded once from the public addresses written in the list. The file itself is read in the manager's browser and is not uploaded.

* Shopier: [service](https://www.shopier.com/). Its terms are the ones accepted when the shop is opened there.

= Geliver — cargo labels =

Only when the store owner connects their own Geliver account with its key, the site calls api.geliver.io. Asking for prices or making a label sends the recipient's name, phone, email and address, the names and quantities of the goods, the parcel's size, the order number and total, and the site address. A label for a parcel that a customer sends back carries the same details of that customer, and the customer gets its code and label address in the store's messages. Afterwards the site asks for the parcel's status, downloads the label's PDF when it is printed, and Geliver sends signed status notices to the site. The key is kept encrypted. Labels are paid from the owner's balance at Geliver. No request is made before an account is connected or after it is disconnected.

* Service: https://geliver.io/
* Terms: https://geliver.io/useragreement
* Privacy: https://geliver.io/clarificationtext

= KolayBi, Bizim Hesap and Paraşüt — invoices =

Only when the store owner connects their own account at one of these firms, and only when a person then asks for an order's invoice, the site calls that firm: KolayBi (ofis-api.kolaybi.com), Bizim Hesap (bizimhesap.com) or Paraşüt (id.parasut.com and api.parasut.com). It sends what an invoice has to say: the buyer's name or company, address, email, phone and tax or identity number, the goods with their quantities, prices and VAT, the order number and date, how and when it was paid, the site address and the cargo firm. The site then asks for the invoice's number and PDF and keeps the PDF with the order. Handing over an identity number is written to the store's identity access log. Keys are kept encrypted; Paraşüt's password is typed only on Paraşüt's own page, and its access pass is renewed about once a week while connected. Nothing is sent before an account is connected or after it is disconnected.

* KolayBi: [service](https://www.kolaybi.com/), [privacy](https://www.kolaybi.com/gizlilik-politikasi), [personal data](https://www.kolaybi.com/kisisel-verilerin-korunmasi). Its terms are the ones accepted when the account is opened.
* Bizim Hesap: [service](https://bizimhesap.com/), [terms and privacy](https://bizimhesap.com/gizlilik-kosullari), [personal data](https://bizimhesap.com/kvkk-aydinlatma-metni).
* Paraşüt: [service](https://www.parasut.com/), [terms](https://www.parasut.com/kullanici-sozlesmesi), [privacy](https://www.parasut.com/kisisel-verilerin-korunmasi-ve-islenmesine-iliskin-aydinlatma-metni).

= Trendyol — marketplace orders and stock =

Only when the store owner connects their own Trendyol seller account, the site calls Trendyol's seller API (apigw.trendyol.com). About every five minutes, and when Trendyol calls the site, it asks for the seller's own orders and keeps them as orders of the store: the buyer's name, delivery and invoice address, the goods and prices, and the cargo code. The buyer's e-mail address and identity or tax number are not kept; the number is asked for again only while an invoice is being made. The site also reads the barcodes and stock of the seller's own products there. It sends: a web address for Trendyol to call, the news that a parcel is being prepared, the invoice PDF of a Trendyol order, and, after the owner has chosen to keep stock equal, barcodes with their stock numbers. Prices and data about the store's own visitors and customers are never sent. Keys are kept encrypted. Nothing is sent before an account is connected or after it is disconnected.

* Service: https://www.trendyol.com/ and https://partner.trendyol.com/
* Terms: https://www.trendyol.com/kullanim_kosullari
* Privacy: https://www.trendyol.com/kisisel_verilerin_korunmasi

= N11 — marketplace orders and stock =

Only when the store owner connects their own N11 seller account, the site calls N11's seller API (api.n11.com). About every five minutes it asks for the seller's own orders and keeps them as orders of the store: the buyer's name, phone, delivery and invoice address, the goods and prices, and the cargo code. The buyer's e-mail address and identity or tax number are not kept; the number is asked for again only while an invoice is being made. The site also reads the stock codes and stock of the seller's own products there. It sends: the news that a parcel is being prepared, a private link to the invoice PDF of an N11 order, and, after the owner has chosen to keep stock equal, stock codes with their stock numbers. Prices and data about the store's own visitors and customers are never sent. Keys are kept encrypted. Nothing is sent before an account is connected or after it is disconnected.

* Service: https://www.n11.com/ and https://so.n11.com/. Its seller terms are the ones accepted when the shop is opened there.
* Privacy: https://www.n11.com/genel/gizlilik-politikasi-116361795

= Netgsm — SMS to customers =

Only when the store owner connects their own Netgsm account, the site calls Netgsm's API (api.netgsm.com.tr). It sends the receiver's phone number and the text of the message: the news of an order the owner has turned on, and any other SMS a module of this plugin has been told to send. The text can hold the store's name, the order number and total, the customer's name and the tracking link, as the owner has written it. Messages that sell something are sent with Netgsm's check of the Turkish message permission registry (IYS). The site also asks for the account's approved sender names and what is left in the account. Buyers from marketplaces are never written to. The password is kept encrypted. Nothing is sent before an account is connected or after it is disconnected.

* Service: https://www.netgsm.com.tr/
* Terms: https://www.netgsm.com.tr/sozlesme-ve-formlar
* Privacy: https://www.netgsm.com.tr/gizlilik-ve-guvenlik/

= Google Analytics, Meta and TikTok — counting visits and sales =

Only when the store owner writes their own measurement or pixel number, the store asks each visitor for leave once, with two equal answers. Until the visitor accepts, nothing of these companies is loaded, no request is made to them and none of their cookies is set. After a yes, the visitor's browser loads the company's own script (www.googletagmanager.com, connect.facebook.net, analytics.tiktok.com) and tells it: the page's address without order keys, the products looked at and put into the basket, the start of the checkout, and an order's number, products and total. As with any script, the company also learns the browser's IP address and type and sets its own cookies. Names, e-mail addresses, phone numbers and postal addresses are not sent. Account pages and the people who work in the store are never measured. The visitor can change the answer at any time from the link in the store's footer; the companies' cookies are then removed. Google may use a visit for ads only when the owner says they advertise there and the visitor has accepted that separately. Nothing is sent before a number is written or after it is removed.

* Google Analytics: [terms](https://marketingplatform.google.com/about/analytics/terms/us/), [privacy](https://policies.google.com/privacy)
* Meta: [terms](https://www.facebook.com/legal/businesstech), [privacy](https://www.facebook.com/privacy/policy/)
* TikTok: [terms](https://ads.tiktok.com/i18n/official/policy/terms), [privacy](https://www.tiktok.com/legal/partner-privacy-policy)

= Google Merchant — the store's product list =

When the store owner opens the list, the site answers at one address that cannot be guessed with the products anybody can already see in the store: name, description, price, stock state, photos, barcode and category. The owner gives that address to Google Merchant, which then reads it. The site itself sends nothing. Closing the list ends the address for good.

* [Terms](https://support.google.com/merchants/answer/160173), [privacy](https://policies.google.com/privacy)

= Browser push services — order news on the store owner's phone =

Only when the optional store app is on and a signed-in store manager turns on notifications for their own phone or computer, the site sends a short encrypted notice to the push service of that person's own browser: Apple (web.push.apple.com), Google (fcm.googleapis.com), Mozilla (updates.push.services.mozilla.com) or Microsoft (notify.windows.com). It is sent when an order, a bank transfer notice or a support message arrives. The notice holds the order total, the first product's name and the order number, never the customer's name, and is encrypted for that device, so the push service cannot read it. The service learns the device address it issued itself, the site address and the time. Nothing is sent about visitors or customers. Turning the switch off, signing out or changing the password ends it.

Terms and privacy: [Apple](https://www.apple.com/legal/privacy/), [Google](https://policies.google.com/privacy), [Mozilla](https://www.mozilla.org/privacy/firefox/), [Microsoft](https://privacy.microsoft.com/privacystatement).

== Screenshots ==

1. Guided module setup with recommended module selections.
2. Modules overview for enabling only the tools your store needs.
3. General settings for region, interface, and Brain preferences.
4. Flowboard automation workspace with connected triggers and actions.
5. Notification activity dashboard with delivery statistics and status details.
6. Flowboard execution logs with channel results and filter decisions.
7. Customer My Account order view with shipment tracking and order support.

== Upgrade Notice ==

= 1.1.1 =
Adds Shipping Progress, the WhatsApp Chat Button and a live countdown to the delivery estimate. Storefront components now use one saved theme style on every page. All new features are optional; existing settings are kept.

= 1.0.9 =
Improves module setup and previews, fixes switch and navigation behavior, and refines storefront controls. All modules remain free.

= 1.0.8 =
All included modules are free. Removes the licensing SDK, paid feature locks and upgrade prompts while retaining saved settings and module selections.

= 1.0.7 =
Recommended update: fixes false automatic module deactivation when Zend OPcache is unavailable or not started and safely restores modules affected by that exact error.

== Changelog ==

= 1.2.62 =
* Unify management navigation and header across WordPress and standalone Brain; direct account entry, shared section menu and approved Agency menu material.

= 1.2.61 =
* Apply the original Agency inner-control material rule to Brain, preventing nested backdrop blur and improving task label contrast.

= 1.2.60 =
* Reuse the approved Agency Glass and Client Portal card materials and actual Agency header icons across workspace and site.

= 1.2.59 =
* Use the existing account icon mask and extend Brain menu/search acceptance.

= 1.2.58 =
* Share private Brain providers across initial frontend and admin requests.
* Unify management header, saved appearance controls and accent palette.

= 1.2.57 =
* Add opt-in standalone Brain preview with shared admin views and protected access.

= 1.2.56 =
* Fix mobile settings rows and shared dialog visibility.

= 1.2.55 =
* Internal admin interface maintenance.

= 1.2.54 =
* Internal settings maintenance.

= 1.2.53 =
* Internal settings maintenance.

= 1.2.52 =
* Internal settings maintenance.

= 1.2.51 =
* Internal settings maintenance.

= 1.2.50 =
* Internal settings maintenance.

= 1.2.49 =
* Internal release maintenance; no new public modules.

= 1.2.48 =
* Internal release maintenance; no new public modules.

= 1.2.47 =
* Internal release maintenance; no new public modules.

= 1.2.46 =
* Internal release maintenance; no new public modules.

= 1.2.45 =
* Use shared subtab routing for Customer Acquisition settings and save redirects.
* Fix project record navigation, shared search/filter layout and Turkish labels.
* Show customer/project context in Brain and related requests/deliveries in project details.

= 1.2.44 =
* Add authenticated request conversations and project request events using existing private records.

= 1.2.43 =
* Manage client requests, projects and deliveries within Brain using shared record lists and forms, without the WordPress post editor.

= 1.2.42 =
* Centralize public contact defaults and customer portal administration; expose pending requests in Brain and support page-specific contact fields.

= 1.2.41 =
* Restore account settings, quick sign-in settings and native logout in the project overview.

= 1.2.40 =
* Correct the Codela-only default office map coordinate; preserve custom site settings and map-only address privacy.


= 1.2.39 =
* Map-only office location; remove street address from public structured data.


= 1.2.38 =
* Automatic effective SEO previews, richer page metadata and opt-in IndexNow discovery.
* Shared public contact settings and Organization contact structured data.


= 1.2.37 =
* Optional independent SEO controls, agency metadata, schema, sitemap filtering and legacy URL cleanup.


= 1.2.36 =
* Customer-owned project application detail and unified portal styling.


= 1.2.35 =
* Shared agency project entry and authenticated customer-owned project requests.


= 1.2.34 =
* Store validated public project quote requests in the existing private Codela request records, independent of WooCommerce and customer account activation.
* Add email-based privacy export and erasure for quote requests without automatic account association.

= 1.2.33 =
* Use one native WooCommerce account provider while the content and Brain core remain available without WooCommerce.
* Separate General, Templates, Appearance and Connections settings; preserve preferences across scoped saves.
* Stage new starter pages as drafts until verified activation, preserving shared WooCommerce pages and original page IDs.
* Restore safely on failed template switches; preview remains read-only.

= 1.2.32 =
* Shared WordPress account foundation and optional WooCommerce capability; preserve existing customer accounts, module selections and update integrity.

= 1.2.31 =
* Increase the verified Storefront ZIP download limit for compatibility with existing full-size theme packages.
* Display independent starter content version records and prepare optional Agency media during import when supported by the theme.


= 1.2.5 =
* Redesigned theme settings using the shared Codela admin cards, controls and responsive layout.
* Unified theme status and updates; improved Google settings and demo setup presentation.
* Added accessible switches and preserved native settings, security and update flows.

= 1.2.4 =
* Fix: Keep the mobile admin notification action aligned with the shared menu shape.
* Improvement: Refresh notification counts only in visible admin panels, with timeout, retry backoff and session expiry protection.
* Fix: Use the correct Turkish corporate invoice label.
* Distribution: Package the latest fixes as a distinct version for manual WordPress updates without FTP or GitHub Actions.

= 1.2.3 =
* Consolidated theme settings, demo and updates into one compact page.
* Added theme status and management to the modules grid.
* Fixed narrow-screen preference controls and shared Storefront accent ownership.

= 1.2.2 =
* Active theme integrations can render protected settings inside the existing Codela theme appearance panel.
* Storefront Google login uses this panel with its existing credentials and nonce validation.

= 1.2.1 =
* Theme settings assets initialize correctly when opening through the Codela panel.
* Theme settings use shared compact controls.
* Brain shows cached Storefront updates with a link to review the release.

= 1.2.0 =
* Simplified Storefront settings with native WordPress identity, menus and page assignments.
* Native theme update notifications, verified packages and resumable demo installation.


= 1.1.8 =
* Added image and text, information cards and contact details to the native page layout panel, with optional About and Contact starting layouts.

= 1.1.7 =
* Simplify native page sections: open new sections immediately, select multiple slider images, and group optional fields under extra settings.
* Remove embedded frontend preview; retain native WordPress preview, autosave and revisions.
* Add missing-content messages, section deletion undo and preventive product-budget guards. Reuse editor media metadata and avoid repeated layout parsing while typing.

= 1.1.6 =
* Move the Codela layout to a separate panel below the native page editor. Preserve WordPress content and publishing controls.

= 1.1.5 =
* Codela sayfa düzeni artık Gutenberg metin alanı yerine ayrı bir yönetim ekranında açılır; native sayfa kaydı, taslak, önizleme ve revizyonlar korunur.

= 1.1.4 =
* Sayfa düzeninde gerçek mobil/masaüstü önizleme, WordPress taslak ve autosave akışı üzerinden açılır.

= 1.1.3 =
* Codela page layouts: compact mobile-first section cards, one add-section control and a focused editing view on pages consisting solely of a Codela layout.
* Normal mixed-content pages remain in the native WordPress block editor; native page drafts, revisions, permissions, save and preview remain unchanged.
* Editor CSS and JavaScript asset versions refreshed; no automatic page conversion, reassignment or publication.

= 1.1.1 =
* Storefront design: the theme's corner style is detected once (from a product's add-to-cart button) and saved, so every Codela component looks the same on every page, including out-of-stock products, the cart and checkout. The saved value can be changed manually; switching themes detects again.
* Shipping Progress: shown on the product page, cart and checkout; in the block cart/checkout it sits in the order summary (right column). Its surface follows the theme. When free shipping is reached but a paid rate is selected, it can warn the customer instead of changing the selection.
* Delivery Estimate: the English default now reads "Order by 17:00 to ship today!" (was "Order within 17:00"); stores still using the old default text get the new one automatically.
* Turkish: the suffix after the last order time follows the spoken time (16:00'ya, 17:00'ye, 18:00'e).
* New: Shipping Progress (Conversion Tools) — "Add ₺150 more for free shipping" with a progress bar on the product page, cart and checkout (classic and block). Uses the WooCommerce Free shipping minimum for the customer's zone and the same cart amount WooCommerce checks; rates and prices are never changed.
* New: WhatsApp Chat Button (Conversion Tools) — "Ask on WhatsApp" on the product page and an optional floating button; opens wa.me with the product name and link in the message. No external service.
* New: Shipping Progress can warn the customer when the cart qualifies for free shipping but a paid rate is selected at checkout (on by default); it never changes the selection.
* New: Delivery Estimate shows a live countdown to the last order time ("2 h 14 min left"), or wherever {timer} is placed in the message; when it runs out, the widget switches to the next shipping day without a reload.
* Updated the plugin description and WordPress.org listing: Store Appearance is described as Customer Portal, the retired editorial gallery option is no longer listed, and each module has a list icon.
* Removed build metadata from the Plugins screen.

= 1.0.9 =
* Redesigned module controls and previews with a separate feature preview panel, complete sample previews and more stable popup navigation.
* Fixed main and sub-module switch feedback, active states, setup navigation and first active sub-module routing.
* Renamed Store Appearance to Customer Portal; My Account is its main surface.
* Product pages are no longer restyled: only the optional swipe gallery and the sticky mobile cart bar remain, and the sticky bar follows the theme's add-to-cart button. The editorial gallery flow was retired; stores using it move to the swipe gallery automatically.
* Refined the customer account presentation, including mobile controls and responsive layouts.
* Improved Turkish interface text and delivery estimate wording based on the store region.

= 1.0.8 =
* Removed Freemius SDK, paid-plan gates, plan badges and upgrade prompts.
* Made Flowboard headers, retries and saved nodes available without legacy plan restrictions.
* Renamed the checkout display label to Advanced Checkout and refreshed Turkish translations.
* Included all bundled modules in one free package while preserving existing enablement and uninstall-data preferences.


= 1.0.7 =
* Fixed a failsafe issue that could incorrectly disable active modules when Zend OPcache was unavailable or not started, including common WP-CLI environments.
* Automatically restores only modules affected by that exact OPcache false positive while preserving genuine module error records and a recovery backup.
* Added WordPress 7.1 compatibility updates for the iframed editor, supported upload types, generated media cleanup, and icon-button accessibility.

= 1.0.6 =
* Fixed the mobile My Account pages not scrolling on themes whose wrapper uses transform, filter or similar, by falling back to normal document flow when the fixed shell cannot scroll.
* Added an instant top progress bar when navigating between account pages, so a pending transition is visible immediately on slower servers.
* Made account notice buttons (e.g. email verification) render an evenly coloured border across all themes.
* Declared WooCommerce feature compatibility against the running plugin file so the plugin no longer triggers an HPOS/blocks incompatibility notice.

= 1.0.5 =
* Redesigned the My Quotes account page to use the same card layout as the Orders page, with a status pill, amount, item list, and an improved empty state.
* Aligned the Orders and Quotes list content and notices flush to the account panel, keeping the 32px desktop inset from the divider.
* Fixed the missing left border on account notice buttons (e.g. email verification and downloads) caused by a theme-forced translucent border colour.

= 1.0.4 =
* Introduced a monochrome design-token foundation and editorial product layout with variation pills, colour swatches, and a sticky mobile purchase bar.
* Redesigned the My Account shell with a borderless monochrome look, improved mobile menu, and monochrome billing address cards.
* Refined order-detail spacing, unified product and summary groups, and moved the track button into the header.
* Improved cargo card layout with inline track button and numeric dates on mobile.
* Renamed the address page to "Saved Addresses" and removed the redundant WooCommerce intro heading.
* Fixed Plugin Check compliance: translators comments, output escaping, and removed development-only tooling from the distribution.

= 1.0.3 =
* Added the independent Store Appearance module with a safe theme fallback and migration of existing My Account appearance preferences.
* Added an independently selectable product-detail presentation with theme, full-width swipe, and editorial gallery choices while preserving WooCommerce product, variation, lightbox, and extension-hook behavior.
* Added a lightweight Store Appearance preview and hardened popup initialization during AJAX settings navigation so the first visit never exposes dialog content in the page flow.
* Improved responsive My Account and order-detail states, including real product thumbnails, a filtered order summary, registry-driven order services, clearer failed-order shipment feedback, and removal of duplicate detail actions.
* Hardened HPOS order metadata access and module discovery regardless of plugin load order.
* Expanded Turkish translations, accessibility fallbacks, regression coverage, and WordPress.org package validation.
* Updated packaging for Agreements and Consent and WhatsApp Alerts.
* Moved Payment Plans, Gift Wrap and Note, and Live Visitor Counter into the free package.
* Moved the Turkish province, district, and neighborhood address layer into the free package.

= 1.0.2 =
* Refined the responsive My Account, order list, order details, checkout address, and customer preference interfaces.
* Moved the optional My Account presentation into the independent Store Appearance module with a safe theme fallback.
* Improved shipment progress, tracking availability feedback, payment notification actions, and order-linked support indicators.
* Fixed cart recovery timing, template installation reliability, checkout compatibility, and several administrator interface alignment issues.
* Updated Turkish translations and completed compatibility, security, and package validation.

= 1.0.1 =
* Added an optional, responsive My Account layout with a configurable accent color.
* Fixed shipment save and status flows and improved order, support, and administrator list behavior.
* Improved translations, module compatibility, security checks, and WordPress.org documentation.

= 1.0.0 =
* Initial WordPress.org release.
* Added modular notifications, shipment tracking, stock alerts, bank-transfer notifications, order protection, support, and automation tools.
* Added region-aware defaults, translation support, an HPOS compatibility declaration, and security hardening.







