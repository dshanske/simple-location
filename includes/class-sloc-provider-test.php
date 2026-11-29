<?php
/**
 * Testing providers from the API Keys page.
 *
 * @package Simple_Location
 */

defined( 'ABSPATH' ) || exit;

add_action( 'init', array( 'Sloc_Provider_Test', 'init' ) );

/**
 * Tests a provider's saved settings with one small request, from a Test button on the API Keys page.
 *
 * Each service's section lists the features its key is used for, geocoding, maps, weather, elevation and venues, with
 * a button for each, and one for each Traccar Geocoder server. The test runs on the server, so keys never reach the
 * browser, and tests the saved settings. A test at the same provider within RATE_LIMIT seconds shows the last result
 * instead of asking again, so repeated clicks don't use up a paid quota. A test that works clears the provider's
 * recorded error; see Sloc_Provider_Errors.
 *
 * @since 6.6.0
 */
class Sloc_Provider_Test {

	/**
	 * AJAX action and nonce action.
	 *
	 * @since 6.6.0
	 * @var string
	 */
	const ACTION = 'sloc_test_provider';

	/**
	 * Seconds a test's result is shown again instead of asking the provider again.
	 *
	 * @since 6.6.0
	 * @var int
	 */
	const RATE_LIMIT = 60;

	/**
	 * Location tested without a post with a location: the Empire State Building.
	 *
	 * @since 6.6.0
	 * @var float[]
	 */
	const FALLBACK = array( 40.7484, -73.9857 );

	/**
	 * Registers the hooks.
	 *
	 * @since 6.6.0
	 */
	public static function init() {
		add_action( 'wp_ajax_' . self::ACTION, array( __CLASS__, 'ajax' ) );
	}

	/**
	 * Returns the provider types that can be tested, with their names.
	 *
	 * @since 6.6.0
	 *
	 * @return string[] Names, keyed by type.
	 */
	public static function types() {
		return array(
			'geo'       => __( 'Geocoding', 'simple-location' ),
			'map'       => __( 'Maps', 'simple-location' ),
			'weather'   => __( 'Weather', 'simple-location' ),
			'elevation' => __( 'Elevation', 'simple-location' ),
			'venue'     => __( 'Venues', 'simple-location' ),
		);
	}

	/**
	 * Returns the type of a provider.
	 *
	 * @since 6.6.0
	 *
	 * @param Sloc_Provider $provider Provider.
	 * @return string A key of types(), or an empty string.
	 */
	public static function type_of( $provider ) {
		$classes = array(
			'geo'       => 'Geo_Provider',
			'map'       => 'Map_Provider',
			'weather'   => 'Weather_Provider',
			'elevation' => 'Elevation_Provider',
			'venue'     => 'Venue_Provider',
		);
		foreach ( $classes as $type => $class ) {
			if ( $provider instanceof $class ) {
				return $type;
			}
		}
		return '';
	}

	/**
	 * Returns a registered provider of a type.
	 *
	 * @since 6.6.0
	 *
	 * @param string $type Type, a key of types().
	 * @param string $slug Provider slug.
	 * @return Sloc_Provider|null Provider.
	 */
	public static function provider( $type, $slug ) {
		$getters = array(
			'geo'       => 'geo_provider',
			'map'       => 'map_provider',
			'weather'   => 'weather_provider',
			'elevation' => 'elevation_provider',
			'venue'     => 'venue_provider',
		);
		if ( ! isset( $getters[ $type ] ) || ! is_string( $slug ) || '' === $slug ) {
			return null;
		}
		$provider = call_user_func( array( 'Loc_Config', $getters[ $type ] ), $slug );
		return $provider instanceof Sloc_Provider ? $provider : null;
	}

	/**
	 * Returns the location tests use: that of the latest post with a location, or FALLBACK.
	 *
	 * Only administrators see the results, so a post's location whatever its visibility may be used.
	 *
	 * @since 6.6.0
	 *
	 * @return float[] Latitude and longitude.
	 */
	public static function location() {
		$posts = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One post, for an administrator's test.
				'meta_key'       => 'geo_latitude',
			)
		);
		$geo   = empty( $posts ) ? null : get_post_geodata( $posts[0] );
		if ( is_array( $geo ) && is_numeric( $geo['latitude'] ?? null ) && is_numeric( $geo['longitude'] ?? null ) ) {
			return array( (float) $geo['latitude'], (float) $geo['longitude'] );
		}
		/**
		 * Filters the location provider tests use when the site has no post with a location.
		 *
		 * @since 6.6.0
		 *
		 * @param float[] $location Latitude and longitude.
		 */
		$location = apply_filters( 'sloc_provider_test_location', self::FALLBACK );
		return ( is_array( $location ) && 2 === count( $location ) ) ? array_map( 'floatval', array_values( $location ) ) : self::FALLBACK;
	}

	/**
	 * Returns the tests for a service on the API Keys page: one for each feature of the providers its settings serve.
	 *
	 * @since 6.6.0
	 *
	 * @param string          $group     Service group, such as 'google'; see Sloc_Provider::api_group().
	 * @param Sloc_Provider[] $providers Every registered provider.
	 * @return array[] Tests, each with 'type', 'slug', 'label', 'in_use', and for one server of several, 'server'.
	 */
	public static function tests_for_group( $group, $providers ) {
		$tests = array();
		foreach ( $providers as $provider ) {
			$type = self::type_of( $provider );
			$slug = (string) $provider->get_slug();
			if ( '' === $type || '' === $group || 0 !== strpos( $slug, $group ) ) {
				continue;
			}
			$label = sprintf(
				/* translators: 1: Feature, such as Geocoding. 2: Provider name. */
				__( '%1$s (%2$s)', 'simple-location' ),
				self::types()[ $type ],
				wp_strip_all_tags( $provider->get_name() )
			);
			if ( $provider instanceof Geo_Provider_Traccar_Geocoder ) {
				foreach ( Geo_Provider_Traccar_Geocoder::get_servers() as $index => $server ) {
					$tests[] = array(
						'type'   => $type,
						'slug'   => $slug,
						'server' => $index,
						/* translators: 1: Feature and provider. 2: Server address. */
						'label'  => sprintf( __( '%1$s: %2$s', 'simple-location' ), $label, wp_parse_url( $server['url'], PHP_URL_HOST ) . ( wp_parse_url( $server['url'], PHP_URL_PORT ) ? ':' . wp_parse_url( $server['url'], PHP_URL_PORT ) : '' ) ),
						'in_use' => $provider->is_active(),
					);
				}
				continue;
			}
			$tests[] = array(
				'type'   => $type,
				'slug'   => $slug,
				'label'  => $label,
				'in_use' => $provider->is_active(),
			);
		}
		return $tests;
	}

	/**
	 * Echoes a service's test buttons, as a row of its settings table.
	 *
	 * @since 6.6.0
	 *
	 * @param array[] $tests Tests; see tests_for_group().
	 */
	public static function render_row( $tests ) {
		if ( empty( $tests ) ) {
			return;
		}
		echo '<tr class="sloc-provider-tests"><th scope="row">' . esc_html__( 'Test', 'simple-location' ) . '</th><td><ul>';
		foreach ( $tests as $test ) {
			printf(
				'<li><button type="button" class="button sloc-test-provider" data-type="%1$s" data-slug="%2$s" data-server="%3$s">%4$s</button>%5$s <span class="sloc-test-result" role="status"></span></li>',
				esc_attr( $test['type'] ),
				esc_attr( $test['slug'] ),
				esc_attr( isset( $test['server'] ) ? (string) $test['server'] : '' ),
				esc_html( $test['label'] ),
				$test['in_use'] ? ' <span class="sloc-api-in-use">' . esc_html__( 'In use', 'simple-location' ) . '</span>' : ''
			);
		}
		echo '</ul><p class="description">' . esc_html__( 'Tests the saved settings with one small request; save your changes first. A test repeated within a minute shows the last result.', 'simple-location' ) . '</p></td></tr>';
	}

	/**
	 * Enqueues the test script on the API Keys page.
	 *
	 * @since 6.6.0
	 */
	public static function enqueue() {
		wp_enqueue_script(
			'sloc_provider_test',
			plugins_url( 'js/provider-test.js', __DIR__ ),
			array( 'jquery' ),
			Simple_Location_Plugin::$version,
			true
		);
		wp_localize_script(
			'sloc_provider_test',
			'slocProviderTest',
			array(
				'url'     => admin_url( 'admin-ajax.php' ),
				'action'  => self::ACTION,
				'nonce'   => wp_create_nonce( self::ACTION ),
				'testing' => __( 'Testing…', 'simple-location' ),
				'failed'  => __( 'The test couldn\'t be run.', 'simple-location' ),
				'preview' => __( 'Map preview', 'simple-location' ),
			)
		);
	}

	/**
	 * Runs a test asked for from the API Keys page.
	 *
	 * @since 6.6.0
	 */
	public static function ajax() {
		check_ajax_referer( self::ACTION );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to test providers.', 'simple-location' ) ), 403 );
		}
		$type   = isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : '';
		$slug   = isset( $_POST['slug'] ) ? sanitize_key( wp_unslash( $_POST['slug'] ) ) : '';
		$server = ( isset( $_POST['server'] ) && is_numeric( $_POST['server'] ) ) ? (int) $_POST['server'] : null;
		$result = self::run( $type, $slug, $server );
		if ( $result['success'] ) {
			wp_send_json_success( $result );
		}
		wp_send_json_error( $result );
	}

	/**
	 * Tests a provider, or returns its last result within RATE_LIMIT seconds.
	 *
	 * @since 6.6.0
	 *
	 * @param string   $type   Type, a key of types().
	 * @param string   $slug   Provider slug.
	 * @param int|null $server Optional. For Traccar Geocoder, the position of the server to test. Default null.
	 * @return array Result: 'success', 'message', and for a map, 'preview', the image as a data URL; 'cached' when it
	 *               is the last result.
	 */
	public static function run( $type, $slug, $server = null ) {
		$provider = self::provider( $type, $slug );
		if ( ! $provider ) {
			return array(
				'success' => false,
				'message' => __( 'This provider isn\'t available.', 'simple-location' ),
			);
		}
		$key    = 'sloc_test_' . md5( wp_json_encode( array( $type, $slug, $server ) ) );
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			return $cached + array( 'cached' => true );
		}
		list( $latitude, $longitude ) = self::location();
		$result                       = self::test( $type, clone $provider, $latitude, $longitude, $server );
		if ( $result['success'] && null === $server ) {
			Sloc_Provider_Errors::resolve( $type, $provider );
		}
		set_transient( $key, $result, self::RATE_LIMIT );
		return $result;
	}

	/**
	 * Asks a provider for one thing at a location.
	 *
	 * @since 6.6.0
	 *
	 * @param string        $type      Type.
	 * @param Sloc_Provider $provider  A copy of the provider.
	 * @param float         $latitude  Latitude.
	 * @param float         $longitude Longitude.
	 * @param int|null      $server    Traccar Geocoder server position, or null.
	 * @return array Result: 'success' and 'message', and 'preview' for a map.
	 */
	protected static function test( $type, $provider, $latitude, $longitude, $server = null ) {
		if ( $provider instanceof Geo_Provider_Traccar_Geocoder && null !== $server ) {
			$servers = Geo_Provider_Traccar_Geocoder::get_servers();
			if ( ! isset( $servers[ $server ] ) ) {
				return self::failure( new WP_Error( 'not_found', __( 'This server is no longer listed. Reload the page.', 'simple-location' ) ) );
			}
			$provider = new Geo_Provider_Traccar_Geocoder( array( 'servers' => array( $servers[ $server ] ) ) );
		}
		$provider->set( $latitude, $longitude );
		switch ( $type ) {
			case 'geo':
				$address = $provider->reverse_lookup();
				if ( is_wp_error( $address ) ) {
					return self::failure( $address );
				}
				$text = $address['display-name'] ?? $address['label'] ?? implode( ', ', array_filter( array( $address['locality'] ?? '', $address['region'] ?? '', $address['country-name'] ?? '' ) ) );
				/* translators: %s: Address found. */
				return self::success( sprintf( __( 'Works: %s', 'simple-location' ), $text ) );
			case 'map':
				return self::test_map( $provider );
			case 'weather':
				$conditions = $provider->get_conditions( null );
				if ( is_wp_error( $conditions ) ) {
					return self::failure( $conditions );
				}
				if ( ! is_array( $conditions ) || ! isset( $conditions['temperature'] ) ) {
					return self::success( __( 'Works, but no temperature was given for this location.', 'simple-location' ) );
				}
				/* translators: %s: Temperature in degrees Celsius. */
				return self::success( sprintf( __( 'Works: %s °C', 'simple-location' ), number_format_i18n( (float) $conditions['temperature'], 1 ) ) );
			case 'elevation':
				$elevation = $provider->elevation();
				if ( is_wp_error( $elevation ) ) {
					return self::failure( $elevation );
				}
				/* translators: %s: Elevation in meters. */
				return self::success( sprintf( __( 'Works: %s m', 'simple-location' ), number_format_i18n( (float) $elevation ) ) );
			case 'venue':
				$provider->set_limit( 3 );
				$venues = $provider->nearby();
				if ( is_wp_error( $venues ) ) {
					return self::failure( $venues );
				}
				$names = wp_list_pluck( array_filter( $venues['items'] ?? array(), 'is_array' ), 'name' );
				/* translators: %s: Names of places found. */
				return self::success( empty( $names ) ? __( 'Works, but found no places at this location.', 'simple-location' ) : sprintf( __( 'Works: %s', 'simple-location' ), implode( ', ', array_filter( $names, 'is_string' ) ) ) );
		}
		return self::failure( new WP_Error( 'not_supported', __( 'This kind of provider can\'t be tested.', 'simple-location' ) ) );
	}

	/**
	 * Fetches a small static map and returns it as a preview.
	 *
	 * The image is fetched on the server and returned as a data URL, so the map's address, which can hold the key,
	 * never reaches the browser.
	 *
	 * @since 6.6.0
	 *
	 * @param Map_Provider $provider Map provider, at the location.
	 * @return array Result.
	 */
	protected static function test_map( $provider ) {
		$provider->set(
			array(
				'width'    => 300,
				'height'   => 150,
				'map_zoom' => 14,
			)
		);
		$url = $provider->get_the_static_map();
		if ( is_wp_error( $url ) ) {
			return self::failure( $url );
		}
		if ( ! is_string( $url ) || '' === $url ) {
			return self::failure( new WP_Error( 'no_map', __( 'This provider doesn\'t make static maps.', 'simple-location' ) ) );
		}
		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => 15,
				'limit_response_size' => 2097152,
				'user-agent'          => 'Simple Location for WordPress',
			)
		);
		if ( is_wp_error( $response ) ) {
			return self::failure( $response );
		}
		$code  = (int) wp_remote_retrieve_response_code( $response );
		$type  = strtolower( (string) wp_remote_retrieve_header( $response, 'content-type' ) );
		$image = (string) wp_remote_retrieve_body( $response );
		if ( 200 !== $code || ! preg_match( '#^image/(png|jpeg|gif|webp)#', $type, $match ) || '' === $image ) {
			return self::failure(
				new WP_Error(
					'invalid_response',
					/* translators: 1: HTTP status. 2: Content type. */
					sprintf( __( 'The map server answered with HTTP %1$d (%2$s) instead of an image. Check the key and the map style.', 'simple-location' ), $code, $type ? $type : __( 'no content type', 'simple-location' ) ),
					array( 'status' => $code )
				)
			);
		}
		$result            = self::success( __( 'Works.', 'simple-location' ) );
		$result['preview'] = 'data:image/' . $match[1] . ';base64,' . base64_encode( $image ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- An image shown inline, not obfuscation.
		return $result;
	}

	/**
	 * Returns a successful result.
	 *
	 * @since 6.6.0
	 *
	 * @param string $message Message.
	 * @return array Result.
	 */
	protected static function success( $message ) {
		return array(
			'success' => true,
			'message' => wp_strip_all_tags( $message ),
		);
	}

	/**
	 * Returns a failed result, in plain words, with the HTTP status when there is one.
	 *
	 * @since 6.6.0
	 *
	 * @param WP_Error $error Error.
	 * @return array Result.
	 */
	protected static function failure( $error ) {
		$data    = $error->get_error_data();
		$status  = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 0;
		$hints   = array(
			401 => __( 'The key was refused.', 'simple-location' ),
			403 => __( 'The key isn\'t allowed to use this service.', 'simple-location' ),
			429 => __( 'Over the quota or rate limit.', 'simple-location' ),
		);
		$message = wp_strip_all_tags( $error->get_error_message() );
		if ( isset( $hints[ $status ] ) ) {
			$message = $hints[ $status ] . ' ' . $message;
		}
		return array(
			'success' => false,
			/* translators: %s: What went wrong. */
			'message' => sprintf( __( 'Failed: %s', 'simple-location' ), trim( $message ) ),
		);
	}
}
