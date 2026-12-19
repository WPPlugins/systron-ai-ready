=== Systron AI Ready ===
Contributors: systron
Tags: site audit, ai, seo, content review, llms.txt
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 2.0.7
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Local technical and editorial readiness audits, prioritized recommendations, crawler controls and optional AI discovery.

== Description ==
Systron AI Ready is a local-first technical and editorial diagnostic toolkit for public WordPress sites. Its main workflow is to run a site audit, review prioritized findings, inspect individual pages, and compare retained snapshots after making changes. Discovery files are optional supporting features, not the sole purpose of the plugin. The audit can inspect an existing llms.txt even when local generation is disabled. Subdirectory installations distinguish origin-level robots and sitemap coverage from the WordPress site itself. It complements existing SEO plugins and does not promise search rankings, AI citations or rich results. Google Search does not require or use llms.txt as a special optimization signal.

* Dynamic llms.txt, optional llms-full.txt and per-post Markdown endpoints.
* Public post types, including WooCommerce products when selected; priority and exclusion controls.
* Separate AI search and training/model usage crawler policies, preserving explicit rules.
* Organization, BlogPosting and visible FAQPage structured data, opt-in and suppressed for recognized SEO providers.
* Editorial content checks, paginated site-wide review, FAQ builder and shortcode.
* On-demand site and individual URL checks for HTTP status, index directives, metadata, canonical presence, headings, JSON-LD syntax and type labels, Microdata/RDFa markers, robots rules and basic sitemap format.
* Weighted readiness heuristic with separate audit coverage and incomplete-audit safeguards, 30 retained audit snapshots, check-by-check status comparison between the latest two site audits of the same plugin version, and CSV export.
* Optional aggregate crawler and AI referral request analytics, retention and deletion controls.
* Local operation, no account, external API, telemetry, front-end credit link or paid dependency.

== Installation ==
1. Back up WordPress and test on a staging copy.
2. Upload the ZIP under Plugins > Add New Plugin > Upload Plugin. Replace the earlier version if prompted.
3. Activate and visit Systron AI Ready (left admin menu).
4. Review the Settings tab, public post types and crawler policy. Existing v1 settings are retained.
5. Use pretty permalinks for /llms.txt, /llms-full.txt and /ai-content/ID.md; if needed save Settings > Permalinks. Plain permalinks have query-string alternatives. Discovery endpoints send an X-Robots-Tag: noindex header to avoid duplicate search listings; consumers may honor this differently.
6. Run the Technical audit and review results. In Content review, audit individual URLs or edit their exclusions and FAQs.
7. Use [systron_ai_faq] in a post or page to render the saved FAQs. Save and publish changes normally.

== Frequently Asked Questions ==
= Does this guarantee AI visibility? =
No. Scores are advisory. Google does not use llms.txt as a special ranking signal. Other consumers may use it, but support varies. Check Google Search Console and Bing Webmaster Tools separately.

= Does this work with other SEO plugins? =
Schema output is suppressed for recognized SEO plugins. The public llms.txt audit accepts a UTF-8 BOM and checks external files even when Systron generation is off. Known enabled Yoast and Rank Math generators suspend the Systron llms.txt route on a best-effort basis; no third-party setting or physical file is changed. Turn off Systron generation if another provider supplies the file. Save Permalinks if routing is stale. Known noindex settings are checked on a best-effort basis. Theme, CDN, custom SEO filters, membership plugins, and other access policies are not universally detectable. Review discovery output manually and use the systron_ai_ready_include_post filter to exclude content. Full text and Markdown are disabled by default. They use saved content, not rendered HTML; do not enable on restricted or membership sites without verifying access policies. Password-protected, non-public, explicitly excluded, and known noindex content is omitted. WooCommerce discovery is limited to product posts, not inventory or price feeds.

= Does it change robots.txt? =
Only the WordPress virtual robots.txt output when policies are configured on a root installation. For subdirectory installations, manage the authoritative origin robots.txt separately. Existing explicit rules are preserved; Allow inherits wildcard rules and is not a universal allow. Physical files and CDN rules may override the plugin. Robots.txt is not access control.

= What does the technical score measure? =
It combines weighted pass/review/fail checks, excludes unknowns, and does not measure indexing, rankings or AI citations. Coverage is the unweighted proportion of reported checks with pass, review or fail outcomes, not the percentage of pages crawled or all possible checks. At 100% coverage the score is displayed normally; at 80% to below 100% it is labeled partial, at 50% to below 80% provisional, and below 50% the readiness score is withheld. Zero verified checks means unable to assess. The verified-check-only score remains available with a qualification. Stored scores and history are preserved. Certificate errors provide TLS troubleshooting guidance; SSL verification stays enabled. HTTP checks do not follow redirects, use a 4-second timeout per request and read at most 512 KB. Sitemap validation checks root format, not every URL. Structured data analysis checks JSON syntax and typed markers, not Schema.org vocabulary or rich-result eligibility. Site Health shows the latest stored audit, not a new request. Scores across versions or changed check sets may not be comparable. Robots tests detect broad root blocks only. Content review is paginated; live URL audits are on demand, not an automatic full-site crawl.

= What data is stored? =
Plugin settings, per-post exclusion/priority/FAQ metadata, a bounded candidate-ID cache and the most recent 30 administrator-initiated audit snapshots are stored locally. Analytics is disabled by default. When enabled, daily counts of known crawler user-agent matches and AI referrer host matches are saved in a local database table. No raw user agents, full referrers, IP addresses, cookies, personal identifiers or tracking scripts are stored or transmitted. Counts are not verified bot identities, unique visits or citations. Only public front-page and singular-page GET requests reaching the WordPress template are counted; robots.txt, discovery endpoints and requests served by a cache/CDN are not counted. Retention is configurable (7–365 days), with scheduled cleanup subject to WP-Cron. Clear history and analytics from their admin tabs. Uninstall removes plugin settings, metadata and analytics across sites. If a storage upgrade is interrupted, reload to retry instead of deleting the plugin. A busy upgrade lock may need up to one hour before automatic recovery.

= Does it contact other servers? =
No vendor telemetry or external APIs. An administrator can manually run HTTP checks against the configured site's own hostname using WordPress safe HTTP requests; loopback and private addresses may be rejected. No redirects are followed.

= Is multisite supported? =
The plugin stores settings, reports and counters per site and initializes sites lazily during network activation. Network activation, large networks and third-party SEO plugin compatibility require staging verification. No network-wide aggregate dashboard is included.

== Screenshots ==
1. Technical readiness audit on a subdirectory installation, with all 14 reported checks verified.
2. Incomplete audit with low verification coverage, withholding the headline readiness score when evidence is insufficient.

== Changelog ==
= 2.0.7 =
* Track storage schema independently of the plugin release; adopt an existing analytics table without repeating schema creation.
* Serialize migration with an uncached owner-specific database lock and conditional stale-lock recovery.
* Report the failed upgrade stage and allow retry without deleting plugin data; retain fail-closed discovery protection.
* Preserve audit coverage, scoring and all existing public features.

= 2.0.6 =
* Distinguish readiness from reported-check coverage and withhold misleading scores when fewer than half of checks are verified.
* Display coverage and assessment status in dashboard, history, Site Health and audit CSV; suppress score deltas for incomplete audits.
* Provide specific certificate verification guidance without weakening HTTPS security.
* Retain 2.0.5 prefix migration, sitemap API and existing public routes.

= 2.0.5 =
* Use distinct systaire prefixes for internal identifiers; migrate pre-directory settings-related data, audit history, post metadata and analytics per site.
* Discover the core sitemap URL using the WordPress sitemap API, including plain permalinks.
* Compare matching check statuses between consecutive site audits of the same version, so users can see which findings changed.
* Clarify the diagnostic workflow and preserve the existing public shortcode and pretty-permalink discovery routes. Older sar_file query-string links should be refreshed using the updated plugin.

= 2.0.4 =
* Compliance maintenance: translation context, sanitized inputs, explicit nonce checks, prepared custom-table identifiers and documented output contexts.
* No changes to audit scoring or discovery features.

= 2.0.3 =
* Dedicated administrator sidebar menu and legacy settings URL redirect.
* Audit origin-level robots.txt and common crawler rule patterns for the WordPress homepage path.
* Try site-local SEO and core sitemap endpoints with bounded same-origin discovery; distinguish origin-level sitemap coverage uncertainty.
* Leave origin-level robots policies to the administrator when WordPress runs in a subdirectory.
* Ensure generated discovery heading has a nonempty fallback.

= 2.0.2 =
* Accept UTF-8 BOM and report discovery file format, content type and source hints.
* Audit existing llms.txt independently of local generation; best-effort generator conflict avoidance.
* Inspect JSON-LD syntax and type labels, Microdata and RDFa typed markers.
* Show active theme and recognized SEO plugins, tested URL links, history and local Site Health status.
* Require explicit confirmation for report and analytics deletion.
* Preserve settings and audit snapshots; explain limitations of score comparisons.

= 2.0.1 =
* Circular technical score, check counts, local audit dates and prioritized remediation.
* Detailed canonical diagnostics and CSV recommendations.
* Improved editorial content review with saved word count, modified date and FAQ cues.
* Existing settings and audit history retained.

= 2.0.0 =
Consolidated discovery, editorial review, technical audit, schema, FAQ, analytics, privacy controls, multisite-aware lifecycle and admin dashboard. Retains the original plugin slug and settings.
= 1.0.0 =
Initial release.
