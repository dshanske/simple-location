<?php
/**
 * Venues that have closed.
 *
 * @package Simple_Location
 */

defined( 'ABSPATH' ) || exit;

add_action( 'init', array( 'Sloc_Venue_Status', 'init' ) );

/**
 * Venues that have closed: the date a venue closed, and what a venue provider reports about it.
 *
 * A venue is closed only when its user says so, with the date it closed. A venue provider that knows which places
 * have closed, such as Thereabouts, can be asked, from the venue's screen or with a bulk action in the Venues list.
 * Its answer is kept as a report for the user to review: open data can be wrong or out of date, so it never closes a
 * venue by itself. A venue the provider no longer has is noted as not found, which isn't taken to mean it closed.
 *
 * A closed venue keeps its posts. Its page says it closed, and it is left out of venue searches for times after it
 * closed; for a time before, such as a backdated post, it is listed as closed.
 *
 * @since 6.6.0
 */
class Sloc_Venue_Status {

	/**
	 * Meta key holding the date the venue closed, as Y-m-d.
	 *
	 * @since 6.6.0
	 * @var string
	 */
	const CLOSED_KEY = 'venue_closed';

	/**
	 * Meta key holding the last venue provider report.
	 *
	 * @since 6.6.0
	 * @var string
	 */
	const REPORT_KEY = '_venue_provider_status';

	/**
	 * Action that checks one venue with its provider.
	 *
	 * @since 6.6.0
	 * @var string
	 */
	const ACTION = 'sloc_check_venue';

	/**
	 * Statuses a provider can report: open, closed, temporarily closed, or not found.
	 *
	 * @since 6.6.0
	 * @var string[]
	 */
	const STATUSES = array( 'open', 'closed', 'temporarily_closed', 'not_found' );

	/**
	 * Registers the meta and hooks.
	 *
	 * @since 6.6.0
	 */
	public static function init() {
		register_meta(
			'post',
			self::CLOSED_KEY,
			array(
				'object_subtype'    => 'venue',
				'type'              => 'string',
				'description'       => __( 'Date the venue closed', 'simple-location' ),
				'single'            => true,
				'show_in_rest'      => true,
				'sanitize_callback' => array( __CLASS__, 'sanitize_date' ),
			)
		);
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle_check' ) );
		add_filter( 'bulk_actions-edit-venue', array( __CLASS__, 'register_bulk_action' ) );
		add_filter( 'handle_bulk_actions-edit-venue', array( __CLASS__, 'handle_bulk_action' ), 10, 3 );
		add_action( 'admin_notices', array( __CLASS__, 'admin_notices' ) );
		add_filter( 'manage_venue_posts_columns', array( __CLASS__, 'add_column' ) );
		add_action( 'manage_venue_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
		// A theme that supports Simple Location shows it itself, with closed_html().
		if ( ! current_theme_supports( 'simple-location' ) ) {
			add_filter( 'the_content', array( __CLASS__, 'venue_content' ), 12 );
		}
	}

	/**
	 * Sanitizes a closing date.
	 *
	 * @since 6.6.0
	 *
	 * @param mixed $value Date, as Y-m-d.
	 * @return string Date, or an empty string for anything that isn't a real date.
	 */
	public static function sanitize_date( $value ) {
		if ( ! is_string( $value ) || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', trim( $value ), $match ) ) {
			return '';
		}
		return checkdate( (int) $match[2], (int) $match[3], (int) $match[1] ) ? trim( $value ) : '';
	}

	/**
	 * Returns the date a venue closed.
	 *
	 * @since 6.6.0
	 *
	 * @param int|WP_Post $venue Venue.
	 * @return string Date as Y-m-d, or an empty string for a venue that hasn't closed.
	 */
	public static function closed_date( $venue ) {
		$venue = get_post( $venue );
		return $venue ? self::sanitize_date( get_post_meta( $venue->ID, self::CLOSED_KEY, true ) ) : '';
	}

	/**
	 * Whether a venue had closed at a time: on or after the day it closed, in the site's timezone.
	 *
	 * @since 6.6.0
	 *
	 * @param int|WP_Post $venue Venue.
	 * @param mixed       $time  Optional. Time; see Venue_Provider::sanitize_time(). Default null, now.
	 * @return bool
	 */
	public static function is_closed_at( $venue, $time = null ) {
		$date = self::closed_date( $venue );
		if ( '' === $date ) {
			return false;
		}
		$time   = Venue_Provider::sanitize_time( $time ) ?? new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) );
		$closed = new DateTimeImmutable( $date . ' 00:00:00', wp_timezone() );
		return $time >= $closed;
	}

	/**
	 * Returns the last report of the venue providers about a venue.
	 *
	 * @since 6.6.0
	 *
	 * @param int $venue_id Venue ID.
	 * @return array Report, empty if it was never checked: 'status', one of STATUSES; 'provider', the provider's slug;
	 *               'checked', when, in ISO 8601; and for a closed status, 'reported', the day it was first reported
	 *               closed, as Y-m-d.
	 */
	public static function report( $venue_id ) {
		$report = get_post_meta( (int) $venue_id, self::REPORT_KEY, true );
		if ( ! is_array( $report ) || ! in_array( $report['status'] ?? null, self::STATUSES, true ) ) {
			return array();
		}
		return array_filter(
			array(
				'status'   => $report['status'],
				'provider' => is_string( $report['provider'] ?? null ) ? $report['provider'] : '',
				'checked'  => is_string( $report['checked'] ?? null ) ? $report['checked'] : '',
				'reported' => self::sanitize_date( $report['reported'] ?? '' ),
			)
		);
	}

	/**
	 * Whether a venue provider can look up a place by its identifier.
	 *
	 * @since 6.6.0
	 *
	 * @param Venue_Provider $provider Provider.
	 * @return bool
	 */
	public static function can_check( $provider ) {
		if ( ! $provider instanceof Venue_Provider ) {
			return false;
		}
		$method = new ReflectionMethod( $provider, 'venue' );
		return 'Venue_Provider' !== $method->getDeclaringClass()->getName();
	}

	/**
	 * Returns the venue providers that can check venues, in the venue chain's order.
	 *
	 * @since 6.6.0
	 *
	 * @return Venue_Provider[]
	 */
	public static function providers() {
		$providers = array();
		foreach ( Sloc_Provider_Chain::configured( 'venue' ) as $slug ) {
			$provider = Loc_Config::venue_provider( $slug );
			if ( self::can_check( $provider ) ) {
				$providers[] = $provider;
			}
		}
		return $providers;
	}

	/**
	 * Asks the venue providers about a venue, by each of its identifiers, and keeps their report.
	 *
	 * The first provider that knows the venue reports whether it is open, closed or temporarily closed. When the
	 * place's identifier at the provider has changed, such as after a rebuild, the new one is added to the venue.
	 * When a provider doesn't know any of the venue's identifiers, it is reported as not found. The venue's own
	 * closing date isn't changed.
	 *
	 * @since 6.6.0
	 *
	 * @param int $venue_id Venue ID.
	 * @return array|WP_Error The report; see report(). Or an error: `no_provider` without a provider that can check
	 *                        venues, `no_identifier` for a venue none of whose identifiers a provider gave, or the
	 *                        provider's, such as a refused key, in which case nothing is kept.
	 */
	public static function check( $venue_id ) {
		$providers = self::providers();
		if ( empty( $providers ) ) {
			return new WP_Error( 'no_provider', __( 'None of your venue providers can check venues.', 'simple-location' ), array( 'status' => 400 ) );
		}
		$uids = array_values( array_filter( get_post_meta( (int) $venue_id, Post_Venue::UID_KEY, false ), 'is_string' ) );
		if ( empty( $uids ) ) {
			return new WP_Error( 'no_identifier', __( 'This venue wasn\'t found with a venue provider, so there is nothing to check.', 'simple-location' ), array( 'status' => 400 ) );
		}
		$status = 'not_found';
		$slug   = $providers[0]->get_slug();
		foreach ( $providers as $provider ) {
			foreach ( $uids as $uid ) {
				$card = $provider->venue( $uid );
				if ( is_wp_error( $card ) && 'not_found' === $card->get_error_code() ) {
					continue;
				}
				if ( is_wp_error( $card ) ) {
					return $card;
				}
				$status = in_array( $card['status'] ?? '', array( 'closed', 'temporarily_closed' ), true ) ? $card['status'] : 'open';
				$slug   = $provider->get_slug();
				// The place's current identifier, and its aliases, if they changed.
				$card['provider'] = $slug;
				Post_Venue::add_venue_sources( $venue_id, $card, array() );
				break 2;
			}
		}
		$previous = self::report( $venue_id );
		$report   = array(
			'status'   => $status,
			'provider' => $slug,
			'checked'  => gmdate( 'c' ),
		);
		if ( in_array( $status, array( 'closed', 'temporarily_closed' ), true ) ) {
			$report['reported'] = ( ! empty( $previous['reported'] ) && in_array( $previous['status'], array( 'closed', 'temporarily_closed' ), true ) ) ? $previous['reported'] : wp_date( 'Y-m-d' );
		}
		update_post_meta( (int) $venue_id, self::REPORT_KEY, $report );
		return self::report( $venue_id );
	}

	/**
	 * Returns a description of a provider report.
	 *
	 * @since 6.6.0
	 *
	 * @param array $report Report; see report().
	 * @return string Text, or an empty string without a report.
	 */
	public static function report_text( $report ) {
		if ( empty( $report['status'] ) ) {
			return '';
		}
		$providers = Loc_Config::venue_providers();
		$name      = $providers[ $report['provider'] ?? '' ]['name'] ?? ( $report['provider'] ?? '' );
		$checked   = empty( $report['checked'] ) ? '' : wp_date( get_option( 'date_format' ), strtotime( $report['checked'] ) );
		$reported  = empty( $report['reported'] ) ? '' : mysql2date( get_option( 'date_format' ), $report['reported'] );
		switch ( $report['status'] ) {
			case 'closed':
				/* translators: 1: Venue provider name. 2: Date first reported closed. 3: Date last checked. */
				return sprintf( __( '%1$s reports this venue closed, since %2$s (checked %3$s).', 'simple-location' ), $name, $reported, $checked );
			case 'temporarily_closed':
				/* translators: 1: Venue provider name. 2: Date first reported closed. 3: Date last checked. */
				return sprintf( __( '%1$s reports this venue temporarily closed, since %2$s (checked %3$s).', 'simple-location' ), $name, $reported, $checked );
			case 'not_found':
				/* translators: 1: Venue provider name. 2: Date last checked. */
				return sprintf( __( '%1$s doesn\'t have this venue (checked %2$s). That doesn\'t mean it closed: it may be outside the regions the provider has now, or its data changed.', 'simple-location' ), $name, $checked );
			default:
				/* translators: 1: Venue provider name. 2: Date last checked. */
				return sprintf( __( '%1$s reports this venue open (checked %2$s).', 'simple-location' ), $name, $checked );
		}
	}

	/**
	 * Returns the URL that checks a venue with its provider.
	 *
	 * @since 6.6.0
	 *
	 * @param int $venue_id Venue ID.
	 * @return string URL.
	 */
	public static function check_url( $venue_id ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => self::ACTION,
					'venue'  => (int) $venue_id,
				),
				admin_url( 'admin-post.php' )
			),
			self::ACTION . '_' . (int) $venue_id
		);
	}

	/**
	 * Echoes the venue screen's fields: the closing date, the provider's report, and the check link.
	 *
	 * @since 6.6.0
	 *
	 * @param int $venue_id Venue ID.
	 */
	public static function fields( $venue_id ) {
		$closed = self::closed_date( $venue_id );
		$report = self::report( $venue_id );
		printf(
			'<label for="%1$s">%2$s <input class="widefat" type="date" name="%1$s" id="%1$s" value="%3$s" aria-describedby="venue-closed-description" /></label>',
			esc_attr( self::CLOSED_KEY ),
			esc_html__( 'Closed On:', 'simple-location' ),
			esc_attr( $closed )
		);
		printf( '<p class="description" id="venue-closed-description">%s</p>', esc_html__( 'Leave empty while the venue is open. A closed venue keeps its posts, and is only offered for posts from before it closed.', 'simple-location' ) );
		if ( ! empty( $report ) ) {
			printf( '<p class="sloc-venue-report">%s</p>', esc_html( self::report_text( $report ) ) );
			if ( '' === $closed && ! empty( $report['reported'] ) ) {
				printf(
					'<p><button type="submit" class="button" name="venue_closed_confirm" value="%1$s">%2$s</button></p>',
					esc_attr( $report['reported'] ),
					/* translators: %s: Date. */
					esc_html( sprintf( __( 'Mark Closed On %s', 'simple-location' ), mysql2date( get_option( 'date_format' ), $report['reported'] ) ) )
				);
			}
		}
		if ( ! empty( self::providers() ) && ! empty( get_post_meta( $venue_id, Post_Venue::UID_KEY, false ) ) ) {
			printf( '<p><a class="button" href="%1$s">%2$s</a></p>', esc_url( self::check_url( $venue_id ) ), esc_html__( 'Check with Venue Provider', 'simple-location' ) );
		}
	}

	/**
	 * Saves the closing date from the venue screen. Called by Geo_Base::save_post_meta(), which checks the nonce and
	 * the user's permission.
	 *
	 * Confirming a provider's report closes the venue on the day it was first reported closed, unless a date is given.
	 *
	 * @since 6.6.0
	 *
	 * @param int   $venue_id Venue ID.
	 * @param array $input    Form input, unslashed.
	 */
	public static function save( $venue_id, $input ) {
		if ( ! array_key_exists( self::CLOSED_KEY, $input ) && ! array_key_exists( 'venue_closed_confirm', $input ) ) {
			return;
		}
		$date = self::sanitize_date( $input[ self::CLOSED_KEY ] ?? '' );
		if ( '' === $date ) {
			$date = self::sanitize_date( $input['venue_closed_confirm'] ?? '' );
		}
		if ( '' === $date ) {
			delete_post_meta( $venue_id, self::CLOSED_KEY );
		} else {
			update_post_meta( $venue_id, self::CLOSED_KEY, $date );
		}
	}

	/**
	 * Checks one venue from its screen, and returns there.
	 *
	 * @since 6.6.0
	 */
	public static function handle_check() {
		$venue_id = isset( $_GET['venue'] ) ? (int) $_GET['venue'] : 0;
		check_admin_referer( self::ACTION . '_' . $venue_id );
		if ( 'venue' !== get_post_type( $venue_id ) || ! current_user_can( 'edit_post', $venue_id ) ) {
			wp_die( esc_html__( 'You can\'t check this venue.', 'simple-location' ), 403 );
		}
		$result = self::check( $venue_id );
		$arg    = is_wp_error( $result ) ? 'error:' . $result->get_error_code() : $result['status'];
		wp_safe_redirect( add_query_arg( 'sloc_venue_checked', rawurlencode( $arg ), get_edit_post_link( $venue_id, 'url' ) ) );
		exit;
	}

	/**
	 * Adds the bulk action to the Venues list.
	 *
	 * @since 6.6.0
	 *
	 * @param array $actions Bulk actions.
	 * @return array Bulk actions.
	 */
	public static function register_bulk_action( $actions ) {
		$actions[ self::ACTION ] = __( 'Check with Venue Provider', 'simple-location' );
		return $actions;
	}

	/**
	 * Checks the venues chosen in the Venues list.
	 *
	 * @since 6.6.0
	 *
	 * @param string $redirect_to Where to return.
	 * @param string $action      Bulk action.
	 * @param int[]  $post_ids    Venues.
	 * @return string Where to return, with the counts.
	 */
	public static function handle_bulk_action( $redirect_to, $action, $post_ids ) {
		if ( self::ACTION !== $action ) {
			return $redirect_to;
		}
		$counts = array_fill_keys( array_merge( self::STATUSES, array( 'failed' ) ), 0 );
		foreach ( (array) $post_ids as $post_id ) {
			if ( ! current_user_can( 'edit_post', $post_id ) ) {
				continue;
			}
			$result = self::check( (int) $post_id );
			++$counts[ is_wp_error( $result ) ? 'failed' : $result['status'] ];
		}
		return add_query_arg( 'sloc_venues_checked', implode( ',', $counts ), $redirect_to );
	}

	/**
	 * Shows the result of a check.
	 *
	 * @since 6.6.0
	 */
	public static function admin_notices() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only reads the result the check's redirect added, to show a notice.
		if ( isset( $_GET['sloc_venue_checked'] ) ) {
			$result = sanitize_text_field( wp_unslash( $_GET['sloc_venue_checked'] ) );
			$post   = isset( $_GET['post'] ) ? (int) $_GET['post'] : 0;
			if ( 0 === strpos( $result, 'error:' ) ) {
				$message = __( 'The venue couldn\'t be checked. See the venue provider errors, if any, and try again later.', 'simple-location' );
				$codes   = array(
					'error:no_provider'   => __( 'None of your venue providers can check venues.', 'simple-location' ),
					'error:no_identifier' => __( 'This venue wasn\'t found with a venue provider, so there is nothing to check.', 'simple-location' ),
				);
				wp_admin_notice( $codes[ $result ] ?? $message, array( 'type' => 'error' ) );
			} elseif ( $post && in_array( $result, self::STATUSES, true ) ) {
				wp_admin_notice( self::report_text( self::report( $post ) ), array( 'type' => 'info' ) );
			}
		}
		if ( isset( $_GET['sloc_venues_checked'] ) ) {
			$counts = array_map( 'intval', explode( ',', sanitize_text_field( wp_unslash( $_GET['sloc_venues_checked'] ) ) ) );
			$counts = array_pad( $counts, 5, 0 );
			wp_admin_notice(
				sprintf(
					/* translators: 1: Venues open. 2: Closed. 3: Temporarily closed. 4: Not found. 5: Not checked. */
					__( 'Venues checked. Open: %1$d. Reported closed: %2$d. Temporarily closed: %3$d. Not found: %4$d. Not checked: %5$d. Reports are shown in the Status column; a venue is only closed once you mark it closed.', 'simple-location' ),
					$counts[0],
					$counts[1],
					$counts[2],
					$counts[3],
					$counts[4]
				),
				array( 'type' => 'info' )
			);
		}
		// phpcs:enable
	}

	/**
	 * Adds the Status column to the Venues list.
	 *
	 * @since 6.6.0
	 *
	 * @param array $columns Columns.
	 * @return array Columns.
	 */
	public static function add_column( $columns ) {
		$columns['venue_status'] = __( 'Status', 'simple-location' );
		return $columns;
	}

	/**
	 * Echoes a venue's Status column: its closing date, or the provider's report.
	 *
	 * @since 6.6.0
	 *
	 * @param string $column  Column.
	 * @param int    $post_id Venue ID.
	 */
	public static function column( $column, $post_id ) {
		if ( 'venue_status' !== $column ) {
			return;
		}
		$closed = self::closed_date( $post_id );
		if ( '' !== $closed ) {
			/* translators: %s: Date. */
			echo esc_html( sprintf( __( 'Closed on %s', 'simple-location' ), mysql2date( get_option( 'date_format' ), $closed ) ) );
			return;
		}
		$report = self::report( $post_id );
		$labels = array(
			'closed'             => __( 'Reported closed', 'simple-location' ),
			'temporarily_closed' => __( 'Reported temporarily closed', 'simple-location' ),
			'not_found'          => __( 'Not found at provider', 'simple-location' ),
		);
		echo esc_html( $labels[ $report['status'] ?? '' ] ?? '—' );
	}

	/**
	 * Returns the notice that a venue closed, for its page.
	 *
	 * @since 6.6.0
	 *
	 * @param int $venue_id Venue ID.
	 * @return string HTML, or an empty string for a venue that hasn't closed.
	 */
	public static function closed_html( $venue_id ) {
		$closed = self::closed_date( $venue_id );
		if ( '' === $closed ) {
			return '';
		}
		return sprintf(
			'<p class="venue-closed"><time datetime="%1$s">%2$s</time></p>',
			esc_attr( $closed ),
			/* translators: %s: Date. */
			esc_html( sprintf( __( 'Closed on %s', 'simple-location' ), mysql2date( get_option( 'date_format' ), $closed ) ) )
		);
	}

	/**
	 * Says on a venue's page that it closed.
	 *
	 * @since 6.6.0
	 *
	 * @param string $content Content.
	 * @return string Content.
	 */
	public static function venue_content( $content ) {
		$venue_id = get_the_ID();
		if ( ! $venue_id || 'venue' !== get_post_type( $venue_id ) ) {
			return $content;
		}
		return self::closed_html( $venue_id ) . $content;
	}
}
