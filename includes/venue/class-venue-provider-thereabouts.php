<?php
/**
 * Venue Provider.
 *
 * @package Simple_Location
 */

defined( 'ABSPATH' ) || exit;

/**
 * Venues from a Thereabouts server, https://github.com/dshanske/thereabouts.
 *
 * Thereabouts is a small venue server you run yourself. Its databases, built by Geogrist, hold OpenStreetMap venues
 * merged with Overture Maps places, with outlines, opening hours and names in other languages. It ranks the places
 * near a point by closeness, prominence and whether the point is inside them, so the provider keeps its order.
 *
 * @since 6.6.0
 */
class Venue_Provider_Thereabouts extends Venue_Provider {

	/**
	 * Setting holding the server URL.
	 *
	 * @since 6.6.0
	 * @var string
	 */
	const URL_OPTION = 'sloc_thereabouts_url';

	/**
	 * Setting holding the API key.
	 *
	 * @since 6.6.0
	 * @var string
	 */
	const KEY_OPTION = 'sloc_thereabouts_api';

	/**
	 * Most places a Thereabouts search returns.
	 *
	 * @since 6.6.0
	 * @var int
	 */
	const MAX_SIZE = 50;

	/**
	 * Card properties copied as they come, when they are text or numbers.
	 *
	 * @since 6.6.0
	 * @var string[]
	 */
	const TEXT_PROPERTIES = array(
		'name',
		'street-number',
		'street',
		'street-address',
		'extended-address',
		'locality',
		'postal-code',
		'url',
		'tel',
		'email',
		'photo',
		'wikidata',
		'wikipedia',
		'brand',
		'cuisine',
		'opening-hours',
		'local-name',
		'status',
	);

	/**
	 * Server URL, without a trailing slash, or empty without one.
	 *
	 * @since 6.6.0
	 * @var string
	 */
	protected string $server = '';

	/**
	 * Constructor.
	 *
	 * @since 6.6.0
	 *
	 * @param array $args {
	 *     Arguments. See Venue_Provider::__construct() for the others. The key defaults to the sloc_thereabouts_api
	 *     setting.
	 *
	 *     @type string $server Server URL. Default the sloc_thereabouts_url setting.
	 * }
	 */
	public function __construct( $args = array() ) {
		$this->name        = __( 'Thereabouts', 'simple-location' );
		$this->slug        = 'thereabouts';
		$this->url         = 'https://github.com/dshanske/thereabouts';
		$this->description = __( 'Finds places near you with your own Thereabouts server: OpenStreetMap venues merged with Overture Maps places, ranked by how close and how well known they are and whether you are inside them. Nothing is sent to anyone else.', 'simple-location' );

		$this->server = self::sanitize_url( $args['server'] ?? get_option( self::URL_OPTION ) );
		if ( ! isset( $args['api'] ) ) {
			$args['api'] = get_option( self::KEY_OPTION );
		}
		parent::__construct( $args );
	}

	/**
	 * Sanitizes the server URL setting.
	 *
	 * @since 6.6.0
	 *
	 * @param mixed $value Server URL, such as https://venues.example.com.
	 * @return string HTTP or HTTPS URL without a trailing slash, or an empty string.
	 */
	public static function sanitize_url( $value ) {
		if ( ! is_string( $value ) || ! preg_match( '#^https?://[^/\s]#i', trim( $value ) ) ) {
			return '';
		}
		return untrailingslashit( (string) esc_url_raw( trim( $value ), array( 'http', 'https' ) ) );
	}

	/**
	 * Init Function To Register Settings.
	 *
	 * @since 6.6.0
	 */
	public static function init() {
		register_setting(
			'sloc_api',
			self::URL_OPTION,
			array(
				'type'              => 'string',
				'description'       => 'Thereabouts Server URL',
				'show_in_rest'      => false,
				'default'           => '',
				'sanitize_callback' => array( __CLASS__, 'sanitize_url' ),
			)
		);
		self::register_settings_api( __( 'Thereabouts', 'simple-location' ), self::KEY_OPTION );
	}

	/**
	 * Admin Init Function To Register Settings.
	 *
	 * @since 6.6.0
	 */
	public static function admin_init() {
		add_settings_field(
			self::URL_OPTION,
			__( 'Thereabouts Server URL', 'simple-location' ),
			array( 'Loc_Config', 'string_callback' ),
			'sloc_api',
			'sloc_api',
			array(
				'label_for'   => self::URL_OPTION,
				'type'        => 'url',
				'description' => __( 'The address of your Thereabouts server, such as https://venues.example.com. A server on a private address, such as localhost, needs WordPress\'s http_request_host_is_external filter to allow it.', 'simple-location' ),
			)
		);
		self::add_settings_parameter( __( 'Thereabouts', 'simple-location' ), self::KEY_OPTION );
	}

	/**
	 * Returns what a site may keep of this provider's places: the details, as they come from open data.
	 *
	 * @since 6.6.0
	 *
	 * @return string Venue_Provider::STORAGE_FULL.
	 */
	public function storage() {
		return self::STORAGE_FULL;
	}

	/**
	 * Searches for the filter: Thereabouts matches words at the start of a place's name or alternate names.
	 *
	 * @since 6.6.0
	 *
	 * @return bool True.
	 */
	protected function searches_by_name() {
		return true;
	}

	/**
	 * Uses the search time: opening hours, and places that have since closed.
	 *
	 * @since 6.6.0
	 *
	 * @return bool True.
	 */
	protected function uses_time() {
		return true;
	}

	/**
	 * Returns the language to ask for names in: the site's.
	 *
	 * @since 6.6.0
	 *
	 * @return string Language code, such as en-US, or an empty string.
	 */
	protected static function language() {
		$language = (string) get_bloginfo( 'language' );
		return preg_match( '/^[a-z]{2,3}(-[a-z0-9]{2,8})*$/i', $language ) ? $language : '';
	}

	/**
	 * Returns the places near the location, best first.
	 *
	 * With a search time, it is sent as the local time at the location, so places closed then rank lower, and places
	 * that have since closed are included for a time a week or more ago; see include_closed().
	 *
	 * @since 6.6.0
	 *
	 * @return array|WP_Error h-cards under 'items', or an error: `missing_thereabouts_url` without a server, or the
	 *                        server's, such as HTTP 401 for a refused key or 429 over the key's limit.
	 */
	public function reverse_lookup() {
		if ( ! is_numeric( $this->latitude ) || ! is_numeric( $this->longitude ) ) {
			return array( 'items' => array() );
		}
		$query = array(
			'lat'    => $this->latitude,
			'lon'    => $this->longitude,
			'radius' => $this->radius,
			'limit'  => min( self::MAX_SIZE, $this->limit ),
		);
		if ( '' !== $this->filter ) {
			$query['q'] = $this->filter;
		}
		$local = $this->local_time();
		if ( $local ) {
			// Places closed then rank lower.
			$query['at'] = $local->format( 'Y-m-d\\TH:i' );
		}
		if ( $this->include_closed() ) {
			$query['closed'] = 1;
		}
		return $this->items( $this->request( '/v1/nearby', $query ) );
	}

	/**
	 * Asks the server.
	 *
	 * The key is sent in an Authorization header, so it stays out of the server's request logs.
	 *
	 * @since 6.6.0
	 *
	 * @param string $path  Path, such as /v1/nearby.
	 * @param array  $query Query.
	 * @return array|WP_Error Answer, or an error: `missing_thereabouts_url` without a server, `not_found` for an
	 *                        unknown venue, or the server's, such as HTTP 401 for a refused key.
	 */
	protected function request( $path, $query ) {
		if ( '' === $this->server ) {
			return new WP_Error( 'missing_thereabouts_url', __( 'You did not provide a Thereabouts server.', 'simple-location' ) );
		}
		$language = self::language();
		if ( '' !== $language ) {
			$query['lang'] = $language;
		}
		$headers = empty( $this->api ) ? null : array( 'Authorization' => 'Bearer ' . $this->api );
		$json    = $this->fetch_json( $this->server . $path, $query, $headers );
		if ( is_wp_error( $json ) && 404 === ( $json->get_error_data()['status'] ?? null ) ) {
			return new WP_Error( 'not_found', __( 'The venue provider doesn\'t know this place.', 'simple-location' ), array( 'status' => 404 ) );
		}
		return $json;
	}

	/**
	 * Returns the venues of an answer as h-cards.
	 *
	 * @since 6.6.0
	 *
	 * @param array|WP_Error $json Answer, with 'items' and 'attribution'.
	 * @return array|WP_Error Array with h-cards under 'items', or the error.
	 */
	protected function items( $json ) {
		if ( is_wp_error( $json ) ) {
			return $json;
		}
		$attribution = ( isset( $json['attribution'] ) && is_string( $json['attribution'] ) ) ? $json['attribution'] : '';
		$items       = array();
		foreach ( is_array( $json['items'] ?? null ) ? $json['items'] : array() as $item ) {
			if ( is_array( $item ) ) {
				$items[] = $this->item_to_hcard( $item, $attribution );
			}
		}
		return array( 'items' => array_values( array_filter( $items ) ) );
	}

	/**
	 * Returns the places inside a place, most prominent first, closed ones last.
	 *
	 * @since 6.6.0
	 *
	 * @param string $uid Identifier, as venue_uid() writes it, or as Thereabouts does.
	 * @return array|WP_Error Array with h-cards under 'items', or an error: `not_found` for an unknown place or an
	 *                        identifier that isn't Thereabouts'.
	 */
	public function children( $uid ) {
		$id = self::thereabouts_uid( $uid );
		if ( '' === $id ) {
			return new WP_Error( 'not_found', __( 'The venue provider doesn\'t know this place.', 'simple-location' ), array( 'status' => 404 ) );
		}
		$query = array( 'limit' => min( self::MAX_SIZE, $this->limit ) );
		if ( $this->include_closed() ) {
			$query['closed'] = 1;
		}
		return $this->items( $this->request( '/v1/venue/' . $id . '/children', $query ) );
	}

	/**
	 * Returns a place, with the places it is inside.
	 *
	 * @since 6.6.0
	 *
	 * @param string $uid Identifier, as venue_uid() writes it, or as Thereabouts does. An alias finds the place too.
	 * @return array|WP_Error The place as an h-card, with 'ancestors', their identifiers nearest first; or an error.
	 */
	public function venue( $uid ) {
		$id = self::thereabouts_uid( $uid );
		if ( '' === $id ) {
			return new WP_Error( 'not_found', __( 'The venue provider doesn\'t know this place.', 'simple-location' ), array( 'status' => 404 ) );
		}
		$json = $this->request( '/v1/venue/' . $id, array( 'outline' => 0 ) );
		if ( is_wp_error( $json ) ) {
			return $json;
		}
		$item = is_array( $json['item'] ?? null ) ? $json['item'] : array();
		$card = $this->item_to_hcard( $item, is_string( $json['attribution'] ?? null ) ? $json['attribution'] : '' );
		if ( empty( $card ) ) {
			return new WP_Error( 'not_found', __( 'The venue provider doesn\'t know this place.', 'simple-location' ), array( 'status' => 404 ) );
		}
		$ancestors = array();
		foreach ( is_array( $item['ancestors'] ?? null ) ? $item['ancestors'] : array() as $ancestor ) {
			$ancestors[] = is_array( $ancestor ) ? self::venue_uid( $ancestor['uid'] ?? '' ) : '';
		}
		$card['ancestors'] = array_values( array_filter( $ancestors ) );
		return $card;
	}

	/**
	 * Returns a venue identifier as Thereabouts writes it: osm:way/123 for an OpenStreetMap page.
	 *
	 * @since 6.6.0
	 *
	 * @param mixed $uid Identifier, as venue_uid() writes it, or as Thereabouts does.
	 * @return string Identifier, or an empty string for one that isn't Thereabouts'.
	 */
	public static function thereabouts_uid( $uid ) {
		if ( ! is_string( $uid ) ) {
			return '';
		}
		$uid = trim( $uid );
		if ( preg_match( '#^https://www\.openstreetmap\.org/(node|way|relation)/([1-9][0-9]*)$#', $uid, $match ) ) {
			return 'osm:' . $match[1] . '/' . $match[2];
		}
		if ( preg_match( '#^osm:(node|way|relation)/[1-9][0-9]*$#', $uid ) || preg_match( '#^overture:[A-Za-z0-9-]+$#', $uid ) ) {
			return $uid;
		}
		return '';
	}

	/**
	 * Returns the identifier of a Thereabouts venue, as the other providers write it.
	 *
	 * An OpenStreetMap venue, such as osm:way/123, gets its page on openstreetmap.org, as osm_uid() returns, so it
	 * matches the same place found with another OpenStreetMap provider. Any other, such as overture:…, is kept.
	 *
	 * @since 6.6.0
	 *
	 * @param mixed $uid Thereabouts uid.
	 * @return string Identifier, or an empty string.
	 */
	public static function venue_uid( $uid ) {
		if ( ! is_string( $uid ) || '' === trim( $uid ) ) {
			return '';
		}
		$uid = trim( $uid );
		if ( preg_match( '#^osm:(node|way|relation)/([0-9]+)$#', $uid, $match ) ) {
			return self::osm_uid( $match[1], $match[2] );
		}
		if ( 0 === strpos( $uid, 'osm:' ) ) {
			return '';
		}
		return preg_match( '#^[a-z]+:[A-Za-z0-9._:/-]+$#', $uid ) ? $uid : '';
	}

	/**
	 * Returns the region and its code from a Thereabouts venue.
	 *
	 * Venues give their region as a name, a code such as PA, or an ISO 3166-2 code such as US-PA. A code is kept as
	 * the region code, and the region name is left for Sloc_Address_Finisher to fill in.
	 *
	 * @since 6.6.0
	 *
	 * @param array  $item    Venue.
	 * @param string $country Country code.
	 * @return array Array with 'region' and 'region-code', each a string or null.
	 */
	protected static function region( $item, $country ) {
		$region = ( isset( $item['region'] ) && is_string( $item['region'] ) ) ? trim( $item['region'] ) : '';
		$code   = ( isset( $item['region-code'] ) && is_string( $item['region-code'] ) ) ? trim( $item['region-code'] ) : '';
		$prefix = '' === $country ? '' : $country . '-';
		if ( '' === $code && '' !== $prefix && preg_match( '/^' . $prefix . '[A-Z0-9]{1,3}$/', $region ) ) {
			$code = $region;
		}
		if ( '' !== $prefix && 0 === strpos( $code, $prefix ) ) {
			$code = substr( $code, strlen( $prefix ) );
		}
		if ( '' !== $code && in_array( $region, array( $code, $prefix . $code ), true ) ) {
			$region = '';
		}
		return array(
			'region'      => '' === $region ? null : $region,
			'region-code' => '' === $code ? null : $code,
		);
	}

	/**
	 * Converts a Thereabouts venue to an h-card.
	 *
	 * Thereabouts answers with h-card properties already. Its own properties kept are 'wikidata', 'wikipedia',
	 * 'brand', 'cuisine', 'opening-hours', 'alt-names', 'local-name', 'parent' and 'aliases' (as identifiers, see
	 * venue_uid()), 'inside', 'open', 'status' and 'attribution'. Its category, such as amenity=cafe, is mapped with
	 * osm_category().
	 *
	 * @since 6.6.0
	 *
	 * @param array  $item        Venue.
	 * @param string $attribution Credit for the answer's data.
	 * @return array Venue as an h-card, or an empty array without a name or location.
	 */
	protected function item_to_hcard( $item, $attribution = '' ) {
		if ( empty( $item['name'] ) || ! is_string( $item['name'] ) || ! is_numeric( $item['latitude'] ?? null ) || ! is_numeric( $item['longitude'] ?? null ) ) {
			return array();
		}
		$card = array( 'type' => 'card' );
		foreach ( self::TEXT_PROPERTIES as $property ) {
			if ( isset( $item[ $property ] ) && is_scalar( $item[ $property ] ) && ! is_bool( $item[ $property ] ) ) {
				$card[ $property ] = (string) $item[ $property ];
			}
		}
		$country = ( isset( $item['country-code'] ) && is_string( $item['country-code'] ) && preg_match( '/^[A-Za-z]{2}$/', $item['country-code'] ) ) ? strtoupper( $item['country-code'] ) : '';
		if ( '' !== $country ) {
			$card['country-code'] = $country;
			$card['country-name'] = self::country_name( $country );
		}
		$card = array_merge( $card, self::region( $item, $country ) );
		if ( empty( $card['url'] ) && ! empty( $card['wikipedia'] ) ) {
			$card['url'] = self::wikipedia_url( $card['wikipedia'] );
		}
		$key   = ( isset( $item['category-key'] ) && is_string( $item['category-key'] ) ) ? $item['category-key'] : '';
		$value = ( isset( $item['category'] ) && is_string( $item['category'] ) ) ? $item['category'] : '';
		if ( '' !== $value ) {
			$card['category'] = $value;
		}
		if ( is_array( $item['alt-names'] ?? null ) ) {
			$card['alt-names'] = array_values( array_filter( $item['alt-names'], fn( $name ) => is_string( $name ) && '' !== $name ) );
		}
		$card['latitude']  = (float) $item['latitude'];
		$card['longitude'] = (float) $item['longitude'];
		$card['uid']       = self::venue_uid( $item['uid'] ?? '' );
		$card['parent']    = self::venue_uid( $item['parent'] ?? '' );
		if ( is_array( $item['aliases'] ?? null ) ) {
			$card['aliases'] = array_values( array_filter( array_map( array( __CLASS__, 'venue_uid' ), $item['aliases'] ) ) );
		}
		$card['attribution'] = $attribution;
		if ( WP_DEBUG ) {
			$card['raw'] = $item;
		}
		$card = array_filter( $card, fn( $value ) => null !== $value && '' !== $value && array() !== $value );
		foreach ( array( 'inside', 'open' ) as $flag ) {
			if ( isset( $item[ $flag ] ) && is_bool( $item[ $flag ] ) ) {
				$card[ $flag ] = $item[ $flag ];
			}
		}
		$card = self::add_category( $card, self::osm_category( $key, $value ) );
		$tz   = $this->timezone();
		if ( $tz ) {
			$card = array_merge( $card, $tz );
		}
		return $card;
	}
}
