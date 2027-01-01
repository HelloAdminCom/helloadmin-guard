<?php
/**
 * Fields of a setting: how each type looks in the panel under its row.
 *
 * @package HelloAdmin\Guard
 */

namespace HelloAdmin\Guard;

defined( 'ABSPATH' ) || exit;

/**
 * Draws the fields described by Feature::fields() and the server rules of a setting. Saving is in Setting_Panel.
 */
class Setting_Fields {

	/**
	 * All fields of a setting.
	 *
	 * @param Feature  $feature  Setting.
	 * @param Settings $settings Stored settings.
	 * @return void
	 */
	public static function render( Feature $feature, Settings $settings ) {
		$id       = $feature->id();
		$html     = 'hag-' . str_replace( '_', '-', $id );
		$in_group = false;
		foreach ( $feature->fields() as $field => $args ) {
			$type     = isset( $args['type'] ) ? $args['type'] : 'text';
			$field_id = $html . '-' . str_replace( '_', '-', $field );
			if ( 'checkbox' === $type && ! empty( $args['group'] ) ) {
				$in_group = true;
				self::render_checkbox_group( $feature, $field, $html, $settings );
				continue;
			}
			if ( 'checkbox' === $type && $in_group ) {
				continue; // Drawn with its group.
			}
			$in_group = false;
			if ( ! empty( $args['inside'] ) ) {
				continue; // Drawn under the last option of its radio field ('text' => name of this field).
			}
			if ( 'info' === $type ) {
				self::render_info( $args, $field_id, self::when( $id, $args ) );
				continue;
			}
			self::render_field( $feature, $field, $args, $field_id, $settings );
		}
	}

	/**
	 * Attributes of a field that shows only while an option of another field is chosen: 'show_when' => array( field =>
	 * value ). admin.js hides and shows it; without JavaScript it stays visible.
	 *
	 * @param string               $id   Setting id.
	 * @param array<string, mixed> $args Field.
	 * @return string Escaped attributes, or ''.
	 */
	private static function when( $id, array $args ) {
		if ( empty( $args['show_when'] ) || ! is_array( $args['show_when'] ) ) {
			return '';
		}
		return sprintf(
			' data-hag-when-name="%s" data-hag-when-value="%s"',
			esc_attr( Settings::OPTION . '[fields][' . $id . '][' . (string) key( $args['show_when'] ) . ']' ),
			esc_attr( (string) current( $args['show_when'] ) )
		);
	}

	/**
	 * A checkbox of its own, a choice of one option or a text field. A radio field with 'text' => name of a text field
	 * draws that field right under its last option; 'intro' is a line above the options ('label_hidden' => true: it
	 * stands instead of the label, which only screen readers get), 'notes' => option => text a
	 * line under an option.
	 *
	 * @param Feature              $feature  Setting.
	 * @param string               $field    Field name.
	 * @param array<string, mixed> $args     Field.
	 * @param string               $field_id HTML id of the field.
	 * @param Settings             $settings Stored settings.
	 * @return void
	 */
	private static function render_field( Feature $feature, $field, array $args, $field_id, Settings $settings ) {
		$id      = $feature->id();
		$name    = Settings::OPTION . '[fields][' . $id . '][' . $field . ']';
		$inner   = isset( $args['text'], $feature->fields()[ $args['text'] ] ) ? (string) $args['text'] : '';
		$default = isset( $args['default'] ) ? (string) $args['default'] : '';
		$value   = $settings->field( $id, $field, $default );
		$when    = self::when( $id, $args );
		$hint    = isset( $args['description'] ) ? $args['description'] : '';
		$help    = $hint ? ' aria-describedby="' . esc_attr( $field_id . '-help' ) . '"' : '';
		$tail    = '';
		if ( isset( $args['link'] ) ) {
			// A line with an address under the hint: a link while the setting is on, bold before that (it does not open yet).
			$url  = (string) $args['link'][1];
			$url  = $settings->is_enabled( $id ) ? '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html( $url ) . '</a>' : '<strong>' . esc_html( $url ) . '</strong>';
			$tail = '<span class="hag2-hint-link">' . sprintf( esc_html( (string) $args['link'][0] ), $url ) . '</span>';
		}
		$small = is_string( $hint ) && '' !== $hint ? '<small id="' . esc_attr( $field_id . '-help' ) . '">' . nl2br( Setting_Panel::menu_links( esc_html( $hint ) ) ) . $tail . '</small>' : '';
		$type  = isset( $args['type'] ) ? $args['type'] : 'text';
		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- $when, $help and $small are escaped above.
		if ( 'checkbox' === $type ) {
			// The hidden "0" goes along with an unticked box, so it is saved as unticked and not replaced by its default.
			printf(
				'<div class="hag2-fld hag2-fld-c"%1$s><input type="hidden" name="%2$s" value="0"><label for="%3$s"><input type="checkbox" id="%3$s" name="%2$s" value="1"%4$s%5$s> <b>%6$s</b></label>%7$s</div>',
				$when,
				esc_attr( $name ),
				esc_attr( $field_id ),
				checked( '1', $value, false ),
				$help,
				esc_html( (string) $args['label'] ),
				$small
			);
			return;
		}
		if ( 'radio' === $type ) {
			printf( '<div class="hag2-fld"%1$s><b class="%5$s" id="%2$s-label">%3$s</b><fieldset class="hag-radios" aria-labelledby="%2$s-label"%4$s>', $when, esc_attr( $field_id ), esc_html( (string) $args['label'] ), $help, empty( $args['label_hidden'] ) ? 'hag2-fld-l' : 'screen-reader-text' );
			if ( ! empty( $args['intro'] ) ) {
				printf( '<p class="description">%s</p>', esc_html( (string) $args['intro'] ) );
			}
			foreach ( isset( $args['options'] ) ? (array) $args['options'] : array() as $option => $label ) {
				$note = isset( $args['notes'][ $option ] ) ? '<small>' . esc_html( (string) $args['notes'][ $option ] ) . '</small>' : '';
				printf( '<label class="hag-radio"><input type="radio" name="%1$s" value="%2$s"%3$s%5$s> %4$s</label>', esc_attr( $name ), esc_attr( (string) $option ), checked( $value, (string) $option, false ), '' !== $note ? '<span>' . esc_html( (string) $label ) . $note . '</span>' : esc_html( (string) $label ), isset( $args['off'] ) && $args['off'] === $option ? ' data-hag-off' : '' );
			}
			if ( '' !== $inner ) {
				$text = $feature->fields()[ $inner ];
				printf(
					'<input type="text" class="hag2-in-radio" id="%1$s" name="%2$s" value="%3$s" placeholder="%4$s" aria-label="%5$s" data-hag-empty="%6$s">%7$s',
					esc_attr( 'hag-' . str_replace( '_', '-', $id . '-' . $inner ) ),
					esc_attr( Settings::OPTION . '[fields][' . $id . '][' . $inner . ']' ),
					esc_attr( $settings->field( $id, $inner, '' ) ),
					esc_attr( isset( $text['placeholder'] ) ? (string) $text['placeholder'] : '' ),
					esc_attr( (string) $text['label'] ),
					esc_attr( isset( $text['empty'] ) ? (string) $text['empty'] : '' ),
					Setting_Panel::field_error( $id, $inner )
				);
			}
			echo '</fieldset>' . $small;
			if ( is_array( $hint ) ) {
				self::render_lines( $hint, $field_id, 0 );
			}
			echo '</div>';
			return;
		}
		$number = is_numeric( $default );
		if ( ! empty( $args['emails'] ) ) {
			$value = Feature::shown_emails( $value );
		}
		printf(
			'<div class="hag2-fld"%1$s><label for="%2$s"%10$s><b>%3$s</b></label><input type="text"%4$s id="%2$s" name="%5$s" value="%6$s"%7$s>%8$s%9$s',
			$when,
			esc_attr( $field_id ),
			esc_html( (string) $args['label'] ),
			$number ? ' inputmode="numeric" class="hag2-digits"' : '',
			esc_attr( $name ),
			esc_attr( $value ),
			$help,
			Setting_Panel::field_error( $id, $field ),
			$small,
			empty( $args['label_hidden'] ) ? '' : ' class="screen-reader-text"'
		);
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
		if ( is_array( $hint ) ) {
			self::render_lines( $hint, $field_id, isset( $args['description_more'] ) ? max( 1, (int) $args['description_more'] ) : 0 );
		}
		echo '</div>';
	}

	/**
	 * Help of several lines, each its own paragraph. A line given as array( label, text ) starts with the label in bold;
	 * **word** inside a line is bold too.
	 *
	 * @param array<int|string, mixed> $lines    Lines.
	 * @param string                   $field_id HTML id of the field.
	 * @param int                      $shown    Only this many lines show, "Details" opens the rest; 0 for all.
	 * @return void
	 */
	private static function render_lines( array $lines, $field_id, $shown ) {
		$lines = array_values( $lines );
		$fold  = $shown && count( $lines ) > $shown;
		printf( '<div class="hag-help" id="%s">', esc_attr( $field_id . '-help' ) );
		foreach ( $lines as $n => $line ) {
			if ( $fold && $shown === $n ) {
				printf( '<div class="hag-help-more" id="%s">', esc_attr( $field_id . '-more' ) );
			}
			$tail = '';
			if ( $fold && $shown - 1 === $n ) {
				$tail = sprintf( ' <button type="button" class="button-link hag-help-toggle hide-if-no-js" aria-expanded="false" aria-controls="%s">%s</button>', esc_attr( $field_id . '-more' ), esc_html__( 'Details', 'helloadmin-guard' ) );
			}
			if ( is_array( $line ) && 2 === count( $line ) ) {
				printf( '<p class="description"><strong>%s</strong> %s%s</p>', esc_html( (string) reset( $line ) ), esc_html( (string) end( $line ) ), $tail ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
			} else {
				$text = (string) preg_replace( '/\*\*(.+?)\*\*/u', '<strong>$1</strong>', esc_html( is_scalar( $line ) ? (string) $line : '' ) );
				printf( '<p class="description">%s%s</p>', $text, $tail ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above, only <strong> added.
			}
		}
		echo $fold ? '</div></div>' : '</div>';
	}

	/**
	 * Puts the first occurrence of a part of an escaped text in bold.
	 *
	 * @param string $text Escaped text.
	 * @param string $part Escaped part of it.
	 * @return string
	 */
	private static function embolden( $text, $part ) {
		$at = '' === $part ? false : strpos( $text, $part );
		return false === $at ? $text : substr_replace( $text, '<strong>' . $part . '</strong>', $at, strlen( $part ) );
	}

	/**
	 * Hint lines above or under a list: one text or a list of lines, each on its own line. A line given as
	 * array( label, text ) starts with the label in bold.
	 *
	 * @param mixed  $lines Text or list of lines.
	 * @param string $css   CSS classes of a line.
	 * @return void
	 */
	private static function hint_lines( $lines, $css = 'description' ) {
		foreach ( '' === $lines ? array() : (array) $lines as $line ) {
			if ( is_array( $line ) && 2 === count( $line ) ) {
				printf( '<p class="%s"><strong>%s</strong> %s</p>', esc_attr( $css ), esc_html( (string) reset( $line ) ), esc_html( (string) end( $line ) ) );
			} else {
				printf( '<p class="%s">%s</p>', esc_attr( $css ), esc_html( is_scalar( $line ) ? (string) $line : '' ) );
			}
		}
	}

	/**
	 * A field that only shows text: the label, hint lines and a numbered list under it.
	 * 'rows' => list of array( 'strong' => name in bold, 'label' => text in brackets after it, 'note' => short note
	 * after the row, 'heading' => a name on a line of its own above the row, 'more' => true for another row under that
	 * name: it goes into the same list item).
	 * 'empty' => line shown when there are no rows. 'rows_more' => N: only the first N rows show, also when that cuts a name
	 * with many rows in two; a "Full list"
	 * link under the list opens the rest. The link is printed only when something is hidden.
	 * 'label_bold' => true: the label itself in bold; 'note_bold' => list of parts of the note to show in
	 * bold.
	 * A row may also have 'note_class' (CSS class of the note, red 'hag-closes' by default), 'action' => array(
	 * 'route' => route, 'target' => name of a text field): a "Keep open" button that adds the route to that field
	 * (admin.js), and 'done' => short text shown instead of the button. 'links' => list of array( 'url', 'text',
	 * 'confirm' ): links on the line under the list, asking 'confirm' first. 'files' => true: the labels are file
	 * paths, shown in two columns, and a long one is cut in the middle. 'after' => lines under the list.
	 *
	 * @param array<string, mixed> $args     Field arguments.
	 * @param string               $field_id HTML id of the field.
	 * @param string               $when     Escaped show_when attributes, or ''.
	 * @return void
	 */
	private static function render_info( array $args, $field_id, $when ) {
		printf(
			'<div class="hag2-fld"%3$s><b class="hag2-fld-l" id="%1$s-label">%2$s</b><div class="hag-info" role="group" aria-labelledby="%1$s-label">',
			esc_attr( $field_id ),
			esc_html( (string) $args['label'] ),
			$when // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attributes escaped by the caller.
		);
		self::hint_lines( isset( $args['group_hint'] ) ? $args['group_hint'] : array() );
		// One list item per name: the rows marked 'more' join the item above. Each row has the markup of a checkbox
		// row without the box (name line, the note on the line under it), so both lists look the same.
		$items = array();
		foreach ( ! empty( $args['rows'] ) ? (array) $args['rows'] : array() as $row ) {
			$row   = (array) $row;
			$label = isset( $row['label'] ) ? (string) $row['label'] : '';
			$label = ! empty( $args['files'] ) ? self::file_name( $label ) : esc_html( $label );
			if ( ! empty( $row['strong'] ) ) {
				$label = '<strong>' . esc_html( (string) $row['strong'] ) . '</strong> (' . $label . ')';
			} elseif ( ! empty( $row['label_bold'] ) ) {
				$label = '<strong>' . $label . '</strong>';
			}
			$note = isset( $row['note'] ) ? esc_html( (string) $row['note'] ) : '';
			foreach ( ! empty( $row['note_bold'] ) ? (array) $row['note_bold'] : array() as $bold ) {
				$note = self::embolden( $note, esc_html( (string) $bold ) );
			}
			$more = ! empty( $row['more'] ) && $items;
			$head = ! empty( $row['heading'] ) ? '<p class="hag-check-name"><strong>' . esc_html( (string) $row['heading'] ) . '</strong></p>' : '';
			$tail = '';
			if ( ! empty( $row['action']['route'] ) && ! empty( $row['action']['target'] ) ) {
				$tail = sprintf(
					' <button type="button" class="button-link hag-keep-open" data-hag-route="%1$s" data-hag-target="%2$s" data-hag-added="%3$s">%4$s</button>',
					esc_attr( (string) $row['action']['route'] ),
					esc_attr( (string) $row['action']['target'] ),
					/* translators: %s: a route, for example /fluentform/v1/submit. */
					esc_attr( sprintf( __( '%s is added to "Open for visitors": press Save', 'helloadmin-guard' ), (string) $row['action']['route'] ) ),
					esc_html__( 'Keep open', 'helloadmin-guard' )
				);
			} elseif ( ! empty( $row['done'] ) ) {
				$tail = ' <span class="hag-log-done">' . esc_html( (string) $row['done'] ) . '</span>';
			}
			$line = sprintf(
				'<p class="%s"><span class="hag-info-name">%s%s</span>%s</p>',
				$more || $head ? 'hag-check-field hag-check-more' : 'hag-check-field',
				$label,
				$tail,
				'' !== $note ? ' <span class="' . esc_attr( ! empty( $row['note_class'] ) ? (string) $row['note_class'] : 'hag-closes' ) . '">' . $note . '</span>' : ''
			);
			if ( $more ) {
				$items[ count( $items ) - 1 ][] = $line;
			} else {
				$items[] = $head ? array( $head, $line ) : array( $line );
			}
		}
		if ( ! $items ) {
			if ( ! empty( $args['empty'] ) ) {
				printf( '<p class="description">%s</p>', esc_html( (string) $args['empty'] ) );
			}
			echo '</div></div>';
			return;
		}
		$limit = isset( $args['rows_more'] ) ? max( 1, (int) $args['rows_more'] ) : 0;
		$parts = array( '', '' );
		$start = 0;
		$count = 0;
		foreach ( $items as $index => $lines ) {
			$fits = $limit ? max( 0, min( count( $lines ), $limit - $count ) ) : count( $lines );
			$fits = 1 === $fits && count( $lines ) > 1 ? 0 : $fits; // A name does not stay without its rows.
			$rest = array_slice( $lines, $fits );
			if ( $fits ) {
				$parts[0] .= '<li>' . implode( '', array_slice( $lines, 0, $fits ) ) . '</li>';
			}
			if ( $rest ) {
				// The rest of a name that is cut in two goes on without a second number.
				$parts[1] .= ( $fits ? '<li class="hag-info-cont">' : '<li>' ) . implode( '', $rest ) . '</li>';
				$start     = $start ? $start : $index + 1;
			}
			$count += count( $lines );
		}
		$class = ! empty( $args['files'] ) ? 'hag-info-list hag-info-files' : 'hag-info-list';
		printf( '<ol class="%s">%s</ol>', esc_attr( $class ), $parts[0] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
		if ( $parts[1] ) {
			// Without JavaScript the rest shows and the link is hidden.
			printf( '<div class="hag-help-more" id="%s"><ol class="%s" start="%d">%s</ol></div>', esc_attr( $field_id . '-more' ), esc_attr( $class ), (int) $start, $parts[1] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
		}
		// The line under the list: "Full list" (only when something is hidden) and the links of the field.
		$controls = array();
		if ( $parts[1] ) {
			$controls[] = self::full_list_button( $field_id . '-more' );
		}
		foreach ( ! empty( $args['links'] ) ? (array) $args['links'] : array() as $link ) {
			$link       = (array) $link;
			$controls[] = sprintf(
				'<a class="hag-confirm" href="%s" data-hag-confirm="%s">%s</a>',
				esc_url( isset( $link['url'] ) ? (string) $link['url'] : '' ),
				esc_attr( isset( $link['confirm'] ) ? (string) $link['confirm'] : '' ),
				esc_html( isset( $link['text'] ) ? (string) $link['text'] : '' )
			);
		}
		if ( $controls ) {
			echo '<p class="hag-info-toggle">' . implode( '<span class="hag-info-sep" aria-hidden="true"> · </span>', $controls ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
		}
		self::hint_lines( isset( $args['after'] ) ? $args['after'] : array(), 'description hag-info-after' );
		echo '</div></div>';
	}

	/**
	 * A file path in two parts: when there is no room, the CSS cuts the end of the first part, so the beginning of the
	 * path and the end of the name with its extension stay. The full path is in the title.
	 *
	 * @param string $path File path.
	 * @return string Escaped HTML.
	 */
	private static function file_name( $path ) {
		$tail = 11;
		if ( mb_strlen( $path ) <= 2 * $tail ) {
			return esc_html( $path );
		}
		return sprintf(
			'<span class="hag-file" title="%1$s"><span class="hag-file-a">%2$s</span><span class="hag-file-b">%3$s</span></span>',
			esc_attr( $path ),
			esc_html( mb_substr( $path, 0, -$tail ) ),
			esc_html( mb_substr( $path, -$tail ) )
		);
	}

	/**
	 * A row of checkboxes that starts at $first and goes on while the fields are checkboxes without their own group:
	 * the 'group' text, then the boxes. A hidden "0" goes before each box, so an unticked box is
	 * saved as unticked and not replaced by its default.
	 *
	 * @param Feature  $feature  Feature.
	 * @param string   $first    Field name with the 'group' text.
	 * @param string   $html     HTML id prefix.
	 * @param Settings $settings Stored settings.
	 * @return void
	 */
	private static function render_checkbox_group( Feature $feature, $first, $html, Settings $settings ) {
		$id      = $feature->id();
		$fields  = $feature->fields();
		$started = false;
		// 'files' => true on the first field: the labels are folders, shown in two columns, a long one cut in the middle.
		$files = ! empty( $fields[ $first ]['files'] );
		// 'rows_more' => N on the first field: only the first N boxes show, a "Full list" link under the group
		// opens the rest. Printed only when something is hidden.
		$fold_at = 0;
		$boxes   = 0;
		$folded  = false;
		$more_id = $html . '-' . str_replace( '_', '-', $first ) . '-more';
		$after   = isset( $fields[ $first ]['group_after'] ) ? $fields[ $first ]['group_after'] : array();
		foreach ( $fields as $field => $args ) {
			if ( $field === $first ) {
				$started = true;
				$fold_at = isset( $args['rows_more'] ) ? max( 1, (int) $args['rows_more'] ) : 0;
				$when    = self::when( $id, $args );
				printf(
					'<div class="hag2-fld"%3$s><b class="hag2-fld-l" id="%1$s-label">%2$s</b><fieldset class="hag-checks" aria-labelledby="%1$s-label">',
					esc_attr( $html . '-' . str_replace( '_', '-', $field ) ),
					esc_html( $args['group'] ),
					$when // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attributes escaped above.
				);
				self::hint_lines( isset( $args['group_hint'] ) ? $args['group_hint'] : array() );
			} elseif ( ! $started ) {
				continue;
			} elseif ( ! isset( $args['type'] ) || 'checkbox' !== $args['type'] || ! empty( $args['group'] ) ) {
				break;
			}
			if ( $files && $field === $first ) {
				echo '<div class="hag-check-files">';
			}
			// A name with a box of its own counts too and does not stay without the first box under it.
			$boxes += empty( $args['heading'] ) ? 1 : 2;
			if ( $fold_at && ! $folded && $boxes > $fold_at ) {
				$folded = true;
				echo $files ? '</div>' : '';
				printf( '<div class="hag-help-more" id="%s">', esc_attr( $more_id ) );
				echo $files ? '<div class="hag-check-files">' : '';
			}
			if ( ! empty( $args['heading'] ) ) {
				// A name with several boxes under it: its box ticks or clears them all (admin.js) and is not saved itself.
				$all = true;
				foreach ( $fields as $other => $other_args ) {
					if ( isset( $other_args['under'] ) && $other_args['under'] === $args['heading'] ) {
						$all = $all && '1' === $settings->field( $id, $other, $other_args['default'] );
					}
				}
				printf(
					'<p class="hag-check-field hag-check-name"><label><input type="checkbox" class="hide-if-no-js" data-hag-all="%1$s"%2$s> <strong>%1$s</strong></label></p>',
					esc_attr( (string) $args['heading'] ),
					checked( $all, true, false )
				);
			}
			$name     = Settings::OPTION . '[fields][' . $id . '][' . $field . ']';
			$field_id = $html . '-' . str_replace( '_', '-', $field );
			$has_hint = ! empty( $args['description'] );
			$is_on    = '1' === $settings->field( $id, $field, $args['default'] );
			$label    = $files ? self::file_name( (string) $args['label'] ) : esc_html( $args['label'] );
			if ( ! empty( $args['label_strong'] ) ) {
				$label = '<strong>' . esc_html( (string) $args['label_strong'] ) . '</strong> (' . $label . ')';
			} elseif ( ! empty( $args['under'] ) ) {
				$label = '<span class="screen-reader-text">' . esc_html( (string) $args['under'] ) . ' </span>' . $label;
			} elseif ( ! empty( $args['label_bold'] ) ) {
				$label = '<strong>' . esc_html( (string) $args['label_bold'] ) . '</strong> ' . $label; // The start of the label in bold.
			}
			printf(
				'<p class="%6$s"><input type="hidden" name="%1$s" value="0"><label for="%2$s"><input type="checkbox" id="%2$s" name="%1$s" value="1"%3$s%4$s%7$s> %5$s</label>',
				esc_attr( $name ),
				esc_attr( $field_id ),
				checked( $is_on, true, false ),
				$has_hint ? ' aria-describedby="' . esc_attr( $field_id . '-help' ) . '"' : '',
				$label, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- both parts escaped above.
				empty( $args['under'] ) ? 'hag-check-field' : 'hag-check-field hag-check-more', // 'under': one of several boxes under the name.
				empty( $args['under'] ) ? '' : ' data-hag-under="' . esc_attr( (string) $args['under'] ) . '"'
			);
			if ( $has_hint ) {
				// 'description_checked': the note for the ticked box; admin.js swaps the two notes on a click.
				$swap = '';
				if ( isset( $args['description_checked'] ) ) {
					$swap = sprintf( ' data-hag-on="%s" data-hag-off="%s"', esc_attr( (string) $args['description_checked'] ), esc_attr( (string) $args['description'] ) );
				}
				if ( ! empty( $args['tone_off'] ) ) {
					$swap        .= ' data-hag-tone="hag-tone-' . esc_attr( (string) $args['tone_off'] ) . '"';
					$args['tone'] = $is_on ? null : $args['tone_off'];
				}
				printf(
					' <span class="hag-found%4$s" id="%1$s"%2$s>%3$s</span>',
					esc_attr( $field_id . '-help' ),
					$swap, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attributes escaped above.
					esc_html( $is_on && isset( $args['description_checked'] ) ? (string) $args['description_checked'] : (string) $args['description'] ),
					isset( $args['tone'] ) ? ' hag-tone-' . esc_attr( (string) $args['tone'] ) : '' // Green without it; 'mute' is grey, 'warn' is orange, 'bad' is red.
				);
			}
			if ( isset( $args['verdict'] ) ) {
				// What the check found, on its own line: array( text, tone ).
				printf( ' <span class="hag-found hag-tone-%1$s">%2$s</span>', esc_attr( (string) $args['verdict'][1] ), esc_html( (string) $args['verdict'][0] ) );
			}
			echo '</p>';
		}
		echo $files ? '</div>' : '';
		if ( $folded ) {
			// Without JavaScript the rest shows and the link is hidden.
			echo '</div>';
			self::print_full_list_link( $more_id );
		}
		self::hint_lines( $after, 'description hag-info-after' );
		echo '</fieldset></div>';
	}

	/**
	 * The "Full list" / "Collapse the list" link under a folded list (admin.js swaps the texts).
	 *
	 * @param string $target HTML id of the folded part.
	 * @return void
	 */
	public static function print_full_list_link( $target ) {
		echo '<p class="hag-info-toggle hide-if-no-js">' . self::full_list_button( $target ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in full_list_button().
	}

	/**
	 * The "Full list" button itself (hidden without JavaScript, then the whole list shows).
	 *
	 * @param string $target HTML id of the folded part.
	 * @return string
	 */
	private static function full_list_button( $target ) {
		return sprintf(
			'<button type="button" class="button-link hag-help-toggle hide-if-no-js" aria-expanded="false" aria-controls="%1$s" data-hag-show="%2$s" data-hag-hide="%3$s">%2$s</button>',
			esc_attr( $target ),
			esc_attr__( 'Full list', 'helloadmin-guard' ),
			esc_attr__( 'Collapse the list', 'helloadmin-guard' )
		);
	}

	/**
	 * The exact server rules of a setting: folded for Apache (the plugin writes them), open on other servers (copy them).
	 *
	 * @param Feature $feature Feature.
	 * @param bool    $manual  True if the admin has to add the rules by hand.
	 * @return void
	 */
	public static function render_rules( Feature $feature, $manual ) {
		// Such settings work in PHP; their server rules only do the same earlier (and for static files).
		$extra   = ! $feature instanceof Htaccess_Feature;
		$server  = Htaccess::server();
		$written = 'apache' === $server && ! $extra && ! $manual;
		if ( 'nginx' === $server ) {
			$label = $extra ? __( 'Optional: the same for Nginx, to add to the server block', 'helloadmin-guard' ) : __( 'Rules to add to the server block, above the PHP location', 'helloadmin-guard' );
			$lines = $feature->nginx_rules();
		} elseif ( 'apache' === $server ) {
			if ( $extra ) {
				$label = Htaccess::writable() ? __( 'Also added to .htaccess, so the server answers before PHP starts', 'helloadmin-guard' ) : __( 'Optional: the same in .htaccess, to add by hand', 'helloadmin-guard' );
			} else {
				$label = $manual ? __( 'Rules to add to .htaccess by hand', 'helloadmin-guard' ) : __( 'Rules the plugin adds to .htaccess', 'helloadmin-guard' );
			}
			$lines = $feature->apache_rules();
		} else {
			if ( ! $extra ) {
				echo '<p class="description">' . esc_html__( 'This setting needs Apache, LiteSpeed or Nginx.', 'helloadmin-guard' ) . '</p>';
			}
			return;
		}
		if ( ! $lines ) {
			return;
		}
		printf(
			'<details class="hag-rules"%s><summary>%s</summary>%s<pre><code>%s</code></pre></details>',
			$manual && ! $extra ? ' open' : '',
			esc_html( $label ),
			$written ? '<p class="description">' . esc_html__( 'Before every change the plugin keeps a copy of the file and then opens your home page; if the page answers with a server error, the old file is put back.', 'helloadmin-guard' ) . '</p>' : '',
			esc_html( implode( "\n", $lines ) )
		);
	}
}
