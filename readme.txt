=== HelloAdmin Guard ===
Contributors: helloadmincom
Tags: hardening, security-headers, xml-rpc, hide-login, user-enumeration
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

WordPress security hardening without upsells. Every setting explains what it does, what may break and how to undo it.

== Description ==

Most WordPress sites leave the same things open: a login page anyone can hit, public user names, an old XML-RPC endpoint, versions in the page source. HelloAdmin Guard closes them with simple on/off settings.

What makes it different:

* Every setting tells you what it does, what may break and how to turn it back, right next to the switch.
* One security score from 0 to 100 for the whole site, a ring for each group of settings, and a Monitoring tab that shows what the watching settings found.
* It checks what your site really answers to visitors. Each setting shows whether the gap is closed by this plugin, already closed by another plugin or the server, or still open.
* A hole found in one REST route of a plugin, and no fix yet? Close that one route for visitors until the update is out, the rest of the site keeps working.
* Something broke? Pause the plugin instead of turning the settings off one by one. The settings stay, and Resume brings everything back. A line in wp-config.php does the same when the admin area is out of reach.
* Copy the settings to another site with an export file.
* Tested together with each of the 100 most popular security plugins on WordPress 7.2: logins, server rules and the pause keep working with almost all of them (the full table is on GitHub).
* Everything is off until you turn it on. Nothing changes on activation.
* No paid version, no locked settings, no ads. The plugin itself talks only to WordPress.org, for the official file checksums, and only while the file check is on. Two checks on the Tips tab run only when you press their button: the DNS records of your own domain, and the latest PHP release, which is asked from php.net without the address of your site.

= Settings in this version =

The Status tab lists every setting, the riskiest first. The arrow opens a setting under its row: fields, what it does, what may break, how to undo it. The Info tab tells how each attack works, how to notice it and what stops it. The plugin checks what your site really answers to visitors and shows for every setting whether the gap is closed by this plugin, already closed by another plugin or the server, or still open. Server rules are written into .htaccess on Apache and LiteSpeed; on Nginx the setting shows them to copy.

Login and accounts

* Limit login attempts. Too many failed logins from one IP address lock it out for a while. A strict mode also stops attacks from many addresses: new devices wait, known browsers get in.
* Log in with the e-mail address only. The login form, XML-RPC and the REST API take the e-mail address, not the login, so a login that shows on the site or in a leak is of no use for guessing. The setting lists administrators with a login bots try first (admin, administrator, the site name, the domain) and renames them with one button: WordPress itself cannot change a login.
* Change the default login address. The login page moves to your own address; /wp-login.php and /wp-admin/ show a 404 page to visitors who are not logged in.
* Hide user names. Closes /?author=1, the REST API user list, oEmbed author links and the users sitemap for visitors who are not logged in. Lists users whose login shows on the site, with a Fix button; author pages can redirect to the blog or answer 404.
* E-mail me about new administrators. A message when an account becomes an administrator, also when it was written straight into the database or hidden from the Users screen; also when an administrator's e-mail or password changes, the site e-mail changes, or anyone can register with a dangerous role.

API and remote access

* Turn off or limit XML-RPC. Off: /xmlrpc.php answers 403. Or keep it for Jetpack and the mobile apps and only turn off pingbacks, which bots use to flood other sites.
* Turn off Application Passwords. They stop working for everyone; existing passwords are kept and work again when you turn the setting off.
* Hide the REST API index. /wp-json/ no longer lists installed plugins to visitors, and the setting warns about random-looking REST routes.
* Allow the REST API only to logged-in users. Posts, pages, media and the other core routes answer only logged-in users; plugin routes stay open. A second mode closes plugin routes too, except the ones visitors and outside services need. "Open for visitors" keeps a route you need open, "Close for visitors" closes a route in either mode, also one a plugin made public: for the days between a hole found in a plugin route and its fixed version. Before you save the second mode, the card lists the plugins whose routes will all close; once it is on, a log shows the blocked requests (no IP addresses kept) with a "Keep open" button per route.

File leaks (server rules)

* Block hidden files: .git, .env, .htpasswd and everything else that starts with a dot.
* Block backups and database dumps: .sql, .wpress, .bak, wp-config copies, archives in the site root, Duplicator installer leftovers, backup plugin folders. The setting lists the backups and dumps it found on the disk, biggest first.
* Close forgotten copies of the site: finds another WordPress in a folder of the site root (old/, dev/, staging/, backup/) with its version, date and whether it opens from the internet, and makes the copies you tick answer 404.
* Block logs and diagnostic pages: debug.log, error_log, WooCommerce logs, phpinfo.php and other test pages.
* Turn off folder listings.
* Block developer and build files: composer and npm files, source maps, Docker and deploy files.
* Close internal WordPress folders: the rules from the WordPress hardening guide.

Site code and files

* Turn off the file editor. Removes the theme and plugin file editors from wp-admin, without editing wp-config.php.
* Block PHP execution in service folders: uploads, cache folders, cache plugin settings, upgrade, languages and fonts, each with its own box. Files with a second extension (shell.php.jpg) are closed too; the PHP cache files of Autoptimize are let through by their exact names.
* Block PHP files of inactive plugins: they answer 404 when opened by address.
* Check WordPress and plugin files after updates. Compares the WordPress files and the plugins from WordPress.org with the official checksums: changed and missing files, PHP files that are not part of the package, an update stuck halfway. Runs after every update (also automatic ones and WP-CLI), when versions change without an update (deploy, SFTP, host panel), once a day, and by "Check now"; a File check tab lists every file found. Each finding is e-mailed once. "Reinstall this version" puts back a clean copy of a WordPress.org plugin of the same version.
* E-mail me about changed must-use plugins and site files. A message about new and changed files in wp-content/mu-plugins and its subfolders, drop-ins like db.php, wp-config.php, index.php, .user.ini and php.ini, where malware likes to hide.
* E-mail me about abandoned and closed plugins. Lists plugins that were not tested with the last 3 major WordPress releases and plugins WordPress.org no longer answers for (closed there, or installed from somewhere else), e-mails you the current list when you turn it on, and then each time a new one shows up. It reads the answer WordPress already gets when it checks for updates, so it makes no requests of its own.
* E-mail me about unsafe file and folder permissions. Checks wp-config.php, .htaccess, the PHP files in the site root, the main WordPress folders and the folder of every plugin and theme: files and folders anyone on the server may change, and a wp-config.php anyone on the server may read. Each line gives the value to set and the command; when PHP does not run as the owner of the files, it tells you to ask your hosting provider instead. The plugin changes no permissions itself.

Hide WordPress traces

* Hide the WordPress version. Removes it from the generator tag, feeds and core file links, and removes the X-Powered-By header.
* Hide files that show versions: readme.html, plugin readme files, install.php and upgrade.php for guests. WordPress loads no plugins on upgrade.php, so while this is on the plugin keeps a small file in wp-content/mu-plugins that closes it for visitors who are not logged in, unless a database update is due.

HTTPS and browser

* Redirect http:// to https://, for every file, before WordPress starts. Safe behind Cloudflare; SSL certificate checks stay on http.
* Open the site only over HTTPS (HSTS).
* Add security headers. X-Content-Type-Options, X-Frame-Options, Referrer-Policy and Permissions-Policy. You tick what your site uses (quick payment buttons, visitor location, camera and microphone); the rest is turned off. Boxes for known plugins, like WooCommerce or a store locator, are ticked for you.
* E-mail me before the SSL certificate expires. Twice a day the site connects to its own address over HTTPS, the way a browser does, and reads its certificate. You get an e-mail 14, 7, 3 and 1 day before it ends, and at once when it has ended, does not cover the site address or is not trusted. Automatic renewal (Let's Encrypt, AutoSSL) fails quietly more often than it seems. No outside service: the site asks itself, and the plugin renews nothing.
* Refuse TRACE and TRACK requests, which security scanners report.

Watching

* Show which outside servers the site contacts. Notes every request your site makes through WordPress to an outside server: which plugin or theme made it, from where (admin pages, background tasks, site pages), how often, how long it took and whether the connection was HTTPS with the certificate checked. Only the server name is kept, never the address path or data. Nothing is blocked; a switch can require verified HTTPS for every outside server. An Outgoing requests tab holds the full list.

= The tabs =

Status

* A security score from 0 to 100 and a ring for each of the seven groups. Every setting has its points, 1 to 5, and an open gap takes them away from 100, so you see what each switch adds. A gap another plugin or the server already closes counts as closed, a setting you mark "skip" takes nothing.
* Every setting with one switch and an Undo strip. The few that can lock you out or break a page (custom login address, the REST API only for logged-in users, security headers, HSTS) are marked "!", and after you turn one on the strip says what may break and stays until you close it.
* The steps you do by hand, from the Tips tab.
* Modern view with ranks, achievements and quotes, or Classic view with only the groups and numbers. Each admin picks one.

Monitoring

* Every watching setting in one list or as tiles: its state, when it last checked, a 30-day history. The ones that need attention open a panel with all their findings; a star keeps a panel open.
* Failed logins per day with a 7-day chart, and the deadlines: end of PHP support, waiting updates.

Notifications

* Up to 5 addresses for every e-mail of the plugin, the administration e-mail by default.
* A daily or weekly digest at the hour you choose, and a monthly report.
* A test e-mail ("fire drill"), and a log of the last e-mails. When an e-mail fails to send, the Status tab says so.

The administrator and must-use alerts do not depend on WP-Cron: they check after every login, on admin pages and at least once an hour while the site gets visits. The plugin alert follows WordPress's own update check.

Info

A short article for every setting: how the attack works, how to notice it, what stops it and what it does not stop. By group, with search and filters.

Tips

* Steps a plugin cannot take for you, in three groups: ten minutes in the admin area, hosting and DNS, for developers. Two-factor login, updates, backups away from the server, one hosting user per site, SPF and DMARC, DISALLOW_FILE_MODS, system cron and more, strongest first. Each tip says what it does not protect against.
* What the plugin can see, it checks for you: two-factor login of every administrator, updates, open registration, PHP support, wp-config.php, keys and salts, table prefix. The rest you mark Done or Not for me.
* "Remind by e-mail" asks an administrator without two-factor login to turn it on, with a link to their profile.
* A button checks the SPF and DMARC records of your domain.

Transfer settings

* Export saves the switches and their fields to a .json file. Import first shows what the file turns off, turns on and changes, and the score before and after, then applies it with the same checks as a normal save. The custom login URL goes into the file only if you tick it; on import the address of the site stays, and the one from the file is taken only if you tick it after the check.

Something broke?

* Pause the plugin for 1 hour, 24 hours or until you resume it. Nothing of the plugin works while paused (no PHP checks, its block is removed from .htaccess), the settings stay, and Resume brings everything back. An e-mail tells who paused it and from which IP address, and another one when a timed pause ends.

If hacked

* Five steps as a checklist, the fourth one opens after the third. One button ends every session of every user except yours and deletes all application passwords: changing a password alone does not log out someone who is already in.
* The live list of administrators and must-use plugins, links to the file check and outgoing requests.

Users screen

* Turn off one user's login without deleting the account: former staff, an agency whose work is done. The posts and data stay; logins, application passwords and open sessions stop working at once. A Login column shows who is turned off, when and by whom; it sorts, and a "Turned off" link lists only them.
* Logins that bots try first are marked with a yellow sign in the Users list; the profile shows why and has a Rename field.

Before writing .htaccess the plugin keeps a copy of it and then opens your home page. If the page answers with a server error or goes round in redirects, the old file is put back and the settings stay off. Its rules sit between "# BEGIN HelloAdmin Guard" and "# END HelloAdmin Guard" and are removed when the plugin is deactivated.

The plugin is available in English, Ukrainian and Russian. Want it in your language? Translate it on [translate.wordpress.org](https://translate.wordpress.org/projects/wp-plugins/helloadmin-guard/).

== Installation ==

1. Upload the plugin to wp-content/plugins/helloadmin-guard, or install it from Plugins > Add New.
2. Activate it.
3. Open HeAd Guard in the admin menu (below Settings), read each setting and turn on what you need.

== Frequently Asked Questions ==

= I turned something on and can't log in. What now? =

The quickest way: pause the plugin. Add this line to wp-config.php above "That's all, stop editing!":

`define( 'HELLOADMIN_GUARD_PAUSE', true );`

The next page view removes the plugin's server rules and stops its PHP part; log in at /wp-login.php. Your settings are kept. Fix the setting, then remove the line: the PHP part works again at once, the server rules come back with the next visit to the admin area or the login page.

Without access to wp-config.php: rename the folder wp-content/plugins/helloadmin-guard over SFTP or in your hosting file manager. WordPress turns the plugin off and every setting stops working at once. A renamed plugin cannot clean up after itself, so also open .htaccess in the site root and delete everything between "# BEGIN HelloAdmin Guard" and "# END HelloAdmin Guard" (with the login URL setting, that block closes the login form on wp-login.php). Rename the folder back and fix the setting in the HelloAdmin Guard menu.

= Does it slow the site down? =

Measured on a clean WordPress 7.2 with PHP 8.4, with all 31 settings on, 150 pairs of requests: the home page took 22.2 ms instead of 21.8 ms, a post 25.6 ms instead of 25.1 ms. The plugin added no database queries to them. Once an hour one of the requests also runs the checks of the plugin, about 3 ms more.

= Does it work together with other security plugins? =

Yes. The plugin checks what the site answers, so when Wordfence, Solid Security or your host already closes a gap, the setting says so and you can leave that switch off. Do not turn on the same login URL change in two plugins: they will get in each other's way.

Every release is tested on WordPress 7.2 together with each of the 100 most popular security plugins, one at a time: logging in through the custom address, the server rules of both plugins, security headers and the pause. The results, plugin by plugin, are in the [compatibility table](https://github.com/HelloAdminCom/helloadmin-guard/blob/main/COMPATIBILITY.md).

Two known conflicts: SiteGuard WP Plugin moves the login page itself by default (keep only one plugin changing the login address), and Stop Spammers refuses logins that are not posted to wp-login.php. When another plugin sends the same security headers (HSTS, X-Frame-Options), the Security headers card warns about it.

= Is there a command line? =

Yes: wp helloadmin-guard status, check, enable, disable, sync, emergency (log out everyone), unlock <ip> (end a login lockout, --all for every address and the strict mode lock), pause and resume, export and import (--with-login, --slug, --login-from-file, --skip-login, --dry-run, which shows the changes and applies nothing). The custom login URL needs its address: wp helloadmin-guard enable login_url --slug=your-address. WP-CLI cannot see which web server runs the site, so the plugin remembers it from your admin visits; on a site whose admin area was never opened, add --server=apache or --server=nginx. On a site with an object cache (Redis, Memcached), unlock --all cannot see the lockouts of single addresses: end them one by one with unlock <ip>.

= Does it work on multisite? =

Not yet. The custom login URL does nothing on multisite; the other settings are tested on single sites only.

= What happens when I deactivate or delete the plugin? =

Deactivating turns every setting off at once and removes the plugin's block from .htaccess; your choices are kept and come back when you activate it again. Deleting the plugin also removes its settings from the database. If WordPress cannot write .htaccess at that moment (for example the file is read-only), the block stays: delete everything between "# BEGIN HelloAdmin Guard" and "# END HelloAdmin Guard" by hand.

= I copied the site or its .htaccess to another server. Anything to watch? =

The .htaccess file carries the plugin's server rules, the settings live in the database. When the copied file has rules for settings that are off on the new copy, the plugin rewrites its block on the next visit to the login page or the admin area. Without that, a login URL rule from the old server could close the login form. You can also run wp helloadmin-guard sync.

= How does the strict mode of Limit login work? =

The normal limit counts failed logins per IP address. Botnets guess from thousands of addresses, a few tries each, so the strict mode also counts failed logins from all addresses together.

* Threshold: when the failed logins from all addresses reach the number you set (50 by default) within the lockout time, logins from new devices are refused for that time. While the attempts go on, the lock is extended.
* Same answer: during the lock a new device gets the same message with a right or a wrong password, so the answer never confirms a guessed password.
* Known browsers: after a successful login the browser gets a cookie for one year, signed with the salts of your wp-config.php and tied to the user. With it the owner still logs in during an attack.
* Lost your password: keeps working. The link from the reset e-mail makes that browser known, so you can log in from a new device.
* E-mail: the administration e-mail (Settings → General) gets "Login attack from many addresses", once a day at most.
* Application passwords (Jetpack, the mobile app, REST API clients): the strict mode leaves them alone, they are long and random and guessing them is pointless. The limit per IP address still applies to them.
* Not for sites where customers or members log in: during an attack they could not log in from a new device without a password reset.

= Limit login says all visitors share one address. What now? =

PHP sees the address of whatever connected to it. Behind a proxy that does not pass the visitor address (Nginx in front of Apache on the same server, a load balancer, a CDN other than Cloudflare) every visitor looks the same, and one bot could lock everyone out, so the card warns about it. The best fix is on the server: ask the host to turn on mod_remoteip or the Nginx real IP module. Behind Cloudflare the plugin reads CF-Connecting-IP itself, but only from Cloudflare's own addresses. Developers who know where their server puts the real address can return it from the helloadmin_guard_client_ip filter.

= Which routes does "Allow the REST API only to logged-in users" close? =

In the first mode (the default): the core namespaces wp/v2 (posts, pages, media, categories, search, users), wp-site-health/v1, wp-block-editor/v1 and wp-abilities/v1, for visitors who are not logged in, also inside batch calls. oEmbed and the routes of plugins (forms, shops, statistics) stay open. If a theme or a headless front end reads posts through the API without logging in, add its route to the "Open for visitors" field, for example /wp/v2/posts.

In the second mode: every route, except the plugin namespaces ticked in the setting and the single routes a plugin made public. The setting ticks the namespaces that visitors or outside services are known to use: Contact Form 7, the WooCommerce cart and checkout, WooPay, PayPal Payments, Jetpack, LiteSpeed (QUIC.cloud), Wordfence Central, OptinMonster, Cookie Notice, FluentSMTP (Outlook), Hostinger Reach, SiteGround AI Studio, The Events Calendar and oEmbed. The admin APIs of SEO, analytics, redirect and shop plugins stop answering visitors. After switching, try your forms, cart and checkout as a visitor. WP-CLI: wp helloadmin-guard enable rest_for_users --mode=all.

The list of known namespaces was checked against the 100 most popular plugins on WordPress.org, including the PayPal and WooPay payment notifications. Paid plugins from other stores are not on that list: if one of them gets webhooks (payment or form notifications) or returns from a sign-in (Google, Microsoft and similar) through the REST API, add its route to the "Open for visitors" field.

= What does the Fix button in "Hide user names" change? =

For one user: the public name ("Display name publicly as") becomes the name you type, the author page address is made from that name when it was the login (the old address answers "not found"), and the user's old comments get the new name. The login and the password stay the same. After a Fix, clear the cache of your page cache and SEO plugins: they may still show the old name or author address until then.

= Does it work on Nginx? =

The PHP settings work on any server. Nginx does not read .htaccess, so every setting with server rules shows them to copy into the server block of your site.

= Does the plugin send any data? =

No. The only outside server it contacts by itself is WordPress.org, and only while "Check WordPress and plugin files after updates" is on: it downloads the official checksums of WordPress and of your plugins, the same lists WordPress itself uses. The e-mail settings send their messages through your site's own mail to the addresses you set. The button on the Tips tab that checks the latest PHP release asks php.net. Otherwise the plugin only sends requests to your own site, as a visitor who is not logged in: to check which gaps are open, right after writing .htaccess to check that the site still opens, and twice a day, while the SSL card is on, to read the site's own certificate.

= How do I copy the settings to another site? =

Transfer settings tab: Export on one site, Import on the other (or wp helloadmin-guard export > guard.json and wp helloadmin-guard import guard.json). The file holds the switches and their fields, no user data. The custom login URL stays out of the file unless you tick the box next to the Export button: handy from a local copy to the live site, but whoever gets the file then knows where the login page is. On import the address of that site stays. If the file has another one, the check shows both, and a box takes the address from the file.

= A plugin has a hole in one of its REST routes and no fix yet. Can I close it? =

Yes. Put the route into "Close for visitors" in the REST API setting, for example /yoast/v1/get_head. It answers 401 to visitors in both modes, also when the plugin made it public. When the fixed version is out, update the plugin and remove the route from the field.

= Found a bug or a security hole? =

I wrote this plugin to close security holes and fix the weak spots in WordPress default settings. If you find something like that in this plugin, contact me any way you like: I'm helloadmincom on X and Threads, or helloadmin.com on the web.

== Screenshots ==

1. Status tab: the security score, a ring for each group, one switch per setting; the arrow opens the setting under its row. The dot on the menu icon has the colour of the score.
2. Monitoring tab: every watching setting with its state, last check and 30-day history; a panel with the findings.
3. Notifications tab: the addresses, the digest and the report, a test e-mail and the log of sent e-mails.
4. Info tab: how each attack works, how to notice it and what stops it, by group, with search and filters.
5. Tips tab: what the plugin checked for you and the steps you do by hand.
6. If hacked tab: the five steps as a checklist.

== Changelog ==

= 1.0.0 =
* A new admin area with vertical tabs: Status, Monitoring, Notifications, Info, Tips, Transfer settings, Something broke?, If hacked and About. Old links open the new tabs. Your settings are kept.
* Every setting opens under its row on the Status tab. The Info tab is a reference now: how each attack works, how to notice it and what stops it.
* Security score from 0 to 100 in seven groups, weighted by risk; the dot on the menu icon has its colour.
* Status: one switch per setting with Undo, a warning on the risky ones, Modern and Classic views.
* Monitoring: every watching setting with its state, last check, 30-day history and a panel with the findings; failed logins per day; PHP and update deadlines.
* Notifications: up to 5 addresses for every e-mail, a daily or weekly digest, a monthly report, a test e-mail and a log of sent e-mails.
* Tips: the plugin checks two-factor login of every administrator, updates, registration, PHP, wp-config.php, keys and the table prefix; Done and Not for me for the rest; Remind by e-mail.
* Pause for 1 hour, 24 hours or until resumed; If hacked as a five-step checklist; the import preview shows the score before and after, and the login address of both sites when they differ.
* Achievements and quotes; the Classic view hides them.
* HSTS: a second choice, "Cancel the rule", sends max-age=0, so browsers forget the rule on their next HTTPS visit. Turning the setting off alone does not do that.
* When the address for the plugin's e-mails changes, the e-mails also go to the previous address until you confirm the change, and every change is reported.
* On a site with http://, HSTS and the SSL certificate check cannot be turned on, and a setting that is on but does nothing there is shown as not working.
* REST API index: the WordPress mobile app can find the login page again while plugin names stay hidden.
* Locks and "send once" marks are safe with two requests at once.
* While WordPress installs updates, Guard does not change settings or .htaccess, and the repair waits.
* Custom login URL warns when one of 15 other plugins also moves the login page.
* Page caches of 10 cache plugins are cleared when settings change, on pause and on resume.
* Ukrainian and Russian translations of the new texts.

= 0.14.0 =
* E-mail me before the SSL certificate expires: the site reads its own certificate twice a day and e-mails 14, 7, 3 and 1 day before the end, and at once when it has ended, does not cover the site address or is not trusted. No outside service.
* Texts that send you to the hosting now say "your hosting provider".
* Ukrainian and Russian translations of the new texts.

= 0.13.0 =
* E-mail me about unsafe file and folder permissions: wp-config.php, .htaccess, the PHP files in the site root, the main WordPress folders and every plugin and theme folder, with the value to set; changes nothing itself.
* Import in two steps: first the list of what the file turns off, turns on and changes, then the import (WP-CLI: the same list and --dry-run). When the server rules cannot be written, the import says so.
* E-mail alerts: "Also send to" takes up to 5 addresses separated by commas.
* With "Require verified HTTPS for outside servers" on, a redirect to an http:// address is sent as https:// too, with the certificate checked.
* File check: one run at a time, also with two tabs open; "Reinstall this version" works while the plugin is paused and updates its row at once.
* REST API log: only requests to routes that exist are kept; routes closed by hand are marked so.
* Close forgotten copies: a copy with a moved login page is found open too. Block backups: BackWPup and BackUpWordPress folders show in the found list.
* Fixed: a WP-CLI notice about translations loaded too early; the easy login marks on the network admin profile screens.
* The tab line no longer wraps on the Tips and About tabs with long translated names.
* Clearer texts of the login cards; Ukrainian and Russian translations of the new texts.

= 0.12.0 =
* Close forgotten copies of the site: another WordPress in a folder of the site root (old/, dev/, staging/) is listed with its version, date and whether it opens from the internet; ticked copies answer 404.
* Block backups and database dumps: the card lists the backups and dumps found on the disk, biggest first.
* PHP execution is blocked in every folder without code, not only uploads: cache folders, cache plugin settings, upgrade, languages and fonts, each with its own box.
* REST API only for logged-in users, second mode: before you save, the card lists the plugins whose routes will all close; a log of blocked requests (no IP addresses kept) with a "Keep open" button per route.
* File check: "Reinstall this version" puts back a clean copy of a WordPress.org plugin of the same version, the old folder comes back if the new copy fails; a check left halfway goes on by itself.
* The login card is now called "Change the default login address"; save notices start with the plugin icon; clearer undo text for the server rules.
* Ukrainian and Russian translations of the new texts.

= 0.11.0 =
* Check WordPress and plugin files after updates: official checksums from WordPress.org, changed and missing files, extra PHP files, an update stuck halfway; after every update, once a day and by "Check now", with a File check tab and one e-mail per finding.
* Show which outside servers the site contacts: server, plugin, where, how often, how long, and whether the connection was verified HTTPS; an Outgoing requests tab, and a switch that requires verified HTTPS for outside servers.
* Log in with the e-mail address only, and rename easy administrator logins (admin, the site name, the domain) with one button; easy logins are marked on the Users screen and the profile.
* Turn off one user's login without deleting the account: row action on the Users screen, a sortable Login column and a "Turned off" list.
* REST API only for logged-in users: WS Form and Easy Digital Downloads stay open for visitors in the "all" mode.
* Cards next to each other have the same height; warnings and check results use one text size.
* Ukrainian and Russian translations of the new texts.

= 0.10.1 =
* Security headers: the card warns when the home page sends a security header twice (another plugin, the theme or the server sends it too) and names the headers.
* Turn off Application Passwords works with Hostinger Tools too: that plugin switched them back on.
* E-mail alerts: an address with spaces or line breaks inside is refused, also from an imported settings file.
* WP-CLI: wp helloadmin-guard status --format=json prints clean JSON.
* Tested with each of the 100 most popular security plugins: results in COMPATIBILITY.md on GitHub.
* Ukrainian and Russian translations of the new text.

= 0.10.0 =
* Pause instead of turning everything off: a button at the bottom of the Advanced tab, wp helloadmin-guard pause and resume, or define( 'HELLOADMIN_GUARD_PAUSE', true ); in wp-config.php when the admin area cannot be reached. The settings stay; the server rules are removed and written back on Resume. A notice with a Resume button on every admin page, a pause sign in the menu, and an e-mail about who paused it and from which IP address.
* Copy the settings to another site: export to a .json file and import, on the Advanced tab and with WP-CLI. The custom login URL goes into the file only when you tick it; on import you choose the address for that site.
* REST API only for logged-in users: "Close for visitors" closes a route in both modes, also a route a plugin made public (for a hole that has no fix yet). The "Keep open for visitors" field is now "Open for visitors"; both fields explain themselves in short, with Details for the rest.
* WP-CLI: wp helloadmin-guard unlock <ip> lets a locked-out address in at once; --all ends every lockout and the strict mode lock.
* Limit login attempts, strict mode: during the first half of a lock failed logins are no longer counted, so a bot network does not write to the database on every try.
* Ukrainian and Russian translations of the new texts.

= 0.9.3 =
* Administrator, mu-plugins and old plugins alerts: when the stored list was missing (first check, or removed from the database), two visits at the same moment could both send the alert. Now exactly one e-mail goes out.
* Tested with WordPress 7.2.

= 0.9.2 =
* Hide user names: with "Redirect to the blog page" you choose where author pages lead. The plugin offers the posts page from Settings → Reading, pages that look like the blog (by template, address or a Query Loop block) and the home page, or you type another address on this site. Before, a blog made with a page template sent visitors to the home page.
* The Blog page choice shows only while "Redirect to the blog page" is selected.
* Author pages for visitors: the options say which one fits a blog with several authors and with one, and the description explains why the author address matters.
* Ukrainian and Russian translations of the new texts.

= 0.9.1 =
* REST API only for logged-in users, second mode: a public plugin route keeps working when a visitor types it in other letter case (/My-Plugin/v1/...), like in WordPress itself; the browser's OPTIONS check is matched the same way WordPress matches it.
* REST card: a plugin with several namespaces (WooCommerce, Jetpack, LiteSpeed) shows its name once, its other namespaces stand indented below it.
* Hide user names finds accounts whose login is an e-mail address (the author link then looks like namegmail-com).
* Limit login attempts sees Wordfence, Solid Security and Limit Login Attempts Reloaded when they are active for the whole network.
* Hide the WordPress version: the check also finds the version in a generator tag with single quotes, and no longer takes a plugin file version like 7.1.55 for WordPress 7.1.5.
* Less work in wp-admin: the list of inactive plugins is read from the disk only on the plugin screens and when plugins change, not on every page or heartbeat request.

= 0.9.0 =
* "REST API only for logged-in users" (was "Core REST API only for logged-in users") has a second mode. It closes plugin routes for visitors too, except the ones visitors and outside services need: forms, cart and checkout, payment notifications, connected services. The card lists the plugins it found, shows how many of their routes are open, and a tick opens a whole plugin.
* WP-CLI: wp helloadmin-guard enable rest_for_users --mode=core|all.
* Limit login attempts counts right with Redis or another object cache, and the e-mail about an attack from many addresses arrives once.
* Custom login URL: an address that cannot be used is refused on the very first save with one error, and the setting stays off.
* Administrator alert: an e-mail also when the record of administrator e-mails and passwords is deleted from the database. The e-mail names the role clearly for administrators without one (a network Super Admin, or rights given to the account directly).
* The e-mail about changed salts links to Plugins → Must-Use.
* The card view icons stay visible when Elementor is active.

= 0.8.0 =
* The custom login address can now contain dots and underscores (for example my.door). The plugin will not save an address that ends like a file (.php, .html, .zip, images and similar), one that its own server rules would block, or one that matches a real file or folder in the site folder.
* Limit login attempts counts every failed try, also when many come at the same moment.
* E-mail alerts about must-use files, new administrators, administrator accounts and abandoned plugins arrive once, also when several requests notice the same change at the same time.
* When .htaccess cannot be written, the message now says that the file was not changed and that the other settings were saved.
* The settings page opens faster on sites with many must-use files.
* A link to translate the plugin on translate.wordpress.org.
* Hide the REST API index no longer trims the index for code that reads it inside the site. WooCommerce's wp wc commands work again with this setting on.

= 0.7.2 =
* New WP-CLI command: wp helloadmin-guard emergency logs out every user and deletes every application password, for when the admin area cannot be trusted or reached.
* New WordPress salts no longer set off a separate alert for each watched list and for every administrator's password: one e-mail says the salts changed and shows everything the alerts watch now. Alerts that are off stay quiet.
* .htaccess is never written by two requests at the same time (settings, WP-CLI, updates and the automatic repair share one lock).
* A failed site check now says so next to the Check again button instead of quietly doing nothing.
* Deleting the plugin removes all of its options, transients and user settings by name prefix, also from a persistent object cache.
* Nginx rules of "Hide files that show versions" now include a hint for wp-admin/upgrade.php.

= 0.7.1 =
* Links to helloadmin.com in the plugin no longer carry UTM tags.
* Checks of plugin, wp-includes, wp-admin and uploads files use the full URLs WordPress gives for them, so sites with these folders on another path or host are checked correctly.

= 0.7.0 =
* New: Tips tab with steps a plugin cannot take for you, strongest first, each with what it does not protect against; checks the SPF and DMARC records of your domain on request.
* New: "E-mail me about abandoned and closed plugins", from the update data WordPress already gets.
* New: three card views (full description, short description, no description), saved for each admin; cut titles show in full on hover; better layout on phones.
* upgrade.php is closed for visitors who are not logged in also when they send a fake login cookie (a small must-use file while "Hide files that show versions" is on).
* WP-CLI: enable login_url refuses to run without a valid login address (new --slug option), so it can no longer lock everyone out. The web server type comes from admin visits or --server, not from the presence of a .htaccess file, and server rules that could not be written are not reported as enabled.
* The login rule in .htaccess is written only when a login address is saved and never on multisite.
* If writing the server rules failed and the old file could not be put back, the settings whose rules stay in .htaccess now stay on.

= 0.6.1 =
* Faster admin pages: the plugin no longer reads .htaccess on every admin and login page view while nothing changed, and reads its check results, the visitor IP and the must-use file list once per request.
* If writing the server rules breaks the site and the old .htaccess cannot be written back, the plugin now says so and explains what to delete by hand.
* The site check after writing .htaccess stops after 20 seconds in total, so a slow site cannot run into the PHP time limit.
* HSTS is also sent from PHP behind a proxy that ends HTTPS.
* Smaller fixes from an outside code audit.

= 0.6.0 =
* New: "Core REST API only for logged-in users" closes wp/v2 and the other core routes to visitors who are not logged in; forms, shops and other plugin routes stay open.
* New: "Block PHP files of inactive plugins": PHP files of plugins that are off answer 404 when opened by address.
* Hide user names: a list of users whose login shows on the site, with a Fix button (public name, author page address, old comments); author pages can redirect to the blog or answer 404.
* Admin alerts: e-mail when anyone can register with a dangerous role, when an administrator's e-mail or password changes, and when the site e-mail changes.
* File alerts also watch wp-config.php, index.php, .user.ini, php.ini and subfolders of mu-plugins.
* Limit login: strict mode against attacks from many addresses (known browsers and password resets still get in); real visitor IP behind Cloudflare; warnings for proxies that hide the visitor IP.
* Hide the REST API index warns about random-looking REST routes and routes that run code from uploads.
* Fixes: a REST batch call could cause a PHP fatal error with Hide user names on, login page views counted as failed logins during a lockout, a stray "1" next to the menu during the first check, and smaller fixes from two rounds of code review.

= 0.5.2 =
* Security: "E-mail me about new administrators" also reports accounts with administrator rights through another role or rights added to the account itself, not only the Administrator role.
* Security: security headers and HSTS are sent from PHP whenever the server does not send them (mod_headers off, or the rules removed from .htaccess).
* Security: the plugin rewrites its .htaccess block when rules in it were removed or edited, not only when rules of settings that are off are there.
* "No PHP in the uploads folder" also closes files with a second extension (shell.php.jpg).
* "Block hidden files" also closes Thumbs.db, desktop.ini and __MACOSX folders left by Windows and macOS.
* More log, backup and dump names closed: error_log.1, php_errorlog, phpinfo.php in any folder, .sql.bz2, .sql.xz, .dump, Akeeba .jpa, WPvivid and older BackWPup folders.
* Hide user names: oEmbed no longer gives the author name, and comments lose the comment-author-<name> class.
* XML-RPC turned off: the request is refused earlier, before other plugins see it.
* Smaller fixes: the deactivation e-mail goes to the extra address of every e-mail setting, the "If hacked" button is for super admins only on multisite, a warning on the Limit login card when the site sees Cloudflare addresses instead of visitors, leftover check folders are removed, wp-config rule no longer catches post addresses like /wp-config-tips.

= 0.5.1 =
* Security: "Hide user names" now also closes the REST API user list when the address is typed in another letter case (/wp-json/wp/v2/Users). The status check tests this too.
* The http to https redirect works only for the site's own address and its www version.
* The check that the site still opens after a .htaccess change follows redirects only within the site.
* Deleting the plugin also removes its .htaccess block, if one was left behind.

= 0.5.0 =
* Security: the custom login address no longer leaks to visitors through /wp-signup.php, /wp-register.php or "Log in" links. If you use it, change the address after updating.
* Security: the e-mail settings notice when their lists are changed or removed straight in the database.
* An e-mail when the plugin is deactivated, if one of the e-mail settings is on.
* New: e-mail about new administrators, also ones written straight into the database or hidden from the Users screen.
* New: e-mail about new and changed must-use plugins and drop-ins, with warnings for files whose names start with a dot and for encoded code.
* New "If hacked" tab: log out everyone else and delete all application passwords with one button, plus a short checklist.
* XML-RPC: turn it off, or keep it for Jetpack and apps without pingbacks.
* The plugin keeps .htaccess in line with its settings after the site or the file was copied to another server. New command: wp helloadmin-guard sync.
* The number of open gaps stays right when settings change outside the settings page. E-mail settings that are off are not counted as gaps.
* New icon: three gears in the head.

= 0.4.2 =
* Limit login attempts also counts and locks REST API and XML-RPC logins with application passwords.
* Nginx rules work when WordPress lives in a subfolder; the .htaccess rule for core files works when WordPress has its own folder.
* If .htaccess cannot be written, settings whose rules are still in the file stay on, so the switches always match the file (settings page and WP-CLI).
* The login URL setting changes only links to this site's wp-login.php, not other links that mention it.
* Translations come from translate.wordpress.org instead of the plugin folder.

= 0.4.1 =
* When a gap is closed by something the plugin cannot name, the card also mentions the theme.
* readme: FAQ on deactivation and Nginx, screenshots list.

= 0.4.0 =
* Security headers: choose what your site uses (quick payment buttons, visitor location, camera and microphone); Permissions-Policy turns off the rest, plus motion sensors and USB. Known plugins tick their box for you.
* New server rules: redirect http:// to https://, refuse TRACE and TRACK.
* A redirect loop after writing .htaccess counts as a broken site: the old file is put back.
* After an update the plugin rewrites its .htaccess block once.

= 0.3.0 =
* Checks every gap from outside and shows on each card whether it is closed by this plugin, by another plugin or the server, or still open.
* Number of open gaps in the admin menu and in Site Health.
* Limit login attempts. Hide the REST API index. WP-CLI commands.
* General settings also write their server rules into .htaccess.
* The login form no longer tells which part of a login was wrong.
* Clearer card texts: what stops working and when. "Settings saved" message after a save.

= 0.2.1 =
* Every card on the Advanced tab links to its own section of a new article about server rules.
* About tab: shorter text about the author.

= 0.2.0 =
* Advanced tab with server rules in .htaccess: hidden files, backups, PHP in uploads, logs, folder listings, internal folders, files that show versions, developer files. Copy of the file before each change, automatic rollback on a server error.
* HTTPS only (HSTS) as its own setting.
* Settings ordered by risk, with a risk label on every card.
* Welcome message on the settings page that folds into one line.
* Hide the WordPress version also removes the X-Powered-By header.

= 0.1.0 =
* First public version: custom login URL, Application Passwords off, hide user names, hide the WordPress version, XML-RPC off, file editor off, security headers.
* Ukrainian and Russian translations.
