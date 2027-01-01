# Compatibility with the 100 most popular security plugins

HelloAdmin Guard is tested together with each of the 100 most installed WordPress.org plugins tagged *security* (plus the ones most people search for as security plugins), one at a time.

**Test site:** WordPress 7.2, PHP 8.3, Apache. **Guard:** every setting on and a custom login address. **Other plugin:** the free WordPress.org version, default settings, no account connected.

**Checked for each pair:** the home page; logging in through the custom address with the real password up to the dashboard; wp-login.php, the REST user list, XML-RPC and readme.html closed; security headers sent once; the server rules of both plugins in .htaccess; Guard's pause and resume; deactivating either plugin keeps the other one's rules; PHP fatal errors and warnings.

**Result (11 December 2026):** 94 work as usual, 3 work with a note, 2 conflict, 1 fixed in 0.10.1.

**Rechecked (22 December 2026, Guard 0.13.0 and 0.14.0):** the 25 most installed plugins from the list, the same checks, the same results as with 0.10.1.

**Rechecked in full (23 December 2026, Guard 1.0.0):** all 100, the same checks, the same plugin versions: the same results as with 0.10.1 for all of them.

**Rechecked (1 January 2027, final Guard 1.0.0):** ten plugins with features closest to Guard's, the same checks, the same results.

| # | Plugin | Active installs | Version tested | Result | Note |
|---|---|---|---|---|---|
| 1 | [Wordfence Security – Firewall, Malware Scan, and Login Security](https://wordpress.org/plugins/wordfence/) | 5,000,000+ | 9.2.1 | Works |  |
| 2 | [Jetpack – AI Agents & MCP, Security, Backup & Analytics](https://wordpress.org/plugins/jetpack/) | 3,000,000+ | 16.5 | Works |  |
| 3 | [Really Simple Security – Simple and Performant Security (formerly Really Simple SSL)](https://wordpress.org/plugins/really-simple-ssl/) | 3,000,000+ | 9.8.5 | Works |  |
| 4 | [Hostinger Tools](https://wordpress.org/plugins/hostinger/) | 3,000,000+ | 3.0.85 | Fixed in 0.10.1 | Hostinger Tools switched Application Passwords back on; Guard 0.10.1 runs its setting last. |
| 5 | [WPS Hide Login](https://wordpress.org/plugins/wps-hide-login/) | 2,000,000+ | 1.9.20 | Works |  |
| 6 | [Limit Login Attempts Security – Login Security, 2FA, Firewall, Brute Force Prevention](https://wordpress.org/plugins/limit-login-attempts-reloaded/) | 1,000,000+ | 3.4.13 | Works |  |
| 7 | [Loginizer](https://wordpress.org/plugins/loginizer/) | 1,000,000+ | 2.1.4 | Works |  |
| 8 | [Security Optimizer – The All-In-One Protection Plugin](https://wordpress.org/plugins/sg-security/) | 1,000,000+ | 1.7.1 | Works, note | Both send X-Content-Type-Options: Guard 0.10.1 warns about it. |
| 9 | [Safe SVG](https://wordpress.org/plugins/safe-svg/) | 1,000,000+ | 2.5.2 | Works |  |
| 10 | [All-In-One Security (AIOS) – Security and Firewall](https://wordpress.org/plugins/all-in-one-wp-security-and-firewall/) | 1,000,000+ | 5.5.1 | Works | First admin visit opens its setup page. |
| 11 | [ManageWP Worker](https://wordpress.org/plugins/worker/) | 1,000,000+ | 4.9.39 | Works |  |
| 12 | [Kadence Security – Password, Two Factor Authentication, and Brute Force Protection](https://wordpress.org/plugins/better-wp-security/) | 700,000+ | 10.0.8 | Works | Closes readme.html with its own rule (403). |
| 13 | [User Role Editor](https://wordpress.org/plugins/user-role-editor/) | 600,000+ | 4.68 | Works |  |
| 14 | [Sucuri Security – Auditing, Malware Scanner and Security Hardening](https://wordpress.org/plugins/sucuri-scanner/) | 600,000+ | 2.8.2 | Works |  |
| 15 | [SiteGuard WP Plugin](https://wordpress.org/plugins/siteguard/) | 600,000+ | 1.8.11 | Conflict | SiteGuard moves the login page itself by default (and adds a captcha). Turn off its Rename Login or Guard's Custom login URL: only one plugin should change the login address. |
| 16 | [Admin Menu Editor](https://wordpress.org/plugins/admin-menu-editor/) | 300,000+ | 1.15.3 | Works |  |
| 17 | [WP Activity Log](https://wordpress.org/plugins/wp-security-audit-log/) | 300,000+ | 5.7.0 | Works | First admin visit opens its setup page. |
| 18 | [Simple History – Track, Log, and Audit WordPress Changes](https://wordpress.org/plugins/simple-history/) | 300,000+ | 5.38.0 | Works |  |
| 19 | [Limit Login Attempts](https://wordpress.org/plugins/limit-login-attempts/) | 200,000+ | 1.7.2 | Works |  |
| 20 | [Activity Log – Monitor User and Agent Changes](https://wordpress.org/plugins/aryo-activity-log/) | 200,000+ | 2.19.0 | Works |  |
| 21 | [CloudSecure WP Security](https://wordpress.org/plugins/cloudsecure-wp-security/) | 200,000+ | 1.4.21 | Works |  |
| 22 | [Two Factor](https://wordpress.org/plugins/two-factor/) | 200,000+ | 0.17.0 | Works |  |
| 23 | [Patchstack – WordPress & Plugins Security](https://wordpress.org/plugins/patchstack/) | 200,000+ | 2.3.8 | Works |  |
| 24 | [InfiniteWP Client](https://wordpress.org/plugins/iwp-client/) | 200,000+ | 1.13.10 | Works |  |
| 25 | [Disable XML-RPC](https://wordpress.org/plugins/disable-xml-rpc/) | 200,000+ | 1.0.1 | Works |  |
| 26 | [Anti-Spam, Honeypot, CAPTCHA Free Spam Protection by CleanTalk](https://wordpress.org/plugins/cleantalk-spam-protect/) | 200,000+ | 6.94 | Works | First admin visit opens its setup wizard. |
| 27 | [Admin and Site Enhancements (ASE)](https://wordpress.org/plugins/admin-site-enhancements/) | 200,000+ | 9.5.1 | Works |  |
| 28 | [Anti-Malware Security and Brute-Force Firewall](https://wordpress.org/plugins/gotmls/) | 100,000+ | 4.23.92 | Works |  |
| 29 | [WPS Limit Login](https://wordpress.org/plugins/wps-limit-login/) | 100,000+ | 1.5.9.5 | Works |  |
| 30 | [NinjaFirewall (WP Edition) – Advanced Security Plugin and Firewall](https://wordpress.org/plugins/ninjafirewall/) | 100,000+ | 4.11 | Works |  |
| 31 | [BBQ Firewall – Fast & Powerful Firewall Security](https://wordpress.org/plugins/block-bad-queries/) | 100,000+ | 20261106 | Works |  |
| 32 | [Jetpack Protect](https://wordpress.org/plugins/jetpack-protect/) | 100,000+ | 8.0.0 | Works |  |
| 33 | [Access Governance for WordPress (aka AAM)](https://wordpress.org/plugins/advanced-access-manager/) | 100,000+ | 8.0.2 | Works |  |
| 34 | [Hide My WP Ghost – Security & Firewall](https://wordpress.org/plugins/hide-my-wp/) | 100,000+ | 7.1.01 | Works |  |
| 35 | [WP 2FA – Two-factor authentication for WordPress](https://wordpress.org/plugins/wp-2fa/) | 100,000+ | 4.3.0 | Works |  |
| 36 | [MalCare WordPress Security Plugin – Malware Scanner, Cleaner, Security Firewall](https://wordpress.org/plugins/malcare-security/) | 100,000+ | 6.85 | Works | First admin visit opens its setup page. |
| 37 | [Login Lockdown & Protection](https://wordpress.org/plugins/login-lockdown/) | 100,000+ | 2.21 | Works |  |
| 38 | [Headers Security Advanced & HSTS WP](https://wordpress.org/plugins/headers-security-advanced-hsts-wp/) | 90,000+ | 5.3.6 | Works, note | Both send HSTS, X-Frame-Options and X-Content-Type-Options: turn the headers on in one plugin. Guard 0.10.1 warns about it. |
| 39 | [Defender Security – Malware Scanner, Login Security & Firewall](https://wordpress.org/plugins/defender-security/) | 80,000+ | 6.5.0 | Works |  |
| 40 | [Stream – Activity Log & Audit Trail](https://wordpress.org/plugins/stream/) | 70,000+ | 4.5.1 | Works |  |
| 41 | [WP fail2ban – Advanced Security](https://wordpress.org/plugins/wp-fail2ban/) | 60,000+ | 5.5.1 | Works |  |
| 42 | [Stop User Enumeration](https://wordpress.org/plugins/stop-user-enumeration/) | 60,000+ | 1.8.0 | Works |  |
| 43 | [Login No Captcha reCAPTCHA](https://wordpress.org/plugins/login-recaptcha/) | 50,000+ | 1.8.1 | Works |  |
| 44 | [Titan Anti-spam & Security – Brute Force Protection, 2FA & Spam Filter](https://wordpress.org/plugins/anti-spam/) | 50,000+ | 7.5.7 | Works |  |
| 45 | [WP Hide & Security Enhancer](https://wordpress.org/plugins/wp-hide-security-enhancer/) | 50,000+ | 2.9.5.4 | Works |  |
| 46 | [WP Encryption: Free SSL / HTTPS, Security Headers, HTTPS redirect, AI Security](https://wordpress.org/plugins/wp-letsencrypt-ssl/) | 40,000+ | 7.8.8.2 | Works |  |
| 47 | [Modular DS: Monitor, update, and backup multiple websites](https://wordpress.org/plugins/modular-connector/) | 40,000+ | 3.4.1 | Works |  |
| 48 | [Companion Auto Update](https://wordpress.org/plugins/companion-auto-update/) | 40,000+ | 3.9.4 | Works | Right after activation it installs every pending plugin update: for about a minute the site answers 503 (WordPress maintenance mode). Guard 1.0 does not change its settings or server rules during that time and asks to try again. |
| 49 | [Security Plugin & Malware Removal](https://wordpress.org/plugins/security-malware-firewall/) | 40,000+ | 2.194 | Works, note | Both send HSTS, X-Frame-Options and X-Content-Type-Options: turn the headers on in one plugin. Guard 0.10.1 warns about it. |
| 50 | [SecuPress Free – Simple and Performant Security](https://wordpress.org/plugins/secupress/) | 40,000+ | 2.7.5 | Works |  |
| 51 | [Simply Static – The Static Site Generator](https://wordpress.org/plugins/simply-static/) | 40,000+ | 3.9.4 | Works |  |
| 52 | [NinjaScanner – Virus & Malware scan](https://wordpress.org/plugins/ninjascanner/) | 40,000+ | 3.3.1 | Works |  |
| 53 | [Protect Uploads](https://wordpress.org/plugins/protect-uploads/) | 30,000+ | 0.8.0 | Works |  |
| 54 | [underConstruction](https://wordpress.org/plugins/underconstruction/) | 30,000+ | 1.22 | Works |  |
| 55 | [Shield – Multi-Layer Site Security & Expert Guidance in One](https://wordpress.org/plugins/wp-simple-firewall/) | 30,000+ | 22.5.2 | Works |  |
| 56 | [XO Security](https://wordpress.org/plugins/xo-security/) | 30,000+ | 3.11.0 | Works |  |
| 57 | [WPFront User Role Editor](https://wordpress.org/plugins/wpfront-user-role-editor/) | 30,000+ | 4.2.7 | Works |  |
| 58 | [Kadence Central – Site Management, Backups, Security, and Reporting](https://wordpress.org/plugins/ithemes-sync/) | 30,000+ | 4.0.3.1 | Works |  |
| 59 | [Blackhole for Bad Bots](https://wordpress.org/plugins/blackhole-bad-bots/) | 30,000+ | 3.9 | Works |  |
| 60 | [Stop Spammers Classic](https://wordpress.org/plugins/stop-spammer-registrations-plugin/) | 20,000+ | 2026.8 | Conflict | Login on the custom address is refused: Stop Spammers checks every form that is not posted to wp-login.php, and a login like "admin" trips its spam-word check ("ad"). The same happens with any plugin that moves the login page. Use one of the two. |
| 61 | [Google Authenticator](https://wordpress.org/plugins/google-authenticator/) | 20,000+ | 0.59 | Works |  |
| 62 | [Zero Spam for WordPress](https://wordpress.org/plugins/zero-spam/) | 20,000+ | 6.0.2 | Works |  |
| 63 | [LWS Hide Login](https://wordpress.org/plugins/lws-hide-login/) | 20,000+ | 2.2.6 | Works |  |
| 64 | [Inactive Logout](https://wordpress.org/plugins/inactive-logout/) | 20,000+ | 3.7.2 | Works |  |
| 65 | [Restricted Site Access](https://wordpress.org/plugins/restricted-site-access/) | 10,000+ | 7.6.4 | Works | The plugin closes the site to visitors by itself (its purpose); Guard works as usual. |
| 66 | [LWS Tools](https://wordpress.org/plugins/lws-tools/) | 10,000+ | 2.6.5 | Works |  |
| 67 | [WPS Cleaner](https://wordpress.org/plugins/wps-cleaner/) | 10,000+ | 1.6.11 | Works |  |
| 68 | [AJAX Auth – Fast Logins, 2FA, Redirects](https://wordpress.org/plugins/login-with-ajax/) | 10,000+ | 4.6.2 | Works |  |
| 69 | [OpenID Connect Generic Client](https://wordpress.org/plugins/daggerhart-openid-connect-generic/) | 10,000+ | 3.11.7 | Works |  |
| 70 | [WPVulnerability](https://wordpress.org/plugins/wpvulnerability/) | 10,000+ | 5.3.0 | Works |  |
| 71 | [FluentAuth – Login Security, Two-Factor Authentication, Passkeys & Social Login](https://wordpress.org/plugins/fluent-security/) | 10,000+ | 3.2.0 | Works |  |
| 72 | [TrustedSite](https://wordpress.org/plugins/trustedsite/) | 10,000+ | 1.2.6 | Works |  |
| 73 | [Plugin Check (PCP)](https://wordpress.org/plugins/plugin-check/) | 10,000+ | 2.2.0 | Works |  |
| 74 | [MilesWeb Tools](https://wordpress.org/plugins/milesweb-tools/) | 10,000+ | 1.0.2 | Works |  |
| 75 | [WPBruiser Security – No CAPTCHA Anti-Spam & Login Protection](https://wordpress.org/plugins/goodbye-captcha/) | 10,000+ | 3.7.2 | Works | Its captcha shows on the custom login page. |
| 76 | [Lockdown WP Admin](https://wordpress.org/plugins/lockdown-wp-admin/) | 10,000+ | 2.3.2 | Works |  |
| 77 | [Simple Login Captcha](https://wordpress.org/plugins/simple-login-captcha/) | 10,000+ | 1.3.6 | Works | Its captcha shows on the custom login page. |
| 78 | [Captcha by BestWebSoft – Advanced Spam Protection, Math & OCR-Friendly Captcha for Site Forms](https://wordpress.org/plugins/captcha-bws/) | 10,000+ | 5.3.2 | Works | Its captcha shows on the custom login page. |
| 79 | [The GDPR Framework By Data443](https://wordpress.org/plugins/gdpr-framework/) | 10,000+ | 2.5.4 | Works |  |
| 80 | [Password Strength Settings for WooCommerce](https://wordpress.org/plugins/wc-password-strength-settings/) | 10,000+ | 3.0.1 | Works |  |
| 81 | [Malcure Malware Shield — Removal, Repair, Monitor](https://wordpress.org/plugins/wp-malware-removal/) | 10,000+ | 19.9.9.1 | Works |  |
| 82 | [Login by Auth0](https://wordpress.org/plugins/auth0/) | 10,000+ | 4.6.2 | Works |  |
| 83 | [Login Security Captcha](https://wordpress.org/plugins/login-security-recaptcha/) | 10,000+ | 1.9.6 | Works |  |
| 84 | [Meta Generator and Version Info Remover](https://wordpress.org/plugins/meta-generator-and-version-info-remover/) | 9,000+ | 17.1 | Works |  |
| 85 | [Brozzme DB Prefix & Tools Addons](https://wordpress.org/plugins/brozzme-db-prefix-change/) | 9,000+ | 1.3.5 | Works |  |
| 86 | [Jetpack VaultPress](https://wordpress.org/plugins/vaultpress/) | 9,000+ | 5.0.1 | Works |  |
| 87 | [WP Fingerprint](https://wordpress.org/plugins/wp-fingerprint/) | 9,000+ | 2.1.2 | Works |  |
| 88 | [Forget Spam Comment](https://wordpress.org/plugins/forget-spam-comment/) | 9,000+ | 1.1.20 | Works |  |
| 89 | [SMNTCS Disable REST API User Endpoints](https://wordpress.org/plugins/smntcs-disable-rest-api-user-endpoints/) | 9,000+ | 2.6 | Works |  |
| 90 | [ReCaptcha Integration for WordPress](https://wordpress.org/plugins/wp-recaptcha-integration/) | 9,000+ | 1.2.8 | Works |  |
| 91 | [WPScan – WordPress Security Scanner](https://wordpress.org/plugins/wpscan/) | 8,000+ | 1.17 | Works |  |
| 92 | [Exploit Scanner](https://wordpress.org/plugins/exploit-scanner/) | 8,000+ | 1.5.2 | Works |  |
| 93 | [Security Ninja: Firewall & Vulnerability Scanner](https://wordpress.org/plugins/security-ninja/) | 7,000+ | 5.312 | Works |  |
| 94 | [Salt Shaker](https://wordpress.org/plugins/salt-shaker/) | 7,000+ | 2.1.2 | Works |  |
| 95 | [Log cleaner for Kadence Security](https://wordpress.org/plugins/log-cleaner-for-ithemes-security/) | 7,000+ | 1.5.2 | Works |  |
| 96 | [WP Fail2Ban Redux](https://wordpress.org/plugins/wp-fail2ban-redux/) | 7,000+ | 0.9.2 | Works |  |
| 97 | [IP Geo Block](https://wordpress.org/plugins/ip-geo-block/) | 7,000+ | 3.0.17.4 | Works |  |
| 98 | [Booter – Bots & Crawlers Manager](https://wordpress.org/plugins/booter-bots-crawlers-manager/) | 6,000+ | 1.6.2 | Works |  |
| 99 | [Prevent XSS Vulnerability](https://wordpress.org/plugins/prevent-xss-vulnerability/) | 6,000+ | 2.2.0 | Works |  |
| 100 | [WP EXtra – One Click Optimize](https://wordpress.org/plugins/wp-extra/) | 6,000+ | 8.7.8 | Works |  |

## Tested with settings on (23 December 2026, Guard 1.0.0)

The table above uses each plugin's defaults. Real conflicts show up where two plugins do the same job, so 16 plugins were also tested with their own version of Guard's settings switched on, in both orders: the other plugin set up first and Guard turned on after it, and Guard on first and the other plugin set up after it. Same checks as above, plus what each case needs (login through every login address, three wrong passwords and then the right one, the WooCommerce checkout, a page served from the cache). Before its own settings are on, Guard was also asked what it finds already closed by the other plugin.

| Plugin | Switched on in the plugin | Result |
|---|---|---|
| WPS Hide Login | Login address /wps-door/ | Guard sees the login page as already moved. With both on, only Guard's address works and /wps-door/ answers 404: Guard 1.0 warns about it on the card and in WP-CLI. Keep one of the two. |
| Limit Login Attempts Reloaded | 2 attempts, 10-minute lockout | Works. Both plugins count failed logins; the stricter one locks first. `wp helloadmin-guard unlock` ends only Guard's lockout. |
| Wordfence | Brute force protection (3 failures), author scan block, hide version, application passwords off, no PHP in uploads | Works. Guard sees login limiting, user enumeration and the hidden version as already closed. |
| Solid Security | Hide backend (/solid-door/), brute force, system tweaks (.htaccess rules), XML-RPC off, REST for logged-in users | Works, with the login note: with both on, Solid's address does not log in. Guard warns about it. Solid's own .htaccess rules and Guard's stay side by side. |
| All-In-One Security | Rename login page, basic firewall, XML-RPC, user enumeration, REST only for logged-in users, login lockdown (3 attempts) | Works, with the login note (AIOS address answers 404, Guard warns). After 3 wrong passwords AIOS locks the address with 503 even for the right password; that is its own lockout. |
| Sucuri Security | Hardening: no PHP in uploads, wp-includes, XML-RPC | Works. |
| Really Simple Security | XML-RPC, user enumeration, PHP in uploads, hide version, file editor, application passwords, HTTP methods | Works. Note: its user enumeration block answers `?author=1` with HTTP 500, not 403, so an uptime monitor may take it for a server error. |
| Defender | Mask login (/def-door/), XML-RPC, user enumeration, file editor | Works. Both login addresses log in. |
| Shield Security | XML-RPC, REST API for visitors, author discovery, file editor | Works. |
| Two Factor | E-mail codes for the admin | Works: login through Guard's address stops at the code step; without the code the dashboard stays closed. |
| WooCommerce | Product, cart, checkout (cash on delivery), My Account | Works with both REST modes of Guard ("core" and "all routes"): Store API products, add to cart, checkout page, a placed order, My Account login with the e-mail address, lost password page. /wc/v3 stays closed to visitors (WooCommerce itself). |
| WooCommerce + All-In-One Security | AIOS "REST only for logged-in users" | AIOS closes the WooCommerce Store API (403): add to cart and checkout fail. Not Guard: allow the wc/store routes in AIOS or keep REST closing in Guard, which leaves them open. |
| WP Super Cache | Caching on, Expert mode (mod_rewrite) | Works. Guard clears the page cache when its settings change, so cached pages do not keep the old output. |
| W3 Total Cache | Page cache, Disk: Enhanced | Works. Same cache clearing; W3TC may serve the old copy up to 30 seconds after a clear, so Guard checks the version past the cache. |
| LiteSpeed Cache | Cache, browser cache | Works (on Apache only its .htaccess rules apply). |
| Redirection | A 301 redirect, 404 log | Works. |
| Jetpack | Guard XML-RPC mode "Keep for Jetpack and apps" | Works: XML-RPC answers, pingback methods are gone. |

Found by these tests and fixed in Guard 1.0.0: the warning about a second plugin that moves the login page; page caches cleared on every settings change, pause and resume; settings and server rules not changed while WordPress installs updates (Companion Auto Update starts them right after activation).

Paid versions and plugins that need an account were tested only in their free, default state. Found a problem with a plugin on this list or one that is missing? Open an issue.
