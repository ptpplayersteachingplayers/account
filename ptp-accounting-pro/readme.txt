=== PTP Accounting Pro ===
Contributors: PTP Soccer Camps
Tags: accounting, woocommerce, stripe, payroll, 1099, tax reporting
Requires at least: 6.0
Tested up to: 6.4
Requires PHP: 7.4
Stable tag: 13.0.0
License: GPLv2 or later

Complete financial management for PTP Soccer Camps — Revenue tracking, Coach payments via Stripe Connect, Tax reporting & 1099 generation.

== Description ==

PTP Accounting Pro is a comprehensive accounting and payroll plugin designed specifically for sports camps and coaching businesses. It integrates with WooCommerce for revenue tracking and Stripe Connect for direct coach payments.

**Key Features:**

= Revenue Tracking =
* Automatic WooCommerce order sync
* Product-to-camp mapping
* New vs returning customer tracking
* CAC (Customer Acquisition Cost) and LTV (Lifetime Value) calculations
* Seasonal revenue analytics (Summer, Winter, Spring, Fall)

= Coach Management =
* Full coach profiles with contact info
* Mailing address collection for 1099s
* W-9 status tracking
* Hourly, flat, or per-player rate options
* Status management (Invited, Pending, Active, Inactive)

= Stripe Connect Payments =
* Direct payouts to coach bank accounts
* Express onboarding for coaches
* Automatic expense recording
* Real-time Stripe balance display
* Test mode for development

= Payroll Processing =
* Work session/assignment tracking
* Hours, rate, bonus, and deductions
* Bulk payment processing
* Payment history and audit trail
* Individual or batch payments

= Tax Reporting & 1099s =
* Automatic $600 threshold detection
* W-9 collection tracking
* Address verification
* 1099-NEC data generation
* CSV export for e-filing services
* Tax year summaries

= Expense Management =
* 7 expense categories (Marketing, Coach Pay, Facility, Equipment, Insurance, Admin, Other)
* Camp assignment for cost allocation
* Vendor tracking
* Automatic expense recording for coach payments

== Installation ==

1. Upload the `ptp-accounting-pro` folder to `/wp-content/plugins/`
2. Activate the plugin through the 'Plugins' menu in WordPress
3. Go to PTP Accounting → Settings to configure Stripe API keys
4. Add your business information for 1099 generation
5. Start syncing WooCommerce orders and adding coaches!

== Configuration ==

= Stripe Setup =
1. Create a Stripe account at stripe.com
2. Go to Developers → API keys
3. Copy your Secret Key (test or live)
4. Paste into PTP Accounting → Settings

= Business Information (for 1099s) =
1. Go to PTP Accounting → Settings
2. Enter your business legal name
3. Enter your business address
4. Enter your EIN (Tax ID)

== Frequently Asked Questions ==

= How do coaches receive payments? =
Coaches must complete Stripe Express onboarding which connects their bank account. Once setup is complete, you can pay them instantly via Stripe Connect transfers.

= When do I need to send 1099s? =
The IRS requires 1099-NEC forms for any contractor (coach) paid $600 or more in a calendar year. Forms must be sent to contractors and filed with the IRS by January 31st of the following year.

= What information do I need from coaches for 1099s? =
You need: Legal name, mailing address, and a signed W-9 form. The plugin tracks all of this and alerts you when information is missing.

= Can I use this without WooCommerce? =
The revenue tracking features require WooCommerce. However, coach management, payroll, and tax reporting work independently.

== Changelog ==

= 13.0.0 =
* Complete rewrite with modular architecture
* Enhanced Stripe Connect integration
* Full 1099-NEC tax reporting system
* Improved coach management with address and W-9 tracking
* Better payment processing with audit trail
* New Tax Center dashboard
* Mobile-responsive admin interface
* PTP brand styling

== Upgrade Notice ==

= 13.0.0 =
Major update with new tax reporting features and improved Stripe integration. Database will be automatically upgraded.
