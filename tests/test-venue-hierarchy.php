<?php
/**
 * Tests for venues inside venues: identifiers and aliases, parent venues, and the places inside a venue (#881).
 *
 * @package Simple_Location
 */

/**
 * Venue hierarchy tests.
 */
class VenueHierarchyTest extends WP_UnitTestCase {
	use Sloc_Http_Mock;

	/**
	 * Miami International Airport, as Thereabouts and the plugin write it.
	 */
	const AIRPORT     = 'https://www.openstreetmap.org/way/113657169';
	const AIRPORT_RAW = 'osm:way/113657169';

	/**
	 * A Thereabouts server as the venue provider, with no other.
	 */
	public function set_up() {
		parent::set_up();
		// Venue pages are found by their permalinks.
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
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	/**
	 * Restores the providers.
	 */
	public function tear_down() {
		register_sloc_provider( new Venue_Provider_Thereabouts() );
		delete_option( 'sloc_venue_fallbacks' );
		parent::tear_down();
	}

	/**
	 * Creates a site venue with identifiers.
	 *
	 * @param string   $title Title.
	 * @param string[] $uids  Identifiers.
	 * @param int      $parent Optional. Parent venue.
	 * @return int Venue ID.
	 */
	protected function venue( $title, $uids = array(), $parent = 0 ) {
		$id = self::factory()->post->create(
			array(
				'post_type'   => 'venue',
				'post_title'  => $title,
				'post_parent' => $parent,
			)
		);
		foreach ( $uids as $uid ) {
			add_post_meta( $id, Post_Venue::UID_KEY, $uid );
		}
		return $id;
	}

	/**
	 * A place's aliases are kept as identifiers, so the place matches its venue by any of them (#881).
	 */
	public function test_aliases() {
		$place = array(
			'name'      => 'Philadelphia City Hall',
			'latitude'  => 39.9524,
			'longitude' => -75.1636,
			'uid'       => 'https://www.openstreetmap.org/relation/4720912',
			'aliases'   => array( 'overture:aaa', 'overture:bbb' ),
			'provider'  => 'thereabouts',
		);
		$id    = Post_Venue::add_new_venue( $place );
		$this->assertIsInt( $id );
		$this->assertEqualSets( array( $place['uid'], 'overture:aaa', 'overture:bbb' ), get_post_meta( $id, Post_Venue::UID_KEY, false ) );
		$sources = Post_Venue::get_venue_sources( $id );
		$this->assertCount( 1, $sources );
		$this->assertSame( $place['uid'], $sources[0]['uid'] );
		$this->assertSame( array( 'overture:aaa', 'overture:bbb' ), $sources[0]['aliases'] );

		// Redrawn in OpenStreetMap: a new OSM ID, the same Overture alias.
		$redrawn = array(
			'name'    => 'Philadelphia City Hall',
			'uid'     => 'https://www.openstreetmap.org/way/999',
			'aliases' => 'overture:bbb',
		);
		$this->assertSame( $id, Post_Venue::find_venue( $redrawn ) );
		Post_Venue::add_venue_sources( $id, $redrawn, array() );
		$this->assertContains( 'https://www.openstreetmap.org/way/999', get_post_meta( $id, Post_Venue::UID_KEY, false ) );
		$this->assertCount( 4, get_post_meta( $id, Post_Venue::UID_KEY, false ), 'No repeats.' );
	}

	/**
	 * A new venue gets the site's venue for its place's parent, or for the nearest place it is inside; a parent is
	 * never created (#881).
	 */
	public function test_parent_venue() {
		$airport = $this->venue( 'Miami International Airport', array( self::AIRPORT ) );

		// The direct parent is a saved venue: no request.
		$this->mock_http( array() );
		$cafe = Post_Venue::add_new_venue(
			array(
				'name'     => 'Cafe',
				'uid'      => 'overture:cafe',
				'parent'   => self::AIRPORT,
				'provider' => 'thereabouts',
			)
		);
		$this->assertSame( $airport, wp_get_post_parent_id( $cafe ) );
		$this->assertEmpty( $this->http_requests );

		// The direct parent isn't saved: the provider gives the places it is inside.
		$this->mock_http( array( 'venues.example.com/v1/venue/overture:shop' => array( 'body' => $this->fixture( 'venue/thereabouts-venue.json' ) ) ) );
		$shop = Post_Venue::add_new_venue(
			array(
				'name'     => 'Shop',
				'uid'      => 'overture:shop',
				'parent'   => 'https://www.openstreetmap.org/relation/7790491',
				'provider' => 'thereabouts',
			)
		);
		$this->assertSame( $airport, wp_get_post_parent_id( $shop ) );

		// None of them is saved: no parent, and none created.
		wp_delete_post( $airport, true );
		$count = (int) wp_count_posts( 'venue' )->publish;
		$other = Post_Venue::add_new_venue(
			array(
				'name'     => 'Kiosk',
				'uid'      => 'overture:kiosk',
				'parent'   => self::AIRPORT,
				'provider' => 'thereabouts',
			)
		);
		$this->assertSame( 0, wp_get_post_parent_id( $other ) );
		$this->assertSame( $count + 1, (int) wp_count_posts( 'venue' )->publish );

		// Without a parent, nothing is asked.
		$this->mock_http( array() );
		$alone = Post_Venue::add_new_venue(
			array(
				'name'     => 'Alone',
				'uid'      => 'overture:alone',
				'provider' => 'thereabouts',
			)
		);
		$this->assertSame( 0, wp_get_post_parent_id( $alone ) );
		$this->assertEmpty( $this->http_requests );
	}

	/**
	 * The places inside a site venue: its child venues first, then the provider's places for its identifier, without
	 * those the site has (#881).
	 */
	public function test_places_within() {
		$airport = $this->venue( 'Miami International Airport', array( self::AIRPORT ) );
		$this->venue( 'North Terminal', array( 'https://www.openstreetmap.org/relation/7790491' ) );
		$lounge = $this->venue( 'A Lounge', array(), $airport );
		$this->mock_http( array( 'venues.example.com/v1/venue/' . self::AIRPORT_RAW . '/children' => array( 'body' => $this->fixture( 'venue/thereabouts-children.json' ) ) ) );

		$places = Post_Venue::places_within( get_permalink( $airport ) );
		$names  = array_map( fn( $place ) => $place['properties']['name'][0], $places );
		$this->assertSame( array( 'A Lounge', 'North Terminal', 'Pan Am International Flight Academy', 'Central Terminal' ), $names, 'The site\'s venues first, by title, then the provider\'s others.' );
		$this->assertSame( array( 'local', 'local', 'thereabouts', 'thereabouts' ), array_map( fn( $place ) => $place['properties']['provider'][0], $places ) );
		$this->assertSame( get_permalink( $lounge ), $places[0]['properties']['uid'][0] );

		// By the venue's identifier, its own or the provider's.
		$this->assertCount( 4, Post_Venue::places_within( self::AIRPORT ) );
		$this->assertCount( 4, Post_Venue::places_within( get_permalink( $airport ), array( 'limit' => 10 ) ) );

		// A place the site doesn't have.
		wp_delete_post( $airport, true );
		$this->assertSame(
			array( 'North Terminal', 'Pan Am International Flight Academy', 'Central Terminal' ),
			array_map( fn( $place ) => $place['properties']['name'][0], Post_Venue::places_within( self::AIRPORT ) )
		);

		// Paging, the filter, and only the site's venues.
		$this->assertSame(
			array( 'Pan Am International Flight Academy' ),
			array_map(
				fn( $place ) => $place['properties']['name'][0],
				Post_Venue::places_within(
					self::AIRPORT,
					array(
						'offset' => 1,
						'limit'  => 1,
					)
				)
			)
		);
		$this->assertSame( array( 'Central Terminal' ), array_map( fn( $place ) => $place['properties']['name'][0], Post_Venue::places_within( self::AIRPORT, array( 'filter' => 'central' ) ) ) );
		$this->assertSame( array(), Post_Venue::places_within( self::AIRPORT, array( 'local' => true ) ) );

		// A time a week or more back includes closed places.
		Post_Venue::places_within( self::AIRPORT, array( 'time' => '2025-07-01T12:00:00Z' ) );
		$this->assertSame( '1', $this->last_request()['query']['closed'] );

		// Neither a venue nor an identifier.
		$this->assertSame( 'not_found', Post_Venue::places_within( 'nowhere' )->get_error_code() );
		$this->assertSame( 'not_found', Post_Venue::places_within( '' )->get_error_code() );
	}

	/**
	 * A private venue's children aren't listed for a user who can't see it; an unknown place lists nothing (#881).
	 */
	public function test_places_within_access() {
		$private = $this->venue( 'Private Club', array( 'overture:club' ) );
		wp_update_post(
			array(
				'ID'          => $private,
				'post_status' => 'private',
			)
		);
		$this->venue( 'Inside', array(), $private );
		$this->mock_http(
			array(
				'venues.example.com' => array(
					'code' => 404,
					'body' => array( 'error' => 'unknown venue' ),
				),
			)
		);
		$this->assertCount( 1, Post_Venue::places_within( get_permalink( $private ) ), 'An editor sees it.' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( array(), Post_Venue::places_within( 'overture:club' ), 'Asked of the provider as a place; it doesn\'t know it.' );
	}

	/**
	 * Micropub q=places takes `within` instead of a location, and `time`; the REST venue route takes `within` (#881).
	 */
	public function test_micropub_and_rest() {
		$this->mock_http( array( 'venues.example.com/v1/venue/' . self::AIRPORT_RAW . '/children' => array( 'body' => $this->fixture( 'venue/thereabouts-children.json' ) ) ) );
		$response = Location_Plugins::micropub_query_places(
			array(),
			array(
				'q'      => 'places',
				'within' => self::AIRPORT,
				'limit'  => '2',
			)
		);
		$this->assertCount( 2, $response['places'] );
		$this->assertSame( 'h-card', $response['places'][0]['type'][0] );

		$error = Location_Plugins::micropub_query_places(
			array(),
			array(
				'q'      => 'places',
				'within' => 'nowhere',
			)
		);
		$this->assertSame( 'invalid_request', $error->get_error_code() );
		$this->assertSame( 'invalid_request', Location_Plugins::micropub_query_places( array(), array( 'q' => 'places' ) )->get_error_code() );

		// The time reaches nearby searches too.
		$this->mock_http( array( 'venues.example.com/v1/nearby' => array( 'body' => array( 'items' => array() ) ) ) );
		Location_Plugins::micropub_query_places(
			array(),
			array(
				'q'    => 'places',
				'lat'  => '25.7959',
				'lon'  => '-80.287',
				'time' => '2025-07-01T12:00:00Z',
			)
		);
		$this->assertSame( '2025-07-01T08:00', $this->last_request()['query']['at'] );

		$this->mock_http( array( 'venues.example.com/v1/venue/' . self::AIRPORT_RAW . '/children' => array( 'body' => $this->fixture( 'venue/thereabouts-children.json' ) ) ) );
		$request = new WP_REST_Request( 'GET', '/sloc_geo/1.0/venue' );
		$request->set_param( 'within', self::AIRPORT );
		$data = rest_do_request( $request )->get_data();
		$this->assertCount( 3, $data['places'] );
		$this->assertArrayHasKey( 'thereabouts', $data['providers'] );
	}
}
