<?php
/**
 * Tests for the Test buttons on the API Keys page (#879).
 *
 * @package Simple_Location
 */

/**
 * Provider test tests.
 */
class ProviderTestTest extends WP_UnitTestCase {
	use Sloc_Http_Mock;

	/**
	 * Fresh canned responses and no cached results.
	 */
	public function set_up() {
		parent::set_up();
		Geo_Provider_Sloc_Test::reset();
		Weather_Provider_Sloc_Test::reset();
		Elevation_Provider_Sloc_Test::$elevation = 123.0;
		Venue_Provider_Sloc_Test::reset();
		delete_option( Sloc_Provider_Errors::OPTION );
	}

	/**
	 * Restores the canned responses.
	 */
	public function tear_down() {
		Geo_Provider_Sloc_Test::reset();
		Weather_Provider_Sloc_Test::reset();
		Elevation_Provider_Sloc_Test::$elevation = 123.0;
		Venue_Provider_Sloc_Test::reset();
		delete_option( Geo_Provider_Traccar_Geocoder::OPTION );
		parent::tear_down();
	}

	/**
	 * Every kind of provider is tested with one request, and the result says what was found.
	 */
	public function test_each_type() {
		$geo = Sloc_Provider_Test::run( 'geo', 'sloc_test' );
		$this->assertTrue( $geo['success'] );
		$this->assertSame( 'Works: Test Address', $geo['message'] );
		$this->assertSame( Sloc_Provider_Test::FALLBACK, Geo_Provider_Sloc_Test::$last, 'Without posts, the fallback location.' );

		$weather = Sloc_Provider_Test::run( 'weather', 'sloc_test' );
		$this->assertTrue( $weather['success'] );
		$this->assertStringContainsString( '20', $weather['message'] );

		$elevation = Sloc_Provider_Test::run( 'elevation', 'sloc_test' );
		$this->assertSame( 'Works: 123 m', $elevation['message'] );

		$venue = Sloc_Provider_Test::run( 'venue', 'sloc_test' );
		$this->assertSame( 'Works: Test Cafe', $venue['message'] );
		$this->assertSame( 3, Venue_Provider_Sloc_Test::$last_limit );

		$this->assertFalse( Sloc_Provider_Test::run( 'geo', 'nope' )['success'] );
		$this->assertFalse( Sloc_Provider_Test::run( 'other', 'sloc_test' )['success'] );
	}

	/**
	 * The latest post with a location is where tests ask.
	 */
	public function test_location() {
		$post = self::factory()->post->create();
		set_post_geodata(
			$post,
			null,
			array(
				'latitude'   => 52.52,
				'longitude'  => 13.405,
				'visibility' => 'private',
			)
		);
		$this->assertSame( array( 52.52, 13.405 ), Sloc_Provider_Test::location() );
	}

	/**
	 * A failure says why in plain words; a test repeated within a minute shows the last result; a test that works
	 * clears the provider's recorded error.
	 */
	public function test_failure_cache_and_errors() {
		Geo_Provider_Sloc_Test::$reverse = new WP_Error( 'invalid_response', 'Unauthorized', array( 'status' => 401 ) );
		$result                          = Sloc_Provider_Test::run( 'geo', 'sloc_test' );
		$this->assertFalse( $result['success'] );
		$this->assertSame( 'Failed: The key was refused. Unauthorized', $result['message'] );

		// Fixed, but asked again within the minute: the last result.
		Geo_Provider_Sloc_Test::reset();
		$again = Sloc_Provider_Test::run( 'geo', 'sloc_test' );
		$this->assertTrue( $again['cached'] );
		$this->assertFalse( $again['success'] );

		// After the minute, it works, and the recorded error is cleared.
		Sloc_Provider_Errors::record( 'geo', Loc_Config::geo_provider( 'sloc_test' ), new WP_Error( 'invalid_response', 'Unauthorized', array( 'status' => 401 ) ) );
		$this->assertNotEmpty( Sloc_Provider_Errors::get_errors() );
		delete_transient( 'sloc_test_' . md5( wp_json_encode( array( 'geo', 'sloc_test', null ) ) ) );
		$this->assertTrue( Sloc_Provider_Test::run( 'geo', 'sloc_test' )['success'] );
		$this->assertEmpty( array_filter( Sloc_Provider_Errors::get_errors(), fn( $record ) => empty( $record['resolved'] ) ) );

		Elevation_Provider_Sloc_Test::$elevation = new WP_Error( 'invalid_response', 'Too many', array( 'status' => 429 ) );
		$this->assertStringStartsWith( 'Failed: Over the quota', Sloc_Provider_Test::run( 'elevation', 'sloc_test' )['message'] );
	}

	/**
	 * A map is fetched on the server and returned as an image, never as its address.
	 */
	public function test_map() {
		$this->mock_http(
			array(
				'maps.example.com/static' => array(
					'body'    => 'PNGDATA',
					'headers' => array( 'content-type' => 'image/png' ),
				),
			)
		);
		$result = Sloc_Provider_Test::run( 'map', 'sloc_test' );
		$this->assertTrue( $result['success'] );
		$this->assertSame( 'data:image/png;base64,' . base64_encode( 'PNGDATA' ), $result['preview'] ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- The expected image.
		$this->assertStringContainsString( 's=300x150', $this->last_request()['url'] );
		$this->assertStringNotContainsString( 'maps.example.com', wp_json_encode( $result ) );

		delete_transient( 'sloc_test_' . md5( wp_json_encode( array( 'map', 'sloc_test', null ) ) ) );
		$this->mock_http(
			array(
				'maps.example.com/static' => array(
					'code' => 403,
					'body' => array( 'error' => 'key' ),
				),
			)
		);
		$result = Sloc_Provider_Test::run( 'map', 'sloc_test' );
		$this->assertFalse( $result['success'] );
		$this->assertStringContainsString( 'HTTP 403', $result['message'] );
		$this->assertArrayNotHasKey( 'preview', $result );
	}

	/**
	 * Each service lists a test for each feature of its providers; Traccar Geocoder gets one for each server.
	 */
	public function test_group_tests_and_row() {
		$providers = array_merge(
			array_values( array_filter( array( Loc_Config::geo_provider( 'google' ), Loc_Config::map_provider( 'google' ), Loc_Config::elevation_provider( 'google' ), Loc_Config::venue_provider( 'google' ), Loc_Config::geo_provider( 'nominatim' ) ) ) )
		);
		$tests     = Sloc_Provider_Test::tests_for_group( 'google', $providers );
		$this->assertSame( array( 'geo', 'map', 'elevation', 'venue' ), wp_list_pluck( $tests, 'type' ) );
		$this->assertSame( array( 'google' ), array_values( array_unique( wp_list_pluck( $tests, 'slug' ) ) ) );
		$this->assertSame( array(), Sloc_Provider_Test::tests_for_group( '', $providers ) );

		update_option(
			Geo_Provider_Traccar_Geocoder::OPTION,
			array(
				array(
					'url' => 'https://travel.example.com:3011',
					'key' => 'A',
				),
				array(
					'url' => 'https://home.example.com',
					'key' => 'B',
				),
			)
		);
		$traccar = Sloc_Provider_Test::tests_for_group( 'traccar', array( Loc_Config::geo_provider( 'traccar_geocoder' ) ) );
		$this->assertSame( array( 0, 1 ), wp_list_pluck( $traccar, 'server' ) );
		$this->assertStringEndsWith( 'travel.example.com:3011', $traccar[0]['label'] );

		ob_start();
		Sloc_Provider_Test::render_row( $traccar );
		$html = ob_get_clean();
		$this->assertSame( 2, substr_count( $html, 'class="button sloc-test-provider"' ) );
		$this->assertStringContainsString( 'data-type="geo" data-slug="traccar_geocoder" data-server="1"', $html );
		$this->assertStringNotContainsString( '"A"', $html, 'No keys on the page from the tests.' );
		ob_start();
		Sloc_Provider_Test::render_row( array() );
		$this->assertSame( '', ob_get_clean() );
	}

	/**
	 * Each Traccar Geocoder server is tested on its own.
	 */
	public function test_traccar_server() {
		update_option(
			Geo_Provider_Traccar_Geocoder::OPTION,
			array(
				array(
					'url' => 'https://travel.example.com',
					'key' => 'A',
				),
				array(
					'url' => 'https://home.example.com',
					'key' => 'B',
				),
			)
		);
		$this->mock_http(
			array(
				'home.example.com/reverse' => array(
					'body' => array(
						'display_name' => 'Somewhere',
						'address'      => array(
							'road'         => 'Main Street',
							'city'         => 'New York',
							'state'        => 'New York',
							'country_code' => 'us',
						),
					),
				),
			)
		);
		$result = Sloc_Provider_Test::run( 'geo', 'traccar_geocoder', 1 );
		$this->assertTrue( $result['success'], $result['message'] );
		$this->assertCount( 1, $this->http_requests, 'Only that server.' );
		$this->assertSame( 'B', $this->last_request()['query']['key'] );
		$this->assertFalse( Sloc_Provider_Test::run( 'geo', 'traccar_geocoder', 5 )['success'] );
	}

	/**
	 * The page's script is only loaded with the API Keys tab, and carries a nonce, not keys.
	 */
	public function test_enqueue() {
		Sloc_Provider_Test::enqueue();
		$this->assertTrue( wp_script_is( 'sloc_provider_test', 'enqueued' ) );
		$data = wp_scripts()->get_data( 'sloc_provider_test', 'data' );
		$this->assertStringContainsString( '"action":"sloc_test_provider"', $data );
		$this->assertStringContainsString( '"nonce":"', $data );
		$this->assertSame( array( 'geo', 'map', 'weather', 'elevation', 'venue' ), array_keys( Sloc_Provider_Test::types() ) );
		$this->assertSame( '', Sloc_Provider_Test::type_of( new stdClass() ) );
	}
}
