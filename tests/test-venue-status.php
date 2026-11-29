<?php
/**
 * Tests for venues that have closed: the closing date, provider reports, and hiding closed venues (#881).
 *
 * @package Simple_Location
 */

/**
 * Venue status tests.
 */
class VenueStatusTest extends WP_UnitTestCase {
	use Sloc_Http_Mock;
	use Sloc_HTML_Assertions;

	/**
	 * Philadelphia City Hall, as the plugin and Thereabouts write it.
	 */
	const UID     = 'https://www.openstreetmap.org/relation/4720912';
	const UID_RAW = 'osm:relation/4720912';

	/**
	 * A Thereabouts server as the venue provider.
	 */
	public function set_up() {
		parent::set_up();
		$this->set_permalink_structure( '' );
		register_sloc_provider(
			new Venue_Provider_Thereabouts(
				array(
					'server' => 'https://venues.example.com',
					'api'    => 'KEY',
				)
			)
		);
		update_option( 'sloc_venue_provider', 'thereabouts' );
		update_option( 'sloc_venue_fallbacks', array() );
		update_option( 'timezone_string', 'America/New_York' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	/**
	 * Restores the providers.
	 */
	public function tear_down() {
		register_sloc_provider( new Venue_Provider_Thereabouts() );
		delete_option( 'sloc_venue_fallbacks' );
		update_option( 'timezone_string', '' );
		parent::tear_down();
	}

	/**
	 * Creates a venue at City Hall with its identifiers.
	 *
	 * @param string[] $uids Identifiers.
	 * @return int Venue ID.
	 */
	protected function venue( $uids = array( self::UID ) ) {
		$id = self::factory()->post->create(
			array(
				'post_type'  => 'venue',
				'post_title' => 'City Hall',
			)
		);
		foreach ( $uids as $uid ) {
			add_post_meta( $id, Post_Venue::UID_KEY, $uid );
		}
		set_post_geodata(
			$id,
			null,
			array(
				'latitude'   => 39.9524,
				'longitude'  => -75.1636,
				'visibility' => 'public',
			)
		);
		return $id;
	}

	/**
	 * Mocks the provider's answer for City Hall.
	 *
	 * @param array $item Changes to the venue in the answer.
	 * @param int   $code Optional. HTTP status. Default 200.
	 */
	protected function answer( $item = array(), $code = 200 ) {
		$body = array(
			'item'        => array_merge(
				array(
					'type'      => 'card',
					'uid'       => self::UID_RAW,
					'name'      => 'Philadelphia City Hall',
					'latitude'  => 39.9524,
					'longitude' => -75.1636,
				),
				$item
			),
			'attribution' => '© OpenStreetMap contributors',
		);
		$this->mock_http(
			array(
				'venues.example.com/v1/venue/' => array(
					'code' => $code,
					'body' => 200 === $code ? $body : array( 'error' => 'no' ),
				),
			)
		);
	}

	/**
	 * The closing date is a real date, and a venue had closed from the start of that day in the site's timezone.
	 */
	public function test_closed_date() {
		$this->assertSame( '2025-07-01', Sloc_Venue_Status::sanitize_date( ' 2025-07-01 ' ) );
		$this->assertSame( '', Sloc_Venue_Status::sanitize_date( '2025-02-30' ) );
		$this->assertSame( '', Sloc_Venue_Status::sanitize_date( 'yesterday' ) );
		$this->assertSame( '', Sloc_Venue_Status::sanitize_date( array() ) );

		$id = $this->venue();
		$this->assertSame( '', Sloc_Venue_Status::closed_date( $id ) );
		$this->assertFalse( Sloc_Venue_Status::is_closed_at( $id ) );

		update_post_meta( $id, Sloc_Venue_Status::CLOSED_KEY, '2025-07-01' );
		$this->assertSame( '2025-07-01', Sloc_Venue_Status::closed_date( $id ) );
		$this->assertTrue( Sloc_Venue_Status::is_closed_at( $id ), 'Now.' );
		$this->assertTrue( Sloc_Venue_Status::is_closed_at( $id, '2025-07-01T00:00:00-04:00' ) );
		$this->assertFalse( Sloc_Venue_Status::is_closed_at( $id, '2025-06-30T23:59:00-04:00' ) );
		$this->assertFalse( Sloc_Venue_Status::is_closed_at( $id, '2025-07-01T03:00:00Z' ), 'Still June 30 in New York.' );

		update_post_meta( $id, Sloc_Venue_Status::CLOSED_KEY, 'soon' );
		$this->assertFalse( Sloc_Venue_Status::is_closed_at( $id ) );
	}

	/**
	 * Checking a venue keeps the provider's report, and never closes the venue by itself.
	 */
	public function test_check() {
		$id = $this->venue();

		$this->answer();
		$report = Sloc_Venue_Status::check( $id );
		$this->assertSame( 'https://venues.example.com/v1/venue/' . self::UID_RAW, $this->last_request()['base'] );
		$this->assertSame( 'open', $report['status'] );
		$this->assertSame( 'thereabouts', $report['provider'] );
		$this->assertArrayNotHasKey( 'reported', $report );
		$this->assertNotEmpty( $report['checked'] );

		$this->answer( array( 'status' => 'closed' ) );
		$report = Sloc_Venue_Status::check( $id );
		$this->assertSame( 'closed', $report['status'] );
		$this->assertSame( wp_date( 'Y-m-d' ), $report['reported'] );
		$this->assertSame( '', Sloc_Venue_Status::closed_date( $id ), 'Not closed until the user says so.' );

		// The first day it was reported closed is kept.
		$meta             = get_post_meta( $id, Sloc_Venue_Status::REPORT_KEY, true );
		$meta['reported'] = '2025-01-02';
		update_post_meta( $id, Sloc_Venue_Status::REPORT_KEY, $meta );
		$this->answer( array( 'status' => 'temporarily_closed' ) );
		$this->assertSame( '2025-01-02', Sloc_Venue_Status::check( $id )['reported'] );

		$this->answer();
		$this->assertArrayNotHasKey( 'reported', Sloc_Venue_Status::check( $id ), 'Open again.' );
	}

	/**
	 * A venue the provider doesn't know by any of its identifiers is not found, not closed; a changed identifier is
	 * added; a failed request keeps the last report.
	 */
	public function test_check_not_found_and_errors() {
		$id = $this->venue( array( self::UID, 'overture:old' ) );
		$this->answer( array(), 404 );
		$this->assertSame( 'not_found', Sloc_Venue_Status::check( $id )['status'] );
		$this->assertCount( 2, $this->http_requests, 'Each identifier is tried.' );
		$this->assertSame( '', Sloc_Venue_Status::closed_date( $id ) );

		// Found by its alias, under a new identifier.
		$this->answer(
			array(
				'uid'     => 'osm:way/555',
				'aliases' => array( 'overture:old' ),
			)
		);
		$this->assertSame( 'open', Sloc_Venue_Status::check( $id )['status'] );
		$this->assertContains( 'https://www.openstreetmap.org/way/555', get_post_meta( $id, Post_Venue::UID_KEY, false ) );

		$this->answer( array(), 401 );
		$this->assertWPError( Sloc_Venue_Status::check( $id ) );
		$this->assertSame( 'open', Sloc_Venue_Status::report( $id )['status'], 'The last report is kept.' );

		$this->assertSame( 'no_identifier', Sloc_Venue_Status::check( $this->venue( array() ) )->get_error_code() );
		update_option( 'sloc_venue_provider', 'sloc_test' );
		$this->assertSame( 'no_provider', Sloc_Venue_Status::check( $id )->get_error_code() );
		$this->assertFalse( Sloc_Venue_Status::can_check( Loc_Config::venue_provider( 'overpass' ) ) );
		$this->assertTrue( Sloc_Venue_Status::can_check( Loc_Config::venue_provider( 'thereabouts' ) ) );
	}

	/**
	 * The venue screen shows the closing date, the report and the check button; confirming a report closes the venue
	 * on the day it was first reported, and a date given wins.
	 */
	public function test_fields_and_save() {
		$id = $this->venue();
		update_post_meta(
			$id,
			Sloc_Venue_Status::REPORT_KEY,
			array(
				'status'   => 'closed',
				'provider' => 'thereabouts',
				'checked'  => '2025-03-04T12:00:00+00:00',
				'reported' => '2025-03-01',
			)
		);
		ob_start();
		Sloc_Venue_Status::fields( $id );
		$html = ob_get_clean();
		$this->assertStringContainsString( 'type="date" name="venue_closed"', $html );
		$this->assertStringContainsString( 'name="venue_closed_confirm" value="2025-03-01"', $html );
		$this->assertStringContainsString( 'Thereabouts reports this venue closed', $html );
		$this->assertStringContainsString( 'action=sloc_check_venue', $html );
		$this->assertStringContainsString( '_wpnonce=', $html );

		Sloc_Venue_Status::save( $id, array( 'venue_closed_confirm' => '2025-03-01' ) );
		$this->assertSame( '2025-03-01', Sloc_Venue_Status::closed_date( $id ) );
		Sloc_Venue_Status::save(
			$id,
			array(
				'venue_closed'         => '2025-02-15',
				'venue_closed_confirm' => '2025-03-01',
			)
		);
		$this->assertSame( '2025-02-15', Sloc_Venue_Status::closed_date( $id ) );
		Sloc_Venue_Status::save( $id, array( 'title' => 'x' ) );
		$this->assertSame( '2025-02-15', Sloc_Venue_Status::closed_date( $id ), 'Left as it is without the field.' );
		Sloc_Venue_Status::save( $id, array( 'venue_closed' => '' ) );
		$this->assertSame( '', Sloc_Venue_Status::closed_date( $id ) );

		// Once closed, no confirm button.
		update_post_meta( $id, Sloc_Venue_Status::CLOSED_KEY, '2025-03-01' );
		ob_start();
		Sloc_Venue_Status::fields( $id );
		$this->assertStringNotContainsString( 'venue_closed_confirm', ob_get_clean() );
	}

	/**
	 * The Venues list has the bulk check and a Status column.
	 */
	public function test_list() {
		$this->assertArrayHasKey( Sloc_Venue_Status::ACTION, Sloc_Venue_Status::register_bulk_action( array() ) );
		$this->assertArrayHasKey( 'venue_status', Sloc_Venue_Status::add_column( array() ) );

		$open   = $this->venue();
		$closed = $this->venue( array( 'overture:closed' ) );
		$none   = $this->venue( array() );
		$this->mock_http(
			array(
				'venues.example.com/v1/venue/overture:closed' => array(
					'body' => array(
						'item' => array(
							'uid'       => 'overture:closed',
							'name'      => 'Gone',
							'latitude'  => 1,
							'longitude' => 1,
							'status'    => 'closed',
						),
					),
				),
				'venues.example.com/v1/venue/'                => array(
					'body' => array(
						'item' => array(
							'uid'       => self::UID_RAW,
							'name'      => 'City Hall',
							'latitude'  => 1,
							'longitude' => 1,
						),
					),
				),
			)
		);
		$url = Sloc_Venue_Status::handle_bulk_action( 'edit.php?post_type=venue', Sloc_Venue_Status::ACTION, array( $open, $closed, $none ) );
		$this->assertStringContainsString( 'sloc_venues_checked=1,1,0,0,1', $url );
		$this->assertSame( 'x', Sloc_Venue_Status::handle_bulk_action( 'x', 'other', array( $open ) ) );

		$column = function ( $id ) {
			ob_start();
			Sloc_Venue_Status::column( 'venue_status', $id );
			return ob_get_clean();
		};
		$this->assertSame( 'Reported closed', $column( $closed ) );
		$this->assertSame( '—', $column( $open ) );
		update_post_meta( $closed, Sloc_Venue_Status::CLOSED_KEY, '2025-03-01' );
		$this->assertStringStartsWith( 'Closed on ', $column( $closed ) );
	}

	/**
	 * A closed venue's page and card say so, and it is left out of searches for times after it closed (#881).
	 */
	public function test_display_and_search() {
		$id = $this->venue();
		$this->assertSame( '', Sloc_Venue_Status::closed_html( $id ) );
		update_post_meta( $id, Sloc_Venue_Status::CLOSED_KEY, '2025-07-01' );
		$this->assertStringContainsString( '<time datetime="2025-07-01">', Sloc_Venue_Status::closed_html( $id ) );

		$this->go_to( get_permalink( $id ) );
		$this->assertStringStartsWith( '<p class="venue-closed">', Sloc_Venue_Status::venue_content( 'Text' ) );

		$card = Post_Venue::venue_card( $id );
		$this->assertSame( array( 'closed' ), $card['properties']['status'] );
		$this->assertSame( array( '2025-07-01' ), $card['properties']['closed'] );

		// The provider's place for the closed venue isn't offered as a new venue either.
		$this->mock_http(
			array(
				'venues.example.com/v1/nearby' => array(
					'body' => array(
						'items' => array(
							array(
								'uid'       => self::UID_RAW,
								'name'      => 'Philadelphia City Hall',
								'latitude'  => 39.9524,
								'longitude' => -75.1636,
							),
						),
					),
				),
			)
		);
		$this->assertSame( array(), Post_Venue::places( 39.9524, -75.1636 ), 'Now: left out.' );
		$before = Post_Venue::places( 39.9524, -75.1636, array( 'time' => '2025-06-01T12:00:00-04:00' ) );
		$this->assertCount( 1, $before, 'Before it closed: listed, as the site\'s.' );
		$this->assertSame( array( 'local' ), $before[0]['properties']['provider'] );
		$this->assertSame( array( 'closed' ), $before[0]['properties']['status'] );

		// Inside a venue too.
		$parent = $this->venue( array( 'overture:parent' ) );
		wp_update_post(
			array(
				'ID'          => $id,
				'post_parent' => $parent,
			)
		);
		$this->mock_http( array( 'venues.example.com' => array( 'body' => array( 'items' => array() ) ) ) );
		$this->assertSame( array(), Post_Venue::places_within( get_permalink( $parent ) ) );
		$this->assertCount( 1, Post_Venue::places_within( get_permalink( $parent ), array( 'time' => '2025-06-01T12:00:00Z' ) ) );
	}

	/**
	 * Report texts name the provider and the dates.
	 */
	public function test_report_text() {
		$this->assertSame( '', Sloc_Venue_Status::report_text( array() ) );
		foreach ( array( 'open', 'closed', 'temporarily_closed', 'not_found' ) as $status ) {
			$text = Sloc_Venue_Status::report_text(
				array(
					'status'   => $status,
					'provider' => 'thereabouts',
					'checked'  => '2025-03-04T12:00:00+00:00',
					'reported' => '2025-03-01',
				)
			);
			$this->assertStringStartsWith( 'Thereabouts ', $text, $status );
			$this->assertStringContainsString( 'March 4, 2025', $text, $status );
		}
		$this->assertSame( array(), Sloc_Venue_Status::report( $this->venue() ) );
	}
}
