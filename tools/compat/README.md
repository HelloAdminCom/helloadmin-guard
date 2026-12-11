# Compatibility lab: HelloAdmin Guard + the top 25 security plugins

Permanent test site ~/Sites/hag-compat (WP 7.2, PHP 8.3, Apache/FPM, MariaDB 11.8; admin password in .admin-password).
Clean state = DB snapshot `base-wp72-25plugins` + files ~/Sites/_hag-compat-pristine (rsync back before every run).
Runner: `bash run.sh <slug|none> [results.csv]` (Guard with every card on + ONE other plugin with its defaults).

## New release
1. Install the new zip in hag-compat (`ddev wp plugin install <zip> --force`), keep it inactive.
2. `ddev snapshot --name base-wp72-25plugins` (overwrite) and `rsync -a --delete --exclude=.ddev ~/Sites/hag-compat/ ~/Sites/_hag-compat-pristine/`.
3. Run `none` + all 25 (loop in PLUGIN.md 11.12), compare with the last results.csv.

## Results 11.12.2026 (Guard 0.10.0)
Baseline (Guard alone): home 200, wp-login.php 404, custom login 200, real login 302 -> dashboard 200, REST users 401, XML-RPC 403, readme 404, one HSTS / XFO / nosniff, pause and resume give back the same .htaccess, no PHP fatals or warnings.

Same as the baseline (17): Wordfence, Really Simple Security, WPS Hide Login, Loginizer, Limit Login Attempts Reloaded, Sucuri, Simple History, Two Factor, Patchstack, Disable XML-RPC, Admin and Site Enhancements, WP 2FA, NinjaFirewall, Login Lockdown, Jetpack Protect, Block Bad Queries, Defender, WP Hide.

Differences, checked by hand:
- All-In-One Security, WP Activity Log, CleanTalk, MalCare: the first visit to /wp-admin/ after login redirects to the plugin's own setup page (aiowpsec, wsal-auditlog, cleantalk signup wizard, malcare). Login works; not a conflict. Runner now records "200(wizard:<page>)".
- All-In-One Security: after pause + resume .htaccess differs only by 2 blank lines AIOS put at the top. Rules identical. Runner now records "ok(blank-lines)".
- Headers Security Advanced & HSTS WP: HSTS, X-Frame-Options, X-Content-Type-Options sent twice (both plugins send them). SG Security: X-Content-Type-Options twice. -> Guard 0.10.1 warns on the Security headers card when a header comes twice (f56eb04).
- Solid Security (better-wp-security): readme.html answers 403 (its own rule, before ours) instead of 404. Fine.

Found in Guard by the lab: `wp helloadmin-guard status --format=json` printed the summary line glued to the JSON (and before it when a plugin buffers output, WP Hide) -> fixed in 0.10.1 (585b396).
Runner lessons: results file must live outside the site (reset wipes it); zsh does not split an unquoted variable into words (run the runner with bash).
