=== FastIndex Lite — Google Indexing API ===
Contributors: fastindex
Tags: google indexing api, indexing, seo, search console, instant indexing
Requires at least: 6.0
Tested up to: 6.7
Requires PHP: 8.1
Stable tag: 2.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Zero-dependency Google Indexing API plugin for WordPress with protected credentials, auto-publish notifications, HTTP 429 quota detection, and clean history.

== Description ==

FastIndex Lite connects your WordPress site directly to the Google Indexing API v3 without Composer, Node.js, or bulky frameworks.

**Key Features (Free Lite):**
* Zero-dependency PHP 8.1+ OAuth 2.0 RS256 JWT authentication.
* Protected service account JSON storage (deny-all `.htaccess` + `index.php` guard, chmod `0600`).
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

== Changelog ==

= 2.0.0 =
* Added AES-256-GCM encrypted credential storage (safe on both Apache and Nginx).
* Added Test OAuth Connection button (zero publish quota consumed).
* Added same-domain URL validation and Send to Google row action on Posts/Pages.

= 1.0.0 =
* Initial public release.
