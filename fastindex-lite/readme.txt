=== FastIndex Lite — Google Indexing API ===
Contributors: Soufiane222
Tags: google indexing api, indexing, seo, search console, instant indexing
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Zero-dependency Google Indexing API plugin for WordPress with protected credentials, auto-publish notifications, HTTP 429 quota detection, and clean history.

== Description ==

FastIndex Lite connects your WordPress site directly to the Google Indexing API v3 without Composer, Node.js, or bulky frameworks.

**Key Features (Free Lite):**
* Zero-dependency PHP 8.1+ OAuth 2.0 RS256 JWT authentication.
* Protected AES-256-GCM encrypted service account JSON storage (deny-all `.htaccess` + `index.php` guard, chmod `0600`).
* Automatic `URL_UPDATED` notifications when new posts are published.
* Manual single URL submission (`URL_UPDATED` and `URL_DELETED`).
* Clear HTTP 429 daily quota exhaustion detection with midnight Pacific Time reset time.
* Clean submission history log showing actual HTTP status codes and error messages.
* Honest status reporting: HTTP 200 confirms notification acceptance only, never claiming guaranteed indexing.

**Need More Power? Upgrade to FastIndex Pro:**
* Multi-Account Manager with per-account daily quota meters & failover (for agencies and multi-property setups).
* Bulk URL queue with live AJAX progress bar and automatic retry.
* Automatic `URL_DELETED` when published posts are trashed, unpublished, or deleted.
* IndexNow auto-ping (Bing, DuckDuckGo, Yandex, Yahoo).
* Read-only Google Search Console URL Inspection API status checks.
* Full history CSV export.

== Installation ==

1. Upload `fastindex-lite` to `/wp-content/plugins/` or install the ZIP via **Plugins → Add New → Upload Plugin**.
2. Activate the plugin through the **Plugins** menu.
3. Open **FastIndex → Settings**, upload your Google service account JSON key, and click **Save Credentials Securely**.
4. Verify your setup by sending a single URL from the **Overview** tab.

== Frequently Asked Questions ==

= Does HTTP 200 guarantee my page is indexed by Google? =
No. An HTTP 200 response confirms only that Google accepted your notification. Crawling, indexing, and rankings remain entirely controlled by Google.

= Are my Google service account private keys safe? =
Yes. Uploaded JSON keys are encrypted with AES-256-GCM using your WordPress security keys and stored in a protected directory (`0600`, deny-all `.htaccess` + `index.php`). Private keys are never displayed in the admin interface or logged.

= Does this plugin slow down the front end of my site? =
No. All assets and logic load only in the WordPress admin dashboard or when publishing/submitting a URL.

= Is there a monthly fee? =
No. FastIndex Lite is free forever under GPLv2+. An optional one-time paid Pro upgrade is available if you need multi-account management, bulk queues, automatic `URL_DELETED`, IndexNow, or Search Console URL inspection.

== External Services ==

This plugin connects to Google APIs only when you explicitly configure a Google Cloud service account JSON key and trigger a test, manual submission, or automatic publish notification.

* **Google OAuth 2.0 Token Endpoint (`https://oauth2.googleapis.com/token`):** Used to exchange a signed RS256 JWT assertion generated from your own Google service account key for a short-lived Bearer access token. Data sent: JWT assertion (`client_email`, scope, expiration, signature).
* **Google Indexing API v3 (`https://indexing.googleapis.com/v3/urlNotifications:publish`):** Used to send `URL_UPDATED` or `URL_DELETED` notifications for URLs belonging to your site. Data sent: the target URL and notification type.

No data is sent to the plugin author or any other third party. By using Google APIs, you agree to Google's terms:
* Google Terms of Service: https://policies.google.com/terms
* Google Privacy Policy: https://policies.google.com/privacy
* Google APIs Terms of Service: https://developers.google.com/terms

== Changelog ==

= 1.0.0 =
* Initial launch release.
* Zero-dependency PHP 8.1+ OAuth 2.0 RS256 JWT authentication restricted strictly to https://oauth2.googleapis.com/token.
* Fail-closed AES-256-GCM encrypted credential storage (Apache + Nginx safe, chmod 0600).
* Test OAuth Connection button (zero publish quota consumed).
* Same-domain URL validation and Send to Google row action on Posts/Pages.
* Automatic URL_UPDATED on publish, HTTP 429 daily quota detection with midnight Pacific Time reset notice, and clean history log.
