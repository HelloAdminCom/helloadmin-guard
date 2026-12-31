<?php
/**
 * Reference articles of the Info tab: how each attack works and what stops it.
 *
 * @package HelloAdmin\Guard
 */

namespace HelloAdmin\Guard;

defined( 'ABSPATH' ) || exit;

/**
 * One short article per setting. The texts are only here, the settings themselves are on the Status tab.
 */
class Articles {

	/**
	 * Settings about something other than an attack: the link to the article says so.
	 */
	const NO_ATTACK = array( 'old_plugins', 'ssl_expiry', 'file_permissions', 'outgoing' );

	/**
	 * Address of an article.
	 *
	 * @param string $id Setting id.
	 * @return string
	 */
	public static function url( $id ) {
		return Admin_Page::url( 'info' ) . '#hag-' . str_replace( '_', '-', $id ) . '-card';
	}

	/**
	 * Text of the link to an article.
	 *
	 * @param string $id Setting id.
	 * @return string
	 */
	public static function link_text( $id ) {
		return in_array( $id, self::NO_ATTACK, true ) ? __( 'Why it matters →', 'helloadmin-guard' ) : __( 'How this attack works →', 'helloadmin-guard' );
	}

	/**
	 * Article of a setting.
	 *
	 * @param string   $id       Setting id.
	 * @param Settings $settings Stored settings.
	 * @return array{name: string, lead: string, steps: array<int, array{0: string, 1: string}>, signs: string, stops: string, limit: string, how?: array{title: string, parts: array<int, array{0: string, 1: string, 2?: array<int, array{0: string, 1: string}>}>}}|null
	 */
	public static function get( $id, Settings $settings ) {
		switch ( $id ) {
			case 'limit_login':
				$attempts = max( 1, (int) $settings->field( $id, 'attempts', '5' ) );
				$minutes  = max( 1, (int) $settings->field( $id, 'minutes', '15' ) );
				return array(
					'name'  => __( 'Password guessing (brute force)', 'helloadmin-guard' ),
					'lead'  => __( 'A bot tries one password after another until one fits. It does not choose your site: it goes through every WordPress site it finds.', 'helloadmin-guard' ),
					'steps' => array(
						array( __( 'Finds the door', 'helloadmin-guard' ), __( 'The login page of WordPress is always at /wp-login.php, and XML-RPC takes passwords too.', 'helloadmin-guard' ) ),
						array( __( 'Finds out the login', 'helloadmin-guard' ), __( 'The REST API and the author pages show user names. If they are closed, the bot tries admin and the site name.', 'helloadmin-guard' ) ),
						array( __( 'Goes through passwords', 'helloadmin-guard' ), __( 'First the most common ones, then passwords leaked from other sites. The bot works day and night, without a person.', 'helloadmin-guard' ) ),
						array( __( 'Gets in', 'helloadmin-guard' ), __( 'One password fits, and the bot has your rights. It usually adds its own administrator or a plugin with a back door, so it can return after you change the password.', 'helloadmin-guard' ) ),
					),
					'signs' => __( 'Many failed logins on the Monitoring tab and a site that slows down: the server checks every password the bot sends.', 'helloadmin-guard' ),
					/* translators: 1: attempts, 2: minutes, 3: tries a day. */
					'stops' => sprintf( __( 'This setting. With your values (attempts: %1$d, lockout in minutes: %2$d) one address gets about %3$s tries a day at most. Without a limit, only the speed of the server holds the bot back.', 'helloadmin-guard' ), $attempts, $minutes, number_format_i18n( (int) round( $attempts * 1440 / $minutes ) ) ),
					'limit' => __( 'A password that has already leaked and fits at the first try. Two-factor login helps against that: see the Tips tab.', 'helloadmin-guard' ),
					'how'   => array(
						'title' => __( 'How the protection against password guessing works', 'helloadmin-guard' ),
						'parts' => array(
							array( __( 'Basic protection by IP', 'helloadmin-guard' ), __( 'After several failed login attempts from one address the server refuses any login request from it for a while, even with the right password. It covers the standard login form, XML-RPC and the REST API. A successful login resets the counter of attempts.', 'helloadmin-guard' ) ),
							array(
								__( 'Strict mode against botnets', 'helloadmin-guard' ),
								__( 'The usual limit by IP is not enough when an attack comes from thousands of different addresses, 1–2 attempts from each. Strict mode adds up failed logins from all sources at once:', 'helloadmin-guard' ),
								array(
									array( __( 'New devices are locked out:', 'helloadmin-guard' ), __( 'above the threshold, logging in from unknown browsers is closed for a while.', 'helloadmin-guard' ) ),
									array( __( 'No trouble for the owners:', 'helloadmin-guard' ), __( 'browsers that have logged in to the site before are recognised by a signed cookie and keep working. From a new device you can get in through the "Lost your password?" form: the reset makes that browser trusted.', 'helloadmin-guard' ) ),
									array( __( 'Message:', 'helloadmin-guard' ), __( 'when a mass attack is found, an e-mail goes to the administrator (the address in Settings → General).', 'helloadmin-guard' ) ),
								),
							),
						),
					),
				);
			case 'risky_logins':
				return array(
					'name'  => __( 'Guessing with ready-made logins', 'helloadmin-guard' ),
					'lead'  => __( 'To log in, a bot needs a login and a password. When the login is admin or the name of the site, half of the work is done for it.', 'helloadmin-guard' ),
					'steps' => array(
						array( __( 'Takes a list of logins', 'helloadmin-guard' ), __( 'admin, administrator, test, the domain and the site name: they fit so often that bots start with them.', 'helloadmin-guard' ) ),
						array( __( 'Tries leaked passwords', 'helloadmin-guard' ), __( 'The same login is looked up in lists of passwords stolen from other sites.', 'helloadmin-guard' ) ),
						array( __( 'Comes back later', 'helloadmin-guard' ), __( 'A known login stays on the list of the botnet: next month it is tried with new passwords.', 'helloadmin-guard' ) ),
					),
					'signs' => __( 'Failed logins with the names admin or your domain on the Monitoring tab.', 'helloadmin-guard' ),
					'stops' => __( 'Login with the e-mail address only: the guessed login no longer works at all. Or a new login for the users in the list.', 'helloadmin-guard' ),
					'limit' => __( 'If the e-mail address is printed on the Contacts page, it is known too. A long password that is used only here is still needed.', 'helloadmin-guard' ),
				);
			case 'login_url':
				return array(
					'name'  => __( 'Hunting for the login page', 'helloadmin-guard' ),
					'lead'  => __( 'The login page of every WordPress site has the same address. Bots do not look for it, they go straight there.', 'helloadmin-guard' ),
					'steps' => array(
						array( __( 'Knocks', 'helloadmin-guard' ), __( 'The bot opens /wp-login.php. If the form is there, the site goes on the list.', 'helloadmin-guard' ) ),
						array( __( 'Sends passwords', 'helloadmin-guard' ), __( 'Thousands of requests a day go to this one address, and the server answers each of them.', 'helloadmin-guard' ) ),
						array( __( 'Moves on or gets in', 'helloadmin-guard' ), __( 'If the address answers 404, most bots cross the site off. If not, they keep guessing.', 'helloadmin-guard' ) ),
					),
					'signs' => __( 'Many requests to /wp-login.php in the server log.', 'helloadmin-guard' ),
					'stops' => __( 'Your own login address: bots get a 404 page. The server also has less work.', 'helloadmin-guard' ),
					'limit' => __( 'Someone who aims at your site in particular: the address can be found out or overheard. It hides the door but does not replace the lock.', 'helloadmin-guard' ),
				);
			case 'user_enumeration':
				return array(
					'name'  => __( 'Collecting user names', 'helloadmin-guard' ),
					'lead'  => __( 'WordPress itself tells visitors the names of the authors, and the name is often the login. A bot collects them in a few requests.', 'helloadmin-guard' ),
					'steps' => array(
						array( __( 'Asks by number', 'helloadmin-guard' ), __( 'The address /?author=1 leads to a page like /author/anna/. Then comes author=2, author=3 and so on.', 'helloadmin-guard' ) ),
						array( __( 'Reads the list', 'helloadmin-guard' ), __( '/wp-json/wp/v2/users gives all authors at once, without logging in.', 'helloadmin-guard' ) ),
						array( __( 'Checks the answer', 'helloadmin-guard' ), __( 'The login form says whether the name or the password is wrong, so every name can be checked.', 'helloadmin-guard' ) ),
						array( __( 'Goes to guess', 'helloadmin-guard' ), __( 'Now only the password is left.', 'helloadmin-guard' ) ),
					),
					'signs' => __( 'Requests with ?author= in the server log, one number after another.', 'helloadmin-guard' ),
					'stops' => __( 'This setting closes all these places and makes the login form give one answer to both mistakes.', 'helloadmin-guard' ),
					'limit' => __( 'A public name that equals the login shows under every post. The list with the Fix button in this setting changes that.', 'helloadmin-guard' ),
				);
			case 'admin_alert':
				return array(
					'name'  => __( 'A hidden administrator', 'helloadmin-guard' ),
					'lead'  => __( 'The first thing done after a break-in is an own administrator account. The owner changes the password, and the stranger still gets in.', 'helloadmin-guard' ),
					'steps' => array(
						array( __( 'Gets in once', 'helloadmin-guard' ), __( 'Through a guessed password or a hole in a plugin. One known attack turns on "Anyone can register" with the Administrator role for new users, then simply registers.', 'helloadmin-guard' ) ),
						array( __( 'Adds an account', 'helloadmin-guard' ), __( 'With a random name like a3f9c2, or with one that looks like part of the system: wp_support, backup.', 'helloadmin-guard' ) ),
						array( __( 'Hides it', 'helloadmin-guard' ), __( 'Malware can remove the account from the Users screen, or write it straight into the database.', 'helloadmin-guard' ) ),
						array( __( 'Comes back any time', 'helloadmin-guard' ), __( 'Even after an update and a clean-up of the files.', 'helloadmin-guard' ) ),
					),
					'signs' => __( 'An administrator nobody on the team knows. A letter about a changed e-mail address you did not change.', 'helloadmin-guard' ),
					'stops' => __( 'The letter is sent as soon as the plugin notices the change, so there are hours and not months to react. Hidden accounts are found too: the plugin compares the database itself.', 'helloadmin-guard' ),
					'limit' => __( 'The break-in itself: this is an alarm, not a lock. The hole still has to be found, see the If hacked tab.', 'helloadmin-guard' ),
				);
			case 'disable_xmlrpc':
				return array(
					'name'  => __( 'The second door: XML-RPC', 'helloadmin-guard' ),
					'lead'  => __( 'The file xmlrpc.php takes the same login and password as the login page, but has no captcha, and two-factor login does not always cover it.', 'helloadmin-guard' ),
					'steps' => array(
						array( __( 'Finds the file', 'helloadmin-guard' ), __( 'It lies in the root of every WordPress site and is on by default.', 'helloadmin-guard' ) ),
						array( __( 'Guesses passwords past the login page', 'helloadmin-guard' ), __( 'A hidden login address does not help here: the request goes to another file.', 'helloadmin-guard' ) ),
						array( __( 'Uses the site against others', 'helloadmin-guard' ), __( 'A pingback makes your site open somebody else\'s address. In 2014 one attack was sent through more than 162,000 WordPress sites this way.', 'helloadmin-guard' ) ),
					),
					'signs' => __( 'Many POST requests to /xmlrpc.php in the server log.', 'helloadmin-guard' ),
					'stops' => __( 'This setting closes the file or, if Jetpack needs it, removes only the pingbacks.', 'helloadmin-guard' ),
					'limit' => __( 'Guessing on the login page itself. Limit login attempts works for both doors.', 'helloadmin-guard' ),
				);
			case 'disable_app_passwords':
				return array(
					'name'  => __( 'Login past the two-factor code', 'helloadmin-guard' ),
					'lead'  => __( 'An application password is a second password of the same user. It opens the REST API without the login page and without a two-factor code.', 'helloadmin-guard' ),
					'steps' => array(
						array( __( 'Asks for permission', 'helloadmin-guard' ), __( 'A letter has a link to your own site: "Allow the app to connect". The page is real, and the domain is yours.', 'helloadmin-guard' ) ),
						array( __( 'Gets a password', 'helloadmin-guard' ), __( 'One click, and WordPress makes a new password and hands it to the address in the link.', 'helloadmin-guard' ) ),
						array( __( 'Works quietly', 'helloadmin-guard' ), __( 'Through the API it can add users, posts and plugins. This password stays valid even after you change the main one.', 'helloadmin-guard' ) ),
					),
					'signs' => __( 'An application you do not know in Users → Profile → Application Passwords.', 'helloadmin-guard' ),
					'stops' => __( 'This setting: there is nothing to allow and nothing to log in with. Existing passwords stop working too.', 'helloadmin-guard' ),
					'limit' => __( 'Theft of the main password or of the login cookie.', 'helloadmin-guard' ),
				);
			case 'hide_rest_index':
				return array(
					'name'  => __( 'A list of your plugins in one request', 'helloadmin-guard' ),
					'lead'  => __( 'The page /wp-json/ lists the sections of the API. Almost every plugin has its own section with its own name.', 'helloadmin-guard' ),
					'steps' => array(
						array( __( 'Reads the index', 'helloadmin-guard' ), __( 'One request shows yoast/v1, wc/v3, contact-form-7/v1 and the rest.', 'helloadmin-guard' ) ),
						array( __( 'Compares with known holes', 'helloadmin-guard' ), __( 'Lists of vulnerable plugins are public. The bot only has to find the same name.', 'helloadmin-guard' ) ),
						array( __( 'Attacks on target', 'helloadmin-guard' ), __( 'Instead of hundreds of blind requests, one that fits.', 'helloadmin-guard' ) ),
					),
					'signs' => __( 'Requests to /wp-json/ from addresses that opened no other page.', 'helloadmin-guard' ),
					'stops' => __( 'This setting hides the list from visitors who are not logged in. The API itself keeps working.', 'helloadmin-guard' ),
					'limit' => __( 'Plugin names are also visible in the links of the page source. Updates protect better than hiding.', 'helloadmin-guard' ),
				);
			case 'rest_for_users':
				return array(
					'name'  => __( 'Reading the site through the API', 'helloadmin-guard' ),
					'lead'  => __( 'The REST API gives posts, pages and files to anyone, page by page, in a form that is easy for a program to read.', 'helloadmin-guard' ),
					'steps' => array(
						array( __( 'Copies everything', 'helloadmin-guard' ), __( '/wp-json/wp/v2/posts gives the full texts, 100 at a time. A copy of the blog takes a minute.', 'helloadmin-guard' ) ),
						array( __( 'Finds files without links', 'helloadmin-guard' ), __( '/wp-json/wp/v2/media lists all uploads: price lists, drafts and documents that no page links to.', 'helloadmin-guard' ) ),
						array( __( 'Waits for a bug', 'helloadmin-guard' ), __( 'In 2017 a bug in the posts route let anyone rewrite posts in WordPress 4.7.0 and 4.7.1. More than a million pages were defaced.', 'helloadmin-guard' ) ),
					),
					'signs' => __( 'Many requests to /wp-json/wp/v2/ with page=1, page=2, page=3 in the server log.', 'helloadmin-guard' ),
					'stops' => __( 'This setting: a visitor without a login gets a refusal instead of the data.', 'helloadmin-guard' ),
					'limit' => __( 'In the first mode the routes of plugins stay open, with their own holes. Published pages can still be copied from the site itself.', 'helloadmin-guard' ),
				);
			case 'block_hidden_files':
				return array(
					'name'  => __( 'Reading .env and .git', 'helloadmin-guard' ),
					'lead'  => __( 'Files whose names start with a dot are not visible in most programs, so people forget them on the server. Bots remember.', 'helloadmin-guard' ),
					'steps' => array(
						array( __( 'Checks two addresses', 'helloadmin-guard' ), __( '/.env and /.git/config. This takes a second per site.', 'helloadmin-guard' ) ),
						array( __( 'Downloads the code', 'helloadmin-guard' ), __( 'From an open .git folder the whole project is put together again, with all old versions.', 'helloadmin-guard' ) ),
						array( __( 'Finds the keys', 'helloadmin-guard' ), __( 'Database passwords, keys of payment systems and mail services, sometimes deleted from the code long ago but still in its history.', 'helloadmin-guard' ) ),
					),
					'signs' => __( 'Requests to /.env and /.git/config in the server log. They come to every site.', 'helloadmin-guard' ),
					'stops' => __( 'This setting: the server answers 404 for every name that starts with a dot.', 'helloadmin-guard' ),
					'limit' => __( 'If the files were open before, count the keys in them as stolen and change them.', 'helloadmin-guard' ),
				);
			case 'block_backups':
				return array(
					'name'  => __( 'Downloading a forgotten backup', 'helloadmin-guard' ),
					'lead'  => __( 'A backup holds everything: the code, the database, the orders and the password hashes. No break-in is needed, only the right address.', 'helloadmin-guard' ),
					'steps' => array(
						array( __( 'Guesses the name', 'helloadmin-guard' ), __( 'backup.zip, site.sql, your-domain.zip, wp-config.php.bak: the list is a few hundred names long.', 'helloadmin-guard' ) ),
						array( __( 'Downloads the file', 'helloadmin-guard' ), __( 'The server gives it like any picture.', 'helloadmin-guard' ) ),
						array( __( 'Works at home', 'helloadmin-guard' ), __( 'The database password is in wp-config.php, and the hashes can be guessed on its own computer: no limit of login attempts applies there.', 'helloadmin-guard' ) ),
					),
					'signs' => __( 'Requests to .zip and .sql files that you never had. The list in this setting shows the ones you do have.', 'helloadmin-guard' ),
					'stops' => __( 'This setting closes such files from the browser. Better still, move them out of the site folder.', 'helloadmin-guard' ),
					'limit' => __( 'Archives in the uploads folder stay open, because people download files from there.', 'helloadmin-guard' ),
				);
			case 'forgotten_copies':
				return array(
					'name'  => __( 'A way in through an old copy', 'helloadmin-guard' ),
					'lead'  => __( 'The main site is updated, but an old copy in /old/ is not. It lies on the same hosting, next to the main one.', 'helloadmin-guard' ),
					'steps' => array(
						array( __( 'Finds the copy', 'helloadmin-guard' ), __( '/old/, /dev/, /test/, /backup/, /new/: a few usual names.', 'helloadmin-guard' ) ),
						array( __( 'Uses an old hole', 'helloadmin-guard' ), __( 'Plugins there have not been updated for years, so a known hole is easy to find.', 'helloadmin-guard' ) ),
						array( __( 'Moves to the main site', 'helloadmin-guard' ), __( 'Both sites usually belong to the same hosting user, so code from one can change the files of the other.', 'helloadmin-guard' ) ),
					),
					'signs' => __( 'The main site is cleaned after a break-in, and the malware is back in a day or two.', 'helloadmin-guard' ),
					'stops' => __( 'This setting finds the copies and closes the ones you tick. Then delete the folders you do not need.', 'helloadmin-guard' ),
					'limit' => __( 'Copies on a subdomain or in a neighbouring folder of the hosting: the plugin does not see them. Look through the hosting yourself.', 'helloadmin-guard' ),
				);
			case 'block_logs':
				return array(
					'name'  => __( 'Clues from logs', 'helloadmin-guard' ),
					'lead'  => __( 'A log tells about the errors of the site in detail. For the owner it is a tool, for a stranger it is a map of the server.', 'helloadmin-guard' ),
					'steps' => array(
						array( __( 'Opens the log', 'helloadmin-guard' ), __( '/wp-content/debug.log and /error_log have the same address on every site.', 'helloadmin-guard' ) ),
						array( __( 'Reads the details', 'helloadmin-guard' ), __( 'Full paths, the name of the hosting user, plugins with errors, sometimes e-mail addresses and keys.', 'helloadmin-guard' ) ),
						array( __( 'Picks a tool', 'helloadmin-guard' ), __( 'phpinfo.php shows the PHP version and all modules, so the right hole does not have to be guessed.', 'helloadmin-guard' ) ),
					),
					'signs' => __( 'A debug.log of many megabytes in wp-content that nobody has looked into.', 'helloadmin-guard' ),
					'stops' => __( 'This setting: logs and test pages do not open in the browser, but logging goes on.', 'helloadmin-guard' ),
					'limit' => __( 'Errors printed right on the page. On a live site WP_DEBUG_DISPLAY has to be off.', 'helloadmin-guard' ),
				);
			case 'disable_listing':
				return array(
					'name'  => __( 'Walking through open folders', 'helloadmin-guard' ),
					'lead'  => __( 'If a folder has no index file, the server may show a list of everything in it, like a file manager open to everyone.', 'helloadmin-guard' ),
					'steps' => array(
						array( __( 'Opens a folder', 'helloadmin-guard' ), __( '/wp-content/uploads/2026/12/ instead of a picture address.', 'helloadmin-guard' ) ),
						array( __( 'Looks through the list', 'helloadmin-guard' ), __( 'Names, dates and sizes: contracts, invoices, scans, exports of orders.', 'helloadmin-guard' ) ),
						array( __( 'Downloads everything', 'helloadmin-guard' ), __( 'Search engines go through such lists too, and the files end up in search results.', 'helloadmin-guard' ) ),
					),
					'signs' => __( 'Open the uploads folder of the site in a private window: you should not see a list with the words "Index of".', 'helloadmin-guard' ),
					'stops' => __( 'This setting: instead of the list the server answers 403.', 'helloadmin-guard' ),
					'limit' => __( 'A file whose exact address is known still opens. Private documents do not belong in uploads.', 'helloadmin-guard' ),
				);
			case 'block_dev_files':
				return array(
					'name'  => __( 'Developer files as a checklist', 'helloadmin-guard' ),
					'lead'  => __( 'composer.lock and package-lock.json list every library of the site with its exact version. The site does not need them in the browser.', 'helloadmin-guard' ),
					'steps' => array(
						array( __( 'Reads the versions', 'helloadmin-guard' ), __( 'One file instead of guessing.', 'helloadmin-guard' ) ),
						array( __( 'Looks for a match', 'helloadmin-guard' ), __( 'The list goes through a public database of vulnerabilities, automatically.', 'helloadmin-guard' ) ),
						array( __( 'Learns about the server', 'helloadmin-guard' ), __( 'Dockerfile, docker-compose.yml and deploy.php describe how the site is put together and where it is deployed from.', 'helloadmin-guard' ) ),
					),
					'signs' => __( '/composer.json opens in the browser on your site.', 'helloadmin-guard' ),
					'stops' => __( 'This setting: the server answers 404 for such files.', 'helloadmin-guard' ),
					'limit' => __( 'The old libraries themselves: they still have to be updated.', 'helloadmin-guard' ),
				);
			case 'block_core_internals':
				return array(
					'name'  => __( 'Errors that give away paths', 'helloadmin-guard' ),
					'lead'  => __( 'Some WordPress files are only parts of others. Opened on their own, they fail and may print an error with the full server path.', 'helloadmin-guard' ),
					'steps' => array(
						array( __( 'Opens an inner file', 'helloadmin-guard' ), __( 'For example, one of the files of wp-includes.', 'helloadmin-guard' ) ),
						array( __( 'Reads the error', 'helloadmin-guard' ), __( '/home/anna/public_html/… holds the path and the name of the hosting user.', 'helloadmin-guard' ) ),
						array( __( 'Uses it further', 'helloadmin-guard' ), __( 'The name is tried for FTP and the hosting panel, and the path is needed for other attacks.', 'helloadmin-guard' ) ),
					),
					'signs' => __( 'Lines with "Fatal error" in the log that name files from wp-includes.', 'helloadmin-guard' ),
					'stops' => __( 'This setting: inner files answer 404, and WordPress keeps using them from inside.', 'helloadmin-guard' ),
					'limit' => __( 'Errors of plugins and themes. They are hidden by display_errors = off in the PHP settings.', 'helloadmin-guard' ),
				);
			case 'disable_file_editor':
				return array(
					'name'  => __( 'Malicious code through the admin area', 'helloadmin-guard' ),
					'lead'  => __( 'WordPress has an editor for plugin and theme code. With a stolen admin password it is the shortest way to run any code on the server.', 'helloadmin-guard' ),
					'steps' => array(
						array( __( 'Gets into the admin area', 'helloadmin-guard' ), __( 'With a guessed password or a stolen login cookie.', 'helloadmin-guard' ) ),
						array( __( 'Opens the editor', 'helloadmin-guard' ), __( 'Appearance → Theme File Editor, then functions.php.', 'helloadmin-guard' ) ),
						array( __( 'Adds a few lines', 'helloadmin-guard' ), __( 'The site looks the same, but the code now sends visitors to other sites or waits for commands.', 'helloadmin-guard' ) ),
					),
					'signs' => __( 'Changes in functions.php that nobody made.', 'helloadmin-guard' ),
					'stops' => __( 'This setting removes both editors. The code is then changed only over SFTP, SSH or Git.', 'helloadmin-guard' ),
					'limit' => __( 'An administrator can still install a plugin from a zip file. So the account itself has to be guarded: two-factor login and an alert about new administrators.', 'helloadmin-guard' ),
				);
			case 'no_php_in_uploads':
				return array(
					'name'  => __( 'A program instead of a picture', 'helloadmin-guard' ),
					'lead'  => __( 'Many plugins let visitors upload files. If a plugin checks them badly, a PHP file gets in with the pictures, and the server runs it.', 'helloadmin-guard' ),
					'steps' => array(
						array( __( 'Finds a form', 'helloadmin-guard' ), __( 'An avatar, a CV, a photo for a review: any upload field.', 'helloadmin-guard' ) ),
						array( __( 'Uploads shell.php', 'helloadmin-guard' ), __( 'Or shell.php.jpg, so that it looks like a picture.', 'helloadmin-guard' ) ),
						array( __( 'Opens it in the browser', 'helloadmin-guard' ), __( 'The code runs with the rights of the site: it reads wp-config.php, changes files and adds administrators.', 'helloadmin-guard' ) ),
					),
					'signs' => __( 'Files with the .php extension in wp-content/uploads. There should be none, except empty index.php files.', 'helloadmin-guard' ),
					'stops' => __( 'This setting: the file may get in, but the server will not run it.', 'helloadmin-guard' ),
					'limit' => __( 'A hole that lets write into the plugins folder: code has to run there. Updates close such holes.', 'helloadmin-guard' ),
				);
			case 'block_inactive_plugins':
				return array(
					'name'  => __( 'Attack on a plugin that is off', 'helloadmin-guard' ),
					'lead'  => __( 'An inactive plugin does nothing in WordPress, but its files stay on the server and open by their address.', 'helloadmin-guard' ),
					'steps' => array(
						array( __( 'Checks for the file', 'helloadmin-guard' ), __( 'A bot does not ask whether the plugin is on. It opens the file with the known hole.', 'helloadmin-guard' ) ),
						array( __( 'Runs it', 'helloadmin-guard' ), __( 'If the file can work without WordPress, the hole works too.', 'helloadmin-guard' ) ),
						array( __( 'Uploads its own code', 'helloadmin-guard' ), __( 'This is what happened in 2020 with a file manager plugin that had about 700,000 installations.', 'helloadmin-guard' ) ),
					),
					'signs' => __( 'A long list of inactive plugins "for later", with updates waiting.', 'helloadmin-guard' ),
					'stops' => __( 'This setting closes the PHP files of inactive plugins. Deleting a plugin you do not need is better still.', 'helloadmin-guard' ),
					'limit' => __( 'Holes in active plugins: those have to be updated.', 'helloadmin-guard' ),
				);
			case 'checksums':
				return array(
					'name'  => __( 'Changed WordPress files', 'helloadmin-guard' ),
					'lead'  => __( 'Malware likes to hide inside files that already exist. Among thousands of WordPress files one extra line is not visible.', 'helloadmin-guard' ),
					'steps' => array(
						array( __( 'Adds a line', 'helloadmin-guard' ), __( 'At the top of a core file or a popular plugin.', 'helloadmin-guard' ) ),
						array( __( 'Puts its own file nearby', 'helloadmin-guard' ), __( 'wp-admin/includes/class-wp-cache.php sounds real, but WordPress has no such file.', 'helloadmin-guard' ) ),
						array( __( 'Restores itself', 'helloadmin-guard' ), __( 'You delete one file, and another brings it back.', 'helloadmin-guard' ) ),
					),
					'signs' => __( 'Visitors from search are sent to another site while everything looks normal to you.', 'helloadmin-guard' ),
					'stops' => __( 'This setting compares every file with the original on WordPress.org and tells which one differs. It also finds updates that stopped halfway.', 'helloadmin-guard' ),
					'limit' => __( 'Paid plugins, your own theme and the database: there is no public original to compare them with.', 'helloadmin-guard' ),
				);
			case 'mu_plugins_watch':
				return array(
					'name'  => __( 'Malware in must-use plugins', 'helloadmin-guard' ),
					'lead'  => __( 'Files in wp-content/mu-plugins run on every page, cannot be turned off and are not in the usual plugin list. A good place to hide.', 'helloadmin-guard' ),
					'steps' => array(
						array( __( 'Puts one file', 'helloadmin-guard' ), __( 'The name is made to look dull: index.php, health-check.php, cache.php.', 'helloadmin-guard' ) ),
						array( __( 'Starts with every page', 'helloadmin-guard' ), __( 'No activation is needed: WordPress loads the folder by itself.', 'helloadmin-guard' ) ),
						array( __( 'Outlives the cleaning', 'helloadmin-guard' ), __( 'The owner reinstalls all plugins, but this folder is not in the list.', 'helloadmin-guard' ) ),
					),
					'signs' => __( 'Files in mu-plugins that neither you nor your host put there.', 'helloadmin-guard' ),
					'stops' => __( 'This setting remembers the files and writes to you about every new or changed one, also about wp-config.php, index.php and .user.ini.', 'helloadmin-guard' ),
					'limit' => __( 'It deletes nothing. What was there before the setting was turned on counts as known, so look through the folder once yourself.', 'helloadmin-guard' ),
				);
			case 'old_plugins':
				return array(
					'name'  => __( 'Holes in abandoned plugins', 'helloadmin-guard' ),
					'lead'  => __( 'Holes are found in plugins every day. In a living plugin they are closed by an update, in an abandoned one they stay forever.', 'helloadmin-guard' ),
					'steps' => array(
						array( __( 'The author leaves', 'helloadmin-guard' ), __( 'The plugin works, so nobody notices.', 'helloadmin-guard' ) ),
						array( __( 'A hole becomes public', 'helloadmin-guard' ), __( 'WordPress.org closes the plugin, but it stays on your site and WordPress does not warn you.', 'helloadmin-guard' ) ),
						array( __( 'Bots add it to the list', 'helloadmin-guard' ), __( 'They look for the plugin on every site they find, and there will be no update.', 'helloadmin-guard' ) ),
					),
					'signs' => __( 'The plugin page on WordPress.org says "has not been tested with the latest 3 major releases" or does not open.', 'helloadmin-guard' ),
					'stops' => __( 'A replacement in time: this setting writes to you when a plugin is closed or left behind.', 'helloadmin-guard' ),
					'limit' => __( 'Holes in plugins that are supported: for those, turn on automatic updates.', 'helloadmin-guard' ),
				);
			case 'file_permissions':
				return array(
					'name'  => __( 'Neighbours on the same server', 'helloadmin-guard' ),
					'lead'  => __( 'On shared hosting your site stands next to hundreds of others. With loose permissions a neighbour can read or change your files.', 'helloadmin-guard' ),
					'steps' => array(
						array( __( 'Hacks a neighbour', 'helloadmin-guard' ), __( 'Any weak site on the same server will do.', 'helloadmin-guard' ) ),
						array( __( 'Looks for open files', 'helloadmin-guard' ), __( 'Permissions 777 or 666 mean: anyone on the server may write here.', 'helloadmin-guard' ) ),
						array( __( 'Reads wp-config.php', 'helloadmin-guard' ), __( 'With the database password in hand, the login page of your site is no longer needed.', 'helloadmin-guard' ) ),
					),
					'signs' => __( 'Advice like "set 777 and it will work" that somebody once followed on this site.', 'helloadmin-guard' ),
					'stops' => __( 'Usual values: 755 for folders, 644 for files, 600 or 640 for wp-config.php. This setting finds where they differ.', 'helloadmin-guard' ),
					'limit' => __( 'An attack through the site itself: its own code always has the right to write into its folders.', 'helloadmin-guard' ),
				);
			case 'hide_wp_version':
				return array(
					'name'  => __( 'Choosing sites by version', 'helloadmin-guard' ),
					'lead'  => __( 'When a hole is found in WordPress, bots look for sites with that version. The number is written in the code of every page.', 'helloadmin-guard' ),
					'steps' => array(
						array( __( 'Collects the numbers', 'helloadmin-guard' ), __( 'The generator tag and ?ver= in the links are read in one request.', 'helloadmin-guard' ) ),
						array( __( 'Keeps a list', 'helloadmin-guard' ), __( 'Thousands of sites are sorted by version in advance.', 'helloadmin-guard' ) ),
						array( __( 'Attacks on the same day', 'helloadmin-guard' ), __( 'As soon as the hole is known, the right part of the list is ready.', 'helloadmin-guard' ) ),
					),
					'signs' => __( 'Search for the word generator in the source of your home page.', 'helloadmin-guard' ),
					'stops' => __( 'Updates stop the attack. This setting only takes your site off the ready list.', 'helloadmin-guard' ),
					'limit' => __( 'Bots that try the hole on every site without looking at the version. There are many of them.', 'helloadmin-guard' ),
				);
			case 'hide_version_files':
				return array(
					'name'  => __( 'Versions from readme files', 'helloadmin-guard' ),
					'lead'  => __( 'Every plugin carries a readme.txt with its version. The file is open, and its address is always the same.', 'helloadmin-guard' ),
					'steps' => array(
						array( __( 'Tries the names', 'helloadmin-guard' ), __( '/wp-content/plugins/name/readme.txt: if it opens, the plugin is there.', 'helloadmin-guard' ) ),
						array( __( 'Reads the version', 'helloadmin-guard' ), __( 'The Stable tag line has the exact number.', 'helloadmin-guard' ) ),
						array( __( 'Takes a ready attack', 'helloadmin-guard' ), __( 'For a version with a known hole there is often a ready script.', 'helloadmin-guard' ) ),
					),
					'signs' => __( 'A series of requests to readme.txt of plugins you do not have.', 'helloadmin-guard' ),
					'stops' => __( 'This setting closes these files. But first of all update the plugins.', 'helloadmin-guard' ),
					'limit' => __( 'The version can also be seen in the links to styles and scripts of the plugin.', 'helloadmin-guard' ),
				);
			case 'https_redirect':
				return array(
					'name'  => __( 'Reading traffic on public Wi-Fi', 'helloadmin-guard' ),
					'lead'  => __( 'Over http:// everything goes as plain text. Everyone on the way sees it: the owner of the Wi-Fi, the provider, a neighbour in a café.', 'helloadmin-guard' ),
					'steps' => array(
						array( __( 'Waits in the network', 'helloadmin-guard' ), __( 'A free access point with the name of the café is enough.', 'helloadmin-guard' ) ),
						array( __( 'Reads the page', 'helloadmin-guard' ), __( 'A login, a password, an order form with a phone number and an address.', 'helloadmin-guard' ) ),
						array( __( 'Changes the page', 'helloadmin-guard' ), __( 'An advert or another card number can be put into it on the way.', 'helloadmin-guard' ) ),
					),
					'signs' => __( 'The browser writes "Not secure" next to the address, or the site opens by a link with http://.', 'helloadmin-guard' ),
					'stops' => __( 'This setting: any http:// link leads to the secure address.', 'helloadmin-guard' ),
					'limit' => __( 'The very first request still goes over http://, and it can be intercepted. The HSTS setting removes that step for returning visitors.', 'helloadmin-guard' ),
				);
			case 'hsts':
				return array(
					'name'  => __( 'Taking HTTPS away', 'helloadmin-guard' ),
					'lead'  => __( 'A visitor types the address without https://. The first request goes in plain text, and somebody in the network can answer instead of your site.', 'helloadmin-guard' ),
					'steps' => array(
						array( __( 'Catches the first request', 'helloadmin-guard' ), __( 'Before the redirect to https:// has worked.', 'helloadmin-guard' ) ),
						array( __( 'Shows a copy', 'helloadmin-guard' ), __( 'The same pages, only over http://. The lock next to the address is missing, but few people notice.', 'helloadmin-guard' ) ),
						array( __( 'Collects what is typed', 'helloadmin-guard' ), __( 'Passwords and card numbers pass through the wrong hands.', 'helloadmin-guard' ) ),
					),
					'signs' => __( 'The site opens without the lock in one network and with it in another.', 'helloadmin-guard' ),
					'stops' => __( 'This setting: the browser remembers for a year that your site opens only over HTTPS, and sends no plain request at all.', 'helloadmin-guard' ),
					'limit' => __( 'The very first visit from a new browser: it does not know the rule yet.', 'helloadmin-guard' ),
				);
			case 'security_headers':
				return array(
					'name'  => __( 'Your page inside another site', 'helloadmin-guard' ),
					'lead'  => __( 'A browser can show one site inside another. A stranger puts your page under a transparent layer and collects the clicks.', 'helloadmin-guard' ),
					'steps' => array(
						array( __( 'Makes a bait', 'helloadmin-guard' ), __( 'A page with a prize and a big button.', 'helloadmin-guard' ) ),
						array( __( 'Puts your site on top, invisible', 'helloadmin-guard' ), __( 'The visitor presses the prize button but really clicks in your page, where they are logged in.', 'helloadmin-guard' ) ),
						array( __( 'Gets the action', 'helloadmin-guard' ), __( 'An order, a changed address, a deleted item.', 'helloadmin-guard' ) ),
					),
					'signs' => __( 'Free checkers of security headers give your site an F.', 'helloadmin-guard' ),
					'stops' => __( 'This setting tells the browser not to show your pages in frames on other sites, not to guess file types and to send less data about your visitors.', 'helloadmin-guard' ),
					'limit' => __( 'Malicious code already inside the site. A Content-Security-Policy helps against that, but it has to be made for each site by hand.', 'helloadmin-guard' ),
				);
			case 'ssl_expiry':
				return array(
					'name'  => __( 'An expired certificate', 'helloadmin-guard' ),
					'lead'  => __( 'Nobody attacks here: the certificate simply ends. Instead of the site visitors see a full-screen warning, and most of them leave.', 'helloadmin-guard' ),
					'steps' => array(
						array( __( 'Renewal stops', 'helloadmin-guard' ), __( 'The DNS was changed, the domain moved, the hosting panel skipped one of the names. No message comes.', 'helloadmin-guard' ) ),
						array( __( 'The date comes', 'helloadmin-guard' ), __( 'A Let\'s Encrypt certificate lives 90 days. The others get shorter too: at most 200 days since March 2026 and 100 days from March 2027.', 'helloadmin-guard' ) ),
						array( __( 'The site closes', 'helloadmin-guard' ), __( 'Orders, adverts and payment notifications stop at the same minute.', 'helloadmin-guard' ) ),
					),
					'signs' => __( 'The browser shows the end date: press the icon next to the address, then the certificate.', 'helloadmin-guard' ),
					'stops' => __( 'Letters 14, 7, 3 and 1 day before the end leave time to fix the renewal.', 'helloadmin-guard' ),
					'limit' => __( 'The plugin does not renew the certificate, the hosting does that.', 'helloadmin-guard' ),
				);
			case 'block_trace':
				return array(
					'name'  => __( 'The TRACE method', 'helloadmin-guard' ),
					'lead'  => __( 'TRACE is an old debugging request: the server sends back everything it got, with the cookies. In 2003 this was found to give away the login cookie.', 'helloadmin-guard' ),
					'steps' => array(
						array( __( 'Runs a script on the page', 'helloadmin-guard' ), __( 'It needs another hole for this.', 'helloadmin-guard' ) ),
						array( __( 'Sends TRACE', 'helloadmin-guard' ), __( 'The answer has the cookie that a script cannot read directly.', 'helloadmin-guard' ) ),
						array( __( 'Logs in as the visitor', 'helloadmin-guard' ), __( 'Today browsers do not let scripts send TRACE, so the attack is history. The scanners still check for it.', 'helloadmin-guard' ) ),
					),
					'signs' => __( 'The line "TRACE enabled" in a report of a security scanner.', 'helloadmin-guard' ),
					'stops' => __( 'This setting: the server answers 403, and the line leaves the report.', 'helloadmin-guard' ),
					'limit' => __( 'Any real danger of today. This is for a clean report, so its weight in the score is small.', 'helloadmin-guard' ),
				);
			case 'outgoing':
				return array(
					'name'  => __( 'What the site tells others', 'helloadmin-guard' ),
					'lead'  => __( 'Plugins contact their own servers on their own. Mostly for updates and licences, but nobody shows you where and how often.', 'helloadmin-guard' ),
					'steps' => array(
						array( __( 'A plugin sends a request', 'helloadmin-guard' ), __( 'With the address of the site and the versions, sometimes with statistics.', 'helloadmin-guard' ) ),
						array( __( 'The connection is not checked', 'helloadmin-guard' ), __( 'Over http://, or with the certificate check turned off, somebody on the way can change the answer.', 'helloadmin-guard' ) ),
						array( __( 'Malware calls home', 'helloadmin-guard' ), __( 'It also asks its server for orders. Then a server nobody knows appears in the list.', 'helloadmin-guard' ) ),
					),
					'signs' => __( 'A slow admin area: pages wait for the answer of another server.', 'helloadmin-guard' ),
					'stops' => __( 'The list shows who calls where. "Require verified HTTPS" closes the unchecked connections.', 'helloadmin-guard' ),
					'limit' => __( 'Requests made past the WordPress functions are not visible, and malware can do that.', 'helloadmin-guard' ),
				);
		}
		return null;
	}
}
