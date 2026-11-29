<?php
/**
 * Plugin Configuration.
 *
 * @package Simple_Location
 */

defined( 'ABSPATH' ) || exit;

add_filter( 'admin_init', array( 'Loc_Config', 'admin_init' ), 10 );
add_filter( 'plugins_loaded', array( 'Loc_Config', 'init' ), 11 );
add_action( 'admin_menu', array( 'Loc_Config', 'admin_menu' ), 10 );
add_action( 'admin_init', array( 'Loc_Config', 'schedule_data_cleanup' ) );
add_action( 'admin_init', array( 'Loc_Config', 'load_api_settings' ), 9 );
add_action( 'sloc_data_cleanup', array( 'Loc_Config', 'run_data_cleanup' ) );

/**
 * Plugin Configuration Class.
 *
 * Registers Settings and Handles Forms.
 *
 * @since 1.0.0
 */
class Loc_Config {

	/**
	 * Cron hook for the one-time data cleanup.
	 *
	 * @since 6.0.0
	 * @var string
	 */
	const DATA_CLEANUP_HOOK = 'sloc_data_cleanup';

	/**
	 * Option set once the data cleanup has finished, to the DATA_CLEANUP_VERSION it ran.
	 *
	 * @since 6.0.0
	 * @since 6.2.0 Holds the version of the cleanup, not 1.
	 * @var string
	 */
	const DATA_CLEANUP_OPTION = 'sloc_data_cleanup_done';

	/**
	 * Version of the data cleanup. A site whose cleanup ran an earlier version runs it again.
	 *
	 * 1: weather in the old single-array format, and visibility without a location (6.0.0).
	 * 2: also snow depth stored as snowfall by the Meteostat and Xweather providers (6.2.0).
	 *
	 * @since 6.2.0
	 * @var int
	 */
	const DATA_CLEANUP_VERSION = 2;

	/**
	 * Posts, and comments, processed per data cleanup run.
	 *
	 * @since 6.0.0
	 * @var int
	 */
	const DATA_CLEANUP_BATCH = 100;

	/**
	 * Store Map Providers.
	 *
	 * @since 1.0.0
	 * @var array
	 */
	private static $maps = array();

	/**
	 * Store Reverse Lookup Providers.
	 *
	 * @since 1.0.0
	 * @var array
	 */
	private static $geo = array();

	/**
	 * Store Geolocation Providers.
	 *
	 * @since 1.0.0
	 * @var array
	 */
	private static $location = array();

	/**
	 * Store Weather Providers.
	 *
	 * @since 1.0.0
	 * @var array
	 */
	private static $weather = array();

	/**
	 * Store Elevation Providers.
	 *
	 * @since 5.0.0
	 * @var array
	 */
	private static $elevation = array();


	/**
	 * Store Venue providers.
	 *
	 * @since 5.0.0
	 * @var array
	 */
	private static $venue = array();

	/**
	 * Register Settings Configuration.
	 *
	 * @since 1.0.0
	 */
	public static function init() {
		self::register_general_settings();
		self::register_provider_settings();
		self::register_map_settings();
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'admin_enqueue' ) );
	}


	/**
	 * Loads the admin stylesheet and script on the settings page.
	 *
	 * @since 6.0.0 Also when the page is under Settings, without the IndieWeb plugin.
	 *
	 * @param string $hook_suffix Admin page hook.
	 */
	public static function admin_enqueue( $hook_suffix ) {
		// Under the IndieWeb menu when that plugin is active, otherwise under Settings.
		$hooks = array( 'indieweb_page_simloc', 'settings_page_simloc' );
		if ( in_array( $hook_suffix, $hooks, true ) ) {
			wp_enqueue_style(
				'sloc_admin',
				plugins_url( 'css/location-admin.min.css', __DIR__ ),
				array(),
				Simple_Location_Plugin::$version
			);
			wp_enqueue_script(
				'sloc_password',
				plugins_url( 'js/password.js', __DIR__ ),
				array(),
				Simple_Location_Plugin::$version,
				true
			);
			if ( self::is_api_settings_request() ) {
				Sloc_Provider_Test::enqueue();
			}
		}
	}

	/**
	 * Register General Settings.
	 *
	 * @since 1.0.0
	 * @since 6.2.0 Every setting has a sanitize callback.
	 */
	public static function register_general_settings() {
		register_setting(
			'simloc', // option group.
			'geo_public', // option name.
			array(
				'type'              => 'number',
				'description'       => 'Default Setting for Geodata',
				'show_in_rest'      => true,
				'default'           => 1,
				'sanitize_callback' => array( 'Geo_Data', 'sanitize_default_visibility' ),
				// WordPress Geodata defaults to public but this allows a global override for new posts.
			)
		);
		register_setting(
			'simloc', // option group.
			'sloc_last_report', // option name.
			array(
				'type'              => 'boolean',
				'description'       => 'Update Authors Last Reported Location on New Post',
				'show_in_rest'      => true,
				'default'           => true,
				// If this is true then each time a post is made with location properties it will update the user location.
				'sanitize_callback' => 'rest_sanitize_boolean',
			)
		);

		register_setting(
			'simloc', // option group.
			'sloc_auto_micropub', // option name.
			array(
				'type'              => 'boolean',
				'description'       => 'Add Location from Geolocation Provider Automatically on Micropub Posts',
				'show_in_rest'      => true,
				'default'           => false,
				// If this is true then each time a post is made without location it will add it set automatically to private.
				'sanitize_callback' => 'rest_sanitize_boolean',
			)
		);

		register_setting(
			'simloc', // option group.
			'sloc_taxonomy_display', // option name.
			array(
				'type'              => 'boolean',
				'description'       => 'Show Taxonomy instead of Address Field',
				'show_in_rest'      => true,
				'default'           => false,
				// If this is true then each time a post is made without location it will add it set automatically to private.
				'sanitize_callback' => 'rest_sanitize_boolean',
			)
		);

		register_setting(
			'simloc', // option group.
			'sloc_country', // option name.
			array(
				'type'              => 'string',
				'description'       => 'Home Country',
				'show_in_rest'      => true,
				'default'           => 'US',
				'sanitize_callback' => array( __CLASS__, 'sanitize_country' ),
			)
		);

		register_setting(
			'simloc', // option group.
			'sloc_map_display', // option name.
			array(
				'type'              => 'boolean',
				'description'       => 'Show Maps on Home and Archive Pages. Only on single if false',
				'show_in_rest'      => true,
				'default'           => false,
				'sanitize_callback' => 'rest_sanitize_boolean',
			)
		);

		register_setting(
			'simloc',
			'sloc_weather_attribution',
			array(
				'type'              => 'string',
				'description'       => 'Where weather providers are credited',
				'show_in_rest'      => false,
				'default'           => 'next',
				'sanitize_callback' => array( 'Weather_Provider', 'sanitize_attribution' ),
			)
		);

		register_setting(
			'simloc',
			'sloc_weather_icons',
			array(
				'type'              => 'string',
				'description'       => 'Icons the weather conditions are shown with',
				'show_in_rest'      => false,
				'default'           => 'weather-icons',
				'sanitize_callback' => array( 'Weather_Provider', 'sanitize_icon_set' ),
			)
		);

		register_setting(
			'simloc', // option group.
			'sloc_measurements', // option name.
			array(
				'type'              => 'string',
				'description'       => 'Units to Display',
				'show_in_rest'      => true,
				'default'           => self::measurement_default(),
				'sanitize_callback' => array( __CLASS__, 'sanitize_measurements' ),
			)
		);
	}

	/**
	 * Register Provider Settings.
	 *
	 * @since 1.0.0
	 * @since 6.2.0 Every setting has a sanitize callback.
	 */
	public static function register_provider_settings() {
		register_setting(
			'sloc_providers', // option group.
			'sloc_map_provider', // option name.
			array(
				'type'              => 'string',
				'description'       => 'Map Provider',
				'show_in_rest'      => false,
				'default'           => 'none',
				'sanitize_callback' => array( __CLASS__, 'sanitize_map_provider' ),
			)
		);
		register_setting(
			'sloc_providers', // option group.
			'sloc_geo_provider', // option name.
			array(
				'type'              => 'string',
				'description'       => 'Geo Lookup Provider',
				'show_in_rest'      => false,
				'default'           => 'nominatim',
				'sanitize_callback' => array( __CLASS__, 'sanitize_geo_provider' ),
			)
		);
		register_setting(
			'sloc_providers', // option group.
			'sloc_geolocation_provider', // option name.
			array(
				'type'              => 'string',
				'description'       => 'Geolocation Provider',
				'show_in_rest'      => false,
				'default'           => 'HTML5',
				'sanitize_callback' => array( __CLASS__, 'sanitize_geolocation_provider' ),
			)
		);

		register_setting(
			'sloc_providers', // option group.
			'sloc_elevation_provider', // option name.
			array(
				'type'              => 'string',
				'description'       => 'Elevation Provider',
				'show_in_rest'      => false,
				'default'           => 'none',
				'sanitize_callback' => array( __CLASS__, 'sanitize_elevation_provider' ),
			)
		);

		register_setting(
			'sloc_providers', // option group.
			'sloc_venue_provider', // option name.
			array(
				'type'              => 'string',
				'description'       => 'Venue Provider',
				'show_in_rest'      => false,
				'default'           => 'nominatim',
				'sanitize_callback' => array( __CLASS__, 'sanitize_venue_provider' ),
			)
		);

		register_setting(
			'sloc_providers', // option group.
			'sloc_venue_fallbacks', // option name.
			array(
				'type'              => 'array',
				'description'       => 'Venue providers to try, in order, after the venue provider',
				'show_in_rest'      => false,
				'default'           => array(),
				'sanitize_callback' => array( 'Sloc_Provider_Chain', 'sanitize_venue_fallbacks' ),
			)
		);

		register_setting(
			'sloc_providers', // option group.
			'sloc_venue_radius', // option name.
			array(
				'type'              => 'integer',
				'description'       => 'Venue Search Radius in Meters',
				'show_in_rest'      => false,
				'default'           => Venue_Provider::DEFAULT_RADIUS,
				'sanitize_callback' => array( 'Venue_Provider', 'sanitize_radius' ),
			)
		);

		register_setting(
			'sloc_providers', // option group.
			'sloc_venue_limit', // option name.
			array(
				'type'              => 'integer',
				'description'       => 'Most Venues Found in a Search',
				'show_in_rest'      => false,
				'default'           => Venue_Provider::DEFAULT_LIMIT,
				'sanitize_callback' => array( 'Venue_Provider', 'sanitize_limit' ),
			)
		);

		register_setting(
			'sloc_providers', // option group.
			'sloc_weather_provider', // option name.
			array(
				'type'              => 'string',
				'description'       => 'Weather Provider',
				'show_in_rest'      => false,
				'default'           => 'none',
				'sanitize_callback' => array( __CLASS__, 'sanitize_weather_provider' ),
			)
		);
		Sloc_Provider_Chain::migrate();
		register_setting(
			'sloc_providers', // option group.
			'sloc_weather_fallbacks', // option name.
			array(
				'type'              => 'array',
				'description'       => 'Weather providers to try, in order, after the weather provider',
				'show_in_rest'      => false,
				'default'           => array(),
				'sanitize_callback' => array( 'Sloc_Provider_Chain', 'sanitize_weather_fallbacks' ),
			)
		);
		register_setting(
			'sloc_providers', // option group.
			'sloc_geo_fallbacks', // option name.
			array(
				'type'              => 'array',
				'description'       => 'Geocoding providers to try, in order, after the geo provider',
				'show_in_rest'      => false,
				'default'           => array(),
				'sanitize_callback' => array( 'Sloc_Provider_Chain', 'sanitize_geo_fallbacks' ),
			)
		);
		register_setting(
			'sloc_providers', // option group.
			'sloc_elevation_fallbacks', // option name.
			array(
				'type'              => 'array',
				'description'       => 'Elevation providers to try, in order, after the elevation provider',
				'show_in_rest'      => false,
				'default'           => array(),
				'sanitize_callback' => array( 'Sloc_Provider_Chain', 'sanitize_elevation_fallbacks' ),
			)
		);
	}

	/**
	 * Returns the default map width: the theme's content width, or 1024 pixels without one.
	 *
	 * @since 6.0.0
	 *
	 * @return int Width in pixels.
	 */
	public static function get_default_map_width() {
		global $content_width;
		if ( is_numeric( $content_width ) && $content_width > 1 ) {
			return (int) $content_width;
		}
		return 1024;
	}

	/**
	 * Register Map Settings.
	 *
	 * @since 1.0.0
	 * @since 6.0.0 The default width comes from get_default_map_width().
	 * @since 6.1.0 Registers the marker, scale bar and attribution settings, used by every map provider.
	 * @since 6.1.0 Registers the Map Style and Dark Mode Maps settings.

	 * @since 6.2.0 Every setting has a sanitize callback.
	 */
	public static function register_map_settings() {
		self::migrate_map_settings();

		register_setting(
			'simloc',
			'sloc_map_style',
			array(
				'type'              => 'string',
				'description'       => 'Simple Location Map Style Family',
				'show_in_rest'      => false,
				'default'           => 'standard',
				'sanitize_callback' => array( 'Map_Provider', 'sanitize_style_family' ),
			)
		);
		register_setting(
			'simloc',
			'sloc_map_dark_mode',
			array(
				'type'              => 'boolean',
				'description'       => 'Simple Location Dark Mode Maps',
				'show_in_rest'      => false,
				'default'           => false,
				'sanitize_callback' => 'rest_sanitize_boolean',
			)
		);

		register_setting(
			'simloc', // option group.
			'sloc_width', // option name.
			array(
				'type'              => 'number',
				'description'       => 'Simple Location Map Width',
				'show_in_rest'      => true,
				'default'           => self::get_default_map_width(),
				'sanitize_callback' => array( __CLASS__, 'sanitize_width' ),
			)
		);
		register_setting(
			'simloc', // option group.
			'sloc_aspect', // option name.
			array(
				'type'              => 'number',
				'description'       => 'Simple Location Map Aspect Ratio',
				'show_in_rest'      => true,
				// The first ratio in the list (widescreen), not the whole list.
				'default'           => array_key_first( self::get_default_aspect_ratio() ) ?? '1.77777777778',
				'sanitize_callback' => array( __CLASS__, 'sanitize_aspect' ),
			)
		);
		register_setting(
			'simloc', // option group.
			'sloc_zoom', // option name.
			array(
				'type'              => 'number',
				'description'       => 'Simple Location Map Zoom',
				'show_in_rest'      => true,
				'default'           => 14,
				'sanitize_callback' => array( __CLASS__, 'sanitize_zoom' ),
			)
		);
		register_setting(
			'simloc', // option group.
			'sloc_zoom_always', // option name.
			array(
				'type'              => 'boolean',
				'description'       => 'Simple Location Always Use the Default Map Zoom',
				'show_in_rest'      => true,
				'default'           => false,
				'sanitize_callback' => 'rest_sanitize_boolean',
			)
		);
		$markers = array(
			'sloc_marker'               => array( 'Simple Location Map Marker', 'pin', 'sanitize_marker' ),
			'sloc_marker_color'         => array( 'Simple Location Map Marker Color', Map_Provider::DEFAULT_MARKER_COLOR, 'sanitize_marker_color' ),
			'sloc_marker_size'          => array( 'Simple Location Map Marker Size', 'medium', 'sanitize_marker_size' ),
			'sloc_scalebar'             => array( 'Simple Location Map Scale Bar', '', 'sanitize_scalebar' ),
			'sloc_scalebar_position'    => array( 'Simple Location Map Scale Bar Position', 'bottomleft', 'sanitize_scalebar_position' ),
			'sloc_attribution'          => array( 'Simple Location Map Attribution', 'image', 'sanitize_attribution' ),
			'sloc_attribution_position' => array( 'Simple Location Map Attribution Position', 'bottomright', 'sanitize_attribution_position' ),
		);
		foreach ( $markers as $option => $setting ) {
			register_setting(
				'simloc',
				$option,
				array(
					'type'              => 'string',
					'description'       => $setting[0],
					'show_in_rest'      => false,
					'default'           => $setting[1],
					'sanitize_callback' => array( 'Map_Provider', $setting[2] ),
				)
			);
		}
		register_setting(
			'simloc', // option group.
			'sloc_altitude', // option name.
			array(
				'type'              => 'number',
				'description'       => 'Simple Location Height After Which Altitude would be displayed(in meters)',
				'show_in_rest'      => true,
				'default'           => 500,
				'sanitize_callback' => array( __CLASS__, 'sanitize_altitude' ),
			)
		);
	}

	/**
	 * Moves the custom static map's marker, scale bar and attribution settings to the settings every map provider uses.
	 *
	 * The settings were the custom static map's own during 6.1.0 development, as sloc_staticmap_marker,
	 * sloc_staticmap_marker_color, sloc_staticmap_marker_size, sloc_staticmap_scalebar,
	 * sloc_staticmap_scalebar_position, sloc_staticmap_attribution and sloc_staticmap_attribution_position. They
	 * are copied once, unless the new setting is already saved, and the old options are deleted.
	 *
	 * @since 6.1.0
	 */
	public static function migrate_map_settings() {
		foreach ( array( 'marker', 'marker_color', 'marker_size', 'scalebar', 'scalebar_position', 'attribution', 'attribution_position' ) as $name ) {
			// A passed default stops the registered default from being returned for a missing option.
			$old = get_option( 'sloc_staticmap_' . $name, null );
			if ( null === $old ) {
				continue;
			}
			if ( null === get_option( 'sloc_' . $name, null ) ) {
				update_option( 'sloc_' . $name, $old );
			}
			delete_option( 'sloc_staticmap_' . $name );
		}
	}

	/**
	 * Register a Provider.
	 *
	 * @param object $object Provider.
	 * @return boolean True if successful.
	 *
	 * @since 1.0.0
	 */
	public static function register_provider( $object ) {
		if ( ! $object instanceof Sloc_Provider ) {
			return false;
		}
		if ( $object instanceof Geo_Provider ) {
			static::$geo[ $object->get_slug() ] = $object;
		} elseif ( $object instanceof Map_Provider ) {
			static::$maps[ $object->get_slug() ] = $object;
		} elseif ( $object instanceof Location_Provider ) {
			static::$location[ $object->get_slug() ] = $object;
		} elseif ( $object instanceof Weather_Provider ) {
			static::$weather[ $object->get_slug() ] = $object;
		} elseif ( $object instanceof Elevation_Provider ) {
			static::$elevation[ $object->get_slug() ] = $object;
		} elseif ( $object instanceof Venue_Provider ) {
			static::$venue[ $object->get_slug() ] = $object;
		}
		return true;
	}

	/**
	 * Determine default for measurement.
	 *
	 * @since 1.0.0
	 */
	public static function measurement_default() {
		// I cannot foresee every need but the US defaults to imperial.
		if ( 'en_US' === get_locale() ) {
			return 'imperial';
		}
		return 'si';
	}

	/**
	 * Sanitizes a provider setting.
	 *
	 * Accepts 'none' or the slug of a registered provider. Anything else becomes 'none', so a bad value
	 * never turns on a service the site didn't choose. While no provider of the type is registered yet,
	 * the value is kept, so it isn't lost before the providers load.
	 *
	 * @since 6.2.0
	 *
	 * @param mixed $value     Provider slug.
	 * @param array $providers Registered providers, keyed by slug.
	 * @return string The provider slug, or 'none'.
	 */
	protected static function sanitize_provider( $value, $providers ) {
		if ( ! is_string( $value ) ) {
			return 'none';
		}
		$value = trim( $value );
		if ( 'none' === $value || array_key_exists( $value, $providers ) ) {
			return $value;
		}
		return empty( $providers ) ? sanitize_text_field( $value ) : 'none';
	}

	/**
	 * Sanitizes the map provider setting.
	 *
	 * @since 6.2.0
	 *
	 * @param mixed $value Provider slug.
	 * @return string The provider slug, or 'none' if it isn't one.
	 */
	public static function sanitize_map_provider( $value ) {
		return self::sanitize_provider( $value, self::map_providers() );
	}

	/**
	 * Sanitizes the geo lookup provider setting.
	 *
	 * @since 6.2.0
	 *
	 * @param mixed $value Provider slug.
	 * @return string The provider slug, or 'none' if it isn't one.
	 */
	public static function sanitize_geo_provider( $value ) {
		return self::sanitize_provider( $value, self::geo_providers() );
	}

	/**
	 * Sanitizes the location provider setting. The browser (HTML5) is also accepted.
	 *
	 * @since 6.2.0
	 *
	 * @param mixed $value Provider slug.
	 * @return string The provider slug, or 'none' if it isn't one.
	 */
	public static function sanitize_geolocation_provider( $value ) {
		return self::sanitize_provider( $value, self::geolocation_providers() );
	}

	/**
	 * Sanitizes the elevation provider setting.
	 *
	 * @since 6.2.0
	 *
	 * @param mixed $value Provider slug.
	 * @return string The provider slug, or 'none' if it isn't one.
	 */
	public static function sanitize_elevation_provider( $value ) {
		return self::sanitize_provider( $value, self::elevation_providers() );
	}

	/**
	 * Sanitizes the venue provider setting.
	 *
	 * @since 6.2.0
	 *
	 * @param mixed $value Provider slug.
	 * @return string The provider slug, or 'none' if it isn't one.
	 */
	public static function sanitize_venue_provider( $value ) {
		return self::sanitize_provider( $value, self::venue_providers() );
	}

	/**
	 * Sanitizes the weather provider setting.
	 *
	 * @since 6.2.0
	 *
	 * @param mixed $value Provider slug.
	 * @return string The provider slug, or 'none' if it isn't one.
	 */
	public static function sanitize_weather_provider( $value ) {
		return self::sanitize_provider( $value, self::weather_providers() );
	}

	/**
	 * Sanitizes the home country setting.
	 *
	 * @since 6.2.0
	 *
	 * @param mixed $value ISO 3166-1 alpha-2 country code, or empty for none.
	 * @return string The code in upper case, an empty string for none, or US if it isn't a known code.
	 */
	public static function sanitize_country( $value ) {
		$value = is_string( $value ) ? strtoupper( trim( $value ) ) : '';
		if ( '' === $value ) {
			// No home country: the country is always shown.
			return '';
		}
		if ( ! preg_match( '/^[A-Z]{2}$/', $value ) ) {
			return 'US';
		}
		$codes = json_decode( (string) sloc_get_contents( trailingslashit( plugin_dir_path( __DIR__ ) ) . 'data/iso_3166-1.json' ), true );
		if ( ! is_array( $codes ) || empty( $codes['3166-1'] ) ) {
			return $value;
		}
		return in_array( $value, array_column( $codes['3166-1'], 'alpha_2' ), true ) ? $value : 'US';
	}

	/**
	 * Sanitizes the units setting.
	 *
	 * @since 6.2.0
	 *
	 * @param mixed $value si (or metric) or imperial.
	 * @return string si, metric or imperial, or the locale's default.
	 */
	public static function sanitize_measurements( $value ) {
		return in_array( $value, array( 'si', 'metric', 'imperial' ), true ) ? $value : self::measurement_default();
	}

	/**
	 * Sanitizes the map width setting.
	 *
	 * @since 6.2.0
	 *
	 * @param mixed $value Width in pixels.
	 * @return int A positive width, or the default width.
	 */
	public static function sanitize_width( $value ) {
		$width = is_numeric( $value ) ? (int) round( (float) $value ) : 0;
		return ( 0 < $width ) ? $width : self::get_default_map_width();
	}

	/**
	 * Sanitizes the map aspect ratio setting.
	 *
	 * @since 6.2.0
	 *
	 * @param mixed $value Ratio of width to height.
	 * @return string A positive ratio, or the first ratio from get_default_aspect_ratio().
	 */
	public static function sanitize_aspect( $value ) {
		if ( is_numeric( $value ) && 0 < (float) $value ) {
			// A string, so it still matches the keys of get_default_aspect_ratio().
			return trim( (string) $value );
		}
		return (string) ( array_key_first( self::get_default_aspect_ratio() ) ?? '1.77777777778' );
	}

	/**
	 * Sanitizes the default map zoom setting.
	 *
	 * @since 6.2.0
	 *
	 * @param mixed $value Zoom level.
	 * @return int A zoom level from 0 to 20, or 14.
	 */
	public static function sanitize_zoom( $value ) {
		if ( ! is_numeric( $value ) ) {
			return 14;
		}
		return max( 0, min( 20, (int) round( (float) $value ) ) );
	}

	/**
	 * Sanitizes the altitude display setting.
	 *
	 * @since 6.2.0
	 *
	 * @param mixed $value Height in meters.
	 * @return int A height of 0 or more, or 500.
	 */
	public static function sanitize_altitude( $value ) {
		if ( ! is_numeric( $value ) ) {
			return 500;
		}
		return max( 0, (int) round( (float) $value ) );
	}

	/**
	 * Setup administrative menu.
	 *
	 * @since 1.0.0
	 */
	public static function admin_menu() {
		// If the IndieWeb Plugin is installed use its menu.
		if ( class_exists( 'IndieWeb_Plugin' ) ) {
			add_submenu_page(
				'indieweb',
				__( 'Simple Location', 'simple-location' ), // page title.
				__( 'Location', 'simple-location' ), // menu title.
				'manage_options', // access capability.
				'simloc',
				array( 'Loc_Config', 'simloc_options' )
			);
		} else {
			add_options_page(
				'',
				'Simple Location',
				'manage_options',
				'simloc',
				array( 'Loc_Config', 'simloc_options' )
			);
		}
	}

	/**
	 * Schedules the one-time data cleanup, unless it has finished or is already scheduled.
	 *
	 * @since 6.0.0
	 */
	public static function schedule_data_cleanup() {
		if ( (int) get_option( self::DATA_CLEANUP_OPTION ) >= self::DATA_CLEANUP_VERSION || wp_next_scheduled( self::DATA_CLEANUP_HOOK ) ) {
			return;
		}
		wp_schedule_single_event( time(), self::DATA_CLEANUP_HOOK );
	}

	/**
	 * Runs one batch of the data cleanup, and schedules the next until nothing is left.
	 *
	 * Migrates weather stored in the old single-array format, and removes the visibility
	 * setting from posts that have no location. Both used to run, five posts at a time, on
	 * every visit to the settings page.
	 *
	 * @since 6.0.0
	 * @since 6.2.0 Also moves snow depth stored as snowfall; see Sloc_Weather_Data::migrate_snow_depth().
	 */
	public static function run_data_cleanup() {
		$weather = Sloc_Weather_Data::bulk_migrate_weather( self::DATA_CLEANUP_BATCH );
		$stray   = self::remove_stray_visibility( self::DATA_CLEANUP_BATCH );
		$snow    = Sloc_Weather_Data::migrate_snow_depth( self::DATA_CLEANUP_BATCH );

		// A full batch means there may be more. Stop if none of the weather could be migrated, so it can't repeat forever.
		$more = ( self::DATA_CLEANUP_BATCH <= $stray ) || ( self::DATA_CLEANUP_BATCH <= $snow ) || ( 0 < $weather['migrated'] && self::DATA_CLEANUP_BATCH <= $weather['found'] );
		if ( $more ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::DATA_CLEANUP_HOOK );
			return;
		}
		update_option( self::DATA_CLEANUP_OPTION, self::DATA_CLEANUP_VERSION );
	}

	/**
	 * Removes the visibility setting from posts that have no location.
	 *
	 * @since 6.0.0
	 *
	 * @param int $limit Optional. Most posts to process. Default -1, all.
	 * @return int Number of posts cleaned up.
	 */
	public static function remove_stray_visibility( $limit = -1 ) {
		$posts = get_posts(
			array(
				'post_type'      => 'any',
				'post_status'    => 'any',
				'posts_per_page' => (int) $limit,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Finds posts with a visibility setting but no location.
				'meta_query'     => array(
					array(
						'key'     => 'geo_latitude',
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => 'geo_address',
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => 'geo_public',
						'compare' => 'EXISTS',
					),
				),
				'fields'         => 'ids',
			)
		);
		foreach ( $posts as $post_id ) {
			delete_post_meta( $post_id, 'geo_public' );
		}
		return count( $posts );
	}

	/**
	 * Generate Options Page.
	 *
	 * @since 1.0.0
	 */
	public static function simloc_options() {
		$active_tab = isset( $_GET['tab'] ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ) ) : 'general'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads which settings tab to show.

		?>
		<div class="wrap">
			<h2><?php esc_html_e( 'Simple Location', 'simple-location' ); ?> </h2>
		<h2 class="nav-tab-wrapper">

		<?php self::tab_link( 'general', __( 'General', 'simple-location' ), $active_tab ); ?>
		<?php self::tab_link( 'providers', __( 'Providers', 'simple-location' ), $active_tab ); ?>
		<?php self::tab_link( 'stations', __( 'Stations', 'simple-location' ), $active_tab ); ?>
		<?php self::tab_link( 'api', __( 'API Keys', 'simple-location' ), $active_tab ); ?>
		<?php
		if ( WP_DEBUG ) {
			self::tab_link( 'debug', __( 'Debug', 'simple-location' ), $active_tab );
		}
		?>
		</h2>
		<hr />
		<?php
		if ( 'debug' === $active_tab ) {
			?>

			<p> <?php esc_html_e( 'Test the raw responses from the lookup features. This feature only appears if you have WP_DEBUG enabled.', 'simple-location' ); ?> </p>
			<?php
			load_template( plugin_dir_path( __DIR__ ) . 'templates/geocode-form.php' );
			load_template( plugin_dir_path( __DIR__ ) . 'templates/weather-form.php' );
			load_template( plugin_dir_path( __DIR__ ) . 'templates/elevation-form.php' );
			load_template( plugin_dir_path( __DIR__ ) . 'templates/venue-form.php' );
			?>
			</div>
			<?php
			return;
		}
		?>
		<form method="post" action="options.php">
			<?php
			switch ( $active_tab ) {
				case 'providers':
					settings_fields( 'sloc_providers' );
					do_settings_sections( 'sloc_providers' );
					break;
				case 'stations':
					settings_fields( 'sloc_stations' );
					do_settings_sections( 'sloc_stations' );
					break;
				case 'api':
					settings_fields( 'sloc_api' );
					self::api_settings_sections();
					break;
				default:
					settings_fields( 'simloc' );
					do_settings_sections( 'simloc' );
			}
				submit_button();
			?>
		</form>
		</div>
		<?php
	}

	/**
	 * Echoes link for tab on page
	 *
	 * @param string $tab The id of the tab.
	 * @param string $name The label of the tab.
	 * @param string $active Which tab is active.
	 *
	 * @since 1.0.0
	 */
	public static function tab_link( $tab, $name, $active = 'general' ) {
		$url    = add_query_arg( 'tab', $tab, menu_page_url( 'simloc', false ) );
		$active = ( $active === $tab ) ? ' nav-tab-active' : '';
		printf( '<a href="%1$s" class="nav-tab%2$s">%3$s</a>', esc_url( $url ), esc_attr( $active ), esc_html( $name ) );
	}

	/**
	 * Initialize Settings Fields.
	 *
	 * @since 1.0.0
	 * @since 6.1.0 Adds the marker, scale bar and attribution fields to the map settings.
	 */
	public static function admin_init() {
		add_settings_section(
			'sloc_general',
			__( 'General Settings', 'simple-location' ),
			array( 'Loc_Config', 'sloc_general_settings' ),
			'simloc'
		);
		add_settings_field(
			'geo_public', // id.
			__( 'Default Visibility for Location', 'simple-location' ), // setting title.
			array( 'Loc_Config', 'visibility_callback' ), // display callback.
			'simloc', // settings page.
			'sloc_general', // settings section.
			array(
				'label_for' => 'geo_public',
			)
		);
		add_settings_field(
			'sloc_last_report', // id.
			__( 'Update the Author with Posts Location when Saving a Post', 'simple-location' ), // setting title.
			array( 'Loc_Config', 'checkbox_callback' ), // display callback.
			'simloc', // settings page.
			'sloc_general', // settings section.
			array(
				'label_for' => 'sloc_last_report',
			)
		);

		add_settings_field(
			'sloc_map_display', // id.
			__( 'Show Maps on Home and Archive Pages Not Just Single Posts', 'simple-location' ), // setting title.
			array( 'Loc_Config', 'checkbox_callback' ), // display callback.
			'simloc', // settings page.
			'sloc_general', // settings section.
			array(
				'label_for' => 'sloc_map_display',
			)
		);

		add_settings_field(
			'sloc_auto_micropub', // id.
			__( 'Automatically lookup location from supported geolocation provider for Micropub posts', 'simple-location' ), // setting title.
			array( 'Loc_Config', 'checkbox_callback' ), // display callback.
			'simloc', // settings page.
			'sloc_general', // settings section.
			array(
				'label_for' => 'sloc_auto_micropub',
			)
		);

		add_settings_field(
			'sloc_taxonomy_display', // id.
			__( 'Show location taxonomy instead of address field', 'simple-location' ), // setting title.
			array( 'Loc_Config', 'checkbox_callback' ), // display callback.
			'simloc', // settings page.
			'sloc_general', // settings section.
			array(
				'label_for' => 'sloc_taxonomy_display',
			)
		);

		add_settings_field(
			'sloc_country', // id.
			__( 'Home Country', 'simple-location' ), // setting title.
			array( 'Loc_Config', 'country_callback' ), // display callback.
			'simloc', // settings page.
			'sloc_general', // settings section.
			array(
				'label_for' => 'sloc_country',
			)
		);
		add_settings_field(
			'sloc_measurements', // id.
			__( 'Unit of Measure', 'simple-location' ), // setting title.
			array( 'Loc_Config', 'measure_callback' ), // display callback.
			'simloc', // settings page.
			'sloc_general', // settings section.
			array(
				'label_for' => 'sloc_measurements',
			)
		);
		add_settings_field(
			'sloc_weather_attribution',
			__( 'Weather Credits', 'simple-location' ),
			array( 'Loc_Config', 'values_callback' ),
			'simloc',
			'sloc_general',
			array(
				'label_for'   => 'sloc_weather_attribution',
				'list'        => array(
					'next'   => __( 'Next to the weather', 'simple-location' ),
					'footer' => __( 'Once in the page footer, where the provider allows it', 'simple-location' ),
				),
				'description' => __( 'Weather providers\' terms ask for a credit where their weather is shown. Some, such as Open-Meteo, require it next to the weather, so theirs stays there either way. The footer needs a theme that calls wp_footer(). Weather saved before version 6.1.0 doesn\'t record its provider, so it has no credit.', 'simple-location' ),
			)
		);
		add_settings_field(
			'sloc_weather_icons',
			__( 'Weather Icons', 'simple-location' ),
			array( 'Loc_Config', 'values_callback' ),
			'simloc',
			'sloc_general',
			array(
				'label_for'   => 'sloc_weather_icons',
				'list'        => Weather_Provider::icon_sets(),
				'description' => __( 'The icons for the weather conditions, such as partly cloudy or rain. Meteocons are newer, in one color that follows your theme\'s text. The other weather icons, such as the moon phases, are Weather Icons either way.', 'simple-location' ),
			)
		);
		add_settings_section(
			'sloc_providers',
			__( 'Provider Settings', 'simple-location' ),
			array( 'Loc_Config', 'sloc_provider_settings' ),
			'sloc_providers'
		);

		add_settings_field(
			'sloc_map_provider', // id.
			__( 'Map Provider', 'simple-location' ), // setting title.
			array( 'Loc_Config', 'provider_callback' ), // display callback.
			'sloc_providers', // option group.
			'sloc_providers', // settings section.
			array(
				'label_for'   => 'sloc_map_provider',
				'description' => __( 'Provides maps to display on posts and pages', 'simple-location' ),
				'providers'   => self::map_providers(),
			)
		);
		add_settings_field(
			'sloc_geo_provider', // id.
			__( 'Geo Provider', 'simple-location' ), // setting title.
			array( 'Loc_Config', 'provider_callback' ), // display callback.
			'sloc_providers', // option group.
			'sloc_providers', // settings section.
			array(
				'label_for'   => 'sloc_geo_provider',
				'description' => __( 'Services that Look up an address from coordinates or vice versa', 'simple-location' ),
				'providers'   => self::geo_providers(),
			)
		);
		add_settings_field(
			'sloc_geo_fallbacks', // id.
			__( 'Fallback Geo Providers', 'simple-location' ), // setting title.
			array( 'Sloc_Provider_Chain', 'fallbacks_callback' ), // display callback.
			'sloc_providers', // option group.
			'sloc_providers', // settings section.
			array(
				'label_for'   => 'sloc_geo_fallbacks',
				'type'        => 'geo',
				'description' => __( 'Tried in order when the geo provider finds nothing or fails, such as when its quota runs out. Errors you can fix are shown on the Dashboard.', 'simple-location' ),
			)
		);
		add_settings_field(
			'sloc_geolocation_provider', // id.
			__( 'Geolocation Provider', 'simple-location' ), // setting title.
			array( 'Loc_Config', 'provider_callback' ), // display callback.
			'sloc_providers', // option group.
			'sloc_providers', // settings section.
			array(
				'label_for'   => 'sloc_geolocation_provider',
				'description' => __( 'Services that allow your site to figure out your location', 'simple-location' ),
				'providers'   => self::geolocation_providers(),
			)
		);

		add_settings_field(
			'sloc_venue_provider', // id.
			__( 'Venue Provider', 'simple-location' ), // setting title.
			array( 'Loc_Config', 'provider_callback' ), // display callback.
			'sloc_providers', // option group.
			'sloc_providers', // settings section.
			array(
				'label_for'   => 'sloc_venue_provider',
				'description' => __( 'Services that Look up One or More Venues from coordinates or description', 'simple-location' ),
				'providers'   => self::venue_providers(),
			)
		);
		add_settings_field(
			'sloc_venue_fallbacks', // id.
			__( 'Fallback Venue Providers', 'simple-location' ), // setting title.
			array( 'Sloc_Provider_Chain', 'fallbacks_callback' ), // display callback.
			'sloc_providers', // option group.
			'sloc_providers', // settings section.
			array(
				'label_for'   => 'sloc_venue_fallbacks',
				'type'        => 'venue',
				'description' => __( 'Tried in order when the venue provider finds no venues or fails, such as when its quota runs out. Errors you can fix are shown on the Dashboard.', 'simple-location' ),
			)
		);
		add_settings_field(
			'sloc_venue_radius', // id.
			__( 'Venue Search Radius', 'simple-location' ), // setting title.
			array( 'Loc_Config', 'number_callback' ), // display callback.
			'sloc_providers', // option group.
			'sloc_providers', // settings section.
			array(
				'label_for'   => 'sloc_venue_radius',
				/* translators: 1: Smallest radius in meters. 2: Largest radius in meters. */
				'description' => sprintf( __( 'In meters, from %1$d to %2$d. Your venues are listed nearest first, then the provider\'s in its own order, such as by relevance.', 'simple-location' ), Venue_Provider::MIN_RADIUS, Venue_Provider::MAX_RADIUS ),
			)
		);
		add_settings_field(
			'sloc_venue_limit', // id.
			__( 'Most Venues Found', 'simple-location' ), // setting title.
			array( 'Loc_Config', 'number_callback' ), // display callback.
			'sloc_providers', // option group.
			'sloc_providers', // settings section.
			array(
				'label_for'   => 'sloc_venue_limit',
				/* translators: %d: Largest number of venues. */
				'description' => sprintf( __( 'Up to %d.', 'simple-location' ), Venue_Provider::MAX_LIMIT ),
			)
		);
		add_settings_field(
			'sloc_elevation_provider', // id.
			__( 'Elevation Provider', 'simple-location' ), // setting title.
			array( 'Loc_Config', 'provider_callback' ), // display callback.
			'sloc_providers', // option group.
			'sloc_providers', // settings section.
			array(
				'label_for'   => 'sloc_elevation_provider',
				'description' => __( 'Services that allow your site to determine elevation for a set of coordinates', 'simple-location' ),
				'providers'   => self::elevation_providers(),
			)
		);
		add_settings_field(
			'sloc_elevation_fallbacks', // id.
			__( 'Fallback Elevation Providers', 'simple-location' ), // setting title.
			array( 'Sloc_Provider_Chain', 'fallbacks_callback' ), // display callback.
			'sloc_providers', // option group.
			'sloc_providers', // settings section.
			array(
				'label_for'   => 'sloc_elevation_fallbacks',
				'type'        => 'elevation',
				'description' => __( 'Tried in order when the elevation provider has no elevation or fails. Errors you can fix are shown on the Dashboard.', 'simple-location' ),
			)
		);
		add_settings_field(
			'sloc_weather_provider', // id.
			__( 'Weather Provider', 'simple-location' ), // setting title.
			array( 'Loc_Config', 'provider_callback' ), // display callback.
			'sloc_providers', // option group.
			'sloc_providers', // settings section.
			array(
				'label_for'   => 'sloc_weather_provider',
				'description' => __( 'Retrieves Weather Data about a Location', 'simple-location' ),
				'providers'   => self::weather_providers(),
			)
		);
		add_settings_field(
			'sloc_weather_fallbacks', // id.
			__( 'Fallback Weather Providers', 'simple-location' ), // setting title.
			array( 'Sloc_Provider_Chain', 'fallbacks_callback' ), // display callback.
			'sloc_providers', // option group.
			'sloc_providers', // settings section.
			array(
				'label_for'   => 'sloc_weather_fallbacks',
				'type'        => 'weather',
				'description' => __( 'Tried in order when the weather provider has no weather, such as outside the area it covers, for a time it has no weather for, or after an error. Errors you can fix, such as a rejected API key, are shown on the Dashboard.', 'simple-location' ),
			)
		);

		add_settings_section(
			'sloc_map',
			__( 'Map Settings', 'simple-location' ),
			array( 'Loc_Config', 'sloc_map_settings' ),
			'simloc'
		);

		add_settings_field(
			'width', // id.
			__( 'Default Map Width', 'simple-location' ), // setting title.
			array( 'Loc_Config', 'number_callback' ), // display callback.
			'simloc', // settings page.
			'sloc_map', // settings section.
			array(
				'label_for' => 'sloc_width',
			)
		);

		add_settings_field(
			'aspect', // id.
			__( 'Default Map Aspect Ratio', 'simple-location' ), // setting title.
			array( 'Loc_Config', 'values_callback' ), // display callback.
			'simloc', // settings page.
			'sloc_map', // settings section.
			array(
				'label_for' => 'sloc_aspect',
				'list'      => self::get_default_aspect_ratio(),
			)
		);

		add_settings_field(
			'zoom', // id.
			__( 'Default Map Zoom Level', 'simple-location' ), // setting title.
			array( 'Loc_Config', 'values_callback' ), // display callback.
			'simloc', // settings page.
			'sloc_map', // settings section.
			array(
				'label_for' => 'sloc_zoom',
				'list'      => self::get_zoom_levels(),
			)
		);

		add_settings_field(
			'sloc_zoom_always', // id.
			__( 'Always Use the Default Zoom', 'simple-location' ), // setting title.
			array( 'Loc_Config', 'checkbox_callback' ), // display callback.
			'simloc', // settings page.
			'sloc_map', // settings section.
			array(
				'label_for'   => 'sloc_zoom_always',
				'description' => __( 'Draw every map at the default zoom level, rather than the zoom saved with each post, such as the closer zoom of a check-in.', 'simple-location' ),
			)
		);

		add_settings_field(
			'sloc_map_style',
			__( 'Map Style', 'simple-location' ),
			array( 'Loc_Config', 'values_callback' ),
			'simloc',
			'sloc_map',
			array(
				'label_for'   => 'sloc_map_style',
				'list'        => Map_Provider::get_style_family_names(),
				'description' => __( 'Each map provider draws its closest style, so maps keep their look when you change providers. A provider without that style draws its standard style. A provider\'s own style setting, if set, is used instead.', 'simple-location' ),
			)
		);

		add_settings_field(
			'sloc_map_dark_mode',
			__( 'Dark Mode Maps', 'simple-location' ),
			array( 'Loc_Config', 'checkbox_callback' ),
			'simloc',
			'sloc_map',
			array(
				'label_for' => 'sloc_map_dark_mode',
			)
		);

		add_settings_field(
			'sloc_marker',
			__( 'Map Marker', 'simple-location' ),
			array( 'Loc_Config', 'values_callback' ),
			'simloc',
			'sloc_map',
			array(
				'label_for'   => 'sloc_marker',
				'list'        => array(
					'pin' => __( 'Pin', 'simple-location' ),
					'dot' => __( 'Dot', 'simple-location' ),
				),
				'description' => __( 'Map providers draw the nearest marker they have: those without a dot draw a small pin, and some offer only a few colors. Archive maps use small markers in this color.', 'simple-location' ),
			)
		);

		add_settings_field(
			'sloc_marker_size',
			__( 'Map Marker Size', 'simple-location' ),
			array( 'Loc_Config', 'values_callback' ),
			'simloc',
			'sloc_map',
			array(
				'label_for' => 'sloc_marker_size',
				'list'      => array(
					'small'  => __( 'Small', 'simple-location' ),
					'medium' => __( 'Medium', 'simple-location' ),
					'large'  => __( 'Large', 'simple-location' ),
				),
			)
		);

		add_settings_field(
			'sloc_marker_color',
			__( 'Map Marker Color', 'simple-location' ),
			array( 'Loc_Config', 'string_callback' ),
			'simloc',
			'sloc_map',
			array(
				'label_for' => 'sloc_marker_color',
				'type'      => 'color',
			)
		);

		add_settings_field(
			'sloc_scalebar',
			__( 'Map Scale Bar', 'simple-location' ),
			array( 'Loc_Config', 'values_callback' ),
			'simloc',
			'sloc_map',
			array(
				'label_for'   => 'sloc_scalebar',
				'list'        => array(
					''         => __( 'None', 'simple-location' ),
					'site'     => __( 'In the units the site displays', 'simple-location' ),
					'metric'   => __( 'Metric', 'simple-location' ),
					'imperial' => __( 'Imperial', 'simple-location' ),
					'both'     => __( 'Metric and imperial', 'simple-location' ),
				),
				'description' => __( 'Drawn by the custom static map, HERE and MapQuest; other providers have no scale bar. MapQuest chooses its own units.', 'simple-location' ),
			)
		);

		add_settings_field(
			'sloc_scalebar_position',
			__( 'Map Scale Bar Position', 'simple-location' ),
			array( 'Loc_Config', 'values_callback' ),
			'simloc',
			'sloc_map',
			array(
				'label_for'   => 'sloc_scalebar_position',
				'list'        => array(
					'bottomleft'  => __( 'Bottom left', 'simple-location' ),
					'bottomright' => __( 'Bottom right', 'simple-location' ),
					'topleft'     => __( 'Top left', 'simple-location' ),
					'topright'    => __( 'Top right', 'simple-location' ),
				),
				'description' => __( 'HERE places its scale bar itself, and MapQuest only at the top or bottom.', 'simple-location' ),
			)
		);

		add_settings_field(
			'sloc_attribution',
			__( 'Map Attribution', 'simple-location' ),
			array( 'Loc_Config', 'values_callback' ),
			'simloc',
			'sloc_map',
			array(
				'label_for'   => 'sloc_attribution',
				'list'        => array(
					'image' => __( 'On the map, as the provider draws it', 'simple-location' ),
					'text'  => __( 'On the map, as text only, without logos (custom static map only)', 'simple-location' ),
					'below' => __( 'Under the map, with links', 'simple-location' ),
				),
				'description' => __( 'Map providers\' terms require their credit. The custom static map, HERE and Mapbox can print it under the map; Mapbox keeps its logo on the map, and HERE archive maps keep their credit on the map. Other providers, and any credit that can\'t be fetched, stay on the map. Check the terms of the providers you use: some, such as Esri, require their logo.', 'simple-location' ),
			)
		);

		add_settings_field(
			'sloc_attribution_position',
			__( 'Map Attribution Position', 'simple-location' ),
			array( 'Loc_Config', 'values_callback' ),
			'simloc',
			'sloc_map',
			array(
				'label_for'   => 'sloc_attribution_position',
				'list'        => array(
					'bottomright' => __( 'Bottom right', 'simple-location' ),
					'bottomleft'  => __( 'Bottom left', 'simple-location' ),
					'topright'    => __( 'Top right', 'simple-location' ),
					'topleft'     => __( 'Top left', 'simple-location' ),
				),
				'description' => __( 'For a credit drawn on the map by the custom static map.', 'simple-location' ),
			)
		);

		add_settings_field(
			'altitude', // id.
			__( 'Altitude will Display if Above This Height(in meters)', 'simple-location' ), // setting title.
			array( 'Loc_Config', 'number_callback' ), // display callback.
			'simloc', // settings page.
			'sloc_general', // settings section.
			array(
				'label_for' => 'sloc_altitude',
			)
		);

		add_settings_section(
			'sloc_api',
			__( 'API Keys', 'simple-location' ),
			array( 'Loc_Config', 'sloc_api_settings' ),
			'sloc_api'
		);
	}

	/**
	 * Tries to display easy to understand strings for zoom levels.
	 *
	 * @return array $levels List of Zoom Levels with Names.
	 *
	 * @since 1.0.0
	 */
	public static function get_zoom_levels() {
		return array(
			'20' => __( 'Building', 'simple-location' ),
			'18' => __( 'Block', 'simple-location' ),
			'16' => __( 'Street', 'simple-location' ),
			'14' => __( 'Village', 'simple-location' ),
			'12' => __( 'Town', 'simple-location' ),
			'10' => __( 'Metropolitan Area', 'simple-location' ),
			'8'  => __( 'State', 'simple-location' ),
			'6'  => __( 'Large European Country', 'simple-location' ),
			'3'  => __( 'Largest Country', 'simple-location' ),
			'2'  => __( 'Subcontinent', 'simple-location' ),
		);
	}

	/**
	 * Preset Aspect Ratios
	 *
	 * @return array $aspects An array of aspect ratios with textual labels.
	 *
	 * @since 1.0.0
	 */
	public static function get_default_aspect_ratio() {
		// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Public API that predates the prefix rule; renaming it would break sites that use it. To be revisited with namespacing.
		/**
		 * Filters the aspect ratios offered for maps.
		 *
		 * @since 4.0.0
		 *
		 * @param string[] $ratios Labels keyed by ratio of width to height, such as '1.77777777778' for 16:9.
		 */
		return apply_filters(
			'default_sloc_aspect_ratios',
			array(
				'1.77777777778' => __( 'Widescreen', 'simple-location' ),
				'1'             => __( 'Square', 'simple-location' ),
				'1.333333333'   => __( 'Medium Format', 'simple-location' ),
				'3'             => __( 'Panorama', 'simple-location' ),
				'12'            => __( 'Circle-Vision 360', 'simple-location' ),
			)
		);
		// phpcs:enable
	}

	/**
	 * Echos a checkbox.
	 *
	 * @param array $args {
	 *  Arguments for a checkbox.
	 *  @type string $label_for   Label for Checkbox.
	 *  @type string $description Description shown below the checkbox. Optional.
	 * }
	 *
	 * @since 1.0.0
	 * @since 6.1.0 Shows the description, if any.
	 */
	public static function checkbox_callback( array $args ) {
		$name    = $args['label_for'];
		$checked = get_option( $name );
		printf( '<input name="%1$s" type="hidden" value="0" />', esc_attr( $name ) );
		printf( '<input name="%1$s" id="%1$s" type="checkbox" value="1" %2$s />', esc_attr( $name ), checked( 1, $checked, false ) );
		if ( ! empty( $args['description'] ) ) {
			printf( '<p class="description">%1$s</p>', esc_html( $args['description'] ) );
		}
	}

	/**
	 * Echos a number input.
	 *
	 * @param array $args {
	 *  Arguments for a numberic input.
	 *  @type string $label_for   Label for a Number.
	 *  @type string $description Description shown below the input. Optional.
	 * }
	 *
	 * @since 1.0.0
	 * @since 6.1.0 Shows the description, if any.
	 */
	public static function number_callback( array $args ) {
		$name = $args['label_for'];
		printf( '<input name="%1$s" type="number" min="0" step="1" size="4" class="small-text" value="%2$s" />', esc_attr( $name ), esc_attr( get_option( $name ) ) );
		if ( ! empty( $args['description'] ) ) {
			printf( '<p class="description">%1$s</p>', esc_html( $args['description'] ) );
		}
	}

	/**
	 * Echos a text input.
	 *
	 * @param array $args {
	 *  Arguments for a text input.
	 *  @type string $label_for Label for Text Input.
	 *  @type string $type Allows for text or url or other inputs.
	 *  @type string $description Optional. Help text shown below the input.
	 * }
	 *
	 * @since 1.0.0
	 * @since 6.0.0 Shows an optional description.
	 */
	public static function string_callback( array $args ) {
		$name = $args['label_for'];
		if ( ! isset( $args['type'] ) ) {
			$args['type'] = 'text';
		}
		$value = get_option( $name );
		if ( 'password' === $args['type'] ) {
			printf( '<input name="%1$s" id="%1$s" size="50" autocomplete="off" class="regular-text" type="password" autocomplete="off" data-lpignore="true" autofill="off" value="%2$s"/>', esc_attr( $name ), esc_attr( $value ) );
		} else {
			printf( '<input name="%1$s" id="%1$s" size="50" autocomplete="off" class="regular-text" type="%2$s" value="%3$s" />', esc_attr( $name ), esc_attr( $args['type'] ), esc_attr( $value ) );
		}
		if ( ! empty( $args['description'] ) ) {
			printf( '<p class="description">%s</p>', esc_html( $args['description'] ) );
		}
	}

	/**
	 * Echos a textarea.
	 *
	 * @param array $args {
	 *  Arguments for a textarea.
	 *  @type string $label_for Label for textarea.
	 * }
	 *
	 * @since 1.0.0
	 */
	public static function textarea_callback( array $args ) {
		$name = $args['label_for'];
		printf( '<textarea name="%1$s" class="regular-text">%2$s</textarea>', esc_attr( $name ), wp_kses_post( get_option( $name ) ) );
	}

	/**
	 * Echos a select box of providers.
	 *
	 * @param array $args {
	 *  Arguments for a checkbox.
	 *  @type string $label_for Label for Select Box.
	 *  @type string $description A description of what the selection is for.
	 *  @type array $providers An array of providers.
	 * }
	 *
	 * @since 1.0.0
	 */
	public static function provider_callback( $args ) {
		$name        = $args['label_for'];
		$description = $args['description'] ?? '';
		$text        = get_option( $name );
		$providers   = $args['providers'];
		ksort( $providers );
		$providers         = array_reverse( $providers );
		$providers['none'] = __( 'None', 'simple-location' );
		$providers         = array_reverse( $providers );

		if ( count( $providers ) > 1 ) {
			printf( '<select name="%1$s">', esc_attr( $name ) );
			foreach ( $providers as $key => $value ) {
				if ( is_array( $value ) ) {
					$name = $value['name'];
				} else {
					$name = $value;
				}
				echo wp_kses( sprintf( '<option value="%1$s" %2$s>%3$s</option>', $key, selected( $text, $key, false ), $name ), self::kses_option() );
			}
			echo '</select>';
			echo '<p class="description">' . esc_html( $description ) . '</p>';
			echo '<br /><br />';
		} else {
			printf( '<input name="%1$s" type="radio" id="%1$s" value="%2$s" checked /><span>%3$s</span>', esc_attr( $name ), esc_attr( key( $providers ) ), esc_html( reset( $providers ) ) );
		}
		if ( array_key_exists( $text, $providers ) && is_array( $providers[ $text ] ) ) {
			if ( array_key_exists( 'url', $providers[ $text ] ) ) {
				printf( '<p><a href="%1$s">%2$s</a> - %3$s</p>', esc_url( $providers[ $text ]['url'] ), esc_html( $providers[ $text ]['name'] ), esc_html( $providers[ $text ]['description'] ) );
			} else {
				printf( '<p>%1$s - %2$s</p>', esc_html( $providers[ $text ]['name'] ), esc_html( $providers[ $text ]['description'] ) );
			}
		}
	}

	/**
	 * See Geo_Base::geo_public().
	 *
	 * @since 1.0.0
	 */
	public static function geo_public() {
		return Geo_Base::geo_public();
	}

	/**
	 * Return list of map providers.
	 *
	 * @return array Array of providers.
	 * @since 1.0.0
	 */
	public static function map_providers() {
		$return = array();
		foreach ( static::$maps as $map ) {
			$return[ $map->get_slug() ] =
				array(
					'name'        => $map->get_name(),
					'url'         => $map->get_url(),
					'description' => $map->get_description(),
				);
		}
		return $return;
	}

	/**
	 * Return list of geo providers.
	 *
	 * @return array Array of providers.
	 * @since 1.0.0
	 */
	public static function geo_providers() {
		$return = array();
		foreach ( static::$geo as $g ) {
			$return[ $g->get_slug() ] =
				array(
					'name'        => $g->get_name(),
					'url'         => $g->get_url(),
					'description' => $g->get_description(),
				);
		}
		return $return;
	}

	/**
	 * Return list of elevation providers.
	 *
	 * @return array Array of providers.
	 * @since 1.0.0
	 */
	public static function elevation_providers() {
		$return = array();
		foreach ( static::$elevation as $g ) {
			$return[ $g->get_slug() ] =
				array(
					'name'        => $g->get_name(),
					'url'         => $g->get_url(),
					'description' => $g->get_description(),
				);
		}
		return $return;
	}

	/**
	 * Return list of venue providers.
	 *
	 * @return array Array of providers.
	 * @since 1.0.0
	 */
	public static function venue_providers() {
		$return = array();
		foreach ( static::$venue as $g ) {
			$return[ $g->get_slug() ] =
				array(
					'name'        => $g->get_name(),
					'url'         => $g->get_url(),
					'description' => $g->get_description(),
				);
		}
		return $return;
	}

	/**
	 * Return list of geolocation providers.
	 *
	 * @return array Array of providers.
	 * @since 1.0.0
	 */
	public static function geolocation_providers() {
		$return = array(
			'HTML5' => __( 'Ask your Web Browser for Your Location(requires HTTPS)', 'simple-location' ),
		);
		foreach ( static::$location as $location ) {
			$return[ $location->get_slug() ] = $location->get_name();
		}

		return $return;
	}

	/**
	 * Return list of weather providers.
	 *
	 * @param boolean $station Does this provider support stations.
	 * @return array Array of providers.
	 * @since 1.0.0
	 */
	public static function weather_providers( $station = false ) {
		$return = array();
		foreach ( static::$weather as $weather ) {
			if ( ! $station ) {
				$return[ $weather->get_slug() ] = array(
					'name'        => $weather->get_name(),
					'url'         => $weather->get_url(),
					'description' => $weather->get_description(),
				);
			} elseif ( $weather->is_station() ) {
				$return[ $weather->get_slug() ] = array(
					'name'        => $weather->get_name(),
					'url'         => $weather->get_url(),
					'description' => $weather->get_description(),
				);
			}
		}

		return $return;
	}

	/**
	 * KSES Option Filter
	 *
	 * @return array Option Filter for KSES
	 */
	public static function kses_option() {
		return array(
			'option' => array(
				'value'    => array(),
				'selected' => array(),
			),
		);
	}

	/**
	 * Echo measurement unit choices.
	 *
	 * @param array $args Not currently used.
	 * @since 1.0.0
	 */
	public static function measure_callback( array $args ) {
		$text = get_option( 'sloc_measurements' );
		echo '<select name="sloc_measurements">';
		echo wp_kses( sprintf( '<option value="si" %1$s >%2$s</option>', selected( $text, 'si', false ), __( 'International(SI)', 'simple-location' ) ), self::kses_option() );
		echo wp_kses( sprintf( '<option value="imperial" %1$s >%2$s</option>', selected( $text, 'imperial', false ), __( 'Imperial', 'simple-location' ) ), self::kses_option() );
		echo '</select><br /><br />';
	}

	/**
	 * Echo list of countries.
	 *
	 * @param array $args {
	 *  Arguments for the country list.
	 *  @type string $label_for Label for Select Box.
	 * }
	 * @since 1.0.0
	 */
	public static function country_callback( array $args ) {
		$name = $args['label_for'];

		$file    = trailingslashit( plugin_dir_path( __DIR__ ) ) . 'data/iso_3166-1.json';
		$codes   = json_decode( sloc_get_contents( $file ), true );
		$codes   = $codes['3166-1'];
		$country = get_option( $name );

		printf( '<select name="%1$s" id="%1$s">', esc_attr( $name ) );
		foreach ( $codes as $code ) {
			echo wp_kses( sprintf( '<option value="%1$s" %2$s>%3$s</option>', esc_attr( $code['alpha_2'] ), selected( $country, $code['alpha_2'], false ), esc_html( $code['flag'] . ' ' . $code['name'] ) ), self::kses_option() );
		}
		echo '</select>';
	}

	/**
	 * Echo list of styles.
	 *
	 * @param array $args {
	 *  Arguments for the style list.
	 *  @type string $label_for Label for Select Box.
	 *  @type object $provider Provider object.
	 * }
	 * @since 1.0.0
	 * @since 6.1.0 The first choice, empty, uses the Map Style setting.
	 */
	public static function style_callback( array $args ) {
		$name     = $args['label_for'];
		$provider = $args['provider'];
		$styles   = $provider->get_styles();
		if ( is_wp_error( $styles ) ) {
			echo esc_html( $styles->get_error_message() );
			return;
		}
		$text = get_option( $name );
		// An empty style uses the Map Style setting.
		$styles = array( '' => __( 'Use the Map Style setting', 'simple-location' ) ) + $styles;
		self::select_callback( $name, $text, $styles );
	}

	/**
	 * Echo the default visibility select box.
	 *
	 * The option is stored as a number: 0 for private, 1 for public, 2 for protected.
	 *
	 * @since 6.0.0
	 *
	 * @param array $args {
	 *  Arguments for the select box.
	 *  @type string $label_for Option name.
	 * }
	 */
	public static function visibility_callback( array $args ) {
		$name   = $args['label_for'];
		$labels = self::geo_public();
		$values = array(
			0 => $labels['private'],
			1 => $labels['public'],
			2 => $labels['protected'],
		);
		self::select_callback( $name, Geo_Data::sanitize_default_visibility( get_option( $name ) ), $values );
	}

	/**
	 * Echo list of values.
	 *
	 * @param array $args {
	 *  Arguments for the value list.
	 *  @type string $label_for Label for Select Box.
	 *  @type array $list List of values.
	 *  @type string $description Optional. Description shown under the list.
	 * }
	 * @since 1.0.0
	 * @since 6.1.0 Shows a description.
	 */
	public static function values_callback( array $args ) {
		$name = $args['label_for'];
		$list = $args['list'];
		if ( is_wp_error( $list ) ) {
			echo esc_html( $list->get_error_message() );
			return;
		}
		$text = get_option( $name );
		self::select_callback( $name, $text, $list );
		if ( ! empty( $args['description'] ) ) {
			printf( '<p class="description">%s</p>', esc_html( $args['description'] ) );
		}
	}

	/**
	 * Echo a select list.
	 *
	 * @param string $name Name of Select.
	 * @param string $text Option to be selected.
	 * @param array  $values Possible values and label of the options.
	 * @since 1.0.0
	 */
	public static function select_callback( $name, $text, $values ) {
		echo '<select name="' . esc_attr( $name ) . '">';
		foreach ( $values as $key => $value ) {
			echo wp_kses( sprintf( '<option value="%1$s" %2$s>%3$s</option>', $key, selected( $text, $key, false ), esc_html( $value ) ), self::kses_option() );
		}
		echo '</select><br /><br />';
	}

	/**
	 * General settings header.
	 *
	 * @since 1.0.0
	 */
	public static function sloc_general_settings() {
	}

	/**
	 * Provider settings header.
	 *
	 * @since 1.0.0
	 */
	public static function sloc_provider_settings() {
		?>
		<h4><?php esc_html_e( 'Simple Location Depends on Third Party Services', 'simple-location' ); ?></h4>
		<p><?php esc_html_e( 'Many of these services require you to sign up for an account and provide an API key below. Many have free and paid tiers. For this reason, the plugin offers multiple providers. At this moment, Nominatim, and the US National Weather Service can be used without API keys and there is no map service that does not require an API key. Geonames requires an account, but is otherwise free to use. If you are uncertain of which to try, start with the defaults.', 'simple-location' ); ?></p>

		<?php
	}

	/**
	 * Map settings header.
	 *
	 * @since 1.0.0
	 */
	public static function sloc_map_settings() {
		esc_html_e( 'These settings dictate the display of maps', 'simple-location' );
	}

	/**
	 * API settings header.
	 *
	 * @since 1.0.0
	 * @since 6.1.0 Describes the groups.
	 */
	public static function sloc_api_settings() {
		esc_html_e( 'In order for a specific service to work, you must add their API key below. Each service has its own section: the ones in use are open and listed first, and the others can be opened to set them up ahead of time.', 'simple-location' );
	}

	/**
	 * Returns whether this request shows or saves the API settings.
	 *
	 * @since 6.1.0
	 *
	 * @return bool Whether it is the API Keys tab, or its form being saved.
	 */
	public static function is_api_settings_request() {
		global $pagenow;
		// phpcs:disable WordPress.Security.NonceVerification -- Only decides which settings to load; options.php checks the nonce when saving.
		if ( 'options.php' === $pagenow ) {
			return isset( $_POST['option_page'] ) && 'sloc_api' === sanitize_key( wp_unslash( $_POST['option_page'] ) );
		}
		return isset( $_GET['page'], $_GET['tab'] ) && 'simloc' === sanitize_key( wp_unslash( $_GET['page'] ) ) && 'api' === sanitize_key( wp_unslash( $_GET['tab'] ) );
		// phpcs:enable WordPress.Security.NonceVerification
	}

	/**
	 * Loads every provider's settings on the API Keys tab, not only the providers in use, so each can be set up.
	 *
	 * Elsewhere, only the providers in use load their settings. The others are loaded only for the API Keys tab and
	 * its saving: on other tabs, their settings would be saved empty, because those tabs don't show them. Loading a
	 * provider in use again changes nothing.
	 *
	 * @since 6.1.0
	 */
	public static function load_api_settings() {
		if ( ! self::is_api_settings_request() ) {
			return;
		}
		$classes = array();
		foreach ( self::all_providers() as $provider ) {
			$classes[ get_class( $provider ) ] = true;
		}
		foreach ( array_keys( $classes ) as $class ) {
			foreach ( array( 'init', 'admin_init' ) as $method ) {
				if ( method_exists( $class, $method ) ) {
					call_user_func( array( $class, $method ) );
				}
			}
		}
	}

	/**
	 * Returns every registered provider that can have settings: map, geo, weather, elevation and venue.
	 *
	 * @since 6.1.0
	 *
	 * @return Sloc_Provider[] Providers.
	 */
	protected static function all_providers() {
		return array_merge( array_values( static::$maps ), array_values( static::$geo ), array_values( static::$weather ), array_values( static::$elevation ), array_values( static::$venue ) );
	}

	/**
	 * Echoes the API settings, with each service's settings in a section that opens and closes.
	 *
	 * Services in use are open and listed first, then the others, by name. Each ends with a Test button for each
	 * feature its settings serve; see Sloc_Provider_Test.
	 *
	 * @since 6.1.0
	 * @since 6.6.0 Test buttons.
	 */
	public static function api_settings_sections() {
		global $wp_settings_fields;
		echo '<h2>' . esc_html__( 'API Keys', 'simple-location' ) . '</h2>';
		echo '<p>';
		self::sloc_api_settings();
		echo '</p>';

		$groups = array();
		$fields = $wp_settings_fields['sloc_api']['sloc_api'] ?? array();
		foreach ( (array) $fields as $id => $field ) {
			$option = $field['args']['label_for'] ?? $id;
			$groups[ Sloc_Provider::api_group( $option ) ][ $id ] = $field;
		}

		$sections = array();
		foreach ( $groups as $group => $group_fields ) {
			$sections[] = array(
				'name'   => self::api_group_name( $group ),
				'in_use' => self::api_group_in_use( $group ),
				'fields' => $group_fields,
				'group'  => $group,
			);
		}
		usort(
			$sections,
			fn( $a, $b ) => array( ! $a['in_use'], strtolower( $a['name'] ) ) <=> array( ! $b['in_use'], strtolower( $b['name'] ) )
		);

		foreach ( $sections as $section ) {
			printf(
				'<details class="sloc-api-group" id="sloc-api-%1$s"%2$s><summary>%3$s%4$s</summary><table class="form-table" role="presentation">',
				esc_attr( $section['group'] ),
				$section['in_use'] ? ' open' : '',
				esc_html( $section['name'] ),
				$section['in_use'] ? ' <span class="sloc-api-in-use">' . esc_html__( 'In use', 'simple-location' ) . '</span>' : ''
			);
			foreach ( $section['fields'] as $field ) {
				echo empty( $field['args']['class'] ) ? '<tr>' : '<tr class="' . esc_attr( $field['args']['class'] ) . '">';
				if ( empty( $field['args']['label_for'] ) ) {
					echo '<th scope="row">' . wp_kses_post( $field['title'] ) . '</th>';
				} else {
					echo '<th scope="row"><label for="' . esc_attr( $field['args']['label_for'] ) . '">' . wp_kses_post( $field['title'] ) . '</label></th>';
				}
				echo '<td>';
				call_user_func( $field['callback'], $field['args'] );
				echo '</td></tr>';
			}
			Sloc_Provider_Test::render_row( Sloc_Provider_Test::tests_for_group( $section['group'], self::all_providers() ) );
			echo '</table></details>';
		}
	}

	/**
	 * Returns the name of a service on the API settings page.
	 *
	 * @since 6.1.0
	 *
	 * @param string $group Group, such as 'google'.
	 * @return string The name its settings were added with, or a provider's name, or the group.
	 */
	protected static function api_group_name( $group ) {
		if ( isset( Sloc_Provider::$api_names[ $group ] ) ) {
			return Sloc_Provider::$api_names[ $group ];
		}
		foreach ( self::all_providers() as $provider ) {
			if ( $provider->get_slug() === $group ) {
				return wp_strip_all_tags( $provider->get_name() );
			}
		}
		return ucfirst( $group );
	}

	/**
	 * Returns whether a service on the API settings page is used by a provider the site uses.
	 *
	 * @since 6.1.0
	 *
	 * @param string $group Group, such as 'google'.
	 * @return bool Whether a provider in use has a slug that starts with the group, such as 'google'.
	 */
	protected static function api_group_in_use( $group ) {
		foreach ( self::all_providers() as $provider ) {
			if ( '' !== $group && 0 === strpos( (string) $provider->get_slug(), $group ) && $provider->is_active() ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Returns a registered provider, either the one asked for or the site's chosen one.
	 *
	 * Asking for a provider that isn't registered returns null and leaves the site's setting alone.
	 * If the site's chosen provider is no longer registered, the setting is cleared.
	 *
	 * @since 6.0.0
	 *
	 * @param array       $providers Registered providers of one type, keyed by slug.
	 * @param string      $option    Option holding the site's chosen provider.
	 * @param string|null $provider  Slug of the provider to return. Optional; defaults to the site's choice.
	 * @return Sloc_Provider|null The provider, or null.
	 */
	protected static function get_provider( $providers, $option, $provider = null ) {
		if ( $provider ) {
			if ( is_string( $provider ) && isset( $providers[ $provider ] ) ) {
				return $providers[ $provider ];
			}
			return null;
		}
		$provider = get_option( $option );
		if ( is_string( $provider ) && isset( $providers[ $provider ] ) ) {
			return $providers[ $provider ];
		}
		delete_option( $option );
		return null;
	}

	/**
	 * Returns the current map provider.
	 *
	 * @param string $provider Name of Provider to Be Returned. Optional.
	 * @return Map_Provider $return Map Provider.
	 *
	 * @since 1.0.0
	 * @since 6.0.0 Takes an optional provider name, like the other provider getters.
	 */
	public static function map_provider( $provider = null ) {
		return self::get_provider( static::$maps, 'sloc_map_provider', $provider );
	}

	/**
	 * Returns the current reverse geo provider.
	 *
	 * @param string $provider Name of Provider to Be Returned. Optional.
	 * @return Geo_Provider $return Geo Provider.
	 *
	 * @since 1.0.0
	 */
	public static function geo_provider( $provider = null ) {
		return self::get_provider( static::$geo, 'sloc_geo_provider', $provider );
	}

	/**
	 * Returns the current Geolocation provider.
	 *
	 * @param string $provider Name of Provider to Be Returned. Optional.
	 * @return Geolocation_Provider $return Geolocation Provider.
	 *
	 * @since 1.0.0
	 */
	public static function geolocation_provider( $provider = null ) {
		// The browser (HTML5) provider has no server-side object.
		if ( 'HTML5' === ( $provider ? $provider : get_option( 'sloc_geolocation_provider' ) ) ) {
			return null;
		}
		return self::get_provider( static::$location, 'sloc_geolocation_provider', $provider );
	}

	/**
	 * Returns the current weather provider.
	 *
	 * @param string $provider Name of Provider to Be Returned. Optional.
	 * @return Weather_Provider $return Weather Provider.
	 *
	 * @since 1.0.0
	 */
	public static function weather_provider( $provider = null ) {
		return self::get_provider( static::$weather, 'sloc_weather_provider', $provider );
	}

	/**
	 * Returns the current elevation provider.
	 *
	 * @param string $provider Name of Provider to Be Returned. Optional.
	 * @return Elevation_Provider $return Elevation Provider.
	 *
	 * @since 5.0.0
	 */
	public static function elevation_provider( $provider = null ) {
		return self::get_provider( static::$elevation, 'sloc_elevation_provider', $provider );
	}

	/**
	 * Returns the current venue provider.
	 *
	 * @param string $provider Name of Provider to Be Returned. Optional.
	 * @return Venue_Provider $return Venue Provider.
	 *
	 * @since 5.0.0
	 */
	public static function venue_provider( $provider = null ) {
		return self::get_provider( static::$venue, 'sloc_venue_provider', $provider );
	}
}
