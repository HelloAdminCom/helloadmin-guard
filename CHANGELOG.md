# Changelog

All notable changes to this project are documented here. Versions follow [Semantic Versioning](https://semver.org/).

## [1.0.0] - 2027-01-01

A new admin area, and the protection behind it reworked. Saved settings are kept.

### Added
- Vertical tabs: Status, Monitoring, Notifications, Info, Tips, then Transfer settings, Something broke?, If hacked and About. A pause button in the header of every tab. Old links to the General, Advanced, Outgoing requests and File check tabs open the new ones.
- Security score from 0 to 100: the settings in seven groups (login and accounts, API and remote access, file leaks, site code and files, HTTPS and browser, hide WordPress traces, watching). Every setting has fixed points by risk, 1 to 5, together exactly 100; the score is 100 minus the points of the open gaps. Each row on Status shows its points: "+5" while open, "5" when closed. The group rings show percent of the group. A gap closed by another plugin or the server counts as closed; a setting marked "skip" takes nothing; an alert that is off and a setting not checked yet count as open. Red below 50, yellow below 90, green from 90.
- Menu icon: the plugin head with a dot in the colour of the score, orange while paused, with a pause sign after the name.
- Status tab: a ring per group, the score and a rank, a one-click switch per setting that works without a page reload, with an Undo strip, a "!" mark on the risky ones (login URL, REST API for logged-in users, security headers, HSTS) and a strip with what may break that stays until closed, the hand steps from the tips. Modern and Classic views per user (Classic: no ranks or quotes, a small ring in the heading of every group).
- Monitoring tab: every watching setting in one list or as tiles, with its state, its last check time, a 30-day history bar and a panel with all findings for the ones that need attention; a star keeps a panel open. Failed logins per day with a 7-day chart, deadlines for PHP support and waiting updates, a "Turn all on" line when fewer than half of the monitors run.
- Notifications tab (e-mail): up to 5 addresses for every e-mail of the plugin, a daily or weekly digest at a chosen hour and weekday, a monthly report (score, what is open, what happened in the last 30 days), a test e-mail ("fire drill"), a log of the last 50 e-mails with a warning on Status when one failed to send.
- Status tab: the arrow opens a setting under its row: fields, tools (rename a login, fix a public name, check the files), what it does, downsides, how to undo and the server rules. Each setting is saved on its own.
- Info tab: a reference article for every setting: how the attack works step by step, how to notice it, what stops it and what it does not stop. By group, with search, a group list and filters by state; the card views (full, short, titles only) stay.
- Tips tab: what the plugin can see is checked for you (two-factor login of every administrator, updates, administrators, open registration, PHP support, system cron, wp-config.php, keys and salts, table prefix); Done and Not for me for the rest, with progress. "Remind by e-mail" for an administrator without two-factor login. New tip: a system cron instead of WP-Cron. The PHP tip shows the release of the site, the dates of active and security support and, by a button, the latest release from php.net; PHP 8.6 is known. A link to the settings of the two-factor plugin (Two Factor, WP 2FA, Wordfence) next to your own login.
- Something broke?: pause for 1 hour, 24 hours or until resumed; a timed pause ends by itself and e-mails the admin.
- If hacked: five steps as a checklist with saved ticks and a Reset link (step 3 is ticked by its own button, step 4 opens after it), the log-out-everyone button inside its step, the live list of administrators and must-use plugins, links to the file check and outgoing requests.
- Transfer settings: the import preview shows the score before and after the file. The login address of the site stays on import; when the file has another one, the preview shows both and a box, off by default, takes the one from the file.
- Achievements (first shield, fire drill, clean files, invisible, no step back, own hands, citadel) with a gallery on About; quotes at a score of 90 and more.
- About tab: free forever, the principles of the plugin, where to get help.
- Bootstrap Icons (MIT) inside the plugin, no outside requests.

- HSTS: "Cancel the rule" sends max-age=0 (also from .htaccess) while the setting is off, so browsers forget the rule on their next HTTPS visit.
- Notifications: the plugin remembers the confirmed addresses. When they change, every e-mail also goes to the previous ones until the change is confirmed on the tab; any change is reported to the old and the new addresses. Works always.
- Monitoring: the card of PHP and updates lists waiting updates with versions, in the colour of their state, with a warning half a year before PHP security support ends.

### Changed
- The number in the admin menu is the number of settings in the "Not protected" list, with alerts that are off; it is switched on the Notifications tab.
- Settings stand in the lists by their points in the score, the riskiest first.
- E-mails, tips and messages name the Status tab instead of the old General and Advanced tabs.
- Every e-mail of the plugin goes to the addresses of the Notifications tab (the administration e-mail by default).
- Locks and "send once" marks (SSL check, file check, digest, report, administrator and site e-mail alerts) are taken with one database query each, so two requests at once can no longer both win.
- Security headers: header names read without a PHP 8.1 notice.
- XML-RPC: the 403 answer is not cached.
- Nginx rules of the http to https redirect use the site's own host.

### Fixed
- Sites with http://: HSTS and the SSL certificate check cannot be turned on there (the card and WP-CLI say why). These two and the redirect to https are shown as "On, but not working" when they are on and the site address is http://.
- WP-CLI: `disable` no longer says "Not enabled" when the server rules could not be written.
- Import: the messages follow what was really saved and name the settings that stayed as they were.
- Hide the REST API index: visitors get empty lists of namespaces and routes instead of an answer without them, so the WordPress mobile app can read the index and find the login page. Plugin names stay hidden.
- The score and the statuses are checked again after another plugin is switched on or off (before, the old result could stay for a day). The monthly report checks the site first when the results are old.
- Application Passwords: the check no longer takes them for closed on an HTTPS site when it runs from the command line (server cron, WP-CLI).
- While WordPress installs updates (.maintenance), settings and server rules are not changed (the save says to try again in a minute) and the .htaccess repair waits: before, the 503 of the update made the check put the old file back and remember the rules as breaking the site. WP-CLI turns wp_is_maintenance_mode() off, so the plugin reads the file itself.
- Custom login URL: a warning on the card, in Monitoring and in WP-CLI when another plugin also moves the login page.
- Page caches (WP Super Cache, W3 Total Cache, WP Rocket, LiteSpeed Cache, WP Fastest Cache, SiteGround Speed Optimizer, WP-Optimize, Cache Enabler, Breeze, Hummingbird) are cleared when settings change, on pause and on resume, so cached pages do not keep the old output; the hidden WordPress version is checked past the page cache. Hook helloadmin_guard_purge_page_cache for other caches.
- Rename of an easy login: checks the database write and super admin rights.
- A file check started again (button, switch-on) can no longer be overwritten by the result of the run before it.
- Monitoring days follow the site time zone.
- Monitoring, outgoing requests: "Attention" when a server was contacted without verified HTTPS (the panel lists them); WordPress.org, this site and local addresses are not counted as outside servers; the time is that of the last request. With "Require verified HTTPS" on, old entries no longer turn the card red or raise "Attention".
- A timed pause that ran out is ended by one request only (one e-mail), waits while WordPress installs updates, and the e-mail says so when the server rules could not be written back.
- The digest is sent only when there is a new problem, not every day with the same list; a fixed problem that comes back is reported again. Login attacks: "Attention" ends with the lock.
- A digest or monthly report that could not be sent is tried again, up to 3 times a day; the report also on the next days.
- The score history skips days without fresh check results instead of storing a score that is too low; the daily run checks the site first.
- "Turned on" / "Turned off" shows only when the switch really moved; "Turn all on" shows the error when nothing could be saved.
- Administrators in Tips and If hacked: super admins and other roles with administrator rights are counted too. Waiting updates include WordPress itself and themes.
- The scheduled tasks of the file check, the digest and the history are removed on deactivation.

## [0.14.0] - 2026-12-23

### Added
- E-mail me before the SSL certificate expires (General tab): twice a day (WP-Cron, the admin page catches up when the last reading is older than a day) the site connects to its own address over HTTPS and reads the certificate: the names it covers, the issuer, the end date. E-mails to the administration address (plus "Also send to") 14, 7, 3 and 1 day before the end and at once when it has ended, does not cover the site address (wildcard one level only) or is not trusted; each state e-mailed once per certificate (told apart by fingerprint), a lock against two e-mails from two requests at once. 5 s timeout, no second try when the server does not answer, nothing e-mailed without a connection or without openssl in PHP. IDN hosts in xn-- form. The cron event is removed when the card is switched off, on deactivation and on uninstall. Renews and changes nothing.

### Changed
- English texts that send the reader to the hosting: "your hosting provider" / "your hosting account" instead of "the hosting" / "the hosting support"; uk, ru "хостинг-провайдер".

## [0.13.0] - 2026-12-22

### Added
- E-mail me about unsafe file and folder permissions (General tab): wp-config.php (readable by others), .htaccess, PHP files in the site root, the site root, wp-admin, wp-includes, wp-content, uploads, plugins, mu-plugins, themes and every plugin and theme folder (one level); each line gives the value to set and the chmod command, or asks the hosting when PHP does not run as the owner of the files (owner found by posix or by a temporary file); a long list gets the three commands for the whole site; a closed card shows five lines and a count. Changes nothing itself.
- Import in two steps: a preview of what the file turns off, turns on and changes, then the import; WP-CLI shows the same list, --dry-run applies nothing.
- "Also send to": up to 5 addresses separated by commas, a warning on save for those not saved.

### Changed
- Import: when the server rules are not written, WP-CLI exits with an error and the admin shows a warning instead of success.
- Login cards: strict mode threshold shown only while strict mode is ticked; clearer texts for the e-mail-only login and the Login URL downside about open registration.
- REST API log of blocked requests: only addresses that match a route taking that method; rows of routes in "Close for visitors" say "closed by hand".
- Close forgotten copies: each copy is also probed by a plain WordPress file, so a copy with a moved login page counts as open.
- Block backups: backupwordpress*, backwpup-* and uploads/backwpup* folders listed in "Found on the disk", as the rules close them.
- File check: "Reinstall this version" re-checks that plugin at once and also works while the plugin is paused.

### Fixed
- Strict HTTPS: a redirect to an outside http:// address went out unencrypted (redirects are followed inside Requests); now sent as https:// with the certificate checked, also after a redirect from a local address.
- File check: two runs at once (a second tab, WP-Cron) could overwrite each other; one run at a time, the page waits for the other.
- Translations were loaded before init when the strict HTTPS box was never saved (WP-CLI notice).
- Easy login marks on the network admin profile screens.
- Tips and About tabs: the tab line was narrowed to the text column and wrapped the last tab with long translated names; it now grows to fit its tabs.
- File permissions: chmod path for the site root ("."), full path for folders outside the root; a list deleted or changed outside the plugin now alerts.

## [0.12.0] - 2026-12-21

### Added
- Close forgotten copies of the site (Advanced tab): finds another WordPress one level below the site root (wp-includes/version.php with wp-config.php or wp-load.php), shows its version, last change and whether /<folder>/wp-login.php opens from the internet; ticked copies answer 404 (RedirectMatch, so the copy's own .htaccess cannot cancel it).
- Block backups and database dumps: a "Found on the disk" list of the files and backup plugin folders the rules close, with sizes, biggest first.
- Block PHP execution outside code folders (was "No PHP in the uploads folder"): uploads, cache folders (cache, litespeed, et-cache, wphb-cache), cache plugin settings, upgrade, languages and fonts, one box per group, shown while the switch is on; Autoptimize PHP cache files let through by their exact names; one probe file per ticked group.
- REST API only for logged-in users, second mode: a "Will close" list of plugins whose routes all close, before saving; both lists fold after 5 plugins with a total line; a log of blocked requests (method, path, attempts, visitor count from a daily-keyed hash, no IPs or user agents) with "Keep open" per route and "Clear the log".
- File check: "Reinstall this version" for WordPress.org plugins (same version, confirm first; not for this plugin, version-controlled folders or DISALLOW_FILE_MODS), run like a core update with the old folder kept in upgrade-temp-backup; WordPress core via Dashboard → Updates.

### Changed
- Login card renamed to "Change the default login address".
- Save notices start with the plugin icon.
- Shared undo text of the server rules rewritten for all cards.
- File check tab: Component column, search in the filter row, progress bar under Check now, a running check saved at once.

### Fixed
- A "Check now" left halfway on the page stayed stuck: every step now schedules a WP-Cron fallback two minutes ahead, and the check goes on when its card or tab is opened.

## [0.11.0] - 2026-12-16

### Added (review 15–16.12)
- Outgoing requests and File check tabs: WordPress list tables (sort, filter by plugin or problem, search), shown only while their card is on; the cards show one summary line with a link to the tab and the 3 last connections.
- Easy logins on the WordPress screens (staff roles only, hidden while login by e-mail only is on or the plugin is paused): a yellow sign next to the login in Users, a note under the Username field of the profile with a "New username" row and a Rename button, a hint on Add New User. A notice on the profile when the public display name is the login.
- Users screen: the Login column shows a green "On" or a yellow "Turned off <date> by <login>", sorts (turned-off first, then last), and a "Turned off (N)" link lists only them; the notice after turning a login off is yellow.
- Log in with the e-mail address only: one warning line per reason with the logins in bold; the two ways out (the setting, or Rename) above the table.

### Fixed (review 15–16.12)
- A checkbox field of its own was not shown on its card: "Require verified HTTPS for outside servers" could not be turned on from the admin area.
- Cards side by side in the short views have the same height; warnings and check result lines use one text size.
- Connection column: verified HTTPS all green, plain HTTP and HTTPS without the certificate check keep the protocol black.
- "Turned off (N)" counts with one SQL total instead of loading every ID.


### Fixed (outside review 14.12)
- File check also lists PHP files in the site root (no subfolders) that are not part of WordPress, a common place for a backdoor next to wp-config.php; wp-config*.php and known setup files (wordfence-waf.php, local-config.php, db-config.php) are left out.
- File check: a stored e-mail list changed or deleted outside the plugin no longer silences the alert (every finding counts as new); WordPress files that could not be checked (no checksums from WordPress.org) are a finding with their own e-mail subject; a folder that cannot be read is skipped instead of stopping the check.
- "Clear the list" of the outgoing requests works while the setting is off.
- Rename of an easy login: a login made only of signs (..., ___) is refused (the author address would be empty); the "Hide user names" list forgets the old login at once; custom roles with administrator powers are listed too.
- Settings import: fields of plugins that are not on the site yet (REST "open" boxes) come from the file, not from the settings stored on the site.
- Turned-off login: reset links mailed before stop working, the reset form refuses them; row action and column on Network Admin → Users.
- Security headers: when this setting is off, the doubled-headers warning no longer says to turn it off.
- WP-CLI unlock --all: a warning when the site keeps transients in an object cache, where single-address lockouts cannot be listed.

### Added
- Turn off the login of one user without deleting the account: Users → row action "Turn off login" / "Turn on login", a "Login" column shows "Turned off <date>". A turned-off user is no user for WordPress (determine_current_user at the end of the chain gives 0: login cookies, application passwords, REST and XML-RPC logins made before stop working), the login form says the account is turned off, password reset is refused, every open session ends at once. Not for yourself or a super admin. Stays in force while the plugin is paused.
- Log in with the e-mail address only (General tab): the login form, XML-RPC and REST basic logins accept the e-mail address, not the login; the form label says "Email address". The card lists administrators (and super admins) whose login is easy to guess (admin, administrator and 20+ others, also with digits at the end, the site name, the domain) with a "Rename" button each: WordPress cannot change a login. Rename checks the new login (allowed characters, not easy, not taken), moves the author address made from the old login, updates the super admin list on multisite, and keeps the current user logged in.
- Show which outside servers the site contacts (General tab): every request through the WordPress HTTP API is noted with the server name only (never the path or the query), who made it (plugin, must-use plugin, theme, WordPress, or HelloAdmin Guard itself), where (admin pages, admin AJAX, WP-Cron, REST, WP-CLI, site pages), how often, average and longest time, failures. The card shows the servers outside WordPress.org called from admin pages first; the full table and "Clear the list" are under Details. Requests to the site itself are marked "this site". A Connection column shows HTTPS with the certificate checked, HTTPS without the check, or plain HTTP; such requests are named first on the card. The switch "Require verified HTTPS for outside servers" (off by default) turns the certificate check back on and sends http:// as https:// for every outside server (this site, localhost and local network addresses left out). One option write per page load with requests.
- Check WordPress and plugin files after updates (General tab, e-mail alert): compares the core files and the plugins from WordPress.org with the official checksums from WordPress.org. Runs in the background (WP-Cron, 20 seconds per run, the rest in the next run) after any update through the upgrader (Updates screen, automatic background updates, WP-CLI), when the versions on the site changed without it (deploy, host panel, SFTP, an update that died), once a day, and by "Check now" on the card. Reports changed and missing files, PHP files in wp-admin, wp-includes and plugin folders that are not part of the package, and an update stuck in maintenance mode (.maintenance older than 10 minutes). Each finding is e-mailed once.
- REST API only for logged-in users, mode "all": WS Form (form submit) and Easy Digital Downloads (cart and checkout, PayPal and Square payment notifications) are known and stay open for visitors. Before, a guest form submit, "add to cart" and the payment webhooks answered 401 until the box was ticked by hand. A known namespace may now belong to a free or a paid plugin folder (ws-form-pro, easy-digital-downloads-pro).

### Fixed
- "Rules the plugin adds" block: no grey box behind every line and no shift of the first line (the wp-admin style for code is reset inside the block).

## [0.10.1] - 2026-12-14

### Added
- Security headers: the check counts how many times each security header comes on the home page and the card warns when one comes twice (another plugin, the theme or the server sends it too), naming the headers. Found by the compatibility test site: with Headers Security Advanced & HSTS WP the home page sent HSTS, X-Frame-Options and X-Content-Type-Options twice, with SG Security X-Content-Type-Options twice; on the test site WPForms doubles Permissions-Policy.

### Fixed
- Turn off Application Passwords: the filter now runs last. Hostinger Tools returns true from the same filter without looking at the value it gets, which switched application passwords back on (the card showed "Not working"). Found by the compatibility test with the 100 most popular security plugins.
- E-mail alert addresses ("Also send to" of the three alert cards, also from an imported settings file): a value with spaces or control characters inside is refused, not glued into another address. Before, "a@example.com<CR><LF>Bcc: x@y" was saved as a valid-looking "a@example.comBccxy" (no header injection: WordPress sends to the address only). Found in the 0.10 security self-check.
- Administrator alert: the stored and the current account fingerprints (they hold an HMAC of the password) are compared in constant time (hash_equals). Not reachable by an attacker (both values are the plugin's own), flagged by Psalm.

- WP-CLI: `wp helloadmin-guard status --format=json|csv|yaml` printed the "Last check" line right after the data, on the same line, so the JSON could not be parsed. The summary line now follows only the table format. Found by the compatibility test site.

### Changed
- Development: Psalm taint analysis (`composer taint`, also in `composer check`) checks every path from request data to dangerous sinks; 0 findings.

## [0.10.0] - 2026-12-11

### Changed
- REST API only for logged-in users: "Keep open for visitors" renamed "Open for visitors" (pair with "Close for visitors"); both fields show one line of help with Details for the rest (examples, what "under it" means, the two modes, when the field is needed); closing a card closes the help opened inside it. Text fields accept help as a list of lines with **bold** words.
- Limit login attempts, strict mode under a bot network: during the first half of a lock failures are not counted (new devices are refused anyway), so the shared counter row and the three lock options are not written on every failure; counting resumes for the second half and extends the lock only while the attack goes on. Measured: 200 failures in the first half = 0 database queries (was a write each, plus the lock options every N failures).

### Added
- REST API only for logged-in users: "Close for visitors" field. Routes listed there answer 401 to visitors in both modes, also routes a plugin made public (no permission check or `__return_true`), for the days between a hole found in a plugin route and its fixed version (example: Yoast SEO `/yoast/v1/get_head` before 28.9 showed private posts to visitors; in the first mode, and in the second for public routes, Guard did not close it). A route closes everything under it; a route in both fields stays closed; letter case does not matter.
- Pause instead of turning everything off: "Something broke? Pause the plugin" at the bottom of the Advanced tab (with a confirmation box), `wp helloadmin-guard pause` / `resume`, or `define( 'HELLOADMIN_GUARD_PAUSE', true );` in wp-config.php when the admin area cannot be reached. While paused no feature runs, the .htaccess block and the upgrade.php file are removed, the settings stay (saving a tab while paused stores them, they apply on Resume). Resume writes the server rules back (checked: the same .htaccess as before). A notice with a Resume button on every admin page, a pause sign instead of the menu number, dimmed switches. An e-mail tells who paused it and from which address (an attacker with admin rights would pause first); the wp-config.php line mails once. Stored in its own autoloaded option, created empty on the first request after the update (also a background update), so the check costs no database query.
- Export and import of the settings: "Copy the settings to another site" on the Advanced tab (Export downloads `helloadmin-guard-settings-<host>-<date>.json`; Import with a confirmation box) and `wp helloadmin-guard export [--file=] [--with-login]` / `import <file> [--slug=] [--login-from-file] [--skip-login] [--yes]`. The file holds the switches, their fields, the "not needed" marks and the menu number preference. The login address goes into the file only with "Include the login address" / `--with-login` (the same address on several sites; the file then tells where each login page is). On import the form offers this site's address, or a new random one, to keep or change; "Take the login address from the file" uses the file's one; empty keeps the setting off. A refused address stops the import before anything changes; after the import the notice shows the login page (the admin session stays). Import runs the same checks as a save (server rules written and checked, a blog page ID of the other site falls back to this site's default). Refused: other JSON, files from a newer format, files over 200 KB. Checked: export -> change settings -> import gives the same option and the same .htaccess.
- WP-CLI: `wp helloadmin-guard unlock <ip>...` ends the login lockout of an address and clears its failed logins (an integrator, a CRM or an office that locked itself out); `--all` ends every lockout and the strict mode lock. IPv6 is matched as typed and in its short form. The Limit login card names the command.

## [0.9.3] - 2026-12-09

### Changed
- Readme: tested up to WordPress 7.2.

### Fixed
- Watch lists (administrators, sign-in credentials, mu-plugins, old plugins): when the stored list was missing, two parallel requests could both store it and both send the alert. The first write is now one `INSERT IGNORE`, so exactly one request stores the list and sends the e-mail (`add_option()` could not tell: its `ON DUPLICATE KEY UPDATE` succeeds for both).

## [0.9.2] - 2026-12-08

### Added
- Hide user names, author pages "Redirect to the blog page": a Blog page choice. Offered: the posts page of Settings → Reading, pages whose template file/name or address says blog, posts, news, articles or journal, pages with a Query Loop block, the home page, and another address on this site (typing it selects that option; an address on another host is refused and the previous one kept). Saved as the page ID, so a new page address keeps working. The choice shows only while "Redirect to the blog page" is selected (`show_when` now works for radio and text fields too; "Learn more" stays on an always-visible field). Before the first save the old behaviour stays (posts page or home). `helloadmin_guard_blog_url` filter runs after the choice (`wp_validate_redirect()`). Ukrainian and Russian translations of the new strings.

### Changed
- Author pages for visitors: option labels say which one is recommended for several authors and for one author; the description explains why (the user name in the address, the same answer for every name).

## [0.9.1] - 2026-12-07

### Fixed
- REST API only for logged-in users, second mode: `is_public_route()` took no routes when the path differs in case from the namespace (/My-Plugin/v1/public), so a public route got 401; like `match_request_to_handler()` it now falls back to all routes. OPTIONS is matched against all routes in order, like `rest_handle_options_request()`.
- Hide user names: the SQL prefilter of `User_Names::find_leaks()` missed logins that are e-mail addresses (`sanitize_title()` drops `@` and `+`).
- Limit login attempts: `probe()` counts network-activated Wordfence, Solid Security and Limit Login Attempts Reloaded on multisite.
- Hide the WordPress version: `probe()` finds the generator tag in single or double quotes; the version must not be followed by a digit or dot (ver=7.1.55 is not 7.1.5).
- Cache keys of the REST card list and of the Hide the REST API index warnings include the parent theme (`get_template()`) and the admin's language (`get_user_locale()`): plugin names come in that language.
- Uninstall: the usermeta query goes through `$wpdb->prepare()` with `esc_like()`, like the options queries.

### Changed
- `Plugin::heal_htaccess()` does not run on AJAX requests (heartbeat).
- `Block_Inactive_Plugins::inactive_folders()` scans the plugins (`get_plugins()`, on multisite every site's active plugins) only on plugins.php, plugin-install.php, update.php, update-core.php, the Guard page, in WP-CLI, in a request that activated, deactivated, deleted or installed a plugin, or when the active plugins of the site changed (new option `helloadmin_guard_inactive_plugins_stamp`); elsewhere the saved list is used. Activating, deactivating, deleting or installing a plugin forgets the saved list.
- REST card: further namespaces of the plugin in the row above carry no bold name, are indented and drop a note equal to the one above.

## [0.9.0] - 2026-12-07

### Added
- REST API only for logged-in users (was "Core REST API only for logged-in users"): a second mode, "Core and plugin protection: close all routes, except the ones ticked below (for experienced admins)" (first mode: "Core protection"). Every namespace closes for visitors who are not logged in, except the ticked ones and the single routes a plugin made public (no permission check or `__return_true`, matched per route and method like the REST server does). The card offers, unticked, the plugin namespaces found on the site with such public routes (a tick opens the whole namespace) and, ticked, the known ones that visitors or outside services use although their routes check something of their own (`KNOWN`, checked against the top 100 WordPress.org plugins: oEmbed, Contact Form 7, WooCommerce Store API, The Events Calendar views, PayPal Payments webhooks paypal/v1, WooPay payments/woopay, FluentSMTP Outlook sign-in callback, and outside services that call the site with their own key, signature or token: Jetpack / WordPress.com, LiteSpeed QUIC.cloud, Wordfence Central, OptinMonster, Hostinger Reach, SiteGround AI Studio, Cookie Compliance). Known namespaces show when their plugin is active also if the routes are not registered in wp-admin (WooCommerce starts the Store API only outside wp-admin). A namespace that appears after the last save gets the same default at run time. Namespace roots stay with Hide the REST API index (404, not 401). The "Keep open for visitors" field takes any route in the second mode. First mode = the old behaviour and the default.
- WP-CLI: `wp helloadmin-guard enable rest_for_users --mode=core|all`.

### Changed
- `Feature::rest_handler_file()` (moved from Hide_Rest_Index) finds the file of a route handler for both REST cards.
- REST card: the plugin name first, in bold and without its tagline, the namespace in brackets; sorted by plugin. The list and its route counts are cached for an hour (same rule as the Hide the REST API index warnings), so the General tab no longer loads every route on each visit. A box saved for a plugin that is switched off stays saved. Field names carry a short hash, so namespaces that differ only in punctuation keep apart.
- Core namespace roots (/wp/v2) pass to Hide the REST API index like plugin roots (404, not 401).

### Fixed
- REST API only for logged-in users, second mode: OPTIONS (a browser's CORS check) to a public route got 401; a route is now judged by the first handler for the method, like the REST server picks it (HEAD falls back to GET only without a HEAD handler).
- A plugin's own internal call with `context=embed` counted as a visitor request; now only with `?_embed` in the visitor's request.
- Limit login attempts: with an external object cache a counter key that ran out between add and increment is stored again with its expiry (Redis could keep it with none); in the database a window that ran out is reset by one request only; the "Login attack from many addresses" e-mail goes once when parallel requests pass the threshold together.
- Custom login URL: a refused address on the very first save left the setting on with no address; it now stays off, and the error shows once (the second sanitize call of the first save returns the first result).
- The salts e-mail links Plugins → Must-Use when the Must-Use alert is on.
- Administrator alert: the record of administrator e-mails and password fingerprints deleted from the database (while the signed administrator list is still there) now sends the "changed outside the plugin" e-mail; before, it was taken for a first run and stored again silently. Both gone still alerts through the administrator list.
- Administrator alert: an administrator without a role on the site (a network Super Admin, or rights given to the account directly) got "The user has the role ." in the e-mail about a changed e-mail or password. The role is now its own sentence, once per e-mail, with a clear text for both cases.
- Uninstall: the option prefixes go through `$wpdb->prepare()` with `esc_like()` (Plugin Check warnings about an interpolated query).
- Card view icons: Elementor's admin CSS coloured the active icon the same as its button.

## [0.8.0] - 2026-12-03

### Added
- Custom login URL: the address may contain dots and underscores (a-z 0-9 - _ .; dot not first or last, no ".."). `Login_Url::clean_slug()` replaces sanitize_title in the settings field and in `wp helloadmin-guard enable login_url --slug`. `slug_problem()` refuses file-like endings (.php, .html, .zip, images and similar), an address that the plugin's own server rules would block (`blocked_by()` reads RewriteRule, <Files> and <FilesMatch> patterns of the generated rules) and an address that is a real file or folder in the site folder.

### Changed
- readme.txt tags: hardening, security-headers, xml-rpc, hide-login, user-enumeration.
- Settings page: the card warnings of the must-use alert (hidden names, decoded code, too many files) are cached by a signature of every watched file's size, modification time and inode change time (stat only, no read), so the page no longer hashes and reads up to 2000 files on every view. A file edited in place changes its change time, which `touch` cannot set back. The regular check (e-mails) always hashes and never uses this cache. Cache key includes the admin language.
- readme.txt: a link to translate the plugin on translate.wordpress.org.
- .htaccess error texts: "write failed" and "busy" say that the file was not changed and the other settings were saved (before: "Nothing was changed", while General-tab settings were saved).

### Fixed
- Hide the REST API index: the index and namespace roots are trimmed only for requests that came over HTTP (`Feature::from_http()`, moved from Rest_For_Users). WP-CLI runs without a logged-in user, so WooCommerce read a trimmed index, registered no `wp wc` commands and printed "Undefined array key routes" on every wp command.
- Limit login attempts: the failure counters (per address and the strict mode counter shared by all addresses) are atomic (`Limit_Login::bump()`: `wp_cache_add` + `wp_cache_incr` with a persistent object cache, else one `INSERT ... ON DUPLICATE KEY UPDATE option_value = LAST_INSERT_ID(option_value + 1)` on the transient row, which returns the new value on the same connection, so no read can hit a lagging replica), so parallel guesses are all counted. Test: 30 parallel increments = 30 (old get + set: 28). With an object cache the per-address window is fixed from the first failure.
- E-mail alerts sent once when parallel requests see the same change: must-use files, new administrators, administrator accounts and abandoned plugins store their list with a compare-and-swap (`Feature::claim_list()`), and only the request that stored it sends the e-mail (3 parallel checks: 3 e-mails before, 1 now).

## [0.7.2] - 2026-11-30

### Added
- WP-CLI: `wp helloadmin-guard emergency [--yes]` runs "Log out everyone" from the command line (no browser session is kept). The e-mail says it ran from WP-CLI (and as which user with `--user`); the command reports whether the e-mail was handed to wp_mail().

### Changed
- New salts (or a database moved to a site with other salts): `Plugin::check_salts()` on init compares an HMAC mark made with the salts. Every request that sees the change signs the lists of the alert settings that are ON again first (same result each time, so no request reaches its watch check with an old signature); only the request that swaps the stored mark (compare-and-swap UPDATE) sends the e-mail (`Feature::signed_lists()`; the administrator account record is rebuilt, its password fingerprints are salted), and at shutdown one e-mail shows in full what those alerts watch now (`Feature::salts_lines()`: every administrator, every watched must-use / root file). Alerts that are off send nothing; when only lists that cannot hide anything were signed again (abandoned plugins starts over by itself) no e-mail is sent; the Users link shows only with the administrator alert. Before, each list sent its own "changed outside the plugin" alert and every administrator got a "password changed" alert. A list changed in the database without new salts still alerts as before.
- .htaccess writes take a MySQL named lock (`GET_LOCK`, name from the file path) inside `Htaccess::sync()`, so settings page, WP-CLI, updates, activation and the repair on admin/login pages never write the file at the same time; sites of a network that share the file share the lock; the database frees it when a request dies. The repair does not wait; other writers wait up to 15 s, then report `busy` and change nothing. Databases without named locks, and persistent connections (p: in DB_HOST), write without the lock as before; HyperDB/LudicrousDB send the lock to the primary.
- Uninstall deletes by prefix: options and transients `helloadmin_guard_*`, `hag_login_*` transients, user meta `helloadmin_guard_*`; drops each deleted option from the object cache (not only alloptions) and the transient group where the cache supports it.
- Nginx rules of Hide files that show versions: a hint for upgrade.php: a separate exact-match location with the cookie check and the server's own fastcgi lines, with a warning never to put the check into the shared .php location (on Nginx the setting cannot be switched on, so the must-use file is not written there).

### Fixed
- Administrator password alert: during a login the record was updated quietly for any password set inside authenticate, assuming a rehash of the same password. Now the new password must match the hash it replaces (`wp_set_password` old user data, WordPress 6.2+); a filter that sets a different password during a login sends the alert.
- The site check showed nothing when the request failed (network, expired nonce, PHP error): now an error line under Check again; before the first check the line no longer keeps saying "Checking…".

## [0.7.1] - 2026-11-27

### Changed
- Links to helloadmin.com have no UTM tags any more (wordpress.org review: no tracking without opt-in).

### Fixed
- Checks request plugins_url(), includes_url(), admin_url() and wp_upload_dir() URLs as they are, instead of rebuilding a path under home_url(); sites with plugins or uploads on another path or host were checked at the wrong address (wordpress.org review).

## [0.7.0] - 2026-11-26

### Added
- Tips tab: one group and one tip open at a time, the opened title slides to the top; three fold-out groups (ten minutes in the admin area, hosting and DNS, for developers), strongest tip first, each with what it does not protect against; SPF and DMARC check of the site domain on request (cached 10 minutes); current PHP version in its tip.
- E-mail me about abandoned and closed plugins (new alert card): one e-mail with the current list when it is switched on, then only new plugins; a plugin missing from WordPress.org is e-mailed only when two update checks in a row miss it; HelloAdmin Guard leaves itself out: plugins not tested with the last 3 major WordPress releases and plugins WordPress.org no longer answers for, from the update_plugins data; plugins with an Update URI elsewhere are left out; e-mail when a new one shows up.
- Card views: full description, short description with Details (default), no description; saved per user; cut titles show in full in a hint; when cards stand in one column (phones, tablets, narrow windows) an opened card slides to the top of the screen.
- upgrade.php: a must-use file (helloadmin-guard-upgrade.php) answers 404 to visitors who are not logged in, also with a fake login cookie, unless a database update is due. Written while Hide files that show versions is on, removed on deactivation and uninstall; the must-use alert ignores it only when it is byte for byte the plugin's own.
- WP-CLI: --slug for enable login_url, --server for enable, disable and sync.
- All e-mails (alerts and "Log out everyone") share one template (new Mail class): simple HTML with a plain-text part, clickable addresses, bold notes and plugin name, lists of files and users as bulleted items, a footer that names the setting as Tab → title; dates in the language's usual format when the site keeps WordPress's English defaults.

### Changed
- One core (Settings_Apply) applies settings for the admin page and WP-CLI.
- WP-CLI takes the web server type from admin requests (option helloadmin_guard_server) or --server instead of guessing Apache from an existing .htaccess.
- Narrow screens: status label under the title, view buttons on their own line, the Hide user names table as stacked rows, long code wraps.
- wp helloadmin-guard sync reports a rewrite when the rules inside the block changed.

### Fixed
- WP-CLI could enable login_url without a login address and write the login POST rule, locking everyone out; the rule is now written only with a saved address and never on multisite (the admin page could do the same on multisite).
- WP-CLI reported server rules as enabled on Nginx when an old .htaccess file was present.
- When the old .htaccess could not be written back after a broken write, the new rules stayed in the file but their settings were switched off.
- The e-mail about "Log out everyone" also goes to the "Also send to" addresses of the e-mail alerts; on multisite the card hints name security plugins activated for the whole network too.
- Self-heal no longer writes rules that broke the home page last time (for example after a failed restore the admin removed the block by hand, and every admin visit put the breaking rules back); saving the settings still tries, a successful write clears the mark.
- On Apache with a read-only .htaccess, saving the Advanced tab unchanged no longer reports that the rules were not saved (settings whose rules are in the file keep their value).
- The list of users whose login shows is cached for 10 minutes and dropped on user changes and Fix (big sites); the upgrade.php file check skips AJAX requests.
- Saving the settings from code without display preferences no longer resets them; notices keep their type (info, success) on the settings page.
- WP-CLI: settings that also work in PHP (XML-RPC, login URL) are reported as enabled when only their server rules could not be written; the upgrade.php file follows the setting at once, also from WP-CLI.
- The inactive plugins check loads plugin.php itself; the e-mail about a changed must-use list names the files as watched files.

## [0.6.1] - 2026-11-25

### Changed
- Self-heal of .htaccess skips reading the file while its time, size and the expected rules are unchanged since it last matched (option helloadmin_guard_heal_seen).
- Check results, the visitor IP, the must-use file list, the active plugin list (security headers), the version hash and the REST keep_open list are read once per request.
- The site check after writing .htaccess shares a 20 second limit; running out of time counts as not checked.
- HSTS from PHP also when X-Forwarded-Proto is https.

### Fixed
- A failed rollback of .htaccess after a broken write is reported as restore_failed (admin notice and WP-CLI) instead of looking like a restored file.
- Settings fields that are not arrays are dropped; empty extra addresses no longer go into the deactivation e-mail.
- One helper for the paths of server rules.

## [0.6.0] - 2026-11-25

### Added
- Core REST API only for logged-in users (new card): wp/v2, wp-site-health/v1, wp-block-editor/v1 and wp-abilities/v1 answer 401 to visitors who are not logged in, also inside batch calls; oEmbed and plugin routes stay open; "Keep open for visitors" field for exceptions.
- Limit login strict mode: failed logins from all addresses together lock new devices out; known browsers (signed cookie) and password resets still get in; one e-mail a day about the attack; application passwords not affected.
- Hide user names: list of users whose login shows (public name or author page address) with a Fix button per user (public name, author address, old comments), without a page reload; new users who can write posts are marked.
- Hide user names: author pages for visitors can redirect to the blog page or answer 404, the same answer for every /author/ address.
- E-mail me about new administrators: also when anyone can register with a role that has dangerous rights (card warning too), when the e-mail address or password of an administrator changes, and when the site e-mail address changes (the old address gets it too).
- E-mail me about changed must-use plugins and site files: also wp-config.php, index.php, .user.ini, php.ini and PHP files in subfolders of mu-plugins (folders managed by hosts are skipped).

### Fixed
- Alert lists without a signature now count as changed outside the plugin (before, dropping the signature in the database made a planted list trusted).
- Admin alert finds administrator rights stored as 1 or "1", not only true.
- Hide user names: a REST batch call to /wp/v2/users by a visitor caused a PHP fatal error in WordPress 7 (the refusal was a WP_Error, now a response).
- Limit login: views of the login page during a lockout no longer count as failed logins.
- Limit login strict mode: the lock is extended only when failures reach the limit again (a few bot tries no longer keep it on), known-browser cookies end with a password change, Cloudflare ranges can be updated with the helloadmin_guard_cloudflare_ranges filter.
- File alert: SHA-256 instead of MD5 (old MD5 lists move over quietly).
- Uninstall removes login limit counters too, and cleans every site of a network.
- Disable the file editor counts DISALLOW_FILE_MODS and the edit_files right.
- Menu number: settings that are not checked yet do not count while the first check after an update runs.
- .htaccess: more than one plugin block in the file counts as a mismatch, the next sync leaves one.
- Visitor IP: CF-Connecting-IP is used only when the request comes from a Cloudflare address. Limit login warns when the site sees a loopback or private address on a public site (a local proxy that does not pass the visitor IP); FAQ entry on the helloadmin_guard_client_ip filter.
- Smaller: header flag found after a double internal redirect, WP-CLI handles a damaged option and notes the Nginx case, XML-RPC limit mode filter runs last.

## [0.5.2] - 2026-11-24

### Security
- E-mail me about new administrators: the list of administrators is read from the capabilities meta for the Administrator role, for every other role that holds manage_options, promote_users, edit_plugins, activate_plugins, install_plugins or unfiltered_upload (roles read straight from the user_roles option), and for accounts with one of these rights added to the account itself. Before, a custom role like "adm1n" with full rights, or rights added to an editor, went unnoticed. Any role change and any change of the capabilities meta queues the check. New card warning for administrators without the Administrator role.
- Security headers and HSTS: PHP skipped its headers whenever the rules had been written to .htaccess, so with mod_headers off, or with the rules removed by hand, nobody sent them. The rules now also set a request header (RequestHeader, same module) and PHP skips only when the request carries it.
- Self-heal of .htaccess: the block in the file is compared with the block the settings would write, so removed or edited rules are rewritten too, not only rules of settings that are off. A 2-minute lock is taken before writing, so parallel requests to the login page do not all write and check the file. The check after writing waits 10 s per request instead of 15.
- No PHP in the uploads folder: also files with a second extension (shell.php.jpg), which run as PHP on servers set up with AddHandler.
- Hide user names: oEmbed answers lose author_name too (the login by default), comments of registered users lose the comment-author-<nicename> class.
- Turn off XML-RPC: the request is refused in enable() on plugins_loaded, not at the end of plugins_loaded.

### Changed
- Block hidden files: also Thumbs.db, desktop.ini (Windows) and __MACOSX folders from zip archives made on a Mac, in any letter case; the card explains what .DS_Store is.
- Block logs: error_log.N, php_errorlog, numbered .log copies; phpinfo.php and php_info.php in any folder (info.php and test.php stay root-only: plugins may ship files with these names).
- Block backups: .sql.bz2, .sql.xz, .dump, .jpa (Akeeba), .tar.bz2, .tbz2, .bz2, .tar.xz, .xz archives, wp-content/wpvividbackups and wp-content/backwpup-*; the wp-config rule needs a dot after the name, so /wp-config-tips (a post without the trailing slash) reaches WordPress.
- Login URL: the POST rule for wp-login.php is case-insensitive; may-break text mentions page caches that store pages of logged-in users.
- Nginx texts: ^~ locations for wp-admin/includes and wp-includes/theme-compat (win over a PHP location placed above them), a note on server_name for the http to https block.
- Deactivation e-mail goes also to the extra address of every e-mail setting that is on, not only the first one.
- Multisite: the "If hacked" button only for super admins (it ends sessions of every user of the network), e-mail to the network address.
- Limit login: card warning when REMOTE_ADDR is a Cloudflare address (the host does not pass the real visitor IP).
- Status check: leftover test folders older than ten minutes are removed (a PHP fatal error skips "finally").
- uninstall.php also deletes the status and heal transients.
- Texts and uk/ru translations updated for the cards above.

## [0.5.1] - 2026-11-24

### Security
- Hide user names: the REST API user list stayed open to visitors under another letter case. The REST server matches routes case-insensitively (/wp/v2/USERS reaches the users endpoint), the plugin compared the route case-sensitively. Now the check is case-insensitive, and the status check also requests /wp/v2/Users.
- Redirect http:// to https://: the rule builds the target from the Host header, so on a server that answers any host name it redirected to that name. Now it runs only for the host names of home and siteurl (with or without www.); other names pointed at the site are left to WordPress.
- The check that the site still opens after a .htaccess change followed any redirect. Now it follows only redirects to the site's own host; a redirect elsewhere counts as an answer.

### Changed
- uninstall.php removes the plugin's .htaccess block too (deactivation already does), for a block left behind, for example by a restored backup.
- README.md lists the current settings.

## [0.5.0] - 2026-11-23

### Security
- Login URL: the new address leaked to any visitor. /wp-signup.php and /wp-register.php redirect to the registration link, and the plugin rewrote that link to the new address. Now visitors who are not logged in get the new address only on the login page itself (form, lost password, redirects after a login action); everywhere else their links keep wp-login.php, which answers 404. Exception: when anyone can register, the registration link shows it. Sites on 0.4.x with this setting on should change their login address after the update.
- E-mail settings: the lists of administrators and must-use files are stored with an HMAC signature keyed with the WordPress salts (wp-config.php, not the database). Someone who can only write to the database (SQL injection in another plugin) can no longer add himself to the list, or delete it, to stay quiet: a list changed or missing outside the plugin sends one e-mail with all current administrators or files. The lists are created only when the setting is switched on (settings page or WP-CLI), not rebuilt when they go missing. Expected once after a salt change or a database copied to another site.
- E-mail when HelloAdmin Guard is deactivated (who, from which IP), sent when one of the e-mail settings is on: an intruder with an administrator account would turn the plugin off first.
- .htaccess: a feature whose rule lines hold a line break or another control character is left out of the file (second layer: some rules are built from the site address in the database, and PHP's parse_url() already replaces control characters there).

### Added
- Setting "E-mail me about new administrators": the role hooks report a new admin at once; a regular check compares the administrators read straight from the capabilities meta (past user query filters) with the last list, so accounts written into the database or hidden from the Users screen are reported too. The card warns about admins hidden from the Users screen, hex-like names ("a3f9c2") and admins added in the last 7 days.
- Setting "E-mail me about new must-use plugins": new and changed files in wp-content/mu-plugins (also dot files) and known drop-ins, compared by MD5; warnings for dot files and decoded code (base64/eval patterns).
- Both e-mail settings run their check without WP-Cron (Feature::watch()): after every login (login form or application password), on admin pages at most every 5 minutes, and on any request at most once an hour. WP-Cron runs only on visits and never with DISABLE_WP_CRON and no server cron.
- "If hacked" tab: one button ends every session of every user except the current one and deletes all application passwords, with a confirmation box and a short response checklist.
- XML-RPC card: choose between turning XML-RPC off and keeping it for Jetpack and apps with pingbacks off. The description says that multicall brute force is limited in core since 4.4.
- The plugin keeps .htaccess in line with its settings: when the file holds rules of settings that are off on this site (a .htaccess copied from production to staging or local, a move to new hosting), it rewrites its block on the login page or in the admin area. Before, a copied login URL rule closed the login form with a 404. Writes only when they differ; after a failed write it waits 10 minutes before the next try.
- WP-CLI: wp helloadmin-guard sync rewrites the block from the saved settings and names what it removed or added.

### Changed
- Menu number and status chips: the stored check results keep a fingerprint of the settings they were taken with. Settings changed outside the settings page (SQL, database import, code) mark those cards as not checked, and they are checked again on the next settings page load. Before, a card could show "Not working" after it had been turned on that way.
- E-mail settings that are off are not counted as open gaps and show the chip "Off, <risk>" instead of "Cannot be checked".
- Login URL card: "How to undo" also says to delete the .htaccess block after renaming the plugin folder.
- New icon: three gears in the head (tools/build-gears-icon.py; tools/build-shield-icon.py for a shield variant).
- readme FAQ: renaming the plugin folder does not remove the .htaccess block, delete it by hand; same when .htaccess is read-only on deactivation; copying a site to another server.

## [0.4.2] - 2026-11-23

Fixes from the first wordpress.org review.

### Fixed
- Limit login attempts: logins with an application password (REST API, XML-RPC) skip the `authenticate` filter and `wp_login_failed`, so they were neither counted nor locked. Now they are counted (`application_password_failed_authentication`, except "application passwords are off") and refused while locked (`wp_authenticate_application_password_errors`). An XML-RPC failure that fires both actions counts once.
- Nginx rules to copy used paths relative to the site, so they missed files when WordPress lives in a subfolder. They are built from the full path now. The .htaccess rule for readme.html and other core files takes the WordPress folder into account when WordPress has its own folder.
- When .htaccess could not be written, turning a setting off still saved it as off while its rules stayed in the file (for example the POST block of the login URL setting). Settings page and WP-CLI now keep the switches in line with the file: rules still in the file = setting stays on, new server rules not written = setting stays off. WP-CLI names only the settings that really changed and exits with an error when nothing did.
- Login URL: only links whose path is this site's wp-login.php are changed. Before, any link with "wp-login.php" anywhere (a query argument, another site in a redirect) was rewritten.

### Changed
- Translations are no longer bundled and `load_plugin_textdomain()` is gone: wordpress.org delivers them from translate.wordpress.org. The languages/ folder stays in the repository as the source for that.

## [0.4.1] - 2026-11-19

### Changed
- "Already closed" note: when the plugin cannot tell what closes a gap, it names the theme too (helloadmin.com closes the REST API for guests in its theme, and the note blamed Sucuri).
- readme: FAQ on deactivation and Nginx, Screenshots section, Contributors = helloadmincom.

## [0.4.0] - 2026-11-19

Permissions-Policy that fits the site, and two more server rules.

### Added
- Security headers: three boxes "What does your site use?": quick payment buttons (Apple Pay, Google Pay, Link), visitor location, camera and microphone. Permissions-Policy turns off what is not ticked, and always turns off motion sensors and USB. A box is ticked by default when a plugin that needs it is active (WooCommerce and other payment plugins, store locators and map plugins, video call plugins); the card warns when such a plugin is found and its box is unticked. What is ticked keeps the browser default, so embedded payment and map frames keep working.
- Redirect http:// to https:// (Advanced tab): permanent redirect for every request before WordPress starts, the first rule in the block. Proxies that send X-Forwarded-Proto (Cloudflare) do not loop; /.well-known/ and cPanel .cpaneldcv files stay on http for SSL checks; no rule while the site address is http. The check asks the plain http home page.
- Refuse TRACE and TRACK requests (Advanced tab): 403 before WordPress starts. The check sends a TRACE request; a 2xx answer counts as open.
- After an update to a new version the plugin rewrites its .htaccess block once and checks the site again.

### Changed
- Permissions-Policy without any box ticked: geolocation=() instead of geolocation=(self), and payment=(), accelerometer=(), gyroscope=(), magnetometer=(), usb=() added.
- After writing .htaccess the plugin follows redirects itself, on the https and the plain http home page. More than 5 redirects count as a broken site and the old file is put back (before, a redirect loop was treated as "could not check" and the rules stayed).

## [0.3.0] - 2026-11-18

The plugin now checks what the site really answers and shows it on every card.

### Added
- Every gap is checked from outside, as a visitor who is not logged in (requests from the site to itself; for server rules a few harmless test files in a temporary folder in uploads, removed right after). The result shows on each card: closed by this plugin, already closed by another plugin or the server (with the likely plugin named), open (with the risk), not working, or not needed. Results are kept for a day; "Check again" runs it at once; after a save only the changed settings are checked again, on the same page load.
- "I do not need this on this site": a gap marked like that stops counting as open.
- The number of open gaps next to HeAd Guard in the admin menu (like pending comments), with a setting to turn it off.
- Site Health item: the number of open gaps with a link to the settings page.
- Limit login attempts: after too many failed logins from one IP address (3 to 20, default 5) every login from it is refused for a while (5 to 1440 minutes, default 15), also on XML-RPC and REST API logins.
- Hide the REST API index: /wp-json/ lists no namespaces and routes to visitors; namespace roots answer exactly like a missing namespace; no Link header and <link> tag.
- WP-CLI: wp helloadmin-guard status, check, enable, disable.
- Warnings on cards: public names and author addresses that show the login; display_errors turned on in php.ini.
- General settings also write their server rules into .htaccess (Apache, LiteSpeed): XML-RPC refused before PHP, POST to /wp-login.php refused, security headers and HSTS also on static files, X-Powered-By and the server signature removed. PHP does not send headers the server already sends.
- Welcome message: lines about gaps closed by other plugins and the menu number.

### Changed
- Hide user names: the login form gives one answer for a wrong user name and a wrong password; "Lost your password?" shows the same page whether the user exists or not.
- Card head in one line: switch, title and one status label; the risk shows while the gap is open.
- Close internal WordPress folders also turns off PHP errors for visitors where PHP runs inside the web server.
- "Show the welcome message again" stays on the About tab; the short intro line shows only when the welcome message is removed.
- Card texts: "Description", "Risks", "How to undo"; every risk says what stops working, and starts with "If you use…" where it depends on the site.

### Fixed
- The settings page shows "Settings saved" and the messages about server rules after a save (they were not shown on a page with its own menu item).
- The menu number is red in every admin color scheme and no longer jumps for a moment after a save.
- The menu icon no longer blinks on page load.
- With the custom login address on, the server rule refused POST requests to the custom address instead of /wp-login.php, so nobody could log in until the rule was removed.
- "Check again" shows a spinner and "Checking…" while it runs.

## [0.2.1] - 2026-11-18

### Changed
- Every card on the Advanced tab ("Learn more") links to its own section of the article "Files bots look for on a WordPress site, and the server rules that close them" (helloadmin.com), with UTM tags.
- About tab: the author text is written in the first person, without repeating the name.

## [0.2.0] - 2026-11-18

Advanced tab with server rules, settings ordered by risk.

### Added
- Advanced tab with server rules written into .htaccess between "# BEGIN HelloAdmin Guard" and "# END HelloAdmin Guard", at the top of the file. Before each change the plugin keeps a copy of the file (in the database, not as a downloadable file) and opens the home page; on a server error the old file is put back and the settings stay off. The rules are removed on deactivation and written again on activation.
- Server rule settings: block hidden files (.git, .env); block backups and database dumps (.sql, .sqlite, .wpress, .bak, wp-config copies, root archives, Duplicator installer.php, backup plugin folders); no PHP in the uploads folder; block logs and diagnostic pages (debug.log, error_log, wc-logs, wflogs, phpinfo.php, server-status); turn off folder listings; close internal WordPress folders (WordPress hardening guide rules); hide files that show versions (readme.html, plugin readme files, wp-links-opml.php, install.php, setup-config.php, upgrade.php for guests: WordPress loads no plugins on those pages); block developer and build files (composer, npm, source maps, Docker and deploy files).
- Each server rule card shows the exact lines; on Nginx, or when .htaccess is not writable, the switch is disabled and the rules are shown to copy.
- HTTPS only (HSTS) as its own setting on the Advanced tab: max-age one year, no subdomains, sent only over HTTPS.
- Settings on each tab are ordered by risk (biggest first) with a risk label on every card; topic groups are gone.
- Welcome message on every tab of the settings page: the arrow or "Got it" folds it into one line (remembered per user, works without JavaScript), the X removes it; "Show the welcome message again" on the About tab.
- Ukrainian and Russian translations for everything new.

### Changed
- Hide the WordPress version also removes the X-Powered-By header.
- Settings page logo: 5 px gap to the title.
- Cards: "What may break" is now "Downsides"; cards in one row have the same height; the intro, the welcome message and the About card are as wide as the first card column.
- "Learn more" links for the backups, logs and PHP in uploads cards.

## [0.1.0] - 2026-11-17

First public version: seven settings, each one off until turned on.

### Added
- Plugin skeleton: settings page in its own admin menu (after Settings) with General, Advanced and About tabs.
- Base `Feature` class: every setting describes what it does, what may break and how to undo it.
- Coding standards (PHPCS with WordPress Coding Standards, PHPCompatibilityWP), PHPStan, GitHub Actions.
- Plugin icon (head with a gear) in the admin menu and on the settings page; menu label "HeAd Guard".
- Custom login URL: the login page moves to /your-address/, /wp-login.php and /wp-admin/ answer 404 to visitors who are not logged in. Single sites only for now.
- Turn off Application Passwords: they stop working for all users and the profile section is hidden; existing passwords are kept and work again when the setting is off.
- Hide user names: ?author=N answers 404, REST /wp/v2/users needs a login, no author link in oEmbed, no users sitemap (visitors who are not logged in).
- Hide the WordPress version: no generator tag in pages and feeds, core ?ver=X.Y.Z replaced with a hash (caches still refresh after updates).
- Security headers: X-Content-Type-Options, X-Frame-Options, Referrer-Policy, Permissions-Policy on pages, the login page and wp-admin; headers already set are not duplicated. HSTS is left for a separate setting.
- Turn off XML-RPC: /xmlrpc.php answers 403, no X-Pingback header, no RSD link.
- Turn off the file editor: theme and plugin file editors removed from wp-admin (like DISALLOW_FILE_EDIT, without editing wp-config.php).
- Field hints under the fields; links to helloadmin.com carry UTM tags (utm_source=helloadmin-guard), nothing is sent from the site.
- Ukrainian and Russian translations (languages/), loaded with the plugin.
