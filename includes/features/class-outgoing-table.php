<?php
/**
 * The Outgoing requests tab: every server the site contacted, as a WordPress list table.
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
 * One row per server and caller. Sorting by server, plugin, number of requests and last time; filter by plugin;
 * search in the server and plugin names. Everything comes from the stored list (at most Outgoing::MAX rows),
 * so sorting and filtering happen in PHP.
 */
class Outgoing_Table extends \WP_List_Table {

	/**
	 * Rows per page.
	 */
	const PER_PAGE = 50;

	/**
	 * Sets the names of the table.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'hag-server',
				'plural'   => 'hag-servers',
				'ajax'     => false,
			)
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return array<string, string>
	 */
	public function get_columns() {
		return array(
			'host'       => __( 'Server', 'helloadmin-guard' ),
			'who'        => __( 'Plugin', 'helloadmin-guard' ),
			'where'      => esc_html__( 'Place of the call', 'helloadmin-guard' ) . '<strong>*</strong>',
			'count'      => __( 'Requests', 'helloadmin-guard' ),
			'time'       => __( 'Average / longest', 'helloadmin-guard' ),
			'connection' => __( 'Connection', 'helloadmin-guard' ),
			'last'       => __( 'Last', 'helloadmin-guard' ),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return array<string, array{0: string, 1: bool}>
	 */
	protected function get_sortable_columns() {
		return array(
			'host'  => array( 'host', false ),
			'who'   => array( 'who', false ),
			'count' => array( 'count', true ),
			'last'  => array( 'last', true ),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return string
	 */
	protected function get_primary_column_name() {
		return 'host';
	}

	/**
	 * Selected plugin filter (a "who" key), or empty.
	 *
	 * @return string
	 */
	private function filter() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		return isset( $_GET['hag_who'] ) && is_string( $_GET['hag_who'] ) ? sanitize_text_field( wp_unslash( $_GET['hag_who'] ) ) : '';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return void
	 */
	public function prepare_items() {
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), $this->get_primary_column_name() );

		$rows = array();
		foreach ( Outgoing::stored() as $entry ) {
			$entry['who_name'] = Outgoing::who_name( $entry['who'] );
			$rows[]            = $entry;
		}

		$who = $this->filter();
		if ( '' !== $who ) {
			$rows = array_filter(
				$rows,
				static function ( $row ) use ( $who ) {
					return $row['who'] === $who;
				}
			);
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only search.
		$search = isset( $_GET['s'] ) && is_string( $_GET['s'] ) ? strtolower( trim( sanitize_text_field( wp_unslash( $_GET['s'] ) ) ) ) : '';
		if ( '' !== $search ) {
			$rows = array_filter(
				$rows,
				static function ( $row ) use ( $search ) {
					return false !== strpos( strtolower( $row['host'] ), $search ) || false !== strpos( strtolower( $row['who_name'] ), $search );
				}
			);
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only sorting.
		$orderby = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'count';
		$order   = isset( $_GET['order'] ) && 'asc' === strtolower( sanitize_key( wp_unslash( $_GET['order'] ) ) ) ? 1 : -1;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( ! in_array( $orderby, array( 'host', 'who', 'count', 'last' ), true ) ) {
			$orderby = 'count';
		}
		$key = 'who' === $orderby ? 'who_name' : $orderby;
		usort(
			$rows,
			static function ( $a, $b ) use ( $key, $order ) {
				$cmp = is_string( $a[ $key ] ) ? strcasecmp( $a[ $key ], $b[ $key ] ) : ( $a[ $key ] <=> $b[ $key ] );
				return $order * $cmp;
			}
		);

		$total       = count( $rows );
		$page        = $this->get_pagenum();
		$this->items = array_slice( $rows, ( $page - 1 ) * self::PER_PAGE, self::PER_PAGE );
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
		esc_html_e( 'No outside requests noted yet. Open a few admin pages and come back.', 'helloadmin-guard' );
	}

	/**
	 * The plugin filter above the table.
	 *
	 * @param string $which Top or bottom.
	 * @return void
	 */
	protected function extra_tablenav( $which ) {
		if ( 'top' !== $which ) {
			return;
		}
		$callers = array();
		foreach ( Outgoing::stored() as $entry ) {
			$callers[ $entry['who'] ] = Outgoing::who_name( $entry['who'] );
		}
		if ( count( $callers ) < 2 ) {
			return;
		}
		asort( $callers, SORT_NATURAL | SORT_FLAG_CASE );
		$current = $this->filter();
		echo '<div class="alignleft actions">';
		printf( '<label class="screen-reader-text" for="hag-who">%s</label>', esc_html__( 'Filter by plugin', 'helloadmin-guard' ) );
		echo '<select name="hag_who" id="hag-who">';
		printf( '<option value="">%s</option>', esc_html__( 'All plugins', 'helloadmin-guard' ) );
		foreach ( $callers as $who => $name ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $who ), selected( $current, $who, false ), esc_html( $name ) );
		}
		echo '</select>';
		submit_button( __( 'Filter', 'helloadmin-guard' ), '', 'hag_filter', false );
		echo '</div>';
	}

	/**
	 * Server column, with a WordPress.org / this site mark.
	 *
	 * @param array<string, mixed> $item Row.
	 * @return string
	 */
	protected function column_host( $item ) {
		$mark = '';
		if ( Outgoing::is_wordpress_org( $item['host'] ) ) {
			$mark = ' (WordPress.org)';
		} elseif ( Outgoing::is_this_site( $item['host'] ) ) {
			$mark = ' ' . __( '(this site)', 'helloadmin-guard' );
		}
		return '<strong>' . esc_html( $item['host'] ) . '</strong>' . esc_html( $mark );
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
			case 'who':
				return esc_html( $item['who_name'] );
			case 'where':
				$lines = Outgoing::where_text( $item['where'] );
				if ( $item['errors'] ) {
					$lines[] = sprintf( /* translators: %d: failed requests. */ _n( '(%d failed)', '(%d failed)', $item['errors'], 'helloadmin-guard' ), $item['errors'] );
				}
				return implode( '<br>', array_map( 'esc_html', $lines ) );
			case 'count':
				return esc_html( number_format_i18n( (int) $item['count'] ) );
			case 'time':
				/* translators: 1: average time, 2: longest time, in milliseconds. */
				return esc_html( sprintf( __( '%1$d / %2$d ms', 'helloadmin-guard' ), (int) round( $item['ms'] / max( 1, $item['count'] ) ), $item['max'] ) );
			case 'connection':
				return Outgoing::connection_html( $item );
			case 'last':
				return esc_html( Mail::time( (int) $item['last'] ) );
		}
		return '';
	}

	/**
	 * The whole tab: summary, search, table, "Clear the list".
	 *
	 * @return void
	 */
	public static function render_tab() {
		$table = new self();
		$table->prepare_items();
		echo '<div class="hag-outgoing-tab">';
		$summary = Outgoing::summary( true );
		if ( '' !== $summary ) {
			printf( '<p>%s</p>', wp_kses( $summary, array( 'strong' => array() ) ) );
		}
		echo '<form method="get">';
		printf( '<input type="hidden" name="page" value="%s"><input type="hidden" name="tab" value="outgoing">', esc_attr( Admin_Page::SLUG ) );
		$table->search_box( __( 'Search servers', 'helloadmin-guard' ), 'hag-outgoing' );
		$table->display();
		echo '</form>';
		printf(
			'<p class="description">%s</p>',
			sprintf(
				/* translators: %s: column name in bold. */
				esc_html__( '%s shows where the request was made and how many such requests there were. A request made on the inside pages of the admin panel or on the outside pages of the site makes that page wait for the answer of the outside server; background requests (WP-Cron) run in the background and make nobody wait. Requests made on the outside pages of the site make your visitors wait.', 'helloadmin-guard' ),
				/* translators: %s: column name. */
				'<strong>*' . esc_html( sprintf( __( '%s:', 'helloadmin-guard' ), __( 'Place of the call', 'helloadmin-guard' ) ) ) . '</strong>'
			)
		); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped parts.
		if ( Outgoing::stored() ) {
			printf(
				'<p><a class="button" href="%s">%s</a></p>',
				esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=' . Outgoing::ACTION ), Outgoing::ACTION ) ),
				esc_html__( 'Clear the list', 'helloadmin-guard' )
			);
		}
		echo '</div>';
	}
}
