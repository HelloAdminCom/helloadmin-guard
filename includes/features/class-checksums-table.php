<?php
/**
 * The File check tab: every file the last check found, as a WordPress list table.
 *
 * @package HelloAdmin\Guard
 */

namespace HelloAdmin\Guard\Features;

use HelloAdmin\Guard\Admin_Page;
use HelloAdmin\Guard\Mail;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( '\WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * One row per file: WordPress or plugin, problem, the time the file was changed on the server. Filters by group and
 * problem, search in the path, sorting by every column. The rows come from the stored result of the last check.
 */
class Checksums_Table extends \WP_List_Table {

	/**
	 * Rows per page.
	 */
	const PER_PAGE = 50;

	/**
	 * Problem kinds in the stored result.
	 */
	const KINDS = array( 'modified', 'missing', 'extra' );

	/**
	 * Sets the names of the table.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'hag-file',
				'plural'   => 'hag-files',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Problem names.
	 *
	 * @return array<string, string>
	 */
	private static function kind_names() {
		return array(
			'modified' => __( 'Differs from WordPress.org', 'helloadmin-guard' ),
			'missing'  => __( 'Missing on this site', 'helloadmin-guard' ),
			'extra'    => __( 'Extra PHP file', 'helloadmin-guard' ),
		);
	}

	/**
	 * Groups of the last check: WordPress and each plugin, with the folder their paths start from.
	 *
	 * @return array<string, array{label: string, dir: string, res: array<string, mixed>}>
	 */
	private static function groups() {
		$result = get_option( Checksums::RESULT_OPTION );
		if ( ! is_array( $result ) || empty( $result['checked'] ) ) {
			return array();
		}
		$groups = array();
		$core   = isset( $result['core'] ) ? (array) $result['core'] : array();
		if ( ! empty( $core['ok'] ) ) {
			$groups['core'] = array(
				/* translators: %s: WordPress version. */
				'label' => sprintf( __( 'WordPress core %s', 'helloadmin-guard' ), isset( $result['version'] ) ? (string) $result['version'] : '' ),
				'dir'   => ABSPATH,
				'res'   => $core,
			);
		}
		foreach ( isset( $result['plugins'] ) ? (array) $result['plugins'] : array() as $file => $res ) {
			$groups[ (string) $file ] = array(
				'label' => $res['name'] . ' ' . $res['version'],
				'dir'   => trailingslashit( WP_PLUGIN_DIR . '/' . dirname( (string) $file ) ),
				'res'   => (array) $res,
			);
		}
		return $groups;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return array<string, string>
	 */
	public function get_columns() {
		return array(
			'file'  => __( 'File', 'helloadmin-guard' ),
			'group' => __( 'Component', 'helloadmin-guard' ),
			'kind'  => __( 'Problem', 'helloadmin-guard' ),
			'mtime' => __( 'Changed', 'helloadmin-guard' ) . '<strong>*</strong>',
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return array<string, array{0: string, 1: bool}>
	 */
	protected function get_sortable_columns() {
		return array(
			'file'  => array( 'file', false ),
			'group' => array( 'group', false ),
			'kind'  => array( 'kind', false ),
			'mtime' => array( 'mtime', true ),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return string
	 */
	protected function get_primary_column_name() {
		return 'file';
	}

	/**
	 * A read-only filter from the address.
	 *
	 * @param string $name Query variable.
	 * @return string
	 */
	private static function query( $name ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		return isset( $_GET[ $name ] ) && is_string( $_GET[ $name ] ) ? sanitize_text_field( wp_unslash( $_GET[ $name ] ) ) : '';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return void
	 */
	public function prepare_items() {
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), $this->get_primary_column_name() );

		$only_group = self::query( 'hag_group' );
		$only_kind  = self::query( 'hag_kind' );
		$search     = strtolower( trim( self::query( 's' ) ) );

		$rows = array();
		foreach ( self::groups() as $key => $group ) {
			if ( '' !== $only_group && $only_group !== $key ) {
				continue;
			}
			foreach ( self::KINDS as $kind ) {
				if ( '' !== $only_kind && $only_kind !== $kind ) {
					continue;
				}
				foreach ( isset( $group['res'][ $kind ] ) ? (array) $group['res'][ $kind ] : array() as $path ) {
					$path = (string) $path;
					if ( '' !== $search && false === strpos( strtolower( $path ), $search ) ) {
						continue;
					}
					$full   = $group['dir'] . $path;
					$rows[] = array(
						'file'  => $path,
						'key'   => $key,
						'group' => $group['label'],
						'kind'  => $kind,
						'mtime' => 'missing' !== $kind && is_file( $full ) ? (int) filemtime( $full ) : 0,
					);
				}
			}
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only sorting.
		$orderby = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'mtime';
		$order   = isset( $_GET['order'] ) ? ( 'asc' === strtolower( sanitize_key( wp_unslash( $_GET['order'] ) ) ) ? 1 : -1 ) : ( 'mtime' === $orderby ? -1 : 1 );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( ! in_array( $orderby, array( 'file', 'group', 'kind', 'mtime' ), true ) ) {
			$orderby = 'mtime';
		}
		usort(
			$rows,
			static function ( $a, $b ) use ( $orderby, $order ) {
				$cmp = 'mtime' === $orderby ? ( $a['mtime'] <=> $b['mtime'] ) : strcasecmp( $a[ $orderby ], $b[ $orderby ] );
				return $order * ( 0 !== $cmp ? $cmp : strcasecmp( $a['file'], $b['file'] ) );
			}
		);

		$total       = count( $rows );
		$this->items = array_slice( $rows, ( $this->get_pagenum() - 1 ) * self::PER_PAGE, self::PER_PAGE );
		$this->set_pagination_args(
			array(
				'total_items' => $total,
				'per_page'    => self::PER_PAGE,
			)
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return void
	 */
	public function no_items() {
		$result = get_option( Checksums::RESULT_OPTION );
		if ( ! is_array( $result ) || empty( $result['checked'] ) ) {
			// No finished check yet (or a new one is running): nothing to list, and nothing to promise either.
			esc_html_e( 'The list appears here when a check finishes.', 'helloadmin-guard' );
			return;
		}
		esc_html_e( 'No problem files: everything the last check read matches WordPress.org.', 'helloadmin-guard' );
	}

	/**
	 * The group and problem filters above the table.
	 *
	 * @param string $which Top or bottom.
	 * @return void
	 */
	protected function extra_tablenav( $which ) {
		if ( 'top' !== $which ) {
			return;
		}
		$groups = array();
		foreach ( self::groups() as $key => $group ) {
			foreach ( self::KINDS as $kind ) {
				if ( ! empty( $group['res'][ $kind ] ) ) {
					$groups[ $key ] = $group['label'];
					break;
				}
			}
		}
		if ( ! $groups ) {
			return;
		}
		$current = self::query( 'hag_group' );
		echo '<div class="alignleft actions">';
		printf( '<label class="screen-reader-text" for="hag-group">%s</label>', esc_html__( 'Filter by component', 'helloadmin-guard' ) );
		echo '<select name="hag_group" id="hag-group">';
		printf( '<option value="">%s</option>', esc_html__( 'WordPress core and all plugins', 'helloadmin-guard' ) );
		foreach ( $groups as $key => $label ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $key ), selected( $current, $key, false ), esc_html( $label ) );
		}
		echo '</select>';
		$kind = self::query( 'hag_kind' );
		printf( '<label class="screen-reader-text" for="hag-kind">%s</label>', esc_html__( 'Filter by problem', 'helloadmin-guard' ) );
		echo '<select name="hag_kind" id="hag-kind">';
		printf( '<option value="">%s</option>', esc_html__( 'All problems', 'helloadmin-guard' ) );
		foreach ( self::kind_names() as $key => $label ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $key ), selected( $kind, $key, false ), esc_html( $label ) );
		}
		echo '</select>';
		submit_button( __( 'Filter', 'helloadmin-guard' ), '', 'hag_filter', false );
		// Search in the same row as the filters: WordPress's own search_box() floats on a row of its own above them.
		printf(
			'<label class="screen-reader-text" for="hag-checksums-search">%1$s</label><input type="search" id="hag-checksums-search" name="s" value="%2$s" placeholder="%3$s">',
			esc_attr__( 'Search files', 'helloadmin-guard' ),
			esc_attr( self::query( 's' ) ),
			esc_attr__( 'File or folder name', 'helloadmin-guard' )
		);
		submit_button( __( 'Search files', 'helloadmin-guard' ), '', 'hag_search', false );
		echo '</div>';
	}

	/**
	 * File column.
	 *
	 * @param array<string, mixed> $item Row.
	 * @return string
	 */
	protected function column_file( $item ) {
		return '<strong>' . esc_html( $item['file'] ) . '</strong>';
	}

	/**
	 * "Reinstall this version" for WordPress or a plugin, or '' when it cannot be done from here (see
	 * Checksums::reinstall_url()). Worked out once per group and look.
	 *
	 * @param string $key    Group: 'core' or a plugin file.
	 * @param bool   $button A button (above the table) instead of a link (under the name in a row).
	 * @return string
	 */
	private static function fix_link( $key, $button = false ) {
		static $links = array();
		$id           = $key . ( $button ? '|button' : '' );
		if ( isset( $links[ $id ] ) ) {
			return $links[ $id ];
		}
		$class = $button ? 'button ' : '';
		$text  = esc_html__( 'Reinstall this version', 'helloadmin-guard' );
		if ( 'core' === $key ) {
			// Dashboard → Updates has "Reinstall version X" for WordPress itself.
			$links[ $id ] = '' === Checksums::reinstall_blocker( 'core' ) ? sprintf( '<a class="%s" href="%s">%s</a>', esc_attr( trim( $class ) ), esc_url( self_admin_url( 'update-core.php' ) ), $text ) : '';
			return $links[ $id ];
		}
		$url          = Checksums::reinstall_url( $key );
		$links[ $id ] = '' === $url ? '' : sprintf(
			'<a class="%shag-confirm" href="%s" data-hag-confirm="%s">%s</a>',
			esc_attr( $class ),
			esc_url( $url ),
			esc_attr__( 'The plugin folder is replaced with a clean copy of this version from WordPress.org. Settings and data stay, the plugin stays active. Files that are not in this version are removed from its folder. Go on?', 'helloadmin-guard' ),
			$text
		);
		return $links[ $id ];
	}

	/**
	 * Other columns.
	 *
	 * @param array<string, mixed> $item        Row.
	 * @param string               $column_name Column.
	 * @return string
	 */
	protected function column_default( $item, $column_name ) {
		switch ( $column_name ) {
			case 'group':
				return esc_html( $item['group'] ) . $this->row_actions( array_filter( array( 'reinstall' => self::fix_link( (string) $item['key'] ) ) ) );
			case 'kind':
				$names = self::kind_names();
				return sprintf( '<span class="hag-file-%s">%s</span>', esc_attr( $item['kind'] ), esc_html( $names[ $item['kind'] ] ) );
			case 'mtime':
				return $item['mtime'] ? esc_html( Mail::time( (int) $item['mtime'] ) ) : '—';
		}
		return '';
	}

	/**
	 * Most component lines above the table; the rest are reached through the filter.
	 */
	const FIX_LINES = 5;

	/**
	 * One line per component with problems above the table, each with its "Reinstall this version" button, or the
	 * reason when there is none: the findings and their fix next to each other, not among the filters. With a
	 * component chosen in the filter only its line; otherwise WordPress core first, then the plugins with the most
	 * problem files, at most FIX_LINES.
	 *
	 * @return void
	 */
	private static function render_fix_lines() {
		$current = self::query( 'hag_group' );
		$lines   = array();
		foreach ( self::groups() as $key => $group ) {
			if ( '' !== $current && $current !== $key ) {
				continue;
			}
			$line = Checksums::summary_line( $group['label'], $group['res'] );
			if ( '' === $line ) {
				continue;
			}
			$count = 0;
			foreach ( self::KINDS as $kind ) {
				$count += isset( $group['res'][ $kind ] ) ? count( (array) $group['res'][ $kind ] ) : 0;
			}
			$lines[] = array(
				'key'   => (string) $key,
				'line'  => $line,
				'order' => 'core' === $key ? PHP_INT_MAX : $count,
			);
		}
		usort(
			$lines,
			static function ( $a, $b ) {
				return $b['order'] <=> $a['order'];
			}
		);
		foreach ( array_slice( $lines, 0, self::FIX_LINES ) as $item ) {
			$fix = self::fix_link( $item['key'], true );
			if ( '' === $fix ) {
				/* translators: 1: "No reinstall:" in bold, 2: reason, for example "file changes are turned off on this site". */
				$fix = '<span class="hag-fix-why">' . sprintf( esc_html__( '%1$s %2$s.', 'helloadmin-guard' ), '<strong>' . esc_html__( 'No reinstall:', 'helloadmin-guard' ) . '</strong>', esc_html( Checksums::reinstall_blocker( $item['key'] ) ) ) . '</span>';
			}
			printf(
				'<p class="hag-warning hag-fix-line"><span>%s</span>%s</p>',
				wp_kses( $item['line'], array( 'strong' => array() ) ),
				$fix // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
			);
		}
		$more = count( $lines ) - self::FIX_LINES;
		if ( $more > 0 ) {
			/* translators: %d: number of components not listed. */
			printf( '<p class="hag-warning hag-fix-line">%s</p>', esc_html( sprintf( _n( 'And %d more component: choose it in the filter below.', 'And %d more components: choose one in the filter below.', $more, 'helloadmin-guard' ), $more ) ) );
		}
	}

	/**
	 * The whole tab: the result line with "Check now", search, filters, table, note.
	 *
	 * @param Checksums $feature The File check feature.
	 * @return void
	 */
	public static function render_tab( Checksums $feature ) {
		$table = new self();
		$table->prepare_items();
		echo '<div class="hag-checksums-tab">';
		$feature->render_head( false );
		self::render_fix_lines();
		echo '<form method="get">';
		printf( '<input type="hidden" name="page" value="%s"><input type="hidden" name="tab" value="checksums">', esc_attr( Admin_Page::SLUG ) );
		$table->display();
		echo '</form>';
		printf(
			'<p class="description">%s</p>',
			sprintf(
				/* translators: %s: column name in bold. */
				esc_html__( '%s the time the file was last changed on the server. If it matches the time of an update, the update most likely stopped halfway: put back a full copy of WordPress or the plugin. If nobody updated anything at that time, someone changed the file: look at it before you replace it.', 'helloadmin-guard' ),
				/* translators: %s: column name. */
				'<strong>*' . esc_html( sprintf( __( '%s:', 'helloadmin-guard' ), __( 'Changed', 'helloadmin-guard' ) ) ) . '</strong>'
			)
		); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped parts.
		echo '</div>';
	}
}
