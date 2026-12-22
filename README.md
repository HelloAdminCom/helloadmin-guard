# HelloAdmin Guard

WordPress security hardening without upsells. Every setting explains what it does, what may break and how to undo it.

**Free on WordPress.org:** [wordpress.org/plugins/helloadmin-guard](https://wordpress.org/plugins/helloadmin-guard/) · [changelog](CHANGELOG.md)

## Why another security plugin

Most hardening plugins give you a list of switches and leave you to guess what each one breaks. Here every setting comes with three short answers next to the toggle:

- **What it does**
- **What may break**
- **How to undo it**, including when you can't reach wp-admin

Everything is off until you turn it on. No paid version, no locked features, no ads, no external requests except WordPress.org file checksums (only while the file check is on) and a DNS check of your own domain that you start on the Tips tab.

## Settings

| Tab | Settings, from the biggest risk down |
| --- | --- |
| General | Turn off or limit XML-RPC · Turn off the file editor · Limit login attempts · Log in with the e-mail address only (+ rename easy logins) · Change the default login address · Hide user names · Check WordPress and plugin files after updates · Show which outside servers the site contacts · E-mail me about new administrators · E-mail me about changed must-use plugins and site files · E-mail me about abandoned and closed plugins · E-mail me about unsafe file and folder permissions · E-mail me before the SSL certificate expires · Turn off Application Passwords · Security headers · Hide the REST API index · REST API only for logged-in users · Hide the WordPress version |
| Advanced (server rules) | Block hidden files (.git, .env) · Block backups and database dumps · Block PHP execution outside code folders · Close forgotten copies of the site · Block logs and diagnostic pages · Turn off folder listings · Redirect http:// to https:// · HTTPS only (HSTS) · Close internal WordPress folders · Hide files that show versions · Block developer and build files · Block PHP files of inactive plugins · Refuse TRACE and TRACK requests |
| Users screen | Turn off one user's login without deleting the account · easy logins marked, Rename on the profile |
| Tips | Steps a plugin cannot take for you (two-factor login, backups, one hosting user per site, SPF and DMARC, DISALLOW_FILE_MODS and more), strongest first, each with what it does not protect against |
| Advanced (tools) | Copy the settings to another site (export / import JSON, with a preview of the changes) · Something broke? Pause the plugin (settings kept, Resume brings everything back) |
| If hacked | Log out everyone else and delete all application passwords with one button (or `wp helloadmin-guard emergency`), plus a short checklist |

Tested together with each of the 100 most popular security plugins: see [COMPATIBILITY.md](COMPATIBILITY.md).

Server rules are written to `.htaccess` on Apache and LiteSpeed. On Nginx the plugin shows the same rules to copy into the server block.

WP-CLI: `wp helloadmin-guard status | check | enable | disable | sync | emergency | unlock | pause | resume | export | import`. `enable login_url --slug=<address>` sets the login address; `--server=apache|nginx` tells the plugin the web server when the admin area was never opened on that site; `unlock <ip>` (or `--all`) ends a login lockout; `export --with-login` / `import <file> --slug=<address>` copy the settings between sites.

Languages: English, Ukrainian, Russian.

## Requirements

- WordPress 6.5 or newer
- PHP 7.4 or newer

## Install

In WordPress: **Plugins → Add New Plugin**, search for **HelloAdmin Guard**, then **Install Now** and **Activate**. Or with WP-CLI:

```sh
wp plugin install helloadmin-guard --activate
```

Then open **HelloAdmin Guard** in the admin menu (below Settings). Updates come from WordPress.org like for any other plugin.

From source (for development):

```sh
cd wp-content/plugins
git clone https://github.com/HelloAdminCom/helloadmin-guard.git
```

## If something breaks

Pause the plugin: the button at the bottom of the Advanced tab, `wp helloadmin-guard pause`, or this line in `wp-config.php` when the admin area cannot be reached:

```php
define( 'HELLOADMIN_GUARD_PAUSE', true );
```

The settings stay; remove the line (or press Resume) to turn everything back on. Last resort: rename `wp-content/plugins/helloadmin-guard` over FTP or SSH, and delete the block between `# BEGIN HelloAdmin Guard` and `# END HelloAdmin Guard` in `.htaccess`.

## Development

```sh
composer install
composer lint      # PHPCS: WordPress Coding Standards + PHP 7.4+ compatibility
composer analyse   # PHPStan
composer taint     # Psalm taint analysis: request data reaching dangerous sinks
composer check     # all three
```

## Author

Made by [HelloAdmin](https://helloadmin.com/), a WordPress and WooCommerce developer. Articles behind most of the settings are on [helloadmin.com/category/security](https://helloadmin.com/category/security/).

## License

GPL-2.0-or-later, see [LICENSE](LICENSE).
