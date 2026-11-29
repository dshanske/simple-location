<?php
/**
 * Base Venue Provider Class.
 *
 * @package Simple_Location
 */

defined( 'ABSPATH' ) || exit;

/**
 * Retrieves Location Information.
 *
 * @since 1.0.0
 */
abstract class Venue_Provider extends Sloc_Provider {
	use GeoLocation_Trait;

	/**
	 * Search radius in meters, without a setting.
	 *
	 * @since 6.1.0
	 * @var int
	 */
	const DEFAULT_RADIUS = 250;

	/**
	 * Smallest search radius in meters.
	 *
	 * @since 6.1.0
	 * @var int
	 */
	const MIN_RADIUS = 10;

	/**
	 * Largest search radius in meters.
	 *
	 * @since 6.1.0
	 * @var int
	 */
	const MAX_RADIUS = 5000;

	/**
	 * Most venues found in a search, without a setting.
	 *
	 * @since 6.1.0
	 * @var int
	 */
	const DEFAULT_LIMIT = 10;

	/**
	 * Most venues a search can be set to find.
	 *
	 * @since 6.1.0
	 * @var int
	 */
	const MAX_LIMIT = 50;

	/**
	 * Storage level of a provider whose places may be stored, such as OpenStreetMap's, with credit.
	 *
	 * @since 6.1.0
	 * @var string
	 */
	const STORAGE_FULL = 'full';

	/**
	 * Storage level of a provider whose terms allow storing only a place's identifier and links.
	 *
	 * @since 6.1.0
	 * @var string
	 */
	const STORAGE_REFERENCE = 'reference';

	/**
	 * Seconds a provider's search results are cached, when its terms allow.
	 *
	 * Check-in apps ask for the venues at the same place again and again.
	 *
	 * @since 6.1.0
	 * @var int
	 */
	const CACHE_TIME = 600;

	/**
	 * Seconds before now a search's time must be for places that have since closed to be included.
	 *
	 * @since 6.6.0
	 * @var int
	 */
	const CLOSED_AFTER = WEEK_IN_SECONDS;

	/**
	 * Search radius in meters.
	 *
	 * @since 6.1.0
	 * @var int
	 */
	protected $radius = self::DEFAULT_RADIUS;

	/**
	 * Most venues found in a search.
	 *
	 * @since 6.1.0
	 * @var int
	 */
	protected $limit = self::DEFAULT_LIMIT;

	/**
	 * Text the places' names should match, or empty for any place.
	 *
	 * @since 6.4.0
	 * @var string
	 */
	protected $filter = '';

	/**
	 * Time the search is for, such as a post's date, or null for now.
	 *
	 * @since 6.6.0
	 * @var DateTimeImmutable|null
	 */
	protected ?DateTimeImmutable $time = null;

	/**
	 * Timezone.
	 *
	 * @since 1.0.0
	 * @var string
	 */
	protected $timezone;

	/**
	 * Offset.
	 *
	 * @since 1.0.0
	 * @var string
	 */
	protected $offset;

	/**
	 * Offset in Seconds.
	 *
	 * @since 1.0.0
	 * @var int
	 */
	protected $offset_seconds;

	/**
	 * Constructor for the Abstract Class.
	 *
	 * The default version of this just sets the parameters.
	 *
	 * @param array $args {
	 *  Arguments.
	 *  @type string $api API Key.
	 *  @type float $latitude Latitude.
	 *  @type float $longitude Longitude.
	 *  @type float $altitude Altitude.
	 *  @type string $address Formatted Address String
	 *  @type int $reverse_zoom Reverse Zoom. Default 18.
	 *  @type string $user User name.
	 *  @type int $radius Search radius in meters. Default the sloc_venue_radius setting.
	 *  @type int $limit Most venues found. Default the sloc_venue_limit setting.
	 * }
	 *
	 * @since 1.0.0
	 * @since 6.1.0 Takes the search radius and limit.
	 */
	public function __construct( $args = array() ) {
		$defaults = array(
			'api'       => null,
			'latitude'  => null,
			'longitude' => null,
			'altitude'  => null,
			'user'      => '',
			'radius'    => get_option( 'sloc_venue_radius', self::DEFAULT_RADIUS ),
			'limit'     => get_option( 'sloc_venue_limit', self::DEFAULT_LIMIT ),
		);
		/**
		 * Filters the default arguments of venue providers.
		 *
		 * @since 5.0.0
		 *
		 * @param array $defaults Default arguments: api, latitude, longitude, altitude and user.
		 */
		$defaults     = apply_filters( 'sloc_venue_provider_defaults', $defaults );
		$r            = wp_parse_args( $args, $defaults );
		$this->user   = $r['user'];
		$this->api    = $r['api'];
		$this->radius = self::sanitize_radius( $r['radius'] );
		$this->limit  = self::sanitize_limit( $r['limit'] );
		$this->set( $r['latitude'], $r['longitude'] );

		if ( $this->is_active() && method_exists( $this, 'admin_init' ) ) {
			add_action( 'admin_init', array( $this, 'admin_init' ) );
			add_action( 'init', array( $this, 'init' ) );
		}
	}

	/**
	 * Is Provider Active
	 *
	 * @since 1.0.0
	 * @since 6.1.0 Active anywhere in the venue chain.
	 */
	public function is_active() {
		return in_array( $this->slug, Sloc_Provider_Chain::configured( 'venue' ), true );
	}

	/**
	 * Returns elevation from provider.
	 *
	 * @return float|WP_Error $elevation Elevation, or an error.
	 *
	 * @since 1.0.0
	 * @since 6.0.0 Returns an error instead of 0 (sea level) when no elevation provider is set.
	 * @since 6.1.0 Tries the elevation providers in order. See Sloc_Provider_Chain.
	 */
	public function elevation() {
		return Sloc_Provider_Chain::elevation( $this->latitude, $this->longitude );
	}

	/**
	 * Returns the Wikipedia URL for an OpenStreetMap wikipedia tag.
	 *
	 * The tag is usually "language:Title". A tag without a language prefix is taken as an English title.
	 *
	 * @since 6.0.0
	 *
	 * @param string $tag Value of the wikipedia tag.
	 * @return string URL, or an empty string for an empty tag.
	 */
	public static function wikipedia_url( $tag ) {
		if ( ! is_string( $tag ) || '' === trim( $tag ) ) {
			return '';
		}
		$language = 'en';
		$title    = trim( $tag );
		$parts    = explode( ':', $title, 2 );
		// Titles can contain colons, so only a language code counts as a prefix.
		if ( 2 === count( $parts ) && preg_match( '/^[a-z]{2,3}(-[a-z0-9]+)*$/i', trim( $parts[0] ) ) ) {
			$language = strtolower( trim( $parts[0] ) );
			$title    = trim( $parts[1] );
		}
		return 'https://' . $language . '.wikipedia.org/wiki/' . rawurlencode( str_replace( ' ', '_', $title ) );
	}

	/**
	 * Returns what a site may keep of this provider's places, as the maintainers read the provider's terms.
	 *
	 * With STORAGE_REFERENCE, a venue keeps only the place's name as the user chose it, its coordinates, its
	 * identifier and links; its address comes from the site's geocoder. With STORAGE_FULL, it keeps the details.
	 *
	 * @since 6.1.0
	 *
	 * @return string STORAGE_FULL or STORAGE_REFERENCE. Default STORAGE_REFERENCE.
	 */
	public function storage() {
		return self::STORAGE_REFERENCE;
	}

	/**
	 * Returns how long this provider's search results may be cached, in seconds.
	 *
	 * A provider whose places may be kept caches them for CACHE_TIME; one that allows keeping only references
	 * doesn't cache, unless it overrides this because its terms allow keeping results for a time.
	 *
	 * @since 6.1.0
	 *
	 * @return int Seconds, or 0 not to cache.
	 */
	public function cache_time() {
		$seconds = self::STORAGE_FULL === $this->storage() ? self::CACHE_TIME : 0;
		/**
		 * Filters how long a venue provider's search results are cached, in seconds.
		 *
		 * Check a provider's terms before caching its results longer, or caching those of a provider that doesn't.
		 *
		 * @since 6.1.0
		 *
		 * @param int            $seconds  Seconds, or 0 not to cache.
		 * @param Venue_Provider $provider Venue provider.
		 */
		return max( 0, (int) apply_filters( 'sloc_venue_cache_time', $seconds, $this ) );
	}

	/**
	 * Returns the transient key of this provider's search at its location.
	 *
	 * Searches within about 10 meters of each other share a key.
	 *
	 * @since 6.1.0
	 *
	 * @return string|false Key, or false when the search isn't cached or has no location.
	 */
	protected function cache_key() {
		if ( ! is_numeric( $this->latitude ) || ! is_numeric( $this->longitude ) || 0 === $this->cache_time() ) {
			return false;
		}
		$search = array( $this->slug, round( (float) $this->latitude, 4 ), round( (float) $this->longitude, 4 ), $this->radius, $this->limit, get_bloginfo( 'language' ) );
		if ( '' !== $this->filter ) {
			$search[] = $this->filter;
		}
		if ( $this->time && $this->uses_time() ) {
			// Searches in the same hour share a key.
			$search[] = $this->time->format( 'Y-m-d\\TH' );
			$search[] = $this->include_closed();
		}
		return 'sloc_venues_' . md5( wp_json_encode( $search ) );
	}

	/**
	 * Returns the identifier of an OpenStreetMap place: its page on openstreetmap.org.
	 *
	 * Providers whose places come from OpenStreetMap use it as a venue's 'uid', so the same place matches
	 * whichever of them found it.
	 *
	 * @since 6.1.0
	 *
	 * @param string     $type Element type: node, way or relation, or N, W or R.
	 * @param string|int $id   Element ID.
	 * @return string URL, such as https://www.openstreetmap.org/way/28331796, or an empty string.
	 */
	public static function osm_uid( $type, $id ) {
		$types = array(
			'n'        => 'node',
			'w'        => 'way',
			'r'        => 'relation',
			'node'     => 'node',
			'way'      => 'way',
			'relation' => 'relation',
		);
		$type  = $types[ strtolower( is_string( $type ) ? $type : '' ) ] ?? '';
		$id    = is_int( $id ) ? (string) $id : $id;
		if ( '' === $type || ! is_string( $id ) || ! preg_match( '/^[1-9][0-9]*$/', $id ) ) {
			return '';
		}
		return 'https://www.openstreetmap.org/' . $type . '/' . $id;
	}

	/**
	 * Sanitizes the search radius setting.
	 *
	 * @since 6.1.0
	 *
	 * @param mixed $value Radius in meters.
	 * @return int Radius from MIN_RADIUS to MAX_RADIUS, or DEFAULT_RADIUS for anything that isn't a number.
	 */
	public static function sanitize_radius( $value ) {
		if ( ! is_numeric( $value ) ) {
			return self::DEFAULT_RADIUS;
		}
		return max( self::MIN_RADIUS, min( self::MAX_RADIUS, (int) round( (float) $value ) ) );
	}

	/**
	 * Sanitizes the most venues setting.
	 *
	 * @since 6.1.0
	 *
	 * @param mixed $value Most venues.
	 * @return int From 1 to MAX_LIMIT, or DEFAULT_LIMIT for anything that isn't a number.
	 */
	public static function sanitize_limit( $value ) {
		if ( ! is_numeric( $value ) ) {
			return self::DEFAULT_LIMIT;
		}
		return max( 1, min( self::MAX_LIMIT, (int) $value ) );
	}

	/**
	 * Returns the search radius in meters.
	 *
	 * @since 6.1.0
	 *
	 * @return int Radius.
	 */
	public function get_radius() {
		return $this->radius;
	}

	/**
	 * Returns the most venues a search finds.
	 *
	 * @since 6.1.0
	 *
	 * @return int Limit.
	 */
	public function get_limit() {
		return $this->limit;
	}

	/**
	 * Sets the most venues a search finds, such as for a request that asks for a number.
	 *
	 * @since 6.3.0
	 *
	 * @param mixed $limit Most venues; sanitized as the setting is.
	 */
	public function set_limit( $limit ) {
		$this->limit = self::sanitize_limit( $limit );
	}

	/**
	 * Sets the search radius, such as for a request that asks for one.
	 *
	 * A provider whose service doesn't take a radius ignores it, but the venues it finds beyond the radius are still
	 * left out by nearby().
	 *
	 * @since 6.4.0
	 *
	 * @param mixed $radius Radius in meters; sanitized as the setting is.
	 */
	public function set_radius( $radius ) {
		$this->radius = self::sanitize_radius( $radius );
	}

	/**
	 * Returns the venues near the location: the provider's, within the radius, in the provider's order, up to the limit.
	 *
	 * The provider's order is its own ranking, such as relevance, so a longer list starts with a shorter one. A provider
	 * whose service returns places in no useful order sorts them nearest first instead; see sorts_by_distance().
	 *
	 * Each venue with coordinates gets its distance from the location, in meters, as 'distance'. Each venue names the
	 * provider that found it as 'provider'.
	 *
	 * With a filter, a provider that searches by name is asked for it; see searches_by_name(). Another provider's
	 * venues are left out unless their name matches it; see name_matches().
	 *
	 * The provider's venues are cached for cache_time() seconds, and sorted and limited for each request.
	 *
	 * @since 6.1.0
	 * @since 6.4.0 Applies the filter.
	 * @since 6.5.0 Venues get the site's country choices and names in its language; see Sloc_Address_Finisher.
	 *
	 * @return array|WP_Error Array with the venues as h-cards under 'items', or an error.
	 */
	public function nearby() {
		$key   = $this->cache_key();
		$items = $key ? get_transient( $key ) : false;
		if ( ! is_array( $items ) ) {
			$result = $this->reverse_lookup();
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			$items = ( is_array( $result ) && isset( $result['items'] ) && is_array( $result['items'] ) ) ? $result['items'] : array();
			if ( $key ) {
				set_transient( $key, $items, $this->cache_time() );
			}
		}
		foreach ( $items as $key => $item ) {
			if ( is_array( $item ) && ! empty( $item ) && empty( $item['provider'] ) ) {
				$items[ $key ]['provider'] = $this->slug;
			}
			// The site's country choices, and names in its language.
			$items[ $key ] = Sloc_Address_Finisher::finish( $items[ $key ] );
		}
		if ( '' !== $this->filter && ! $this->searches_by_name() ) {
			$filter = $this->filter;
			$items  = array_filter( $items, fn( $item ) => is_array( $item ) && self::name_matches( $item['name'] ?? '', $filter ) );
		}
		return array( 'items' => self::sort_items( $items, $this->latitude, $this->longitude, $this->radius, $this->limit, $this->sorts_by_distance() ) );
	}

	/**
	 * Whether the provider's service searches for places by text near a point, so the filter is sent to it.
	 *
	 * A provider that returns true uses get_filter() in reverse_lookup(), and its places are kept as it found them,
	 * since it may match a place by more than its name, such as its category. Otherwise nearby() keeps only the places
	 * whose name matches.
	 *
	 * @since 6.4.0
	 *
	 * @return bool
	 */
	protected function searches_by_name() {
		return false;
	}

	/**
	 * Sets the text the places' names should match, such as for a request that asks for one.
	 *
	 * @since 6.4.0
	 *
	 * @param mixed $filter Text; sanitized by sanitize_filter(). Empty for any place.
	 */
	public function set_filter( $filter ) {
		$this->filter = self::sanitize_filter( $filter );
	}

	/**
	 * Returns the text the places' names should match.
	 *
	 * @since 6.4.0
	 *
	 * @return string Text, or empty for any place.
	 */
	public function get_filter() {
		return $this->filter;
	}

	/**
	 * Sanitizes a filter: plain text of at most 100 characters.
	 *
	 * @since 6.4.0
	 *
	 * @param mixed $value Text.
	 * @return string Text, or empty for anything that isn't text.
	 */
	public static function sanitize_filter( $value ) {
		if ( ! is_string( $value ) && ! is_numeric( $value ) ) {
			return '';
		}
		return trim( mb_substr( sanitize_text_field( (string) $value ), 0, 100 ) );
	}

	/**
	 * Sets the time the search is for, such as a post's date, so a provider that knows opening hours can rank the
	 * places open then higher, and include places that have since closed for a time in the past.
	 *
	 * @since 6.6.0
	 *
	 * @param mixed $time Time; see sanitize_time(). Null, or anything that isn't a time, for now.
	 */
	public function set_time( $time ) {
		$this->time = self::sanitize_time( $time );
	}

	/**
	 * Returns the time the search is for.
	 *
	 * @since 6.6.0
	 *
	 * @return DateTimeImmutable|null Time, in UTC, or null for now.
	 */
	public function get_time() {
		return $this->time;
	}

	/**
	 * Sanitizes a search time.
	 *
	 * @since 6.6.0
	 *
	 * @param mixed $value A DateTimeInterface, a Unix timestamp, or a date and time in a format PHP reads, such as
	 *                     ISO 8601. A time without an offset is taken as the site's timezone.
	 * @return DateTimeImmutable|null Time in UTC, or null for anything that isn't a time.
	 */
	public static function sanitize_time( $value ) {
		if ( $value instanceof DateTimeInterface ) {
			$time = DateTimeImmutable::createFromFormat( 'U', (string) $value->getTimestamp() );
		} elseif ( is_int( $value ) || ( is_string( $value ) && preg_match( '/^-?[0-9]{1,12}$/', $value ) ) ) {
			$time = DateTimeImmutable::createFromFormat( 'U', (string) $value );
		} elseif ( is_string( $value ) && '' !== trim( $value ) && strlen( $value ) <= 64 ) {
			try {
				$time = new DateTimeImmutable( trim( $value ), wp_timezone() );
			} catch ( Exception $e ) {
				$time = false;
			}
		} else {
			$time = false;
		}
		return $time ? $time->setTimezone( new DateTimeZone( 'UTC' ) ) : null;
	}

	/**
	 * Whether the provider's service uses the search time, so searches at different times are cached apart.
	 *
	 * @since 6.6.0
	 *
	 * @return bool Default false.
	 */
	protected function uses_time() {
		return false;
	}

	/**
	 * Returns the search time as the local time at the location, such as for opening hours.
	 *
	 * @since 6.6.0
	 *
	 * @return DateTimeImmutable|null Time in the location's timezone, or in UTC when the location has none; null
	 *                                without a search time.
	 */
	protected function local_time() {
		if ( ! $this->time ) {
			return null;
		}
		$timezone = is_numeric( $this->latitude ) && is_numeric( $this->longitude ) ? Loc_Timezone::timezone_for_location( $this->latitude, $this->longitude ) : null;
		if ( $timezone && $timezone->timezone instanceof DateTimeZone ) {
			return $this->time->setTimezone( $timezone->timezone );
		}
		return $this->time;
	}

	/**
	 * Whether places that have since closed should be included: when the search is for a time at least
	 * CLOSED_AFTER seconds ago, such as a backdated post or an import.
	 *
	 * @since 6.6.0
	 *
	 * @return bool
	 */
	public function include_closed() {
		$closed = $this->time && $this->time->getTimestamp() <= time() - self::CLOSED_AFTER;
		/**
		 * Filters whether a venue search includes places that have since closed, for providers that know them.
		 *
		 * @since 6.6.0
		 *
		 * @param bool                   $closed   Whether to include them. By default, when the search is for a time
		 *                                         a week or more ago.
		 * @param DateTimeImmutable|null $time     Time the search is for, or null for now.
		 * @param Venue_Provider         $provider Venue provider.
		 */
		return (bool) apply_filters( 'sloc_venue_include_closed', $closed, $this->time, $this );
	}

	/**
	 * Whether a place's name matches a filter: contains it, ignoring case and accents.
	 *
	 * @since 6.4.0
	 *
	 * @param mixed  $name   Name.
	 * @param string $filter Filter, or empty to match any name.
	 * @return bool
	 */
	public static function name_matches( $name, $filter ) {
		if ( '' === $filter ) {
			return true;
		}
		if ( ! is_string( $name ) || '' === $name ) {
			return false;
		}
		return false !== mb_stripos( remove_accents( $name ), remove_accents( $filter ) );
	}

	/**
	 * Whether nearby() sorts the provider's venues nearest first, instead of keeping the provider's order.
	 *
	 * @since 6.4.0
	 *
	 * @return bool False to keep the provider's order, its own ranking. True for a service that returns places in no
	 *              useful order.
	 */
	protected function sorts_by_distance() {
		return false;
	}

	/**
	 * Sorts venues by distance from a location, leaving out those beyond the radius.
	 *
	 * @since 6.1.0
	 * @since 6.4.0 Can keep the venues' order.
	 *
	 * @param array $items     Venues as h-cards.
	 * @param float $latitude  Latitude.
	 * @param float $longitude Longitude.
	 * @param int   $radius    Radius in meters, or 0 for any distance.
	 * @param int   $limit     Most venues, or 0 for all.
	 * @param bool  $sort      Optional. Sort nearest first, with venues without coordinates last. False keeps the
	 *                         venues' order. Default true.
	 * @return array Venues, each with 'distance' in meters if it has coordinates.
	 */
	public static function sort_items( $items, $latitude, $longitude, $radius = 0, $limit = 0, $sort = true ) {
		$near = array();
		$rest = array();
		foreach ( (array) $items as $item ) {
			if ( ! is_array( $item ) || empty( $item ) ) {
				continue;
			}
			if ( ! is_numeric( $item['latitude'] ?? null ) || ! is_numeric( $item['longitude'] ?? null ) || ! is_numeric( $latitude ) || ! is_numeric( $longitude ) ) {
				if ( $sort ) {
					$rest[] = $item;
				} else {
					$near[] = $item;
				}
				continue;
			}
			$item['distance'] = (int) round( geo_distance( $latitude, $longitude, $item['latitude'], $item['longitude'] ) );
			if ( $radius > 0 && $item['distance'] > $radius ) {
				continue;
			}
			$near[] = $item;
		}
		if ( $sort ) {
			usort( $near, fn( $a, $b ) => $a['distance'] <=> $b['distance'] );
		}
		$items = array_merge( $near, $rest );
		return $limit > 0 ? array_slice( $items, 0, $limit ) : $items;
	}

	/**
	 * Returns the venue categories every provider's categories are mapped to, with their names.
	 *
	 * Each venue keeps its provider's own categories as 'category'; its shared category is 'venue-category'.
	 *
	 * @since 6.1.0
	 *
	 * @return string[] Names, keyed by category.
	 */
	public static function categories() {
		return array(
			'food'          => __( 'Food', 'simple-location' ),
			'drink'         => __( 'Drink', 'simple-location' ),
			'lodging'       => __( 'Lodging', 'simple-location' ),
			'shop'          => __( 'Shop', 'simple-location' ),
			'transport'     => __( 'Transport', 'simple-location' ),
			'culture'       => __( 'Culture', 'simple-location' ),
			'entertainment' => __( 'Entertainment', 'simple-location' ),
			'outdoors'      => __( 'Outdoors', 'simple-location' ),
			'sport'         => __( 'Sport', 'simple-location' ),
			'health'        => __( 'Health', 'simple-location' ),
			'education'     => __( 'Education', 'simple-location' ),
			'worship'       => __( 'Worship', 'simple-location' ),
			'government'    => __( 'Government', 'simple-location' ),
			'office'        => __( 'Office', 'simple-location' ),
			'other'         => __( 'Other', 'simple-location' ),
		);
	}

	/**
	 * Returns the shared category and location icon of an OpenStreetMap tag, such as amenity=cafe.
	 *
	 * Used by the providers whose places come from OpenStreetMap.
	 *
	 * @since 6.1.0
	 *
	 * @param string $key   Tag key, such as 'amenity'.
	 * @param string $value Tag value, such as 'cafe'.
	 * @return array Array with 'category', a key of categories(), and 'icon', a location icon or an empty string.
	 */
	public static function osm_category( $key, $value ) {
		$key    = strtolower( (string) $key );
		$value  = strtolower( (string) $value );
		$icons  = array(
			'aeroway=aerodrome'              => 'fa-plane',
			'aeroway=terminal'               => 'fa-plane',
			'railway=station'                => 'fa-train',
			'railway=halt'                   => 'fa-train',
			'railway=subway_entrance'        => 'fa-subway',
			'railway=tram_stop'              => 'fa-tram',
			'amenity=bus_station'            => 'fa-bus',
			'highway=bus_stop'               => 'fa-bus',
			'amenity=ferry_terminal'         => 'fa-ship',
			'amenity=taxi'                   => 'fa-taxi',
			'amenity=bicycle_rental'         => 'fa-biking',
			'amenity=car_rental'             => 'fa-car',
			'amenity=fuel'                   => 'fa-car',
			'amenity=parking'                => 'fa-car',
			'public_transport=station'       => 'fa-train',
			'public_transport=stop_position' => 'fa-bus',
		);
		$values = array(
			'amenity' => array(
				'food'          => array( 'restaurant', 'fast_food', 'food_court', 'cafe', 'ice_cream' ),
				'drink'         => array( 'bar', 'pub', 'biergarten' ),
				'entertainment' => array( 'cinema', 'theatre', 'nightclub', 'casino' ),
				'culture'       => array( 'arts_centre', 'library' ),
				'education'     => array( 'school', 'college', 'university', 'kindergarten' ),
				'health'        => array( 'hospital', 'clinic', 'doctors', 'dentist', 'pharmacy' ),
				'worship'       => array( 'place_of_worship' ),
				'transport'     => array( 'bus_station', 'ferry_terminal', 'taxi', 'bicycle_rental', 'car_rental', 'fuel', 'parking' ),
				'government'    => array( 'townhall', 'courthouse', 'police', 'fire_station', 'post_office', 'embassy' ),
				'office'        => array( 'bank' ),
			),
			'tourism' => array(
				'lodging'       => array( 'hotel', 'motel', 'hostel', 'guest_house', 'apartment', 'chalet', 'alpine_hut' ),
				'outdoors'      => array( 'camp_site', 'caravan_site', 'viewpoint', 'picnic_site' ),
				'entertainment' => array( 'zoo', 'theme_park', 'aquarium' ),
				'culture'       => array( 'museum', 'gallery', 'artwork', 'attraction' ),
			),
			'leisure' => array(
				'outdoors'      => array( 'park', 'garden', 'nature_reserve', 'beach_resort', 'playground', 'dog_park' ),
				'sport'         => array( 'sports_centre', 'stadium', 'pitch', 'fitness_centre', 'swimming_pool', 'golf_course', 'track', 'ice_rink' ),
				'entertainment' => array( 'water_park', 'bowling_alley', 'amusement_arcade' ),
			),
		);
		// Whole keys, whatever their value.
		$keys     = array(
			'shop'             => 'shop',
			'craft'            => 'shop',
			'office'           => 'office',
			'historic'         => 'culture',
			'natural'          => 'outdoors',
			'aeroway'          => 'transport',
			'railway'          => 'transport',
			'public_transport' => 'transport',
		);
		$category = 'other';
		foreach ( $values[ $key ] ?? array() as $shared => $list ) {
			if ( in_array( $value, $list, true ) ) {
				$category = $shared;
				break;
			}
		}
		if ( 'other' === $category && isset( $keys[ $key ] ) ) {
			$category = $keys[ $key ];
		}
		return array(
			'category' => $category,
			'icon'     => $icons[ $key . '=' . $value ] ?? ( 'lodging' === $category ? 'fa-suitcase' : '' ),
		);
	}

	/**
	 * Adds a shared category, and a location icon if one fits, to a venue.
	 *
	 * @since 6.1.0
	 *
	 * @param array $card  Venue as an h-card.
	 * @param array $match Array with 'category' and 'icon', as osm_category() returns.
	 * @return array Venue with 'venue-category', and 'icon' if there is one.
	 */
	protected static function add_category( $card, $match ) {
		/**
		 * Filters the shared category and location icon a provider's venue is given.
		 *
		 * @since 6.1.0
		 *
		 * @param array $match Array with 'category', a key of Venue_Provider::categories(), and 'icon'.
		 * @param array $card  Venue as an h-card, with the provider's own categories as 'category'.
		 */
		$match = apply_filters( 'sloc_venue_category', $match, $card );
		if ( ! empty( $match['category'] ) && isset( self::categories()[ $match['category'] ] ) ) {
			$card['venue-category'] = $match['category'];
		}
		if ( ! empty( $match['icon'] ) ) {
			$card['icon'] = $match['icon'];
		}
		return $card;
	}

	/**
	 * Returns the places inside one of this provider's places, as nearby() returns places near a location.
	 *
	 * Each place names the provider as 'provider', and gets the site's country choices and names in its language. With
	 * a filter, only places whose name matches are kept.
	 *
	 * @since 6.6.0
	 *
	 * @param string $uid Identifier of the place.
	 * @return array|WP_Error Array with the places as h-cards under 'items', in the provider's order, up to the limit; or
	 *                        an error, such as `not_supported`; see children().
	 */
	public function inside( $uid ) {
		$result = $this->children( $uid );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$items = array();
		foreach ( is_array( $result['items'] ?? null ) ? $result['items'] : array() as $item ) {
			if ( ! is_array( $item ) || empty( $item ) || ! self::name_matches( $item['name'] ?? '', $this->filter ) ) {
				continue;
			}
			$item['provider'] ??= $this->slug;
			$items[]            = Sloc_Address_Finisher::finish( $item );
		}
		return array( 'items' => array_slice( $items, 0, $this->limit ) );
	}

	/**
	 * Returns the places inside one of this provider's places, such as the shops in a terminal.
	 *
	 * Providers that know which places are inside others override this; the others return the `not_supported` error.
	 * The time set with set_time() may include places that have since closed; see include_closed().
	 *
	 * @since 6.6.0
	 *
	 * @param string $uid Identifier of the place, as the provider's venues give it as 'uid'.
	 * @return array|WP_Error Array with the places as h-cards under 'items', most prominent first, at most the limit;
	 *                        or an error: `not_supported`, or `not_found` for a place the provider doesn't know.
	 */
	public function children( $uid ) {
		return new WP_Error( 'not_supported', __( 'This venue provider can\'t list the places inside a place.', 'simple-location' ), array( 'status' => 400 ) );
	}

	/**
	 * Returns one of this provider's places, with the places it is inside.
	 *
	 * Providers that can look up a place by its identifier override this; the others return the `not_supported` error.
	 *
	 * @since 6.6.0
	 *
	 * @param string $uid Identifier of the place, as the provider's venues give it as 'uid'.
	 * @return array|WP_Error The place as an h-card, with 'ancestors', the identifiers of the places it is inside,
	 *                        nearest first; or an error: `not_supported`, or `not_found`.
	 */
	public function venue( $uid ) {
		return new WP_Error( 'not_supported', __( 'This venue provider can\'t look up a place.', 'simple-location' ), array( 'status' => 400 ) );
	}

	/**
	 * Returns a list of one or more possible venues in h-card jf2 format.
	 *
	 * Callers use nearby(), which sorts and limits the venues. Each venue should have a 'uid' that identifies the
	 * place at the provider: a page about it, such as osm_uid() returns, or an identifier such as
	 * here:pds:place:840dr4ux-1234.
	 *
	 * @since 1.0.0
	 * @since 6.1.0 Venues have a 'uid' (#729).
	 *
	 * @return array Array of jf2 h-card elements under property items.
	 */
	abstract public function reverse_lookup();
}
