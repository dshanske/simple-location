<?php
/**
 * Tests for the venue providers in includes/venue/, using recorded vendor responses
 * (tests/data/venue, plus the Nominatim reverse geocoding fixture in tests/data/geo).
 *
 * @package Simple_Location
 */

/**
 * Venue provider tests.
 */
class VenueProvidersTest extends WP_UnitTestCase {
	use Sloc_Http_Mock;

	/**
	 * Philadelphia City Hall.
	 */
	const LAT = 39.9524;
	const LNG = -75.1636;

	/**
	 * Creates a provider at City Hall.
	 *
	 * @param string $class Provider class.
	 * @param array  $args  Constructor arguments.
	 * @return Venue_Provider
	 */
	protected function provider( $class, $args = array() ) {
		$args = wp_parse_args(
			$args,
			array(
				'latitude'  => self::LAT,
				'longitude' => self::LNG,
			)
		);
		return new $class( $args );
	}

	/**
	 * Asserts the address parts every provider should agree on (see tests/data/README.md).
	 *
	 * @param array $card Parsed venue.
	 */
	protected function assertPhiladelphia( $card ) {
		$expected = array(
			'locality'     => 'Philadelphia',
			'region'       => 'Pennsylvania',
			'region-code'  => 'PA',
			'country-code' => 'US',
		);
		foreach ( $expected as $key => $value ) {
			$this->assertArrayHasKey( $key, $card, $key );
			$this->assertSame( $value, $card[ $key ], $key );
		}
		$this->assertStringStartsWith( '191', $card['postal-code'], 'A Philadelphia ZIP code.' );
	}

	/**
	 * Asserts the timezone details added to each venue.
	 *
	 * @param array $card Parsed venue.
	 */
	protected function assertEasternTime( $card ) {
		$this->assertSame( 'America/New_York', $card['timezone'] );
		$this->assertArrayHasKey( 'offset', $card );
		$this->assertArrayHasKey( 'seconds', $card );
	}

	/**
	 * Every bundled venue provider is registered with its slug and name.
	 */
	public function test_providers_registered() {
		$providers = Loc_Config::venue_providers();
		foreach ( array( 'google', 'locationiq', 'nominatim', 'overpass', 'geoapify', 'here', 'tomtom', 'pelias', 'stadia', 'foursquare', 'thereabouts' ) as $slug ) {
			$this->assertArrayHasKey( $slug, $providers );
			$this->assertNotEmpty( $providers[ $slug ]['name'], $slug );
			$this->assertNotEmpty( $providers[ $slug ]['url'], $slug );
		}
	}

	/**
	 * A provider is active when it is the chosen venue provider.
	 */
	public function test_is_active() {
		update_option( 'sloc_venue_provider', 'nominatim' );
		$this->assertTrue( $this->provider( 'Venue_Provider_Nominatim' )->is_active() );
		$this->assertFalse( $this->provider( 'Venue_Provider_Google' )->is_active() );
	}

	/**
	 * Nominatim returns the place at the point as a single venue.
	 */
	public function test_nominatim() {
		$fixture = $this->fixture( 'geo/nominatim-reverse.json' );
		$this->mock_http( array( 'nominatim.openstreetmap.org/reverse' => array( 'body' => $fixture ) ) );
		$result = $this->provider( 'Venue_Provider_Nominatim' )->reverse_lookup();

		$request = $this->last_request();
		$this->assertSame( 'https://nominatim.openstreetmap.org/reverse', $request['base'] );
		$this->assertSame( 'jsonv2', $request['query']['format'] );
		$this->assertSame( '1', $request['query']['extratags'] );
		$this->assertSame( '1', $request['query']['namedetails'] );
		$this->assertEquals( self::LAT, $request['query']['lat'] );
		$this->assertEquals( self::LNG, $request['query']['lon'] );
		$this->assertSame( get_bloginfo( 'language' ), $request['query']['accept-language'] );

		$this->assertCount( 1, $result['items'] );
		$card = $result['items'][0];
		$this->assertSame( 'card', $card['type'] );
		$this->assertPhiladelphia( $card );
		$this->assertEasternTime( $card );
		$this->assertContains( $card['name'], $fixture['address'], 'The name is one of the address parts.' );
		$this->assertSame( $fixture['address']['road'], $card['street'] );
		$this->assertSame( $fixture['address']['house_number'] . ' ' . $fixture['address']['road'], $card['street-address'] );
		$this->assertSame( $fixture['address']['neighbourhood'], $card['extended-address'] );
		$this->assertSame( $fixture['type'], $card['category'] );
		$this->assertSame( $fixture['extratags']['website'], $card['url'] );
		$this->assertSame( $fixture['extratags']['image'], $card['photo'] );
		$this->assertSame( $fixture['boundingbox'], $card['boundingbox'] );
		$this->assertSame( $fixture, $card['raw'] );
	}

	/**
	 * A Nominatim list response becomes one venue per item, and items without an address are empty.
	 */
	public function test_nominatim_list() {
		$fixture = $this->fixture( 'geo/nominatim-reverse.json' );
		$this->mock_http( array( 'nominatim.openstreetmap.org' => array( 'body' => array( $fixture, array( 'place_id' => 1 ) ) ) ) );
		$result = $this->provider( 'Venue_Provider_Nominatim' )->reverse_lookup();
		$this->assertCount( 2, $result['items'] );
		$this->assertPhiladelphia( $result['items'][0] );
		$this->assertSame( array(), $result['items'][1] );
	}

	/**
	 * A Wikipedia tag becomes the venue URL when there is no website.
	 */
	public function test_nominatim_wikipedia_url() {
		$fixture              = $this->fixture( 'geo/nominatim-reverse.json' );
		$fixture['extratags'] = array( 'wikipedia' => 'en:Philadelphia City Hall' );
		$this->mock_http( array( 'nominatim.openstreetmap.org' => array( 'body' => $fixture ) ) );
		$card = $this->provider( 'Venue_Provider_Nominatim' )->reverse_lookup()['items'][0];
		$this->assertSame( 'https://en.wikipedia.org/wiki/Philadelphia_City_Hall', $card['url'] );
	}

	/**
	 * A Wikipedia tag without a language prefix is an English title, and titles may contain colons.
	 */
	public function test_wikipedia_url() {
		$this->assertSame( 'https://en.wikipedia.org/wiki/Philadelphia_City_Hall', Venue_Provider::wikipedia_url( 'en:Philadelphia City Hall' ) );
		$this->assertSame( 'https://en.wikipedia.org/wiki/Philadelphia_City_Hall', Venue_Provider::wikipedia_url( 'Philadelphia City Hall' ) );
		$this->assertSame( 'https://de.wikipedia.org/wiki/K%C3%B6lner_Dom', Venue_Provider::wikipedia_url( 'de:Kölner Dom' ) );
		$this->assertSame( 'https://zh-yue.wikipedia.org/wiki/%E9%A6%99%E6%B8%AF', Venue_Provider::wikipedia_url( 'zh-yue:香港' ) );
		$this->assertSame( 'https://en.wikipedia.org/wiki/Star_Trek%3A_Voyager', Venue_Provider::wikipedia_url( 'en:Star Trek: Voyager' ) );
		$this->assertSame( 'https://en.wikipedia.org/wiki/Star_Trek%3A_Voyager', Venue_Provider::wikipedia_url( 'Star Trek: Voyager' ) );
		$this->assertSame( 'https://en.wikipedia.org/wiki/AT%26T_Stadium', Venue_Provider::wikipedia_url( 'AT&T Stadium' ) );
		$this->assertSame( '', Venue_Provider::wikipedia_url( '' ) );
		$this->assertSame( '', Venue_Provider::wikipedia_url( array() ) );
	}

	/**
	 * Venue parsers build a URL from a Wikipedia tag without a language prefix instead of warning.
	 */
	public function test_wikipedia_tag_without_language() {
		$fixture              = $this->fixture( 'geo/nominatim-reverse.json' );
		$fixture['extratags'] = array( 'wikipedia' => 'Philadelphia City Hall' );
		$this->mock_http( array( 'nominatim.openstreetmap.org' => array( 'body' => $fixture ) ) );
		$card = $this->provider( 'Venue_Provider_Nominatim' )->reverse_lookup()['items'][0];
		$this->assertSame( 'https://en.wikipedia.org/wiki/Philadelphia_City_Hall', $card['url'] );

		$fixture = $this->fixture( 'venue/locationiq-nearby.json' );
		foreach ( array_keys( $fixture ) as $i ) {
			$fixture[ $i ]['extratags'] = array( 'wikipedia' => 'Philadelphia City Hall' );
		}
		$this->mock_http( array( 'us1.locationiq.com/v1/nearby' => array( 'body' => $fixture ) ) );
		$card = $this->provider( 'Venue_Provider_LocationIQ', array( 'api' => 'KEY' ) )->reverse_lookup()['items'][0];
		$this->assertSame( 'https://en.wikipedia.org/wiki/Philadelphia_City_Hall', $card['url'] );
	}

	/**
	 * A Nominatim error body is an empty list when there is nothing at the point, and an error otherwise.
	 */
	public function test_nominatim_error_body() {
		$this->mock_http( array( 'nominatim.openstreetmap.org' => array( 'body' => array( 'error' => 'Unable to geocode' ) ) ) );
		$this->assertSame( array( 'items' => array() ), $this->provider( 'Venue_Provider_Nominatim' )->reverse_lookup() );

		$this->mock_http(
			array(
				'nominatim.openstreetmap.org' => array(
					'body' => array(
						'error' => array(
							'code'    => 400,
							'message' => 'Parameter lat out of range',
						),
					),
				),
			)
		);
		$result = $this->provider( 'Venue_Provider_Nominatim' )->reverse_lookup();
		$this->assertWPError( $result );
		$this->assertSame( 'Parameter lat out of range', $result->get_error_message() );
	}

	/**
	 * LocationIQ's Nearby API returns a list of venues with their addresses.
	 */
	public function test_locationiq() {
		$fixture = $this->fixture( 'venue/locationiq-nearby.json' );
		$this->mock_http( array( 'us1.locationiq.com/v1/nearby' => array( 'body' => $fixture ) ) );
		$result = $this->provider( 'Venue_Provider_LocationIQ', array( 'api' => 'KEY' ) )->reverse_lookup();

		$request = $this->last_request();
		$this->assertSame( 'KEY', $request['query']['key'] );
		$this->assertEquals( self::LAT, $request['query']['lat'] );
		$this->assertEquals( self::LNG, $request['query']['lon'] );
		$this->assertSame( (string) Venue_Provider::DEFAULT_RADIUS, $request['query']['radius'] );
		$this->assertSame( (string) Venue_Provider::DEFAULT_LIMIT, $request['query']['limit'] );

		$this->assertCount( count( $fixture ), $result['items'] );
		foreach ( $fixture as $i => $item ) {
			$card = $result['items'][ $i ];
			$this->assertPhiladelphia( $card );
			$this->assertEasternTime( $card );
			$this->assertSame( $item['address']['postcode'], $card['postal-code'] );
			$this->assertSame( $item['address']['road'], $card['street'] );
			$this->assertSame( $item['type'], $card['category'] );
			$this->assertSame( $item['boundingbox'], $card['boundingbox'] );
			$this->assertSame( (float) $item['lat'], $card['latitude'] );
			$this->assertSame( (float) $item['lon'], $card['longitude'] );
			$this->assertSame( $item['name'], $card['name'] );
		}
	}

	/**
	 * The radius and limit come from the settings, or the constructor, within bounds (#706).
	 */
	public function test_radius_and_limit() {
		$provider = $this->provider( 'Venue_Provider_LocationIQ', array( 'api' => 'KEY' ) );
		$this->assertSame( Venue_Provider::DEFAULT_RADIUS, $provider->get_radius() );
		$this->assertSame( Venue_Provider::DEFAULT_LIMIT, $provider->get_limit() );

		update_option( 'sloc_venue_radius', 500 );
		update_option( 'sloc_venue_limit', 3 );
		$provider = $this->provider( 'Venue_Provider_LocationIQ', array( 'api' => 'KEY' ) );
		$this->assertSame( 500, $provider->get_radius() );
		$this->assertSame( 3, $provider->get_limit() );
		$this->assertSame( 100, $this->provider( 'Venue_Provider_LocationIQ', array( 'radius' => 100 ) )->get_radius() );

		$this->assertSame( Venue_Provider::MIN_RADIUS, Venue_Provider::sanitize_radius( 1 ) );
		$this->assertSame( Venue_Provider::MAX_RADIUS, Venue_Provider::sanitize_radius( 999999 ) );
		$this->assertSame( Venue_Provider::DEFAULT_RADIUS, Venue_Provider::sanitize_radius( 'far' ) );
		$this->assertSame( 1, Venue_Provider::sanitize_limit( -4 ) );
		$this->assertSame( Venue_Provider::MAX_LIMIT, Venue_Provider::sanitize_limit( 500 ) );
		$this->assertSame( Venue_Provider::DEFAULT_LIMIT, Venue_Provider::sanitize_limit( null ) );
		$this->assertSame( 300, sanitize_option( 'sloc_venue_radius', '300' ), 'Saved through the settings.' );
		delete_option( 'sloc_venue_radius' );
		delete_option( 'sloc_venue_limit' );
	}

	/**
	 * Venues are sorted nearest first with their distance, those beyond the radius are dropped, and the list is
	 * limited; venues without coordinates come last (#706).
	 */
	public function test_sort_items() {
		$items  = array(
			array(
				'name'      => 'Far',
				'latitude'  => self::LAT + 0.01,
				'longitude' => self::LNG,
			),
			array( 'name' => 'Nowhere' ),
			array(
				'name'      => 'Middle',
				'latitude'  => self::LAT + 0.001,
				'longitude' => self::LNG,
			),
			array(
				'name'      => 'Here',
				'latitude'  => self::LAT,
				'longitude' => self::LNG,
			),
			'not a venue',
			array(),
		);
		$sorted = Venue_Provider::sort_items( $items, self::LAT, self::LNG, 250 );
		$this->assertSame( array( 'Here', 'Middle', 'Nowhere' ), wp_list_pluck( $sorted, 'name' ) );
		$this->assertSame( 0, $sorted[0]['distance'] );
		$this->assertEqualsWithDelta( 111, $sorted[1]['distance'], 1 );
		$this->assertArrayNotHasKey( 'distance', $sorted[2] );

		$this->assertSame( array( 'Here', 'Middle', 'Far', 'Nowhere' ), wp_list_pluck( Venue_Provider::sort_items( $items, self::LAT, self::LNG ), 'name' ), 'Any distance.' );
		$this->assertSame( array( 'Here' ), wp_list_pluck( Venue_Provider::sort_items( $items, self::LAT, self::LNG, 0, 1 ), 'name' ), 'Limited.' );

		// The venues' own order, still with distances, within the radius and limited (#843).
		$kept = Venue_Provider::sort_items( $items, self::LAT, self::LNG, 250, 0, false );
		$this->assertSame( array( 'Nowhere', 'Middle', 'Here' ), wp_list_pluck( $kept, 'name' ) );
		$this->assertSame( 0, $kept[2]['distance'] );
		$this->assertSame( array( 'Far', 'Nowhere' ), wp_list_pluck( Venue_Provider::sort_items( $items, self::LAT, self::LNG, 0, 2, false ), 'name' ) );
	}

	/**
	 * nearby() returns the provider's venues in its order, limited and with distances; errors are passed on (#706, #843).
	 */
	public function test_nearby() {
		$fixture = $this->fixture( 'venue/locationiq-nearby.json' );
		$this->mock_http( array( 'us1.locationiq.com/v1/nearby' => array( 'body' => array_reverse( $fixture ) ) ) );
		$provider = $this->provider(
			'Venue_Provider_LocationIQ',
			array(
				'api'    => 'KEY',
				'radius' => Venue_Provider::MAX_RADIUS,
			)
		);
		$result   = $provider->nearby();
		$this->assertCount( count( $fixture ), $result['items'] );
		$this->assertContainsOnly( 'int', wp_list_pluck( $result['items'], 'distance' ) );
		$this->assertSame( wp_list_pluck( $provider->reverse_lookup()['items'], 'name' ), wp_list_pluck( $result['items'], 'name' ), 'The provider\'s order.' );

		$this->mock_http( array( 'us1.locationiq.com/v1/nearby' => array( 'body' => $fixture ) ) );
		$this->assertCount(
			1,
			$this->provider(
				'Venue_Provider_LocationIQ',
				array(
					'api'   => 'KEY',
					'limit' => 1,
				)
			)->nearby()['items']
		);

		$this->mock_http( array( 'us1.locationiq.com/v1/nearby' => new WP_Error( 'http_request_failed', 'Down' ) ) );
		$this->assertWPError( $this->provider( 'Venue_Provider_LocationIQ', array( 'api' => 'KEY' ) )->nearby() );
	}

	/**
	 * OpenStreetMap tags are mapped to the shared categories, with an icon for transport and lodging (#707).
	 */
	public function test_osm_category() {
		$cases = array(
			array( 'amenity', 'cafe', 'food', '' ),
			array( 'amenity', 'pub', 'drink', '' ),
			array( 'tourism', 'hotel', 'lodging', 'fa-suitcase' ),
			array( 'tourism', 'attraction', 'culture', '' ),
			array( 'leisure', 'park', 'outdoors', '' ),
			array( 'leisure', 'stadium', 'sport', '' ),
			array( 'shop', 'books', 'shop', '' ),
			array( 'office', 'company', 'office', '' ),
			array( 'historic', 'castle', 'culture', '' ),
			array( 'aeroway', 'aerodrome', 'transport', 'fa-plane' ),
			array( 'railway', 'station', 'transport', 'fa-train' ),
			array( 'amenity', 'townhall', 'government', '' ),
			array( 'AMENITY', 'Place_Of_Worship', 'worship', '' ),
			array( 'building', 'yes', 'other', '' ),
			array( '', '', 'other', '' ),
		);
		foreach ( $cases as $case ) {
			$this->assertSame(
				array(
					'category' => $case[2],
					'icon'     => $case[3],
				),
				Venue_Provider::osm_category( $case[0], $case[1] ),
				$case[0] . '=' . $case[1]
			);
		}
		$this->assertContains( 'other', array_keys( Venue_Provider::categories() ) );
	}

	/**
	 * Google types are mapped from the most specific, and any kind of store is a shop (#707).
	 */
	public function test_google_category() {
		$this->assertSame( 'government', Venue_Provider_Google::google_category( array( 'city_hall', 'tourist_attraction', 'point_of_interest' ) )['category'] );
		$this->assertSame( 'fa-train', Venue_Provider_Google::google_category( array( 'train_station', 'transit_station' ) )['icon'] );
		$this->assertSame( 'shop', Venue_Provider_Google::google_category( array( 'book_store', 'store' ) )['category'] );
		$this->assertSame( 'other', Venue_Provider_Google::google_category( array( 'point_of_interest', 'establishment' ) )['category'] );
		$this->assertSame( 'other', Venue_Provider_Google::google_category( array() )['category'] );
	}

	/**
	 * Every provider's venues have their shared category, and their own categories as before; a filter can change
	 * them (#707).
	 */
	public function test_venue_categories() {
		$this->mock_http( array( 'us1.locationiq.com/v1/nearby' => array( 'body' => $this->fixture( 'venue/locationiq-nearby.json' ) ) ) );
		$items = $this->provider( 'Venue_Provider_LocationIQ', array( 'api' => 'KEY' ) )->reverse_lookup()['items'];
		$this->assertSame( array( 'culture', 'outdoors' ), wp_list_pluck( $items, 'venue-category' ) );
		$this->assertSame( array( 'attraction', 'park' ), wp_list_pluck( $items, 'category' ) );

		$this->mock_http( array( 'places.googleapis.com' => array( 'body' => $this->fixture( 'venue/google-places-nearby.json' ) ) ) );
		$items = $this->provider( 'Venue_Provider_Google', array( 'api' => 'KEY' ) )->reverse_lookup()['items'];
		$this->assertSame( array( 'government', 'outdoors' ), wp_list_pluck( $items, 'venue-category' ) );

		$this->mock_http( array( 'nominatim.openstreetmap.org/reverse' => array( 'body' => $this->fixture( 'geo/nominatim-reverse.json' ) ) ) );
		$this->assertSame( 'culture', $this->provider( 'Venue_Provider_Nominatim' )->reverse_lookup()['items'][0]['venue-category'] );

		$filter = fn( $match ) => array(
			'category' => 'food',
			'icon'     => 'fa-home',
		);
		add_filter( 'sloc_venue_category', $filter );
		$this->mock_http( array( 'nominatim.openstreetmap.org/reverse' => array( 'body' => $this->fixture( 'geo/nominatim-reverse.json' ) ) ) );
		$card = $this->provider( 'Venue_Provider_Nominatim' )->reverse_lookup()['items'][0];
		remove_filter( 'sloc_venue_category', $filter );
		$this->assertSame( 'food', $card['venue-category'] );
		$this->assertSame( 'fa-home', $card['icon'] );
	}

	/**
	 * Nominatim's venue has the place's own coordinates, not the search point's (#720).
	 */
	public function test_nominatim_venue_coordinates() {
		$fixture        = $this->fixture( 'geo/nominatim-reverse.json' );
		$fixture['lat'] = '39.9530';
		$fixture['lon'] = '-75.1640';
		$this->mock_http( array( 'nominatim.openstreetmap.org/reverse' => array( 'body' => $fixture ) ) );
		$provider = $this->provider( 'Venue_Provider_Nominatim' );
		$provider->set( self::LAT, self::LNG, 12 );
		$card = $provider->reverse_lookup()['items'][0];
		$this->assertSame( 39.953, $card['latitude'] );
		$this->assertSame( -75.164, $card['longitude'] );
		$this->assertArrayNotHasKey( 'altitude', $card );
		$this->assertGreaterThan( 0, $provider->nearby()['items'][0]['distance'] ?? 0, 'Not 0 m away.' );
	}

	/**
	 * LocationIQ falls back to the address name, then the address type keys, for venues without a name.
	 */
	public function test_locationiq_name_fallback() {
		$fixture = $this->fixture( 'venue/locationiq-nearby.json' );
		unset( $fixture[0]['name'], $fixture[1]['name'], $fixture[1]['address']['name'] );
		$fixture[1]['address']['leisure'] = 'Dilworth Park';
		$this->mock_http( array( 'us1.locationiq.com/v1/nearby' => array( 'body' => $fixture ) ) );
		$items = $this->provider( 'Venue_Provider_LocationIQ', array( 'api' => 'KEY' ) )->reverse_lookup()['items'];
		$this->assertSame( 'Philadelphia City Hall', $items[0]['name'] );
		$this->assertSame( 'Dilworth Park', $items[1]['name'] );
	}

	/**
	 * Venues share the Nominatim-format address parser: multiple values are cleaned, and what the place leaves out is
	 * filled in from its own location (#863).
	 */
	public function test_venue_shared_parser() {
		$fixture        = $this->fixture( 'geo/nominatim-reverse.json' );
		$fixture['lat'] = '40.6731';
		$fixture['lon'] = '-73.8174';
		$fixture['address'] = array(
			'shop'         => 'Corner Store',
			'house_number' => '115;117',
			'road'         => '121st Street',
			'suburb'       => 'Queens Community Board 10',
			'state'        => 'New York',
			'county'       => 'Queens County',
			'postcode'     => '11420;11421',
		);
		unset( $fixture['name'] );
		$this->mock_http( array( 'nominatim.openstreetmap.org/reverse' => array( 'body' => $fixture ) ) );
		$card = $this->provider( 'Venue_Provider_Nominatim' )->reverse_lookup()['items'][0];
		$this->assertSame( 'card', $card['type'] );
		$this->assertSame( 'Corner Store', $card['name'] );
		$this->assertSame( '115-117 121st Street', $card['street-address'] );
		$this->assertSame( '11420', $card['postal-code'] );
		$this->assertSame( 'US', $card['country-code'] );
		$this->assertSame( 'NY', $card['region-code'] );
		$this->assertSame( 'Queens', $card['locality'] );
		$this->assertArrayNotHasKey( 'extended-address', $card );
		$this->assertSame( 40.6731, $card['latitude'] );
		$this->assertArrayNotHasKey( 'display-name', $card, 'Venues have no display name.' );

		// Without an address there is no venue card, and no error.
		$fixture = $this->fixture( 'venue/locationiq-nearby.json' );
		unset( $fixture[0]['address'] );
		$this->mock_http( array( 'us1.locationiq.com/v1/nearby' => array( 'body' => $fixture ) ) );
		$this->assertIsArray( $this->provider( 'Venue_Provider_LocationIQ', array( 'api' => 'KEY' ) )->reverse_lookup() );
	}

	/**
	 * LocationIQ needs a key, and error objects or malformed items don't cause errors.
	 */
	public function test_locationiq_errors() {
		$this->mock_http( array() );
		$this->assertSame( 'missing_api_key', $this->provider( 'Venue_Provider_LocationIQ', array( 'api' => '' ) )->reverse_lookup()->get_error_code() );
		$this->assertEmpty( $this->http_requests );

		$this->mock_http( array( 'us1.locationiq.com/v1/nearby' => array( 'body' => array( 'error' => 'No results' ) ) ) );
		$result = $this->provider( 'Venue_Provider_LocationIQ', array( 'api' => 'KEY' ) )->reverse_lookup();
		$this->assertWPError( $result );
		$this->assertSame( 'No results', $result->get_error_message() );

		$fixture   = $this->fixture( 'venue/locationiq-nearby.json' );
		$fixture[] = 'not a venue';
		$fixture[] = array( 'place_id' => '1' );
		$fixture[] = array( 'address' => 'Philadelphia' );
		$this->mock_http( array( 'us1.locationiq.com/v1/nearby' => array( 'body' => $fixture ) ) );
		$this->assertCount( 2, $this->provider( 'Venue_Provider_LocationIQ', array( 'api' => 'KEY' ) )->reverse_lookup()['items'] );
	}

	/**
	 * Google's Places API (New) Nearby Search returns places nearest first, with their addresses (#703).
	 */
	public function test_google() {
		$fixture = $this->fixture( 'venue/google-places-nearby.json' );
		$this->mock_http( array( 'places.googleapis.com/v1/places:searchNearby' => array( 'body' => $fixture ) ) );
		$result = $this->provider( 'Venue_Provider_Google', array( 'api' => 'KEY' ) )->reverse_lookup();
		$this->assertSame( array( 'items' ), array_keys( $result ), 'The same shape as the other venue providers.' );
		$items = $result['items'];

		$request = $this->last_request();
		$this->assertSame( 'POST', $request['args']['method'] );
		$this->assertSame( 'KEY', $request['args']['headers']['X-Goog-Api-Key'] );
		$this->assertStringNotContainsString( 'KEY', $request['url'], 'The key is in a header, not the URL.' );
		$this->assertStringContainsString( 'places.displayName', $request['args']['headers']['X-Goog-FieldMask'] );
		$this->assertStringNotContainsString( 'websiteUri', $request['args']['headers']['X-Goog-FieldMask'], 'Only the Pro fields.' );
		$body = json_decode( $request['args']['body'], true );
		$this->assertEquals( self::LAT, $body['locationRestriction']['circle']['center']['latitude'] );
		$this->assertEquals( self::LNG, $body['locationRestriction']['circle']['center']['longitude'] );
		$this->assertEquals( Venue_Provider::DEFAULT_RADIUS, $body['locationRestriction']['circle']['radius'], 'The venue search radius (#706).' );
		$this->assertSame( Venue_Provider::DEFAULT_LIMIT, $body['maxResultCount'] );
		$this->assertSame( 'POPULARITY', $body['rankPreference'] );

		$this->assertCount( count( $fixture['places'] ), $items );
		foreach ( $fixture['places'] as $i => $place ) {
			$card = $items[ $i ];
			$this->assertSame( 'card', $card['type'] );
			$this->assertSame( $place['displayName']['text'], $card['name'] );
			$this->assertSame( $place['formattedAddress'], $card['label'] );
			$this->assertSame( $place['plusCode']['globalCode'], $card['plus-code'] );
			$this->assertSame( $place['location']['latitude'], $card['latitude'] );
			$this->assertSame( $place['location']['longitude'], $card['longitude'] );
			$this->assertSame( $place['viewport'], $card['boundingbox'] );
			$this->assertSame( $place['types'], $card['category'] );
			$this->assertPhiladelphia( $card );
			$this->assertEasternTime( $card );
		}
		$this->assertSame( '1400 John F Kennedy Boulevard', $items[0]['street-address'] );
		$this->assertSame( 'Center City', $items[0]['extended-address'] );
		$this->assertSame( 'United States', $items[0]['country-name'] );
		$this->assertSame( array( 'government', 'outdoors' ), wp_list_pluck( $items, 'venue-category' ) );

		// The limit is at most Google's 20.
		$this->provider(
			'Venue_Provider_Google',
			array(
				'api'   => 'KEY',
				'limit' => 50,
			)
		)->reverse_lookup();
		$this->assertSame( 20, json_decode( $this->last_request()['args']['body'], true )['maxResultCount'] );

		// More fields can be asked for.
		$fields = fn( $list ) => array_merge( $list, array( 'websiteUri' ) );
		add_filter( 'sloc_google_venue_fields', $fields );
		$this->provider( 'Venue_Provider_Google', array( 'api' => 'KEY' ) )->reverse_lookup();
		remove_filter( 'sloc_google_venue_fields', $fields );
		$this->assertStringContainsString( 'places.websiteUri', $this->last_request()['args']['headers']['X-Goog-FieldMask'] );
	}

	/**
	 * Google needs a key, and a refused request is an error with Google's status and message, without the key.
	 */
	public function test_google_errors() {
		$this->mock_http( array() );
		$this->assertSame( 'missing_api_key', $this->provider( 'Venue_Provider_Google', array( 'api' => '' ) )->reverse_lookup()->get_error_code() );
		$this->assertEmpty( $this->http_requests );

		$this->mock_http(
			array(
				'places.googleapis.com' => array(
					'code' => 403,
					'body' => array(
						'error' => array(
							'code'    => 403,
							'message' => 'Places API (New) has not been used in project 123 before or it is disabled.',
							'status'  => 'PERMISSION_DENIED',
						),
					),
				),
			)
		);
		$provider = $this->provider( 'Venue_Provider_Google', array( 'api' => 'KEY' ) );
		$result   = $provider->reverse_lookup();
		$this->assertWPError( $result );
		$this->assertSame( 'invalid_response', $result->get_error_code() );
		$this->assertStringContainsString( 'Places API (New)', $result->get_error_message() );
		$this->assertSame( 403, $result->get_error_data()['status'] );
		$this->assertSame( 'PERMISSION_DENIED', $result->get_error_data()['reason'] );
		$this->assertTrue( Sloc_Provider_Errors::is_actionable( $result, $provider ), 'Shown to administrators.' );
	}

	/**
	 * No places nearby is an empty list, and places without a name are left out.
	 */
	public function test_google_empty_results() {
		$this->mock_http( array( 'places.googleapis.com' => array( 'body' => '{}' ) ) );
		$this->assertSame( array( 'items' => array() ), $this->provider( 'Venue_Provider_Google', array( 'api' => 'KEY' ) )->reverse_lookup() );

		$this->mock_http(
			array(
				'places.googleapis.com' => array(
					'body' => array(
						'places' => array(
							array( 'displayName' => array( 'text' => 'X' ) ),
							array( 'id' => 'no-name' ),
							'not a place',
						),
					),
				),
			)
		);
		$result = $this->provider( 'Venue_Provider_Google', array( 'api' => 'KEY' ) )->reverse_lookup();
		$this->assertCount( 1, $result['items'] );
		$this->assertSame( 'X', $result['items'][0]['name'] );
		$this->assertArrayNotHasKey( 'category', $result['items'][0] );
		$this->assertSame( 'other', $result['items'][0]['venue-category'] );
	}

	/**
	 * Overpass finds the named OpenStreetMap places around the point, with their addresses and categories (#709).
	 */
	public function test_overpass() {
		$fixture = $this->fixture( 'venue/overpass-nearby.json' );
		$this->mock_http( array( 'overpass-api.de/api/interpreter' => array( 'body' => $fixture ) ) );
		$provider = $this->provider( 'Venue_Provider_Overpass' );
		$result   = $provider->reverse_lookup();

		$request = $this->last_request();
		$this->assertSame( 'https://overpass-api.de/api/interpreter', $request['base'] );
		$this->assertSame( $provider->query(), $request['query']['data'] );
		$this->assertStringContainsString( 'around:250,39.9524,-75.1636', $request['query']['data'] );
		$this->assertStringContainsString( '[name]', $request['query']['data'] );
		$this->assertStringContainsString( 'out center tags', $request['query']['data'] );
		$this->assertSame( 'Simple Location for WordPress (' . home_url( '/' ) . ')', $request['args']['headers']['User-Agent'] );

		$items = $result['items'];
		$this->assertSame( array( 'Philadelphia City Hall', 'Rival Bros Coffee', 'Dilworth Park' ), wp_list_pluck( $items, 'name' ), 'Places without a name are left out.' );
		$this->assertPhiladelphia(
			array_merge(
				$items[0],
				array( 'region' => 'Pennsylvania' )
			)
		);
		$this->assertSame( '1400 John F. Kennedy Boulevard', $items[0]['street-address'] );
		$this->assertSame( 'https://www.phila.gov/', $items[0]['url'] );
		$this->assertSame( 'townhall', $items[0]['category'] );
		$this->assertSame( 'government', $items[0]['venue-category'] );
		$this->assertSame( 39.9527, $items[0]['latitude'], 'A way is at its center.' );
		$this->assertSame( 'food', $items[1]['venue-category'] );
		$this->assertSame( '+1 215 555 0100', $items[1]['tel'] );
		$this->assertSame( 'https://en.wikipedia.org/wiki/Dilworth_Park', $items[2]['url'] );
		$this->assertSame( 'outdoors', $items[2]['venue-category'] );
		$this->assertEasternTime( $items[2] );

		$this->mock_http( array( 'overpass-api.de' => array( 'body' => $fixture ) ) );
		$this->assertSame( array( 'Philadelphia City Hall', 'Rival Bros Coffee', 'Dilworth Park' ), wp_list_pluck( $provider->nearby()['items'], 'name' ), 'Nearest first.' );
	}

	/**
	 * Overpass uses the server in its setting, and passes on a busy server's error (#709).
	 */
	public function test_overpass_server_and_errors() {
		update_option( 'sloc_overpass_url', 'https://overpass.example.com/api/interpreter' );
		$this->mock_http( array( 'overpass.example.com' => array( 'body' => array( 'elements' => array() ) ) ) );
		$this->assertSame( array( 'items' => array() ), $this->provider( 'Venue_Provider_Overpass' )->reverse_lookup() );
		$this->assertSame( 'https://overpass.example.com/api/interpreter', $this->last_request()['base'] );
		delete_option( 'sloc_overpass_url' );
		$this->assertSame( '', Venue_Provider_Overpass::sanitize_url( 'javascript:alert(1)' ) );

		$this->mock_http(
			array(
				'overpass-api.de' => array(
					'code' => 429,
					'body' => 'Too Many Requests',
				),
			)
		);
		$provider = $this->provider( 'Venue_Provider_Overpass' );
		$error    = $provider->reverse_lookup();
		$this->assertSame( 429, $error->get_error_data()['status'] );
		$this->assertTrue( Sloc_Provider_Errors::is_actionable( $error, $provider ) );

		$this->mock_http( array() );
		$this->assertSame( array( 'items' => array() ), ( new Venue_Provider_Overpass() )->reverse_lookup(), 'No request without a location.' );
		$this->assertEmpty( $this->http_requests );
	}

	/**
	 * Geoapify's Places API finds places within the radius, with their addresses and categories (#710).
	 */
	public function test_geoapify() {
		$fixture = $this->fixture( 'venue/geoapify-places.json' );
		$this->mock_http( array( 'api.geoapify.com/v2/places' => array( 'body' => $fixture ) ) );
		$result = $this->provider( 'Venue_Provider_Geoapify', array( 'api' => 'KEY' ) )->reverse_lookup();

		$request = $this->last_request();
		$this->assertSame( 'https://api.geoapify.com/v2/places', $request['base'] );
		$this->assertSame( 'KEY', $request['query']['apiKey'] );
		$this->assertSame( 'circle:-75.1636,39.9524,' . Venue_Provider::DEFAULT_RADIUS, $request['query']['filter'], 'Longitude first.' );
		$this->assertSame( 'proximity:-75.1636,39.9524', $request['query']['bias'] );
		$this->assertSame( (string) Venue_Provider::DEFAULT_LIMIT, $request['query']['limit'] );
		$this->assertStringContainsString( 'catering', $request['query']['categories'] );
		$this->assertSame( 'en', $request['query']['lang'] );

		$items = $result['items'];
		$this->assertSame( array( 'Philadelphia City Hall', 'Rival Bros Coffee', 'Suburban Station' ), wp_list_pluck( $items, 'name' ), 'Places without a name are left out.' );
		$this->assertPhiladelphia( $items[0] );
		$this->assertEasternTime( $items[0] );
		$this->assertSame( '1400 John F. Kennedy Boulevard', $items[0]['street-address'] );
		$this->assertSame( 'Center City', $items[0]['extended-address'] );
		$this->assertSame( 'https://www.phila.gov/', $items[0]['url'] );
		$this->assertSame( 39.9527, $items[0]['latitude'] );
		$this->assertSame( array( 'government', 'food', 'transport' ), wp_list_pluck( $items, 'venue-category' ) );
		$this->assertSame( 'fa-train', $items[2]['icon'] );
		$this->assertSame( '+1 215 555 0100', $items[1]['tel'] );
		$this->assertContains( 'catering.cafe', $items[1]['category'] );
	}

	/**
	 * Geoapify needs a key, passes on refused requests, and maps its categories from the most specific (#710).
	 */
	public function test_geoapify_errors_and_categories() {
		$this->mock_http( array() );
		$this->assertSame( 'missing_api_key', $this->provider( 'Venue_Provider_Geoapify', array( 'api' => '' ) )->reverse_lookup()->get_error_code() );
		$this->assertEmpty( $this->http_requests );

		$this->mock_http(
			array(
				'api.geoapify.com' => array(
					'code' => 401,
					'body' => array(
						'statusCode' => 401,
						'error'      => 'Unauthorized',
						'message'    => 'Invalid apiKey',
					),
				),
			)
		);
		$error = $this->provider( 'Venue_Provider_Geoapify', array( 'api' => 'KEY' ) )->reverse_lookup();
		$this->assertSame( 401, $error->get_error_data()['status'] );
		$this->assertStringNotContainsString( 'KEY', $error->get_error_message() );

		$this->mock_http( array( 'api.geoapify.com' => array( 'body' => array( 'features' => array() ) ) ) );
		$this->assertSame( array( 'items' => array() ), $this->provider( 'Venue_Provider_Geoapify', array( 'api' => 'KEY' ) )->reverse_lookup() );

		$this->assertSame( 'drink', Venue_Provider_Geoapify::geoapify_category( array( 'catering', 'catering.pub' ) )['category'] );
		$this->assertSame( 'lodging', Venue_Provider_Geoapify::geoapify_category( array( 'accommodation.hotel' ) )['category'] );
		$this->assertSame( 'fa-plane', Venue_Provider_Geoapify::geoapify_category( array( 'airport.international' ) )['icon'] );
		$this->assertSame( 'other', Venue_Provider_Geoapify::geoapify_category( array( 'building', 'officer' ) )['category'], 'Whole keys only.' );
	}

	/**
	 * HERE's browse endpoint finds places within the radius, with their addresses, contacts and categories (#711).
	 */
	public function test_here() {
		$fixture = $this->fixture( 'venue/here-browse.json' );
		$this->mock_http( array( 'browse.search.hereapi.com/v1/browse' => array( 'body' => $fixture ) ) );
		$items = $this->provider( 'Venue_Provider_HERE', array( 'api' => 'KEY' ) )->reverse_lookup()['items'];

		$request = $this->last_request();
		$this->assertSame( 'KEY', $request['query']['apiKey'] );
		$this->assertSame( '39.9524,-75.1636', $request['query']['at'] );
		$this->assertSame( 'circle:39.9524,-75.1636;r=' . Venue_Provider::DEFAULT_RADIUS, $request['query']['in'] );
		$this->assertSame( (string) Venue_Provider::DEFAULT_LIMIT, $request['query']['limit'] );

		$this->assertSame( array( 'Philadelphia City Hall', 'Rival Bros Coffee' ), wp_list_pluck( $items, 'name' ), 'Only places, not streets.' );
		$this->assertPhiladelphia( $items[0] );
		$this->assertEasternTime( $items[0] );
		$this->assertSame( 'US', $items[0]['country-code'], 'From the three-letter code.' );
		$this->assertSame( '1400 John F Kennedy Blvd', $items[0]['street-address'] );
		$this->assertSame( 'https://www.phila.gov', $items[0]['url'] );
		$this->assertSame( '+12156862181', $items[0]['tel'] );
		$this->assertSame( array( 'Historical Monument', 'City Hall' ), $items[0]['category'] );
		$this->assertSame( 'government', $items[0]['venue-category'], 'From the primary category.' );
		$this->assertSame( 'food', $items[1]['venue-category'] );
	}

	/**
	 * HERE needs a key, passes on refused requests, and maps category IDs by their level (#711).
	 */
	public function test_here_errors_and_categories() {
		$this->mock_http( array() );
		$this->assertSame( 'missing_api_key', $this->provider( 'Venue_Provider_HERE', array( 'api' => '' ) )->reverse_lookup()->get_error_code() );
		$this->assertEmpty( $this->http_requests );

		$this->mock_http(
			array(
				'hereapi.com' => array(
					'code' => 401,
					'body' => array(
						'error'             => 'Unauthorized',
						'error_description' => 'apiKey invalid. apiKey not found.',
					),
				),
			)
		);
		$this->assertSame( 401, $this->provider( 'Venue_Provider_HERE', array( 'api' => 'KEY' ) )->reverse_lookup()->get_error_data()['status'] );

		$category = fn( $id ) => Venue_Provider_HERE::here_category( array( array( 'id' => $id ) ) );
		$this->assertSame( 'drink', $category( '200-2000-0011' )['category'] );
		$this->assertSame( 'entertainment', $category( '200-2100-0019' )['category'] );
		$this->assertSame( 'fa-plane', $category( '400-4000-4581' )['icon'] );
		$this->assertSame( 'lodging', $category( '500-5000-0053' )['category'] );
		$this->assertSame( 'other', $category( '1000-0000' )['category'], 'Whole levels only.' );
		$this->assertSame( 'other', Venue_Provider_HERE::here_category( array( 'not a category' ) )['category'] );
	}

	/**
	 * TomTom's nearby search finds places within the radius, with their addresses and classifications (#712).
	 */
	public function test_tomtom() {
		$fixture = $this->fixture( 'venue/tomtom-nearby.json' );
		$this->mock_http( array( 'api.tomtom.com/search/2/nearbySearch/.json' => array( 'body' => $fixture ) ) );
		$items = $this->provider( 'Venue_Provider_TomTom', array( 'api' => 'KEY' ) )->reverse_lookup()['items'];

		$request = $this->last_request();
		$this->assertSame( 'KEY', $request['query']['key'] );
		$this->assertEquals( self::LAT, $request['query']['lat'] );
		$this->assertEquals( self::LNG, $request['query']['lon'] );
		$this->assertSame( (string) Venue_Provider::DEFAULT_RADIUS, $request['query']['radius'] );
		$this->assertSame( (string) Venue_Provider::DEFAULT_LIMIT, $request['query']['limit'] );

		$this->assertSame( array( 'Philadelphia City Hall', 'Rival Bros Coffee' ), wp_list_pluck( $items, 'name' ) );
		$this->assertPhiladelphia( $items[0] );
		$this->assertEasternTime( $items[0] );
		$this->assertSame( '1400 John F Kennedy Boulevard', $items[0]['street-address'] );
		$this->assertSame( 'https://www.phila.gov', $items[0]['url'], 'A website without a scheme gets https.' );
		$this->assertSame( 'https://rivalbros.com', $items[1]['url'] );
		$this->assertSame( '+1 215-686-2181', $items[0]['tel'] );
		$this->assertSame( array( 'city hall', 'government office' ), $items[0]['category'] );
		$this->assertSame( array( 'government', 'food' ), wp_list_pluck( $items, 'venue-category' ) );
	}

	/**
	 * TomTom needs a key, passes on refused requests, and maps its classifications (#712).
	 */
	public function test_tomtom_errors_and_categories() {
		$this->mock_http( array() );
		$this->assertSame( 'missing_api_key', $this->provider( 'Venue_Provider_TomTom', array( 'api' => '' ) )->reverse_lookup()->get_error_code() );
		$this->assertEmpty( $this->http_requests );

		$this->mock_http(
			array(
				'api.tomtom.com' => array(
					'code' => 403,
					'body' => array(
						'errorText'      => 'Developer Inactive',
						'detailedError'  => array( 'message' => 'Developer Inactive' ),
						'httpStatusCode' => 403,
					),
				),
			)
		);
		$error = $this->provider( 'Venue_Provider_TomTom', array( 'api' => 'KEY' ) )->reverse_lookup();
		$this->assertSame( 403, $error->get_error_data()['status'] );
		$this->assertStringNotContainsString( 'KEY', $error->get_error_message() );

		$this->assertSame( 'fa-plane', Venue_Provider_TomTom::tomtom_category( array( array( 'code' => 'AIRPORT' ) ) )['icon'] );
		$this->assertSame( 'lodging', Venue_Provider_TomTom::tomtom_category( array( array( 'code' => 'HOTEL_MOTEL' ) ) )['category'] );
		$this->assertSame( 'other', Venue_Provider_TomTom::tomtom_category( array( array( 'code' => 'UNKNOWN' ), 'nonsense' ) )['category'] );
	}

	/**
	 * Each provider identifies its places: OpenStreetMap places by their page, whichever provider found them (#729).
	 */
	public function test_uids() {
		$this->mock_http( array( 'nominatim.openstreetmap.org/reverse' => array( 'body' => $this->fixture( 'geo/nominatim-reverse.json' ) ) ) );
		$this->assertSame( 'https://www.openstreetmap.org/way/28331796', $this->provider( 'Venue_Provider_Nominatim' )->reverse_lookup()['items'][0]['uid'] );

		$this->mock_http( array( 'us1.locationiq.com/v1/nearby' => array( 'body' => $this->fixture( 'venue/locationiq-nearby.json' ) ) ) );
		$this->assertSame(
			array( 'https://www.openstreetmap.org/way/28331796', 'https://www.openstreetmap.org/way/126713011' ),
			wp_list_pluck( $this->provider( 'Venue_Provider_LocationIQ', array( 'api' => 'KEY' ) )->reverse_lookup()['items'], 'uid' )
		);

		$this->mock_http( array( 'overpass-api.de' => array( 'body' => $this->fixture( 'venue/overpass-nearby.json' ) ) ) );
		$this->assertSame(
			array( 'https://www.openstreetmap.org/way/31414402', 'https://www.openstreetmap.org/node/4567890123', 'https://www.openstreetmap.org/relation/9876543' ),
			wp_list_pluck( $this->provider( 'Venue_Provider_Overpass' )->reverse_lookup()['items'], 'uid' )
		);

		$this->mock_http( array( 'api.geoapify.com' => array( 'body' => $this->fixture( 'venue/geoapify-places.json' ) ) ) );
		$this->assertSame(
			array( 'https://www.openstreetmap.org/way/31414402', 'https://www.openstreetmap.org/node/4567890123', 'geoapify:51c5…station' ),
			wp_list_pluck( $this->provider( 'Venue_Provider_Geoapify', array( 'api' => 'KEY' ) )->reverse_lookup()['items'], 'uid' ),
			'A place from OpenStreetMap has its OpenStreetMap page; another has its Geoapify ID.'
		);

		$this->mock_http( array( 'places.googleapis.com' => array( 'body' => $this->fixture( 'venue/google-places-nearby.json' ) ) ) );
		$this->assertSame( 'https://www.google.com/maps/place/?q=place_id:ChIJ-0aoJS7GxokRkHmKyYQ5yX0', $this->provider( 'Venue_Provider_Google', array( 'api' => 'KEY' ) )->reverse_lookup()['items'][0]['uid'] );

		$this->mock_http( array( 'browse.search.hereapi.com' => array( 'body' => $this->fixture( 'venue/here-browse.json' ) ) ) );
		$this->assertSame( array( 'here:pds:place:840dr4ux-cityhall', 'here:pds:place:840dr4ux-coffee' ), wp_list_pluck( $this->provider( 'Venue_Provider_HERE', array( 'api' => 'KEY' ) )->reverse_lookup()['items'], 'uid' ) );

		$this->mock_http( array( 'api.tomtom.com' => array( 'body' => $this->fixture( 'venue/tomtom-nearby.json' ) ) ) );
		$this->assertSame( 'tomtom:g6JpZK84NDA5MDkwMDAwMDAwMDAx', $this->provider( 'Venue_Provider_TomTom', array( 'api' => 'KEY' ) )->reverse_lookup()['items'][0]['uid'] );
	}

	/**
	 * OpenStreetMap identifiers are pages on openstreetmap.org, from long or short element types (#729).
	 */
	public function test_osm_uid() {
		$this->assertSame( 'https://www.openstreetmap.org/node/4567890123', Venue_Provider::osm_uid( 'N', 4567890123 ) );
		$this->assertSame( 'https://www.openstreetmap.org/relation/5', Venue_Provider::osm_uid( 'relation', '5' ) );
		$this->assertSame( '', Venue_Provider::osm_uid( 'area', 5 ) );
		$this->assertSame( '', Venue_Provider::osm_uid( 'way', '0' ) );
		$this->assertSame( '', Venue_Provider::osm_uid( 'way', '12a' ) );
		$this->assertSame( '', Venue_Provider::osm_uid( null, null ) );
	}

	/**
	 * Providers of OpenStreetMap places allow keeping the details; the others, only references (#729).
	 */
	public function test_storage() {
		foreach ( array( 'Venue_Provider_Nominatim', 'Venue_Provider_LocationIQ', 'Venue_Provider_Overpass', 'Venue_Provider_Geoapify', 'Venue_Provider_Pelias' ) as $class ) {
			$this->assertSame( Venue_Provider::STORAGE_FULL, $this->provider( $class )->storage(), $class );
		}
		foreach ( array( 'Venue_Provider_Google', 'Venue_Provider_HERE', 'Venue_Provider_TomTom', 'Venue_Provider_Stadia', 'Venue_Provider_Foursquare' ) as $class ) {
			$this->assertSame( Venue_Provider::STORAGE_REFERENCE, $this->provider( $class )->storage(), $class );
		}
	}

	/**
	 * A provider whose places may be kept has its search cached, shared by searches within about 10 meters, and
	 * sorted for each search; others aren't cached (#716).
	 */
	public function test_cache() {
		$fixture = $this->fixture( 'venue/locationiq-nearby.json' );
		$this->mock_http( array( 'us1.locationiq.com/v1/nearby' => array( 'body' => $fixture ) ) );
		$provider = $this->provider( 'Venue_Provider_LocationIQ', array( 'api' => 'KEY' ) );
		$this->assertSame( Venue_Provider::CACHE_TIME, $provider->cache_time() );
		$first = $provider->nearby();
		$this->assertCount( 1, $this->http_requests );

		$near = $this->provider(
			'Venue_Provider_LocationIQ',
			array(
				'api'       => 'KEY',
				'latitude'  => self::LAT + 0.00002,
				'longitude' => self::LNG,
			)
		);
		$this->assertSame( wp_list_pluck( $first['items'], 'name' ), wp_list_pluck( $near->nearby()['items'], 'name' ) );
		$this->assertCount( 1, $this->http_requests, 'About 2 meters away: cached.' );
		$this->assertNotSame( $first['items'][0]['distance'], $near->nearby()['items'][0]['distance'], 'Distances are from each search.' );

		$this->provider(
			'Venue_Provider_LocationIQ',
			array(
				'api'    => 'KEY',
				'radius' => 500,
			)
		)->nearby();
		$this->assertCount( 2, $this->http_requests, 'Another radius is another search.' );
		$this->provider(
			'Venue_Provider_LocationIQ',
			array(
				'api'       => 'KEY',
				'latitude'  => self::LAT + 0.001,
				'longitude' => self::LNG,
			)
		)->nearby();
		$this->assertCount( 3, $this->http_requests, 'About 110 meters away: another search.' );

		// Errors aren't cached.
		$this->mock_http( array( 'us1.locationiq.com/v1/nearby' => new WP_Error( 'http_request_failed', 'Down' ) ) );
		$far = $this->provider(
			'Venue_Provider_LocationIQ',
			array(
				'api'       => 'KEY',
				'latitude'  => 40,
				'longitude' => -75,
			)
		);
		$this->assertWPError( $far->nearby() );
		$this->assertWPError( $far->nearby() );
		$this->assertCount( 2, $this->http_requests );
	}

	/**
	 * Providers that allow keeping only references don't cache, except HERE, whose terms allow keeping results for a
	 * time; the time can be filtered (#716).
	 */
	public function test_cache_time() {
		$this->assertSame( 0, $this->provider( 'Venue_Provider_Google', array( 'api' => 'KEY' ) )->cache_time() );
		$this->assertSame( 0, $this->provider( 'Venue_Provider_TomTom', array( 'api' => 'KEY' ) )->cache_time() );
		$this->assertSame( Venue_Provider::CACHE_TIME, $this->provider( 'Venue_Provider_HERE', array( 'api' => 'KEY' ) )->cache_time() );

		$this->mock_http( array( 'places.googleapis.com' => array( 'body' => $this->fixture( 'venue/google-places-nearby.json' ) ) ) );
		$google = $this->provider( 'Venue_Provider_Google', array( 'api' => 'KEY' ) );
		$google->nearby();
		$google->nearby();
		$this->assertCount( 2, $this->http_requests, 'Google results are not cached.' );

		add_filter( 'sloc_venue_cache_time', fn( $seconds, $provider ) => 'google' === $provider->get_slug() ? 60 : -5, 10, 2 );
		$this->assertSame( 60, $google->cache_time() );
		$this->assertSame( 0, $this->provider( 'Venue_Provider_Overpass' )->cache_time(), 'Never negative.' );
		$google->nearby();
		$google->nearby();
		$this->assertCount( 3, $this->http_requests, 'Cached once filtered.' );
	}

	/**
	 * A Pelias server's venue layer is searched within the radius, in kilometers; its places become venues with
	 * their OpenStreetMap or Foursquare page as identifier, and their details are kept (#713).
	 */
	public function test_pelias() {
		update_option( 'sloc_pelias_url', 'https://pelias.example.com/v1' );
		$fixture = $this->fixture( 'venue/pelias-reverse.json' );
		$this->mock_http( array( 'pelias.example.com/v1/reverse' => array( 'body' => $fixture ) ) );
		$provider = $this->provider( 'Venue_Provider_Pelias', array( 'api' => '' ) );
		$items    = $provider->reverse_lookup()['items'];

		$request = $this->last_request();
		$this->assertSame( 'https://pelias.example.com/v1/reverse', $request['base'] );
		$this->assertSame( 'venue', $request['query']['layers'] );
		$this->assertSame( '0.25', $request['query']['boundary_circle_radius'] ?? $request['query']['boundary.circle.radius'] ?? null );
		$this->assertSame( (string) Venue_Provider::DEFAULT_LIMIT, $request['query']['size'] );
		$this->assertSame( 'en', $request['query']['lang'] );
		$this->assertStringNotContainsString( 'api_key', $request['url'], 'No key unless one is set.' );

		$this->assertSame( array( 'Philadelphia City Hall', 'Rival Bros Coffee', 'Suburban Station' ), wp_list_pluck( $items, 'name' ), 'Places without a name are left out.' );
		$this->assertPhiladelphia( $items[0] );
		$this->assertEasternTime( $items[0] );
		$this->assertSame( '1400 John F. Kennedy Boulevard', $items[0]['street-address'] );
		$this->assertSame( 'Center City', $items[0]['extended-address'] );
		$this->assertSame( 'https://www.phila.gov/', $items[0]['url'] );
		$this->assertSame( 39.9527, $items[0]['latitude'] );
		$this->assertSame( -75.1635, $items[0]['longitude'] );
		$this->assertSame(
			array( 'https://www.openstreetmap.org/way/31414402', 'https://foursquare.com/v/4b0a1f7cf964a520a52123e3', 'whosonfirst:venue:102087579' ),
			wp_list_pluck( $items, 'uid' )
		);
		$this->assertSame( array( 'government', 'food', 'transport' ), wp_list_pluck( $items, 'venue-category' ) );
		$this->assertSame( 'fa-train', $items[2]['icon'] );
		$this->assertSame( Venue_Provider::STORAGE_FULL, $provider->storage() );
		$this->assertSame( Venue_Provider::CACHE_TIME, $provider->cache_time() );

		$this->provider( 'Venue_Provider_Pelias', array( 'api' => 'KEY' ) )->reverse_lookup();
		$this->assertSame( 'KEY', $this->last_request()['query']['api_key'] );

		// The server and key settings are the Pelias geocoder's.
		Venue_Provider_Pelias::init();
		$this->assertArrayHasKey( 'sloc_pelias_url', get_registered_settings() );
		$this->assertArrayHasKey( 'sloc_pelias_api', get_registered_settings() );
		Venue_Provider_Stadia::init();
		$this->assertArrayHasKey( 'sloc_stadia_api', get_registered_settings() );
	}

	/**
	 * Pelias needs a server, and passes on its errors (#713).
	 */
	public function test_pelias_errors() {
		delete_option( 'sloc_pelias_url' );
		$this->assertSame( 'missing_pelias_url', $this->provider( 'Venue_Provider_Pelias' )->reverse_lookup()->get_error_code() );
		update_option( 'sloc_pelias_url', 'not a url' );
		$this->assertSame( 'missing_pelias_url', $this->provider( 'Venue_Provider_Pelias' )->reverse_lookup()->get_error_code() );

		update_option( 'sloc_pelias_url', 'https://pelias.example.com/v1' );
		$this->mock_http( array( 'pelias.example.com' => array( 'body' => array( 'geocoding' => array( 'errors' => array( 'Invalid layer' ) ) ) ) ) );
		$error = $this->provider( 'Venue_Provider_Pelias' )->reverse_lookup();
		$this->assertSame( 'pelias_error', $error->get_error_code() );
		$this->assertSame( 'Invalid layer', $error->get_error_message() );

		$this->mock_http( array( 'pelias.example.com' => array( 'body' => array( 'features' => array() ) ) ) );
		$this->assertSame( array( 'items' => array() ), $this->provider( 'Venue_Provider_Pelias' )->reverse_lookup() );
	}

	/**
	 * Pelias categories are mapped to the shared categories, the most specific first (#713).
	 */
	public function test_pelias_category() {
		$this->assertSame(
			array(
				'category' => 'transport',
				'icon'     => 'fa-plane',
			),
			Venue_Provider_Pelias::pelias_category( array( 'transport', 'transport:air:aerodrome' ) )
		);
		$this->assertSame( 'drink', Venue_Provider_Pelias::pelias_category( array( 'nightlife' ) )['category'] );
		$this->assertSame( 'lodging', Venue_Provider_Pelias::pelias_category( array( 'accommodation' ) )['category'] );
		$this->assertSame( 'other', Venue_Provider_Pelias::pelias_category( array( 'industry', 5 ) )['category'] );
	}

	/**
	 * Stadia Maps is a Pelias server, with its own key; only references are kept, so it isn't cached (#713).
	 */
	public function test_stadia() {
		update_option( 'sloc_stadia_api', 'STADIA' );
		update_option( 'sloc_pelias_api', 'PELIAS' );
		$this->mock_http( array( 'api.stadiamaps.com/geocoding/v1/reverse' => array( 'body' => $this->fixture( 'venue/pelias-reverse.json' ) ) ) );
		$provider = $this->provider( 'Venue_Provider_Stadia' );
		$this->assertSame( 'stadia', $provider->get_slug() );
		$this->assertSame( 'Stadia Maps', $provider->get_name() );
		$items = $provider->nearby()['items'];
		$this->assertSame( 'STADIA', $this->last_request()['query']['api_key'] );
		$this->assertSame( 'venue', $this->last_request()['query']['layers'] );
		$this->assertSame( 'stadia', $items[0]['provider'] );
		$this->assertSame( 'https://www.openstreetmap.org/way/31414402', $items[0]['uid'] );
		$this->assertSame( Venue_Provider::STORAGE_REFERENCE, $provider->storage() );
		$this->assertSame( 0, $provider->cache_time() );

		$this->assertSame( 'missing_api_key', $this->provider( 'Venue_Provider_Stadia', array( 'api' => '' ) )->reverse_lookup()->get_error_code() );
	}

	/**
	 * Foursquare's place search is sorted by distance within the radius, with Pro fields only; its places become
	 * venues with their Foursquare page as identifier, and only references are kept (#715).
	 */
	public function test_foursquare() {
		$this->mock_http( array( 'places-api.foursquare.com/places/search' => array( 'body' => $this->fixture( 'venue/foursquare-search.json' ) ) ) );
		$provider = $this->provider( 'Venue_Provider_Foursquare', array( 'api' => 'KEY' ) );
		$items    = $provider->reverse_lookup()['items'];

		$request = $this->last_request();
		$this->assertSame( 'Bearer KEY', $request['args']['headers']['Authorization'] );
		$this->assertSame( Venue_Provider_Foursquare::API_VERSION, $request['args']['headers']['X-Places-Api-Version'] );
		$this->assertStringNotContainsString( 'KEY', $request['url'], 'The key is in a header, not the URL.' );
		$this->assertSame( '39.9524,-75.1636', $request['query']['ll'] );
		$this->assertSame( (string) Venue_Provider::DEFAULT_RADIUS, $request['query']['radius'] );
		$this->assertSame( (string) Venue_Provider::DEFAULT_LIMIT, $request['query']['limit'] );
		$this->assertSame( 'RELEVANCE', $request['query']['sort'] );
		$this->assertStringNotContainsString( 'rating', $request['query']['fields'], 'Only Pro fields.' );

		$this->assertSame( array( 'Philadelphia City Hall', 'Rival Bros Coffee' ), wp_list_pluck( $items, 'name' ), 'Places without a name are left out.' );
		$this->assertPhiladelphia( $items[0] );
		$this->assertEasternTime( $items[0] );
		$this->assertSame( '1400 John F Kennedy Blvd', $items[0]['street-address'] );
		$this->assertSame( 'United States', $items[0]['country-name'] );
		$this->assertSame( 'https://www.phila.gov', $items[0]['url'] );
		$this->assertSame( '(215) 686-1776', $items[0]['tel'] );
		$this->assertSame( array( 'City Hall' ), $items[0]['category'] );
		$this->assertSame( array( 'government', 'food' ), wp_list_pluck( $items, 'venue-category' ) );
		$this->assertSame( 'https://foursquare.com/v/4a7f3b5cf964a520f9f21fe3', $items[0]['uid'] );
		$this->assertTrue( Post_Venue::is_alternate_url( $items[0]['uid'] ), 'Matches check-ins from Swarm.' );
		$this->assertSame( Venue_Provider::STORAGE_REFERENCE, $provider->storage() );
		$this->assertSame( 0, $provider->cache_time() );

		$this->assertSame( 'missing_api_key', $this->provider( 'Venue_Provider_Foursquare', array( 'api' => '' ) )->reverse_lookup()->get_error_code() );
		$this->mock_http(
			array(
				'places-api.foursquare.com' => array(
					'code' => 401,
					'body' => array( 'message' => 'Invalid request token.' ),
				),
			)
		);
		$this->assertSame( 'invalid_response', $provider->reverse_lookup()->get_error_code() );

		Venue_Provider_Foursquare::init();
		$this->assertArrayHasKey( 'sloc_foursquare_api', get_registered_settings() );
	}

	/**
	 * Foursquare category names are mapped by whole words to the shared categories (#715).
	 */
	public function test_foursquare_category() {
		$this->assertSame(
			array(
				'category' => 'transport',
				'icon'     => 'fa-bus',
			),
			Venue_Provider_Foursquare::foursquare_category( array( 'Bus Station' ) )
		);
		$this->assertSame( 'food', Venue_Provider_Foursquare::foursquare_category( array( 'Coffee Shop' ) )['category'], 'Not a shop.' );
		$this->assertSame( 'food', Venue_Provider_Foursquare::foursquare_category( array( 'Café' ) )['category'] );
		$this->assertSame( 'drink', Venue_Provider_Foursquare::foursquare_category( array( 'Cocktail Bar' ) )['category'] );
		$this->assertSame( 'other', Venue_Provider_Foursquare::foursquare_category( array( 'Barbershop' ) )['category'], 'Whole words.' );
		$this->assertSame( 'lodging', Venue_Provider_Foursquare::foursquare_category( array( 'Hotels' ) )['category'] );
		$this->assertSame( 'shop', Venue_Provider_Foursquare::foursquare_category( array( 7, 'Bookstore', 'Grocery Store' ) )['category'] );
	}

	/**
	 * Nearby venues name the provider that found them (#729).
	 */
	public function test_nearby_provider() {
		$this->mock_http( array( 'us1.locationiq.com/v1/nearby' => array( 'body' => $this->fixture( 'venue/locationiq-nearby.json' ) ) ) );
		$items = $this->provider( 'Venue_Provider_LocationIQ', array( 'api' => 'KEY' ) )->nearby()['items'];
		$this->assertSame( array( 'locationiq', 'locationiq' ), wp_list_pluck( $items, 'provider' ) );
	}

	/**
	 * HTTP failures are returned as errors.
	 */
	public function test_http_errors() {
		$this->mock_http( array( 'nominatim' => new WP_Error( 'http_request_failed', 'Timed out' ) ) );
		$this->assertSame( 'http_request_failed', $this->provider( 'Venue_Provider_Nominatim' )->reverse_lookup()->get_error_code() );

		$this->mock_http(
			array(
				'locationiq' => array(
					'code' => 401,
					'body' => array( 'error' => 'Invalid key' ),
				),
			)
		);
		$this->assertSame( 'invalid_response', $this->provider( 'Venue_Provider_LocationIQ', array( 'api' => 'KEY' ) )->reverse_lookup()->get_error_code() );
	}

	/**
	 * Each provider that searches by name sends the filter in its own way (#817).
	 */
	public function test_filter_requests() {
		$this->mock_http( array( '' => array( 'body' => array() ) ) );
		$search = function ( $class, $args = array( 'api' => 'KEY' ) ) {
			$provider = $this->provider( $class, $args );
			$provider->set_filter( 'Café Rival' );
			$provider->reverse_lookup();
			return $this->last_request();
		};

		$this->assertSame( 'Café Rival', $search( 'Venue_Provider_Foursquare' )['query']['query'] );
		$this->assertSame( 'Café Rival', $search( 'Venue_Provider_HERE' )['query']['name'] );
		$this->assertSame( 'Café Rival', $search( 'Venue_Provider_Geoapify' )['query']['name'] );

		$request = $search( 'Venue_Provider_TomTom' );
		$this->assertSame( 'https://api.tomtom.com/search/2/poiSearch/Caf%C3%A9%20Rival.json', $request['base'] );
		$this->assertSame( (string) Venue_Provider::DEFAULT_RADIUS, $request['query']['radius'] );

		$request = $search( 'Venue_Provider_Google' );
		$this->assertStringEndsWith( 'places:searchText', $request['url'] );
		$body = json_decode( $request['args']['body'], true );
		$this->assertSame( 'Café Rival', $body['textQuery'] );
		$this->assertEquals( Venue_Provider::DEFAULT_RADIUS, $body['locationBias']['circle']['radius'] );
		$this->assertArrayNotHasKey( 'locationRestriction', $body );

		update_option( 'sloc_pelias_url', 'https://pelias.example.com/v1' );
		$request = $search( 'Venue_Provider_Pelias', array( 'api' => '' ) );
		$this->assertSame( 'https://pelias.example.com/v1/search', $request['base'] );
		$this->assertSame( 'Café Rival', $request['query']['text'] );
		$this->assertSame( 'venue', $request['query']['layers'] );
		$this->assertSame( (string) self::LAT, $request['query']['boundary_circle_lat'] ?? $request['query']['boundary.circle.lat'] ?? null );
		$this->assertSame( 'https://api.stadiamaps.com/geocoding/v1/search', $search( 'Venue_Provider_Stadia' )['base'] );
		delete_option( 'sloc_pelias_url' );

		$this->assertStringContainsString( '[name~"Café Rival",i]', $search( 'Venue_Provider_Overpass', array() )['query']['data'] );
		$provider = $this->provider( 'Venue_Provider_Overpass' );
		$provider->set_filter( 'A"]; out; (.*' );
		$this->assertStringContainsString( '[name~"A... out. ...",i]', $provider->query(), 'Anything but letters, numbers and a few marks matches any character.' );

		// Without a filter, the usual searches.
		$provider = $this->provider( 'Venue_Provider_TomTom', array( 'api' => 'KEY' ) );
		$provider->reverse_lookup();
		$this->assertSame( 'https://api.tomtom.com/search/2/nearbySearch/.json', $this->last_request()['base'] );
		$this->assertStringNotContainsString( 'name~', $this->provider( 'Venue_Provider_Overpass' )->query() );
	}

	/**
	 * A filter is sanitized and matched against names ignoring case and accents; a provider that doesn't search by
	 * name keeps only the places whose name matches, and each filter is cached apart (#817).
	 */
	public function test_filter() {
		$this->assertSame( 'Rival Bros', Venue_Provider::sanitize_filter( '  <b>Rival</b> Bros ' ) );
		$this->assertSame( '', Venue_Provider::sanitize_filter( array( 'x' ) ) );
		$this->assertSame( '12', Venue_Provider::sanitize_filter( 12 ) );
		$this->assertSame( 100, mb_strlen( Venue_Provider::sanitize_filter( str_repeat( 'é', 150 ) ) ) );

		$this->assertTrue( Venue_Provider::name_matches( 'Café Lutecia', 'cafe' ) );
		$this->assertTrue( Venue_Provider::name_matches( 'RIVAL BROS', 'rival b' ) );
		$this->assertTrue( Venue_Provider::name_matches( 'Anything', '' ) );
		$this->assertFalse( Venue_Provider::name_matches( 'Bakery', 'coffee' ) );
		$this->assertFalse( Venue_Provider::name_matches( null, 'coffee' ) );

		Venue_Provider_Sloc_Test::reset();
		Venue_Provider_Sloc_Test::$cache_time = HOUR_IN_SECONDS;
		Venue_Provider_Sloc_Test::$result     = array(
			'items' => array(
				array(
					'name'      => 'Coffee House',
					'latitude'  => self::LAT,
					'longitude' => self::LNG,
				),
				array(
					'name'      => 'Bakery',
					'latitude'  => self::LAT,
					'longitude' => self::LNG,
				),
			),
		);
		$provider                             = $this->provider( 'Venue_Provider_Sloc_Test' );
		$provider->set_filter( 'coffee' );
		$this->assertSame( 'coffee', $provider->get_filter() );
		$this->assertSame( array( 'Coffee House' ), wp_list_pluck( $provider->nearby()['items'], 'name' ) );
		$provider->set_filter( 'bak' );
		$this->assertSame( array( 'Bakery' ), wp_list_pluck( $provider->nearby()['items'], 'name' ) );
		$this->assertSame( 2, Venue_Provider_Sloc_Test::$calls, 'Each filter is cached apart.' );
		$provider->set_filter( 'coffee' );
		$provider->nearby();
		$this->assertSame( 2, Venue_Provider_Sloc_Test::$calls );

		// A provider that searches by name keeps what it found, which may match by more than the name.
		$searching = new class( array(
			'latitude'  => self::LAT,
			'longitude' => self::LNG,
		) ) extends Venue_Provider_Sloc_Test {
			/**
			 * Searches by name.
			 *
			 * @return bool
			 */
			protected function searches_by_name() {
				return true;
			}
		};
		$searching->set_filter( 'coffee' );
		$this->assertSame( array( 'Coffee House', 'Bakery' ), wp_list_pluck( $searching->nearby()['items'], 'name' ) );
		Venue_Provider_Sloc_Test::reset();
	}

	/**
	 * A Thereabouts server's ranked places become venues in its order, with OpenStreetMap identifiers as the other
	 * OpenStreetMap providers write them, the region code, the site's language and the credit (#881).
	 */
	public function test_thereabouts() {
		update_option( 'sloc_thereabouts_url', 'https://venues.example.com/' );
		$fixture = $this->fixture( 'venue/thereabouts-nearby.json' );
		$this->mock_http( array( 'venues.example.com/v1/nearby' => array( 'body' => $fixture ) ) );
		$provider = $this->provider( 'Venue_Provider_Thereabouts', array( 'api' => 'KEY' ) );
		$items    = $provider->nearby()['items'];

		$request = $this->last_request();
		$this->assertSame( 'https://venues.example.com/v1/nearby', $request['base'] );
		$this->assertEquals( self::LAT, $request['query']['lat'] );
		$this->assertEquals( self::LNG, $request['query']['lon'] );
		$this->assertSame( (string) Venue_Provider::DEFAULT_RADIUS, $request['query']['radius'] );
		$this->assertSame( (string) Venue_Provider::DEFAULT_LIMIT, $request['query']['limit'] );
		$this->assertSame( get_bloginfo( 'language' ), $request['query']['lang'] );
		$this->assertArrayNotHasKey( 'q', $request['query'] );
		$this->assertSame( 'Bearer KEY', $request['args']['headers']['Authorization'] );
		$this->assertStringNotContainsString( 'KEY', $request['url'], 'The key stays out of the URL.' );

		$this->assertSame( array( 'City Hall Compass', 'Philadelphia City Hall', 'Penn Square', 'Philadelphia Civil Court' ), wp_list_pluck( $items, 'name' ), 'The server\'s order; a place without a name is left out.' );
		$hall = $items[1];
		$this->assertPhiladelphia( $hall );
		$this->assertEasternTime( $hall );
		$this->assertSame( 'thereabouts', $hall['provider'] );
		$this->assertSame( '1 Penn Square', $hall['street-address'] );
		$this->assertSame( 'https://www.openstreetmap.org/relation/4720912', $hall['uid'] );
		$this->assertSame( 'https://www.openstreetmap.org/relation/21450350', $hall['parent'] );
		$this->assertSame( array( 'overture:0a1b2c3d-0000-4000-8000-000000000001' ), $hall['aliases'] );
		$this->assertSame( 'townhall', $hall['category'] );
		$this->assertSame( 'government', $hall['venue-category'] );
		$this->assertSame( 'Q1138183', $hall['wikidata'] );
		$this->assertSame( 'Mo-Fr 09:30-16:15', $hall['opening-hours'] );
		$this->assertFalse( $hall['inside'] );
		$this->assertSame( $fixture['attribution'], $hall['attribution'] );
		$this->assertArrayNotHasKey( 'names', $hall, 'Names by language are left to the address finisher.' );

		// An ISO 3166-2 region becomes the region code, and the region name follows from it.
		$this->assertSame( 'US-PA', $fixture['items'][0]['region'] );
		$this->assertPhiladelphia( $items[0] );
		$this->assertTrue( $items[0]['inside'] );
		$this->assertSame( 'Philadelphia', $items[3]['locality'] );
		$this->assertSame( 'PA', $items[3]['region-code'] );
		$this->assertStringStartsWith( 'overture:', $items[3]['uid'] );
		$this->assertSame( 'outdoors', $items[2]['venue-category'] );
		$this->assertArrayNotHasKey( 'street-address', $items[2] );

		$this->assertSame( Venue_Provider::STORAGE_FULL, $provider->storage() );
		$this->assertSame( Venue_Provider::CACHE_TIME, $provider->cache_time() );

		// The filter is searched for on the server, and the limit is at most the server's.
		$provider = $this->provider( 'Venue_Provider_Thereabouts', array( 'api' => '' ) );
		$provider->set_filter( 'city hall' );
		$provider->set_limit( 50 );
		$provider->reverse_lookup();
		$request = $this->last_request();
		$this->assertSame( 'city hall', $request['query']['q'] );
		$this->assertSame( '50', $request['query']['limit'] );
		$this->assertArrayNotHasKey( 'Authorization', $request['args']['headers'], 'No key unless one is set.' );

		Venue_Provider_Thereabouts::init();
		$this->assertArrayHasKey( 'sloc_thereabouts_url', get_registered_settings() );
		$this->assertArrayHasKey( 'sloc_thereabouts_api', get_registered_settings() );
	}

	/**
	 * Thereabouts needs a server, and passes on a refused key or a limit, so the venue chain moves on (#881).
	 */
	public function test_thereabouts_errors() {
		delete_option( 'sloc_thereabouts_url' );
		$this->assertSame( 'missing_thereabouts_url', $this->provider( 'Venue_Provider_Thereabouts' )->reverse_lookup()->get_error_code() );
		update_option( 'sloc_thereabouts_url', 'not a url' );
		$this->assertSame( 'missing_thereabouts_url', $this->provider( 'Venue_Provider_Thereabouts' )->reverse_lookup()->get_error_code() );

		update_option( 'sloc_thereabouts_url', 'http://localhost:3040' );
		foreach ( array( 401, 429 ) as $code ) {
			$this->mock_http(
				array(
					'localhost:3040' => array(
						'code' => $code,
						'body' => array( 'error' => 'no' ),
					),
				)
			);
			$error = $this->provider( 'Venue_Provider_Thereabouts', array( 'api' => 'KEY' ) )->reverse_lookup();
			$this->assertWPError( $error );
			$this->assertSame( $code, $error->get_error_data()['status'] );
		}

		$this->mock_http( array( 'localhost:3040' => array( 'body' => array( 'items' => 'nonsense' ) ) ) );
		$this->assertSame( array( 'items' => array() ), $this->provider( 'Venue_Provider_Thereabouts' )->reverse_lookup() );
	}

	/**
	 * Thereabouts identifiers and regions are written as the other providers write them (#881).
	 */
	public function test_thereabouts_parts() {
		$this->assertSame( 'https://www.openstreetmap.org/node/42', Venue_Provider_Thereabouts::venue_uid( 'osm:node/42' ) );
		$this->assertSame( 'overture:abc-123', Venue_Provider_Thereabouts::venue_uid( 'overture:abc-123' ) );
		$this->assertSame( '', Venue_Provider_Thereabouts::venue_uid( 'osm:node/x' ) );
		$this->assertSame( '', Venue_Provider_Thereabouts::venue_uid( '<script>' ) );
		$this->assertSame( '', Venue_Provider_Thereabouts::venue_uid( array() ) );

		$this->assertSame( 'https://venues.example.com', Venue_Provider_Thereabouts::sanitize_url( ' https://venues.example.com/ ' ) );
		$this->assertSame( '', Venue_Provider_Thereabouts::sanitize_url( 'ftp://venues.example.com' ) );
		$this->assertSame( '', Venue_Provider_Thereabouts::sanitize_url( null ) );

		$region = new ReflectionMethod( 'Venue_Provider_Thereabouts', 'region' );
		if ( PHP_VERSION_ID < 80100 ) {
			$region->setAccessible( true );
		}
		$cases = array(
			array( array( 'region' => 'US-PA' ), 'US', null, 'PA' ),
			array( array( 'region-code' => 'US-NY' ), 'US', null, 'NY' ),
			array(
				array(
					'region'      => 'PA',
					'region-code' => 'PA',
				),
				'US',
				null,
				'PA',
			),
			array(
				array(
					'region'      => 'Bavaria',
					'region-code' => 'BY',
				),
				'DE',
				'Bavaria',
				'BY',
			),
			array( array( 'region' => 'Sofia City' ), 'BG', 'Sofia City', null ),
			array( array( 'region' => 'US-PA' ), '', 'US-PA', null ),
			array( array( 'region' => 7 ), 'US', null, null ),
		);
		foreach ( $cases as $case ) {
			$this->assertSame(
				array(
					'region'      => $case[2],
					'region-code' => $case[3],
				),
				$region->invoke( null, $case[0], $case[1] ),
				wp_json_encode( $case[0] )
			);
		}
	}

	/**
	 * A venue search can be for a time, such as a post's date: taken as UTC, with places that have since closed
	 * included a week or more after it, and cached apart only by providers that use it (#881).
	 */
	public function test_search_time() {
		$this->assertNull( Venue_Provider::sanitize_time( null ) );
		$this->assertNull( Venue_Provider::sanitize_time( '' ) );
		$this->assertNull( Venue_Provider::sanitize_time( 'not a date' ) );
		$this->assertNull( Venue_Provider::sanitize_time( array() ) );
		$this->assertNull( Venue_Provider::sanitize_time( str_repeat( '1', 65 ) ) );
		$this->assertSame( '2025-07-01T18:30:00+00:00', Venue_Provider::sanitize_time( '2025-07-01T14:30:00-04:00' )->format( 'c' ) );
		$this->assertSame( '2025-07-01T18:30:00+00:00', Venue_Provider::sanitize_time( 1751394600 )->format( 'c' ) );
		$this->assertSame( '2025-07-01T18:30:00+00:00', Venue_Provider::sanitize_time( '1751394600' )->format( 'c' ) );
		$this->assertSame( '2025-07-01T18:30:00+00:00', Venue_Provider::sanitize_time( new DateTime( '2025-07-01 20:30', new DateTimeZone( 'Europe/Berlin' ) ) )->format( 'c' ) );
		update_option( 'timezone_string', 'America/New_York' );
		$this->assertSame( '2025-07-01T18:30:00+00:00', Venue_Provider::sanitize_time( '2025-07-01 14:30' )->format( 'c' ), 'Without an offset, the site\'s timezone.' );
		update_option( 'timezone_string', '' );

		$provider = $this->provider( 'Venue_Provider_Overpass' );
		$this->assertNull( $provider->get_time() );
		$this->assertFalse( $provider->include_closed(), 'Now.' );
		$provider->set_time( time() - DAY_IN_SECONDS );
		$this->assertFalse( $provider->include_closed(), 'Yesterday.' );
		$provider->set_time( time() - Venue_Provider::CLOSED_AFTER - 60 );
		$this->assertTrue( $provider->include_closed(), 'More than a week ago.' );
		add_filter( 'sloc_venue_include_closed', '__return_false' );
		$this->assertFalse( $provider->include_closed() );
		remove_filter( 'sloc_venue_include_closed', '__return_false' );

		// The local time at the location.
		$local = new ReflectionMethod( 'Venue_Provider', 'local_time' );
		if ( PHP_VERSION_ID < 80100 ) {
			$local->setAccessible( true );
		}
		$provider->set_time( '2025-07-01T18:30:00Z' );
		$this->assertSame( '2025-07-01T14:30:00-04:00', $local->invoke( $provider )->format( 'c' ) );
		$provider->set_time( null );
		$this->assertNull( $local->invoke( $provider ) );

		// Only a provider that uses the time caches searches at different times apart.
		$key = new ReflectionMethod( 'Venue_Provider', 'cache_key' );
		if ( PHP_VERSION_ID < 80100 ) {
			$key->setAccessible( true );
		}
		$now = $key->invoke( $provider );
		$provider->set_time( '2025-07-01T18:30:00Z' );
		$this->assertSame( $now, $key->invoke( $provider ), 'Overpass doesn\'t use the time.' );
		$thereabouts = $this->provider( 'Venue_Provider_Thereabouts' );
		$now         = $key->invoke( $thereabouts );
		$thereabouts->set_time( '2025-07-01T18:30:00Z' );
		$past = $key->invoke( $thereabouts );
		$this->assertNotSame( $now, $past );
		$thereabouts->set_time( '2025-07-01T18:59:00Z' );
		$this->assertSame( $past, $key->invoke( $thereabouts ), 'The same hour.' );
		$thereabouts->set_time( '2025-07-01T19:00:00Z' );
		$this->assertNotSame( $past, $key->invoke( $thereabouts ) );
	}

	/**
	 * Thereabouts is asked for the local time at the location, to rank places closed then lower, and for places
	 * that have since closed when the time is a week or more ago; a closed place keeps its status (#881).
	 */
	public function test_thereabouts_time() {
		update_option( 'sloc_thereabouts_url', 'https://venues.example.com' );
		$fixture                       = $this->fixture( 'venue/thereabouts-nearby.json' );
		$fixture['items'][0]['status'] = 'closed';
		$this->mock_http( array( 'venues.example.com/v1/nearby' => array( 'body' => $fixture ) ) );

		$provider = $this->provider( 'Venue_Provider_Thereabouts' );
		$provider->reverse_lookup();
		$this->assertArrayNotHasKey( 'at', $this->last_request()['query'] );
		$this->assertArrayNotHasKey( 'closed', $this->last_request()['query'] );

		$provider->set_time( '2025-07-01T18:30:00Z' );
		$items = $provider->reverse_lookup()['items'];
		$this->assertSame( '2025-07-01T14:30', $this->last_request()['query']['at'], 'Philadelphia\'s local time.' );
		$this->assertSame( '1', $this->last_request()['query']['closed'] );
		$this->assertSame( 'closed', $items[0]['status'] );

		$provider->set_time( time() - HOUR_IN_SECONDS );
		$provider->reverse_lookup();
		$this->assertArrayHasKey( 'at', $this->last_request()['query'] );
		$this->assertArrayNotHasKey( 'closed', $this->last_request()['query'], 'Not for a recent time.' );
	}

	/**
	 * Thereabouts lists the places inside a place, from either form of its identifier; an unknown place is
	 * `not_found`, and another provider's identifier isn't sent (#881).
	 */
	public function test_thereabouts_children() {
		update_option( 'sloc_thereabouts_url', 'https://venues.example.com' );
		$fixture = $this->fixture( 'venue/thereabouts-children.json' );
		$this->mock_http( array( 'venues.example.com/v1/venue/osm:way/113657169/children' => array( 'body' => $fixture ) ) );
		$provider = $this->provider( 'Venue_Provider_Thereabouts', array( 'api' => 'KEY' ) );

		$items   = $provider->children( 'https://www.openstreetmap.org/way/113657169' )['items'];
		$request = $this->last_request();
		$this->assertSame( 'https://venues.example.com/v1/venue/osm:way/113657169/children', $request['base'] );
		$this->assertSame( (string) Venue_Provider::DEFAULT_LIMIT, $request['query']['limit'] );
		$this->assertSame( get_bloginfo( 'language' ), $request['query']['lang'] );
		$this->assertArrayNotHasKey( 'closed', $request['query'] );
		$this->assertSame( 'Bearer KEY', $request['args']['headers']['Authorization'] );
		$this->assertSame( wp_list_pluck( $fixture['items'], 'name' ), wp_list_pluck( $items, 'name' ) );
		$this->assertSame( 'https://www.openstreetmap.org/way/113657169', $items[0]['parent'] );
		$this->assertSame( $fixture['attribution'], $items[0]['attribution'] );

		$provider->children( 'osm:way/113657169' );
		$this->assertSame( 'https://venues.example.com/v1/venue/osm:way/113657169/children', $this->last_request()['base'] );

		$provider->set_time( time() - Venue_Provider::CLOSED_AFTER - 60 );
		$provider->children( 'osm:way/113657169' );
		$this->assertSame( '1', $this->last_request()['query']['closed'], 'Closed places a week or more back.' );

		// The wrapper names the provider, applies the filter and the limit.
		$provider->set_time( null );
		$provider->set_filter( 'terminal' );
		$this->assertSame( array( 'North Terminal', 'Central Terminal' ), wp_list_pluck( $provider->inside( 'osm:way/113657169' )['items'], 'name' ) );
		$provider->set_filter( '' );
		$provider->set_limit( 1 );
		$inside = $provider->inside( 'osm:way/113657169' )['items'];
		$this->assertCount( 1, $inside );
		$this->assertSame( 'thereabouts', $inside[0]['provider'] );

		$this->mock_http(
			array(
				'venues.example.com' => array(
					'code' => 404,
					'body' => array( 'error' => 'unknown venue' ),
				),
			)
		);
		$this->assertSame( 'not_found', $provider->children( 'osm:way/1' )->get_error_code() );
		$this->assertSame( 'not_found', $provider->inside( 'osm:way/1' )->get_error_code() );
		$count = count( $this->http_requests );
		$this->assertSame( 'not_found', $provider->children( 'https://foursquare.com/v/123' )->get_error_code() );
		$this->assertCount( $count, $this->http_requests, 'Another provider\'s identifier isn\'t sent.' );
	}

	/**
	 * Thereabouts looks a place up, with the places it is inside as identifiers, nearest first (#881).
	 */
	public function test_thereabouts_venue() {
		update_option( 'sloc_thereabouts_url', 'https://venues.example.com' );
		$fixture = $this->fixture( 'venue/thereabouts-venue.json' );
		$this->mock_http( array( 'venues.example.com/v1/venue/' => array( 'body' => $fixture ) ) );
		$provider = $this->provider( 'Venue_Provider_Thereabouts' );

		$card = $provider->venue( 'overture:484353c0-0c0e-4e9b-848d-cb4a3a005dac' );
		$this->assertSame( 'https://venues.example.com/v1/venue/overture:484353c0-0c0e-4e9b-848d-cb4a3a005dac', $this->last_request()['base'] );
		$this->assertSame( '0', $this->last_request()['query']['outline'] );
		$this->assertSame( 'Au Bon Pain', $card['name'] );
		$this->assertSame( array( 'https://www.openstreetmap.org/way/113657169' ), $card['ancestors'] );

		$this->mock_http( array( 'venues.example.com' => array( 'body' => array( 'item' => array() ) ) ) );
		$this->assertSame( 'not_found', $provider->venue( 'osm:node/1' )->get_error_code() );
		$this->assertSame( 'not_found', $provider->venue( '' )->get_error_code() );
	}

	/**
	 * Identifiers convert between the plugin's form and Thereabouts' (#881).
	 */
	public function test_thereabouts_uid() {
		$this->assertSame( 'osm:way/123', Venue_Provider_Thereabouts::thereabouts_uid( 'https://www.openstreetmap.org/way/123' ) );
		$this->assertSame( 'osm:relation/9', Venue_Provider_Thereabouts::thereabouts_uid( 'osm:relation/9' ) );
		$this->assertSame( 'overture:abc-123', Venue_Provider_Thereabouts::thereabouts_uid( 'overture:abc-123' ) );
		$this->assertSame( '', Venue_Provider_Thereabouts::thereabouts_uid( 'https://www.openstreetmap.org/way/0' ) );
		$this->assertSame( '', Venue_Provider_Thereabouts::thereabouts_uid( 'here:pds:place:1' ) );
		$this->assertSame( '', Venue_Provider_Thereabouts::thereabouts_uid( 'overture:../x' ) );
		$this->assertSame( '', Venue_Provider_Thereabouts::thereabouts_uid( null ) );
		foreach ( array( 'osm:node/5', 'overture:abc' ) as $uid ) {
			$this->assertSame( $uid, Venue_Provider_Thereabouts::thereabouts_uid( Venue_Provider_Thereabouts::venue_uid( $uid ) ) );
		}
	}

	/**
	 * Providers without a hierarchy say so (#881).
	 */
	public function test_children_not_supported() {
		$provider = $this->provider( 'Venue_Provider_Overpass' );
		$this->assertSame( 'not_supported', $provider->children( 'https://www.openstreetmap.org/way/1' )->get_error_code() );
		$this->assertSame( 'not_supported', $provider->inside( 'https://www.openstreetmap.org/way/1' )->get_error_code() );
		$this->assertSame( 'not_supported', $provider->venue( 'https://www.openstreetmap.org/way/1' )->get_error_code() );
	}
}
