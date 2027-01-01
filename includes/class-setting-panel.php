<?php
/**
 * A setting opened in place on the Status tab, and its reference article on the Info tab.
 *
 * @package HelloAdmin\Guard
 */

namespace HelloAdmin\Guard;

defined( 'ABSPATH' ) || exit;

/**
 * The arrow of a row on the Status tab opens the whole setting under the row: fields, tools, downsides, how to undo and
 * the server rules. The Info card tells how the attack works.
 */
class Setting_Panel {

	/**
	 * Form action.
	 */
	const SAVE = 'helloadmin_guard_panel_save';

	/**
	 * Warnings shown at once; "Full list" opens the rest.
	 */
	const WARNINGS_SHOWN = 5;

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'admin_post_' . self::SAVE, array( __CLASS__, 'save' ) );
	}

	/**
	 * Messages about one field: code of the message => setting and field. They show under the field.
	 */
	const FIELD_ERRORS = array(
		'helloadmin_guard_login_slug'  => array( 'login_url', 'slug' ),
		'helloadmin_guard_blog_custom' => array( 'user_enumeration', 'blog_custom' ),
	);

	/**
	 * Why the value just entered in a field was not saved.
	 *
	 * @param string $id    Setting id.
	 * @param string $field Field name.
	 * @return string HTML, '' when there is nothing to say.
	 */
	public static function field_error( $id, $field ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only shows the result of a checked form.
		if ( self::opened() !== $id || ! isset( $_GET['settings-updated'] ) ) {
			return '';
		}
		foreach ( get_settings_errors( Settings::OPTION ) as $notice ) {
			if ( isset( self::FIELD_ERRORS[ $notice['code'] ] ) && array( $id, $field ) === self::FIELD_ERRORS[ $notice['code'] ] ) {
				return '<p class="hag-warning hag2-set-msg" role="alert">' . esc_html( $notice['message'] ) . '</p>';
			}
		}
		return '';
	}

	/**
	 * Address of an opened setting.
	 *
	 * @param string               $id   Setting id.
	 * @param array<string, mixed> $args More query arguments.
	 * @return string
	 */
	public static function url( $id, array $args = array() ) {
		return Admin_Page::url( 'status', array( 'open' => $id ) + $args ) . '#hag-row-' . str_replace( '_', '-', $id );
	}

	/**
	 * Setting to show open: just saved, or a link leads to it.
	 *
	 * @return string Setting id, '' for none.
	 */
	public static function opened() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only opens a panel.
		return isset( $_GET['open'] ) && is_string( $_GET['open'] ) ? sanitize_key( wp_unslash( $_GET['open'] ) ) : '';
	}

	/**
	 * Whether the plugin cannot write the server rules of a setting here: the admin copies them by hand.
	 *
	 * @param Feature $feature Setting.
	 * @return bool
	 */
	public static function manual( Feature $feature ) {
		return $feature instanceof Htaccess_Feature && ( 'apache' !== Htaccess::server() || ! Htaccess::writable() );
	}

	/**
	 * Saves the fields of one setting; the other settings stay as they are.
	 *
	 * @return void
	 */
	public static function save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do this.', 'helloadmin-guard' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::SAVE );
		$id       = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '';
		$features = Plugin::instance()->features();
		if ( ! isset( $features[ $id ] ) ) {
			wp_safe_redirect( Admin_Page::url( 'status' ) );
			exit;
		}
		$input  = isset( $_POST[ Settings::OPTION ] ) ? (array) wp_unslash( $_POST[ Settings::OPTION ] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field is cleaned by the registered sanitize callback of the option.
		$fields = isset( $input['fields'][ $id ] ) && is_array( $input['fields'][ $id ] ) ? array_filter( $input['fields'][ $id ], 'is_scalar' ) : array();
		$option = get_option( Settings::OPTION, array() );
		$option = is_array( $option ) ? $option : array();
		foreach ( array( 'enabled', 'skip', 'fields' ) as $key ) {
			$option[ $key ] = isset( $option[ $key ] ) && is_array( $option[ $key ] ) ? $option[ $key ] : array();
		}
		$fields = array_intersect_key( $fields, $features[ $id ]->fields() );
		// A blog address that cannot be used: nothing of this form is saved, the message says why. An empty one is a
		// matter of missing().
		$problem = '';
		if ( 'user_enumeration' === $id && ! empty( $_POST['turn_on'] ) && empty( $input['skip'][ $id ] ) && isset( $fields['blog_custom'], $fields['blog_page'], $fields['author_pages'] ) && Features\User_Enumeration::AUTHORS_BLOG === $fields['author_pages'] && Features\User_Enumeration::BLOG_CUSTOM === $fields['blog_page'] && '' !== trim( $fields['blog_custom'] ) ) {
			$problem = Features\User_Enumeration::blog_problem( (string) $fields['blog_custom'] );
		}
		if ( $fields && '' === $problem ) {
			$before                  = isset( $option['fields'][ $id ] ) && is_array( $option['fields'][ $id ] ) ? $option['fields'][ $id ] : array();
			$option['fields'][ $id ] = array_merge( $before, $fields );
		}
		$was_on = ! empty( $option['enabled'][ $id ] );
		// "Cancel the rule" of HSTS turns the setting off. Not when the switch sent the form: that click turns it on.
		$cancel = 'hsts' === $id && isset( $fields['mode'] ) && Features\Hsts::MODE_CANCEL === $fields['mode'] && ( $was_on || empty( $_POST['strip'] ) );
		if ( $cancel ) {
			unset( $option['enabled'][ $id ] );
		}
		$slug    = 'login_url' === $id && $was_on ? self::login_slug( get_option( Settings::OPTION, array() ) ) : '';
		$missing = '' === $problem && '' !== $features[ $id ]->missing( isset( $option['fields'][ $id ] ) && is_array( $option['fields'][ $id ] ) ? $option['fields'][ $id ] : array() );
		if ( $missing ) {
			unset( $option['enabled'][ $id ] ); // Nothing is ticked: on or off, the setting closes nothing.
		}
		// A refused login or blog address: the sanitize callback keeps the one saved before and says why. The setting must
		// not turn on with an address other than the one just typed.
		$refused = 'login_url' === $id && isset( $fields['slug'] ) && '' !== Features\Login_Url::slug_problem( Features\Login_Url::clean_slug( $fields['slug'] ) );
		$refused = $refused || '' !== $problem;
		if ( ! $missing && ! $refused && ! $cancel && ! empty( $_POST['turn_on'] ) && empty( $input['skip'][ $id ] ) && ! self::manual( $features[ $id ] ) ) {
			$option['enabled'][ $id ] = true; // "Save and turn on": the setting was off.
			unset( $option['skip'][ $id ] );
		} elseif ( ! $was_on || $missing || $cancel ) {
			if ( empty( $input['skip'][ $id ] ) ) {
				unset( $option['skip'][ $id ] );
			} else {
				$option['skip'][ $id ] = true;
			}
		}
		update_option( Settings::OPTION, $option );
		if ( '' !== $problem ) {
			add_settings_error( Settings::OPTION, 'helloadmin_guard_blog_custom', $problem );
		}
		self::report_emails( array( 'fields' => array( $id => $fields ) ), array( $id => $features[ $id ] ) );
		$errors = get_settings_errors( Settings::OPTION );
		$args   = array();
		if ( $errors ) {
			set_transient( 'settings_errors', $errors, 30 );
			$args['settings-updated'] = 'true';
			if ( $refused ) {
				$args['refused'] = 1; // The script leaves what was typed in the field.
			}
		} else {
			$saved = get_option( Settings::OPTION, array() );
			if ( ! empty( $saved['enabled'][ $id ] ) ) {
				$args['saved'] = $was_on ? '1' : 'on';
				if ( 'login_url' === $id && self::login_slug( $saved ) !== $slug ) {
					$args['address'] = 1; // A new login address: the panel shows it, so that nobody loses the login page.
				}
			} else {
				$args['saved'] = empty( $saved['skip'][ $id ] ) ? 'off' : 'skip';
				// Asks to tick something only when the setting was to be on, not after a click on "I do not need this".
				if ( $missing && ! $cancel && 'off' === $args['saved'] && ( $was_on || ! empty( $_POST['turn_on'] ) ) ) {
					$args['need'] = 1;
				}
			}
		}
		// The switch sent the form (values changed but not saved yet): the strip with "Undo", as after any switch.
		$is_on = ! empty( get_option( Settings::OPTION, array() )['enabled'][ $id ] );
		if ( ! empty( $_POST['strip'] ) && $is_on !== $was_on ) {
			$args['done'] = $id;
		}
		wp_safe_redirect( self::url( $id, $args ) );
		exit;
	}

	/**
	 * Says which "Also send to" addresses of the panel were not saved, so a field does not lose them in silence.
	 *
	 * @param array<string, mixed>   $input    Raw form data.
	 * @param array<string, Feature> $features The saved setting.
	 * @return void
	 */
	private static function report_emails( array $input, array $features ) {
		if ( ! function_exists( 'add_settings_error' ) ) {
			return;
		}
		foreach ( $features as $id => $feature ) {
			if ( ! isset( $feature->fields()['email'], $input['fields'][ $id ]['email'] ) ) {
				continue;
			}
			$split = Feature::split_emails( $input['fields'][ $id ]['email'] );
			if ( $split['bad'] ) {
				add_settings_error(
					Settings::OPTION,
					'helloadmin_guard_email_' . $id,
					/* translators: 1: setting title, 2: what was entered and refused, comma-separated. */
					sprintf( __( 'Settings saved, but in "%1$s" these are not e-mail addresses and were not saved: %2$s. Separate the addresses with commas.', 'helloadmin-guard' ), $feature->title(), implode( ', ', $split['bad'] ) ),
					'warning'
				);
			}
			if ( $split['over'] ) {
				add_settings_error(
					Settings::OPTION,
					'helloadmin_guard_email_over_' . $id,
					/* translators: 1: setting title, 2: the most addresses, 3: addresses not saved, comma-separated. */
					sprintf( __( 'Settings saved, but "%1$s" keeps up to %2$d addresses. Not saved: %3$s.', 'helloadmin-guard' ), $feature->title(), Feature::MAX_EMAILS, implode( ', ', $split['over'] ) ),
					'warning'
				);
			}
		}
	}

	/**
	 * The arrow of the row.
	 *
	 * @param Feature $feature Setting.
	 * @return void
	 */
	public static function arrow( Feature $feature ) {
		printf(
			'<a class="hag2-more hag2-open" href="%1$s" role="button" aria-expanded="%2$s" aria-controls="hag-set-%3$s" aria-label="%4$s">%5$s</a>',
			esc_url( self::url( $feature->id() ) ),
			self::opened() === $feature->id() ? 'true' : 'false',
			esc_attr( str_replace( '_', '-', $feature->id() ) ),
			/* translators: %s: setting title. */
			esc_attr( sprintf( __( 'Settings and details: %s', 'helloadmin-guard' ), $feature->title() ) ),
			Icons::svg( 'chevron-right', 16, '#6c757d' ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG.
		);
	}

	/**
	 * The panel under the row.
	 *
	 * @param Feature  $feature  Setting.
	 * @param Settings $settings Stored settings.
	 * @param Status   $status   Status of the settings.
	 * @return void
	 */
	public static function render( Feature $feature, Settings $settings, Status $status ) {
		$id     = $feature->id();
		$fields = $feature->fields() && 'hsts' !== $id; // The choice of HSTS stands under its description.
		printf( '<div class="hag2-set%1$s" id="hag-set-%2$s"%3$s>', $fields ? '' : ' hag2-set-0', esc_attr( str_replace( '_', '-', $id ) ), self::opened() === $id ? '' : ' hidden' );
		self::render_top( $feature, $status );
		$what  = sprintf( '<h4>%1$s</h4><p>%2$s</p>', esc_html__( 'Description', 'helloadmin-guard' ), self::text( $feature->what() ) );
		$info  = sprintf( '<p class="hag2-set-info"><a href="%1$s">%2$s</a></p>', esc_url( Articles::url( $id ) ), esc_html( Articles::link_text( $id ) ) );
		$modes = $feature->changes();
		$rest  = $modes
			? sprintf( '<h4>%1$s</h4><ul class="hag2-set-l"><li>%2$s</li></ul>', esc_html__( 'What will change', 'helloadmin-guard' ), implode( '</li><li>', array_map( array( __CLASS__, 'text' ), $modes ) ) )
			: sprintf( '<h4>%1$s</h4><p>%2$s</p>', esc_html__( 'Downsides', 'helloadmin-guard' ), self::text( $feature->may_break() ) );
		$rest .= sprintf( '<h4>%1$s</h4><p>%2$s</p>', esc_html__( 'How to undo', 'helloadmin-guard' ), self::text( $feature->undo() ) );
		$rules = '';
		if ( $feature->apache_rules() ) {
			ob_start();
			Setting_Fields::render_rules( $feature, self::manual( $feature ) );
			$rules = (string) ob_get_clean();
		}
		// The link stands in the right bottom corner: on the line of the server rules when the panel has it.
		if ( false !== strpos( $rules, '<details' ) ) {
			$rules .= $info;
			$info   = '';
		}
		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
		if ( $fields ) {
			self::render_form( $feature, $settings );
			echo '<div class="hag2-set-t hag2-set-r">' . $what . $rest . $info . '</div>';
		} else {
			// Without fields (and for HSTS) the box with "I do not need this" stands in the first column under the description.
			echo '<div class="hag2-set-c"><div class="hag2-set-t">' . $what . '</div>';
			self::render_form( $feature, $settings );
			echo '</div><div class="hag2-set-t hag2-set-r">' . $rest . $info . '</div>';
		}
		if ( $rules ) {
			echo '<div class="hag2-set-w">' . $rules . '</div>';
		}
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '</div>';
	}

	/**
	 * Text of a setting, escaped, with <strong> and <br> kept and links to the settings it names. Any other tag is shown as text: some descriptions name
	 * one (the <link> tag of the REST API).
	 *
	 * @param string $text Text.
	 * @return string HTML.
	 */
	private static function text( $text ) {
		$html = str_replace( array( '&lt;strong&gt;', '&lt;/strong&gt;', '&lt;br&gt;' ), array( '<strong>', '</strong>', '<br>' ), esc_html( $text ) );
		$html = self::menu_links( strtr( $html, self::title_links() ) );
		// Lines that start with "• " are a list: moved to the right, a second line stands under the text and not the dot.
		return (string) preg_replace( '/<br>\s*(•\s(?:(?!<br>).)*)(?:<br>(?!\s*•))?/us', '<span class="hag2-li">$1</span>', $html );
	}

	/**
	 * Makes "Settings → General" in a text a link to that screen.
	 *
	 * @param string $html Escaped text.
	 * @return string HTML.
	 */
	public static function menu_links( $html ) {
		$path = esc_html__( 'Settings → General', 'helloadmin-guard' );
		return str_replace( $path, '<a href="' . esc_url( admin_url( 'options-general.php' ) ) . '">' . $path . '</a>', $html );
	}

	/**
	 * Titles of other settings in quotes, as texts name them, with links that open these settings. The script opens the
	 * setting on the same page and scrolls to it.
	 *
	 * @return array<string, string> Quoted title, escaped => the same with a link.
	 */
	private static function title_links() {
		static $links = null;
		if ( null === $links ) {
			$links = array();
			foreach ( Plugin::instance()->features() as $id => $feature ) {
				$title = esc_html( $feature->title() );
				$link  = '<a class="hag2-goto" href="' . esc_url( self::url( (string) $id ) ) . '" data-hag-goto="hag-row-' . esc_attr( str_replace( '_', '-', (string) $id ) ) . '">' . $title . '</a>';
				foreach ( array( array( '«', '»' ), array( '&quot;', '&quot;' ) ) as $quotes ) {
					$links[ $quotes[0] . $title . $quotes[1] ] = $quotes[0] . $link . $quotes[1];
				}
			}
		}
		return $links;
	}

	/**
	 * Above the fields: messages of the save, what the check found, warnings, the tools of the setting (rename a login,
	 * check the files now).
	 *
	 * @param Feature $feature Setting.
	 * @param Status  $status  Status of the settings.
	 * @return void
	 */
	private static function render_top( Feature $feature, Status $status ) {
		ob_start();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only shows the result of a checked form.
		if ( self::opened() === $feature->id() && isset( $_GET['settings-updated'] ) ) {
			foreach ( get_settings_errors( Settings::OPTION ) as $notice ) {
				if ( isset( self::FIELD_ERRORS[ $notice['code'] ] ) ) {
					continue; // Stands under its field.
				}
				printf( '<p class="%1$s hag2-set-msg" role="alert">%2$s</p>', in_array( $notice['type'], array( 'success', 'updated' ), true ) ? 'hag-check-ok' : 'hag-warning', esc_html( $notice['message'] ) );
			}
		}
		$told = '' !== (string) ob_get_contents();
		$note = self::state( $feature, $status )[2];
		if ( '' !== $note ) {
			printf( '<p class="hag-note">%s</p>', esc_html( $note ) );
		}
		if ( ! $told && self::manual( $feature ) ) {
			printf( '<p class="hag-warning">%s</p>', esc_html( self::manual_text() ) );
		}
		$feature->render_head();
		self::print_warnings( $feature->id(), $feature->warnings(), $note );
		$top = (string) ob_get_clean();
		if ( '' !== $top ) {
			echo '<div class="hag2-set-w">' . $top . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		}
		ob_start();
		$feature->render_extra();
		$tools = (string) ob_get_clean();
		if ( '' !== $tools ) {
			// The buttons of the tools carry their own addresses and nonces. The first button is off, so Enter in a field
			// does not press the button of the first row.
			echo '<form method="post" class="hag2-set-w hag2-set-x"><button type="submit" disabled hidden></button>' . $tools . '</form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in render_extra().
		}
	}

	/**
	 * The warnings of a setting: the first ones, the rest folded. Also used by the cards of the Monitoring tab.
	 *
	 * @param string   $id       Setting id.
	 * @param string[] $warnings HTML lines, see Feature::warnings().
	 * @param string   $note     Line that already stands above and is left out here.
	 * @return void
	 */
	public static function print_warnings( $id, array $warnings, $note = '' ) {
		$warnings = array_values( $warnings );
		$more     = 'hag-' . str_replace( '_', '-', $id ) . '-warnings';
		foreach ( $warnings as $n => $warning ) {
			if ( self::WARNINGS_SHOWN === $n ) {
				printf( '<div class="hag-help-more" id="%s">', esc_attr( $more ) );
			}
			if ( '' !== $note && esc_html( $note ) === $warning ) {
				continue; // The same line stands above.
			}
			// Warnings may put names in bold, commands in code and break lines; any other markup is removed.
			$tags = array(
				'strong' => array(),
				'code'   => array(),
				'br'     => array(),
			);
			printf( '<p class="hag-warning">%s</p>', self::menu_links( wp_kses( $warning, $tags ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped here, the link inside.
		}
		if ( count( $warnings ) > self::WARNINGS_SHOWN ) {
			echo '</div>';
			Setting_Fields::print_full_list_link( $more );
		}
	}

	/**
	 * What has to be entered or ticked before the setting can be turned on.
	 *
	 * @param Feature  $feature  Setting.
	 * @param Settings $settings Stored settings.
	 * @return string Empty when it can be turned on right away.
	 */
	public static function need( Feature $feature, Settings $settings ) {
		if ( 'login_url' === $feature->id() ) {
			return '' === (string) $settings->field( 'login_url', 'slug' ) ? self::ask( $feature ) : '';
		}
		return $feature->missing( $settings->fields_of( $feature->id() ) );
	}

	/**
	 * The same line for a form with nothing entered or ticked, whatever is saved: the script shows it at once.
	 *
	 * @param Feature $feature Setting.
	 * @return string Empty when the setting works without any values.
	 */
	public static function ask( Feature $feature ) {
		if ( 'login_url' === $feature->id() ) {
			return __( 'Enter your own login address first, then the setting can be turned on.', 'helloadmin-guard' );
		}
		return $feature->missing( array_fill_keys( array_keys( $feature->fields() ), '0' ) );
	}

	/**
	 * The form: fields, "I do not need this" and Save.
	 *
	 * @param Feature  $feature  Setting.
	 * @param Settings $settings Stored settings.
	 * @return void
	 */
	private static function render_form( Feature $feature, Settings $settings ) {
		$id   = $feature->id();
		$open = self::opened() === $id;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only changes the button of the form.
		$need = $open && isset( $_GET['need'] ) && ! $settings->is_enabled( $id );
		$text = '';
		if ( $need ) {
			$text = self::need( $feature, $settings );
			$need = '' !== $text;
		}
		printf( '<form method="post" action="%1$s" class="hag2-set-f"><input type="hidden" name="action" value="%2$s"><input type="hidden" name="id" value="%3$s">', esc_url( admin_url( 'admin-post.php' ) ), esc_attr( self::SAVE ), esc_attr( $id ) );
		wp_nonce_field( self::SAVE, '_wpnonce', false );
		if ( $feature->fields() ) {
			echo '<h4>' . esc_html__( 'Settings', 'helloadmin-guard' ) . '</h4>';
			if ( $need ) {
				echo '<p class="hag-warning">' . esc_html( $text ) . '</p>';
			}
			Setting_Fields::render( $feature, $settings );
		} elseif ( $need ) {
			echo '<p class="hag-warning">' . esc_html( $text ) . '</p>';
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only shows the saved address again.
		if ( $open && 'login_url' === $id && isset( $_GET['address'] ) && $settings->is_enabled( $id ) ) {
			$url = home_url( '/' . $settings->field( $id, 'slug' ) . '/' );
			printf(
				'<p class="hag2-address" role="status">%1$s <a href="%2$s" target="_blank" rel="noopener">%3$s</a>. <strong>%4$s</strong></p>',
				esc_html__( 'Your new login address:', 'helloadmin-guard' ),
				esc_url( $url ),
				esc_html( $url ),
				esc_html__( 'Bookmark it.', 'helloadmin-guard' )
			);
		}
		// A setting with values to choose is saved and turned on at once, so that nobody saves and stays unprotected. The
		// CSS shows the short "Save" while the setting is on or "I do not need this" is ticked.
		$turn_on = ! self::manual( $feature ) && self::has_inputs( $feature );
		echo '<div class="hag2-set-b">';
		if ( ! $need || 'login_url' !== $id ) {
			printf(
				'<p class="hag2-set-skip"><label title="%4$s"><input type="checkbox" name="%1$s" value="1"%2$s> %3$s</label></p>',
				esc_attr( Settings::OPTION . '[skip][' . $id . ']' ),
				checked( $settings->is_skipped( $id ), true, false ),
				esc_html__( 'I do not need this on this site', 'helloadmin-guard' ),
				esc_attr__( 'It stops counting as an open gap, and its points come back to the score', 'helloadmin-guard' )
			);
		}
		echo '<p class="hag2-set-save">';
		if ( $turn_on ) {
			printf(
				'<input type="hidden" name="turn_on" value="1"><button type="submit" class="button button-primary"><span class="hag2-save-on">%1$s</span><span class="hag2-save">%2$s</span></button>',
				esc_html__( 'Save and turn on', 'helloadmin-guard' ),
				esc_html__( 'Save', 'helloadmin-guard' )
			);
		} else {
			// Without values there is only "I do not need this", which the script saves on the click.
			$save = '<button type="submit" class="button button-primary">' . esc_html__( 'Save', 'helloadmin-guard' ) . '</button>';
			echo self::has_inputs( $feature ) ? $save : '<noscript>' . $save . '</noscript>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only shows the result of a checked form.
		$saved = $open && isset( $_GET['saved'] ) && is_string( $_GET['saved'] ) ? sanitize_key( wp_unslash( $_GET['saved'] ) ) : '';
		if ( '' !== $saved ) {
			$texts = array(
				'on'   => __( 'Saved and turned on.', 'helloadmin-guard' ),
				'skip' => __( 'Marked as not needed.', 'helloadmin-guard' ),
				'off'  => __( 'Saved, the setting is off.', 'helloadmin-guard' ),
			);
			if ( ! self::has_inputs( $feature ) ) {
				// Only the box was clicked: a short line that fits next to it.
				$saved = 'box';
				$texts = array( 'box' => __( 'Saved', 'helloadmin-guard' ) );
			}
			printf(
				' <span class="%1$s" role="status">%2$s%3$s</span>',
				'off' === $saved ? 'hag2-ok hag-tone-warn' : 'hag2-ok',
				'off' === $saved ? '' : '✓ ',
				esc_html( isset( $texts[ $saved ] ) ? $texts[ $saved ] : __( 'Settings saved.', 'helloadmin-guard' ) )
			);
		}
		echo '</p></div></form>';
	}

	/**
	 * The login address in an option value.
	 *
	 * @param mixed $option Value of Settings::OPTION.
	 * @return string
	 */
	private static function login_slug( $option ) {
		return is_array( $option ) && isset( $option['fields']['login_url']['slug'] ) && is_scalar( $option['fields']['login_url']['slug'] ) ? (string) $option['fields']['login_url']['slug'] : '';
	}

	/**
	 * Whether the setting has values to choose, not only a text or a list of what was found.
	 *
	 * @param Feature $feature Setting.
	 * @return bool
	 */
	private static function has_inputs( Feature $feature ) {
		foreach ( $feature->fields() as $field ) {
			if ( ! isset( $field['type'] ) || 'info' !== $field['type'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Why the server rules cannot be switched on here.
	 *
	 * @return string
	 */
	private static function manual_text() {
		$server = Htaccess::server();
		if ( 'apache' === $server ) {
			return __( 'WordPress cannot write the .htaccess file on this site, so this setting cannot be switched on here. Copy the rules below into .htaccess by hand, or ask your host to make the file writable.', 'helloadmin-guard' );
		}
		if ( 'nginx' === $server ) {
			return __( 'This site runs on Nginx, which does not read .htaccess files. Copy the rules below into the server block of your site, or send them to your host.', 'helloadmin-guard' );
		}
		return __( 'This setting needs Apache, LiteSpeed or Nginx.', 'helloadmin-guard' );
	}

	/**
	 * One label for the article head, from what the last check found, and an optional line for the panel.
	 * While the gap is open the label carries the risk; once it is closed the risk no longer matters.
	 *
	 * @param Feature $feature Setting.
	 * @param Status  $status  Status of the settings.
	 * @return array{0: string, 1: string, 2: string} CSS class suffix, label, note.
	 */
	public static function state( Feature $feature, Status $status ) {
		$risk  = in_array( $feature->risk(), array( 'high', 'medium', 'low' ), true ) ? $feature->risk() : 'low';
		$risks = array(
			'high'   => __( 'high risk', 'helloadmin-guard' ),
			'medium' => __( 'medium risk', 'helloadmin-guard' ),
			'low'    => __( 'low risk', 'helloadmin-guard' ),
		);
		switch ( $status->of( $feature->id() ) ) {
			case 'on':
				return array( 'on', __( 'Closed by this plugin', 'helloadmin-guard' ), '' );
			case 'broken':
				$note = $feature->broken_note();
				return array( 'broken', __( 'Not working', 'helloadmin-guard' ), '' !== $note ? $note : __( 'The setting is on, but the last check still found this gap open. Server rules may not work on this server, or another plugin undoes the setting.', 'helloadmin-guard' ) );
			case 'covered':
				$by       = $feature->covered_by();
				$suspects = Status::suspects();
				if ( '' !== $feature->covered_note() ) {
					$note = $feature->covered_note();
				} elseif ( '' !== $by ) {
					/* translators: %s: what closes the gap, for example "wp-config.php (DISALLOW_FILE_EDIT)". */
					$note = sprintf( __( 'Closed by %s. You can leave this off.', 'helloadmin-guard' ), $by );
				} elseif ( $suspects ) {
					/* translators: %s: names of active security plugins. */
					$note = sprintf( __( 'Probably by %s, the theme or the server settings. You can leave this off.', 'helloadmin-guard' ), implode( ', ', $suspects ) );
				} else {
					$note = __( 'By the theme, the server settings or another plugin. You can leave this off.', 'helloadmin-guard' );
				}
				return array( 'covered', __( 'Already closed', 'helloadmin-guard' ), $note );
			case 'open':
				/* translators: %s: "high risk", "medium risk" or "low risk". */
				return array( 'open-' . $risk, sprintf( __( 'Open, %s', 'helloadmin-guard' ), $risks[ $risk ] ), '' );
			case 'skipped':
				return array( 'skipped', __( 'Not needed', 'helloadmin-guard' ), '' );
			case 'off':
				/* translators: %s: "high risk", "medium risk" or "low risk". */
				return array( 'off', sprintf( __( 'Off, %s', 'helloadmin-guard' ), $risks[ $risk ] ), '' );
			default:
				/* translators: %s: "high risk", "medium risk" or "low risk". */
				$label = null === Status::cached() ? __( 'Not checked yet, %s', 'helloadmin-guard' ) : __( 'Cannot be checked, %s', 'helloadmin-guard' );
				return array( 'unknown', sprintf( $label, $risks[ $risk ] ), '' );
		}
	}

	/**
	 * The Info card: how the attack works and what stops it.
	 *
	 * @param Feature  $feature  Setting.
	 * @param Settings $settings Stored settings.
	 * @param Status   $status   Status of the settings.
	 * @return void
	 */
	public static function render_article( Feature $feature, Settings $settings, Status $status ) {
		$id      = $feature->id();
		$slug    = str_replace( '_', '-', $id );
		$article = Articles::get( $id, $settings );
		if ( null === $article ) {
			return;
		}
		list( $class, $chip ) = self::state( $feature, $status );
		printf( '<div class="hag-card hag2-art" id="hag-%1$s-card"><div class="hag-head"><span class="hag-title">%2$s</span><span class="hag-chip hag-chip-%3$s">%4$s</span></div>', esc_attr( $slug ), esc_html( $article['name'] ), esc_attr( $class ), esc_html( $chip ) );
		printf( '<p class="hag-lead">%s</p><div class="hag-body" id="hag-%s-body">', esc_html( $article['lead'] ), esc_attr( $slug ) );
		printf( '<p class="hag2-art-lead">%s</p><ol class="hag2-art-steps">', esc_html( $article['lead'] ) );
		foreach ( $article['steps'] as $step ) {
			printf( '<li><b>%1$s</b><span>%2$s</span></li>', esc_html( $step[0] ), esc_html( $step[1] ) );
		}
		echo '</ol><div class="hag2-art-facts">';
		foreach ( array(
			array( 'activity', __( 'How to notice it', 'helloadmin-guard' ), $article['signs'] ),
			array( 'shield-check', __( 'What stops it', 'helloadmin-guard' ), $article['stops'] ),
			array( 'exclamation-octagon', __( 'What it does not stop', 'helloadmin-guard' ), $article['limit'] ),
		) as $fact ) {
			printf( '<div>%1$s<div><b>%2$s</b><p>%3$s</p></div></div>', Icons::svg( $fact[0], 18, '#50575e' ), esc_html( $fact[1] ), esc_html( $fact[2] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG.
		}
		echo '</div>';
		if ( isset( $article['how'] ) ) {
			// How the setting itself works: numbered parts, each a text and maybe a list (name in bold, text).
			printf( '<div class="hag2-art-how"><h4>%s</h4><ol>', esc_html( $article['how']['title'] ) );
			foreach ( $article['how']['parts'] as $part ) {
				printf( '<li><b>%1$s</b><p>%2$s</p>', esc_html( $part[0] ), esc_html( $part[1] ) );
				if ( isset( $part[2] ) ) {
					echo '<ul>';
					foreach ( $part[2] as $item ) {
						printf( '<li><b>%1$s</b> %2$s</li>', esc_html( $item[0] ), self::menu_links( esc_html( $item[1] ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped here, the link inside.
					}
					echo '</ul>';
				}
				echo '</li>';
			}
			echo '</ol></div>';
		}
		echo '<p class="hag2-art-go">';
		/* translators: %s: setting title. */
		printf( '<a class="button" href="%1$s">%2$s</a>', esc_url( self::url( $id ) ), esc_html( sprintf( __( 'Open the setting "%s"', 'helloadmin-guard' ), $feature->title() ) ) );
		if ( $feature->learn_more() ) {
			printf( ' <a class="hag-more" href="%1$s" target="_blank" rel="noopener">%2$s</a>', esc_url( $feature->learn_more() ), esc_html__( 'Learn more', 'helloadmin-guard' ) );
		}
		printf( '</p></div><button type="button" class="button-link hag-toggle-body hide-if-no-js" aria-expanded="false" aria-controls="hag-%1$s-body">%2$s</button></div>', esc_attr( $slug ), esc_html__( 'Details', 'helloadmin-guard' ) );
	}
}
