=== WebQuick Invoicing ===
Contributors: rankifysa
Tags: invoice, invoicing, quotes, expenses, accounting
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Quotes, invoices, credit notes, payments, expenses and reports for your own WordPress site, with a private page for every document.

== Description ==

WebQuick Invoicing lets you run your invoicing and day-to-day accounts from your own WordPress site, with your data in your own database. Send a quote, turn it into an invoice, email it, record the payment and see where your business stands.

It is made for freelancers, agencies and small businesses who want their records on their own site instead of paying for a separate online accounting service. Prices are entered excluding tax, and tax is added on top.

**How it works**

1. **Add your customers and items** (the things you sell, with a rate and tax).
2. **Create a quote or an invoice** with line items, a discount, notes and terms. Numbers are made for you.
3. **Send it.** The customer gets an email with a private link to a clean page that prints or saves as a PDF. On a quote they can accept or decline.
4. **Record the payment.** Invoices move from sent to partly paid to paid by themselves, and show as overdue when they are late.

**Features**

* Customers, vendors and items, with your own tax rates (VAT, GST, sales tax)
* Quotes that customers accept or decline from a private link, then convert to an invoice in one click
* Invoices with line items, discounts, notes, terms and automatic numbering
* Recurring invoices: weekly, monthly or yearly. Save each one as a draft for you to check, or email it to the customer straight away. Use {month} and {year} in the text
* Credit notes: create one from an invoice, apply it to the customer's unpaid invoices or refund it. Reports adjust automatically
* Part payments and full payments, with invoice status kept up to date
* A private web page for every quote, invoice and credit note. It prints cleanly or saves as a PDF from the browser, and is never listed by search engines
* A customer portal: customers sign in to see their own invoices, quotes and credit notes, and what they owe
* User roles: Invoicing Manager, Accountant and Viewer, plus a limited customer role that cannot enter the admin area
* Expenses with categories, vendors, tax and receipt attachments
* Reports with CSV download: Profit and Loss (accrual or cash), Aged Receivables, Sales by Customer, Expenses by Category and Tax Summary
* A dashboard with what you are owed, what is overdue, money received and spent this financial year, and a 12-month chart
* Emails with editable templates, your own logo and your own colours
* Your own currency, number format, numbering, payment terms and financial year
* Switching from Zoho Books? Import your customers, invoices and payments from Zoho's CSV exports, with column matching, a check against Zoho's totals and an undo
* WordPress privacy tools: personal data export, erase and suggested privacy policy text
* Built for add-ons: other plugins can add reports, payment methods and more
* A light, clean look that uses your system fonts, with nothing to download

Hint: add the customer portal to any page with the shortcode `[webquick_invoice_portal]`. Choose that page under WQ Invoicing > Settings > Customer portal.

Everything above works on its own, with no document limits, no trial and nothing locked.

**Go Pro (optional)**

Pro is a separate paid plan for people who want to get paid faster and see more. It adds:

* Online payment links on invoices
* Automatic payment reminders and late fees
* Recurring expenses and bills
* Multi-currency
* Bank statement import and reconciliation
* PDF attachments on emails
* Balance sheet and cash flow reports
* Updates and email support from the team that builds the plugin; the Agency plan adds priority support and up to 50 sites

Plans start at $49 a year. See WQ Invoicing > Go Pro, or https://webquick.co.za/webquick-invoicing-plugin/

**Support**

Free support is in the WordPress.org support forum for this plugin. Pro licences include email support.

Zoho Books is a trademark of Zoho Corporation. WebQuick Invoicing is not affiliated with or endorsed by Zoho. The importer reads CSV files that you export yourself.

== Installation ==

1. Upload the plugin and activate it, or install it from the Plugins screen.
2. Go to **WQ Invoicing > Settings** and add your business details, logo, currency and bank details.
3. Go to **WQ Invoicing > Taxes** and add your tax rate if you charge one.
4. Add a customer under **Contacts**, then create an invoice under **Invoices**.
5. Optional: create a page containing `[webquick_invoice_portal]`, choose it under Settings > Customer portal, and give a customer a login from their contact screen.

== Frequently Asked Questions ==

= Is this a replacement for an accountant? =
No. It records your sales, payments and expenses and reports on them. Check figures, especially tax, with your accountant before filing. The plugin does not guarantee that your records meet the rules where you live.

= How does my customer see an invoice? =
Every quote, invoice and credit note has a private link (a long random address). Email it from the plugin or copy the link. The page can be printed or saved as a PDF from the browser. Customers who have a portal login can also see all their documents in one place.

= Can customers pay online? =
Not in the free plugin. Customers pay by bank transfer or any method you list on the invoice, and you record the payment. Online payment links are part of Pro.

= How do I move from Zoho Books? =
Export your Customers, Invoices and Payments Received from Zoho Books as CSV files, then use WQ Invoicing > Settings > Import, in that order. Columns are matched for you and you can correct them before anything is imported. Totals are checked against Zoho's, and every import can be undone from its summary. Excel files are not accepted: choose CSV when you export.

= How do I set up the customer portal? =
Create a page containing the shortcode `[webquick_invoice_portal]` and choose it under WQ Invoicing > Settings > Customer portal. Then open a customer under Contacts and tick "Give this customer a login". They get an email to choose a password and can then see only their own documents.

= What can each role do? =
Administrators can do everything. Invoicing Manager: everything, including settings. Invoicing Accountant: view and change records but not settings. Invoicing Viewer: view only. Invoicing Customer: portal only, with no access to the admin area.

= When do recurring invoices run? =
Once a day, when WordPress runs its scheduled tasks. This needs your site to get at least one visit a day. Invoices are dated for the day they were due, even if a day was missed.

= Can I raise a credit note and refund a customer? =
Yes. Open an invoice and choose Create credit note, change the lines for a partial credit, then apply it to the customer's other invoices or record a refund.

= Does it handle tax-inclusive prices? =
Not yet. Prices are entered excluding tax.

= Does it do double-entry bookkeeping? =
Not in this version. It tracks quotes, invoices, payments and expenses. A chart of accounts and journals are planned for Pro.

= Does it support more than one currency? =
The free plugin works in one currency, which you choose in Settings. Multi-currency is part of Pro.

= What happens to my data if I delete the plugin? =
Nothing, unless you tick "Delete data" under Settings first.

= What personal data does the plugin store? =
Names, companies, email addresses, phone numbers, postal addresses and tax numbers of the customers and vendors you enter, plus your quotes, invoices, credit notes, payments and expenses. If you give a customer portal access, a WordPress user account is created or linked for them. All of it stays in your own database. Unless you opt in (see "External services" below), this plugin sends no data to external services. WordPress's Export and Erase Personal Data tools include this data; erasing removes the person's details but keeps the amounts and dates, because accounting records must be kept. The plugin adds suggested text to your privacy policy page.

= Can other plugins extend it? =
Yes, see the developer notes below.

== Screenshots ==

1. The dashboard: what you are owed, what is overdue, and money in and out over 12 months.
2. Creating an invoice with line items, a discount and tax.
3. An invoice with its payments, credit and actions.
4. The private page your customer sees. It prints or saves as a PDF.
5. A credit note, ready to apply to an invoice or refund.
6. Recurring invoices on a schedule.
7. Reports: Profit and Loss, aged receivables, sales by customer and tax.
8. The customer portal, with balance due and every document.
9. Settings: business details, numbering, currency and customer portal.
10. Importing from Zoho Books: match your columns before anything is imported.

== External services ==

WebQuick Invoicing does not contact any outside service unless the site owner ticks one of two optional boxes. Both start unticked, are asked once on the plugin's own screens, and can be changed any time under WQ Invoicing > Settings (Privacy and Updates).

**1. Help improve WebQuick Invoicing (usage data).** If ticked, the plugin sends a random site ID, the site address, plugin and Pro version, WordPress and PHP versions, database version, site language, active theme name, whether this is a multisite, whether the customer portal is set up, Elementor and WooCommerce versions if installed, and the currency code. It is sent once when ticked and then weekly. No customer, invoice, payment or expense data is ever sent, and no IP address is stored. Unticking the box tells the server to delete everything it holds for your site.

**2. Send me news and special offers.** If ticked, the plugin sends the email address you enter (it starts as the site admin email), your site address and language, so you can be emailed about new features and offers. You can unsubscribe from any email, or untick the box.

Both go to rankify.co.za (https://rankify.co.za/wp-json/webquick-insights/v1/collect), run by Rankify, the company behind WebQuick. Terms: https://webquick.co.za/terms-and-conditions/ Privacy policy: https://webquick.co.za/privacy-policy/

Quotes, invoices and receipts are emailed through your own site's email setup, to the addresses you enter. Nothing else leaves your site.

== Developer notes ==

Add-ons can extend the plugin with these hooks.

Filters: `wqinv_capability`, `wqinv_reports`, `wqinv_payment_methods`, `wqinv_document_statuses`, `wqinv_calculate_totals`, `wqinv_email_replacements`, `wqinv_sanitize_settings`, `wqinv_hidden_menu_pages`, `wqinv_insights_url`.

Actions: `wqinv_loaded`, `wqinv_admin_menu`, `wqinv_settings_form`, `wqinv_document_saved`, `wqinv_document_imported`, `wqinv_document_deleted`, `wqinv_document_status_changed`, `wqinv_payment_recorded`, `wqinv_payment_deleted`, `wqinv_credit_refunded`, `wqinv_quote_responded`, `wqinv_recurring_ran`, `wqinv_daily_tasks`, `wqinv_document_form_top`, `wqinv_document_view_after_actions`, `wqinv_report_after`, `wqinv_expense_form_after_category`, `wqinv_dashboard_after`.

Permissions use three capabilities, `wqinv_view`, `wqinv_edit` and `wqinv_settings`. Administrators have all three. The `wqinv_capability` filter receives the capability and the level (view, edit or settings).

A Pro add-on should check that the constant `WQINV_API_VERSION` is defined, hook `wqinv_loaded`, and define `wqinv_pro_active()` so the Go Pro screen hides itself.

== Changelog ==

= 1.0.1 - 27 December 2026 =
* Added extension points so add-ons can place panels on the quote and invoice form, the invoice screen, reports, the expense form and the dashboard.
* Fixed tick marks on checked tickboxes on the plugin's screens.

= 1.0.0 - 14 December 2026 =
* First release on WordPress.org.
* Customers, vendors, items and tax rates.
* Quotes, invoices and credit notes with automatic numbering, discounts, notes and terms.
* Recurring invoices: weekly, monthly or yearly, as drafts or emailed automatically.
* Credit notes can be applied to invoices or refunded.
* A private page for every document that prints or saves as a PDF, with accept and decline on quotes.
* Part payments and full payments, with invoice status kept up to date.
* Expenses with categories, vendors, tax and receipts.
* Reports with CSV download: Profit and Loss, Aged Receivables, Sales by Customer, Expenses by Category and Tax Summary.
* A dashboard with a 12-month chart.
* A customer portal shortcode with customer logins.
* Roles and permissions: Invoicing Manager, Accountant, Viewer and Customer.
* Import customers, vendors, invoices and payments from Zoho Books CSV exports, with column matching, a totals check and undo.
* Editable email templates with your logo and colours.
* Added WordPress privacy tools: personal data export, erase and suggested policy text.
* Added two optional, off-by-default choices (anonymous usage data and news), and a Go Pro screen with the plans and prices.

== Upgrade Notice ==

= 1.0.1 =
Small fix to tickboxes, and new extension points for add-ons.

= 1.0.0 =
First release on WordPress.org.
