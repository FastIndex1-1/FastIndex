# FastIndex — Google Indexing API Suite for WordPress

A clean, zero-dependency PHP 8.1+ WordPress plugin suite for **Google Indexing API v3**, **Multi-Account Quota Management**, **IndexNow**, and **Google Search Console URL Inspection**.

## Lite vs. Pro Comparison

| Feature | FastIndex Lite (Free) | FastIndex Pro (\$19) |
|---|:---:|:---:|
| Zero-dependency PHP 8.1+ OAuth 2.0 JWT | Yes | Yes |
| Protected AES-256-GCM encrypted credentials (`0600`, Apache + Nginx safe) | Yes | Yes |
| Test OAuth Connection button (zero publish quota used) | Yes | Yes |
| Same-domain URL validation & **Send to Google** post row action | Yes | Yes |
| Post-editor sidebar meta box (`URL_UPDATED` / `URL_DELETED`) | — | **Yes** |
| **CSV formula-injection safe export + search/filter/pagination** | — | **Yes** |
| **Hourly `WP-Cron` auto-drain & one-click "Queue All Published Posts"** | — | **Yes** |
| **System Health Check / Diagnostics tab** | — | **Yes** |
| **`noindex` Guard** (Yoast, Rank Math, AIOSEO & WP Reading Settings) | — | **Yes** |
| Auto `URL_UPDATED` on post publish | Yes | Yes |
| Manual single URL submit (`URL_UPDATED` / `URL_DELETED`) | Yes | Yes |
| HTTP 429 daily quota detection (midnight PT reset) | Yes | Yes |
| Submission history table | Last 50 | Full + CSV Export |
| **Multi-Account Manager** (per-account quota bars & failover) | — | **Yes** |
| **Bulk URL Queue** with live AJAX progress bar & retry | — | **Yes** |
| **Automatic `URL_DELETED`** on trash / unpublish / delete | — | **Yes** |
| **IndexNow Auto-Ping** (Bing, DuckDuckGo, Yandex, Yahoo) | — | **Yes** |
| **GSC URL Inspection API** live status check | — | **Yes** |

## Honest Note on Multi-Account & HTTP 200
- **HTTP 200** from the Google Indexing API confirms only that Google *accepted the notification* — it does not guarantee crawling, indexing, or rankings.
- **Multi-Account Manager** is built for legitimate **multi-client / multi-property separation**. Avoid creating extra Google Cloud projects solely to evade per-project daily quotas on a single site; request an official quota increase from Google when needed.

## Downloads
- **Free Lite:** [Download `fastindex-lite-2.0.0.zip`](https://github.com/FastIndex1-1/FastIndex/raw/main/fastindex-lite-2.0.0.zip) (GPLv2+)
- **Pro Version:** [Get FastIndex Pro on Gumroad](https://fastindex.gumroad.com/l/fastindex)
- **Live Interactive Demo:** [Try the Demo](https://fastindex1-1.github.io/FastIndex/demo/)

## Running Automated Tests
```bash
php tests/run_tests.php
```
