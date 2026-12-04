=== PhoneSupport – AI Voice Assistant for WooCommerce ===
Contributors: innostudio
Tags: ai chatbot, voice assistant, woocommerce, customer support, voice chat
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.1.28
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

AI voice chatbot for WooCommerce and WordPress: visitors ask out loud and get instant spoken answers about products, orders and your site.

== Description ==

PhoneSupport adds a "Talk to us" button to your WordPress site or WooCommerce store. Visitors tap it and ask their question out loud, right from the browser, as if they were on the phone. An AI voice assistant answers in a natural voice using your site's own information.

Think of it as an AI chatbot that talks: instead of a live chat window where customers type and wait for a reply, they simply speak and get an answer straight away, 24/7, without you or your staff on the line.

It works on any WordPress site (studios, hotels, restaurants, clinics, agencies, associations…) and has special features for WooCommerce stores.

= What the assistant knows =

* **Your site content.** Scan your site with one click: your pages (and, on sites without WooCommerce, your latest 200 posts) become the assistant's knowledge, and stay up to date automatically.
* **Your instructions.** Upload PDFs with FAQs, price lists, opening hours or policies and the assistant follows them in every call.

If something isn't in your site's information, the assistant says so instead of making it up.

= Special features for WooCommerce =

On WooCommerce stores, PhoneSupport also:

* **Knows your whole catalogue.** Products, prices and sale prices, stock, categories, attributes and SKUs, plus shipping zones and costs, payment methods and store policies. Variations (sizes, colours) are read with their own price and stock. Large catalogues (up to 10,000 products) are scanned in batches, with an estimate of the time needed before you start.
* **Keeps prices and stock current.** New, edited, sold-out and deleted products reach the assistant within a minute; everything else is refreshed once a day.
* **Answers about orders.** Optionally, customers can ask where their order is. Signed-in customers: their last 10 orders. Other visitors: one order, after they type its number and billing email in the widget (the same check as the WooCommerce order tracking form). The assistant tells them the status, products, shipping method and tracking number (from Shipment Tracking, Advanced Shipment Tracking or AfterShip). Orders are used only for the duration of the call, and addresses, emails, phone numbers and payment details are never shared.
* **Adds products to the cart by voice.** When a visitor asks, the assistant confirms the product and quantity, asks which size or colour for products with variations, and adds it to their cart. Visitors still review the cart and pay on their own. You can turn it off in the settings.
* **Is compatible with High-Performance Order Storage (HPOS).**

= When a word is hard to catch =

During the call, the assistant's last sentence stays written in the widget, so visitors can read again a price, an opening time or a name. And when a word is hard to say or hear (a surname, an order number, a product code, an address), visitors can type it in the "Type here" line: the assistant reads it and keeps answering out loud, in the same call. If the assistant isn't sure it understood a name or a code, it opens the line by itself.

= Contact requests =

Optionally, visitors can leave a contact request: a short form appears in the widget, and visitors either fill it in or tell their name, phone number or email and the reason to the assistant, who reads them back and writes them in the form so they can correct them. The request reaches your email when the call ends (reply to it to write to the visitor). Useful for call-backs, quotes and appointments, and when the assistant can't answer. The details are deleted from the PhoneSupport servers once the email is sent.

= Email summary =

Optionally, the assistant offers visitors a written summary of the call by email. The visitor chooses whether to type their address in the widget or say it to the assistant, who reads it back to confirm. When the call ends they receive what they asked about, with links to the products and pages mentioned and, if you like, the full transcript. Replies go to your store email, and you can get a copy of every summary. The address is deleted once the email is sent.

= What you control =

* The voice (dozens of natural voices, with a preview), the language, the welcome message and custom instructions.
* Call recording: keep transcripts and/or audio for 7, 30, 90 or 365 days, or keep nothing. Every recording can be played, read and deleted from the dashboard.
* The button's position, colour and label.

Visitors are always told that they are talking to an AI assistant and whether the call is recorded.

= Pricing =

PhoneSupport is a hosted service. The plugin is free; the conversation time is provided by the PhoneSupport service:

* **Free minutes:** 10 minutes to try it right away, no card needed.
* **Free trial:** then 15 days with 50 minutes of conversation. A card is required, but nothing is charged if you cancel before the trial ends.
* **Subscription:** Standard $29.90 a month, or $299 a year (2 months free), with 100 minutes included every month. Small $14.90 a month with 40 minutes, for stores with few visitors. Stores in the EU pay the same amounts in euro.
* **Top-ups:** 100 minutes $19.90, 200 minutes $29.90, 1000 minutes $129.90. Top-up minutes never expire and are used while the subscription is active.

Optionally, turn on **automatic top-up**: when fewer than 10 minutes are left, the top-up you choose is charged to the card on your subscription, up to a monthly limit you set (1 to 10 times). You get a receipt and an email each time; if a charge fails, automatic top-up pauses and you're notified.

Payments are handled by Stripe. When the minutes run out, the button hides itself.

== Installation ==

1. Install and activate the plugin.
2. Go to **WooCommerce → PhoneSupport** (or **Settings → PhoneSupport** on sites without WooCommerce), enter your email, accept the Terms of Service and the Data Processing Agreement, and click **Activate PhoneSupport**.
3. Enter the 6-digit code we email you: you get 10 free minutes and the call button appears on your site. When they run out, start the 15-day free trial.
4. Pick a voice, click **Scan site** and, if you like, upload PDFs with your instructions.

== Frequently Asked Questions ==

= Do I need WooCommerce? =

No. It works on any WordPress site, with extra features for WooCommerce stores. On any site the assistant answers from your pages, posts and PDF documents and can take contact requests; with WooCommerce it also knows your products and orders and can add products to the cart.

= Does it work on mobile? =

The button works in modern browsers that support microphone access over HTTPS. Your site must use HTTPS.

= Which languages does the assistant speak? =

English, Italian, Spanish, French and German. It starts in your site's language and answers visitors in the language they speak.

= Is it GDPR compliant? =

PhoneSupport acts as a data processor on your behalf under a Data Processing Agreement (Art. 28 GDPR) that you accept when you activate the service. Visitor IP addresses are stored only as hashes, and the assistant never receives customers' addresses, emails or payment details. Remember to mention the voice assistant in your site's privacy policy.

= What happens if I cancel the subscription? =

The button is hidden. Unused top-up minutes are kept for one year: if you subscribe again within a year you get them back.

= Can I move the plugin to a new site or domain? =

Yes. Keep the API key shown in the dashboard and enter it on the new site to keep your subscription and credit.

== External services ==

This plugin connects to external services to work. Nothing is sent before you activate the plugin from **WooCommerce → PhoneSupport**.

= PhoneSupport service (Digital Innovation Studio PLT) =

The plugin's backend at https://api.phonesupport.app manages your account, credit and calls.

* **When you activate:** your email address, your site's URL and site language are sent to create your account and send you a verification code. If you tick the optional box for product news, your email, site and language are also added to our mailing list; you can withdraw consent at any time.
* **When you save the settings:** your store name and store email are sent, to be used as sender name and reply-to address of email summaries.
* **When you scan your site or upload a PDF, and automatically when a product changes and once a day (unless you turn off automatic updates):** the text of your published products, pages, shipping zones, payment method names, store address and contact email, and of the PDFs you upload, is sent so the assistant can answer with it.
* **When a visitor starts a call:** the visitor's browser connects to the service and streams microphone audio for the duration of the call. The service receives the visitor's IP address (stored only as a hash) and, if the orders feature is on and the customer is signed in, the customer's first name and last 10 orders (number, date, status, products, total, shipping and payment method, tracking, store notes). If the orders feature is on and a visitor who is not signed in types an order number and the billing email in the widget, your site checks them and, only if they match, sends that one order (same fields) to the service for the duration of the call. The number and email themselves are not sent to the service. When the assistant adds a product to the cart, the visitor's browser uses your store's own WooCommerce Store API; only the product name, quantity and result are sent back to the service. To let visitors resume a call after changing page, the service sends the last lines of the conversation, signed, to the visitor's browser, which keeps them only in that tab for 10 minutes and sends them back when the visitor resumes; the service does not store them.
* **When a visitor asks for an email summary (only if you turn the feature on):** the email address the visitor types in the widget or says to the assistant is sent to the service, which emails the summary through its email delivery provider and deletes the address after sending.
* **When a visitor leaves a contact request (only if you turn the feature on):** the name, phone number and/or email and the reason the visitor gives the assistant are emailed by the service to your site's email address when the call ends, then deleted from the service.
* **When you open the dashboard:** your account status, settings, call list and recordings are loaded from the service.

To provide the service it uses voice AI, hosting, email delivery and mailing list providers, listed as sub-processors in the Privacy Policy and the Data Processing Agreement. The plugin connects only to the PhoneSupport service, never to these providers directly.

Terms of Service: https://www.phonesupport.app/legal/terms
Privacy Policy: https://www.phonesupport.app/legal/privacy
Data Processing Agreement: https://www.phonesupport.app/legal/dpa

= Stripe (payments) =

When you subscribe, buy a top-up or manage invoices, you are redirected to a Stripe Checkout or Stripe Billing page. Payment details are entered on Stripe and never reach the plugin or the PhoneSupport service. If you turn on automatic top-up, the PhoneSupport service asks Stripe to charge the chosen top-up to the card already saved on your subscription.

Terms of Service: https://stripe.com/legal/ssa
Privacy Policy: https://stripe.com/privacy

== Screenshots ==

1. Subscription and available minutes, with one-click top-ups.
2. The assistant's knowledge: site scan, daily refresh and PDF documents.
3. Settings: voice, language, welcome message, instructions, customer orders, call recording and button appearance.
4. A recorded call with summary, audio and transcript, including the searches the assistant made.

== Changelog ==

= 0.1.28 =
* No microphone: visitors without a microphone, or who block it, can still use the assistant. They type their questions and the assistant answers out loud and in writing.
* While the browser asks for the microphone, the call window says so.
* Fixed a missing space between sentences in the assistant's written answer.

= 0.1.27 =
* Small plan: fewer minutes for a lower monthly price, for stores with few visitors. Switch between Small and Standard from the PhoneSupport page.
* Free minutes: new sites get 10 minutes to try the assistant before starting the trial, no card needed.

= 0.1.26 =
* Current promotions: write the offers your site shows with banners or popups, with an optional last day. The assistant mentions them when customers ask about prices, products or purchases, and stops after the last day.

= 0.1.25 =
* Test mode: the call button can be shown only to logged-in administrators, editors and shop managers, so you can try the assistant before visitors see it.
* The assistant understands and speaks the visitor's browser language too, and no longer mixes two languages in the same answer.

= 0.1.24 =
* Sites managed by a reseller agency show who manages the subscription and top-ups, instead of the payment buttons.

= 0.1.23 =
* After a few successful calls, the dashboard asks (once, dismissible) for a review on WordPress.org.

= 0.1.22 =
* The free trial is now 15 days with 50 minutes of conversation.

= 0.1.21 =
* New: a 14-day free trial with 60 minutes of conversation replaces the 10 free minutes. A card is required and nothing is charged if you cancel before the trial ends.
* New: launch offer for the first stores, shown in the dashboard while places are left.
* Stores in the EU see and pay prices in euro.
* When all the service's lines are busy, visitors see "All lines are busy right now" instead of a generic error.

= 0.1.20 =
* New: during the call the assistant's last sentence stays written in the widget, and visitors can type a word that is hard to catch by voice (a name, an order number, a code) in the "Type here" line. The assistant opens the line by itself when it isn't sure it understood.

= 0.1.19 =
* The written chat of version 0.1.18 (direct download only) has been removed while we rework it: the widget is voice only again.

= 0.1.17 =
* Contact requests: a form in the widget where visitors write their details (or check what the assistant took down). It can still be sent for a few minutes after the call.

= 0.1.16 =
* Works without WooCommerce: on any WordPress site the assistant answers from your pages, posts and documents (settings in Settings → PhoneSupport).
* New: contact requests. The assistant takes the visitor's name, phone or email and reason, and you receive the request by email.

= 0.1.15 =
* The service now tells a scan you start yourself apart from the daily automatic update.

= 0.1.14 =
* Large catalogues: the scan runs in batches with a progress bar, shows how long it will take before you start, and reads up to 10,000 products.
* Product variations are read one by one (attributes, price, stock), so the assistant knows which size or colour is available.
* Automatic updates are on by default: changed, new and deleted products reach the assistant within a minute, everything else is refreshed daily.

= 0.1.13 =
* When the order check in the widget fails (wrong number or email), the assistant now says so right away instead of waiting.

= 0.1.12 =
* Each call starts in the language of the page the visitor is on (voice and greeting), for example on multilingual sites with WPML or Polylang.

= 0.1.11 =
* Email summaries to the same address now follow the site's "calls per visitor per hour" limit instead of a fixed daily limit.

= 0.1.10 =
* Fix: adding to the cart a product whose variations use "Any" for an attribute (for example "Any Plug") now works.

= 0.1.9 =
* "Resume the conversation": if a visitor changes page in the same tab during a call, the button lets them pick up where they left off for 10 minutes, without starting over.

= 0.1.8 =
* During a call, links and site searches open in a new tab so the call keeps going, and the widget tells visitors that changing page in the same tab ends the call. Leaving the page asks for confirmation first.

= 0.1.7 =
* The assistant can add products to the visitor's cart when asked, including products with variations (can be turned off in the settings).
* Order details now include the price of each product.

= 0.1.6 =
* Visitors who aren't signed in can ask about an order by typing its number and billing email in the widget (requires the customer orders option).

= 0.1.5 =
* Optional consent to product news and offers when you activate.

= 0.1.4 =
* Prices are now in US dollars.
* Yearly plan: $299 a year (2 months free), with 100 minutes included every month.

= 0.1.3 =
* Call limits: free values for maximum call length (up to 15 minutes) and simultaneous calls (up to 100); up to 10 calls per visitor per hour.

= 0.1.2 =
* Call limits per site: maximum call length, calls per visitor per hour and simultaneous calls.
* The widget can be opened from a button on the page (window.PhoneSupport.open()).

= 0.1.1 =
* Email summary of the call, typed in the widget or dictated to the assistant.
* Links to the products, categories and pages the assistant talks about, in the widget and in the summary.
* Product categories included in the site scan.
* Optional automatic top-up when fewer than 10 minutes are left.
* The dashboard shows when a cancelled subscription ends.

= 0.1.0 =
* First public release.
