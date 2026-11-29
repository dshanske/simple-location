<?php
/**
 * Location Sidebar Metabox.
 *
 * @package Simple_Location
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Loaded with load_template() inside a function, so these variables are local.

$screen = get_current_screen();
if ( 'comment' === $screen->id ) {
	$geodata   = get_comment_geodata( get_comment_ID() );
	$sloc_type = '';
} else {
	$sloc_type = get_post_type();
	$geodata   = get_post_geodata();
	if ( 'venue' === $sloc_type ) {
		$geodata['venue_radius']    = get_post_meta( get_the_ID(), 'venue_radius', true );
		$geodata['venue_url']       = get_post_meta( get_the_ID(), 'venue_url', true );
		$geodata['venue_alternate'] = Post_Venue::sanitize_alternate( get_post_meta( get_the_ID(), 'venue_alternate', true ) );
		$geodata['post_visibility'] = Post_Venue::get_post_visibility( get_the_ID() );
		$geodata['suggested_type']  = Post_Venue::suggested_type( get_the_ID() );
		$geodata['venue_exclude']   = Post_Venue::is_excluded( get_the_ID() );
	} else {
		$geodata['venue_id'] = get_post_meta( get_the_ID(), 'venue_id', true );
	}
}


$location = wp_get_object_terms( get_the_ID(), 'location', array( 'fields' => 'ids' ) );
$location = count( $location ) >= 1 ? $location[0] : '';
if ( is_array( $geodata ) && array_key_exists( 'venue_id', $geodata ) && $geodata['venue_id'] ) {
	$display_name = get_the_title( $geodata['venue_id'] );
} else {
	$display_name = $geodata['address'] ?? '';
}

// Without a stored visibility, use the site default, as private, public or protected rather than the option's number.
$public     = $geodata['visibility'] ?? Geo_Data::get_default_visibility();
$choices    = Geo_Base::geo_public();
$map_return = '';
if ( 'attachment' === $sloc_type ) {
	$choices = Geo_Base::visibility_choices( get_the_ID() );
	// An attachment without a visibility of its own inherits one.
	if ( '' === get_post_meta( get_the_ID(), 'geo_public', true ) ) {
		$public = 'inherit';
	}
}
if ( isset( $geodata['latitude'] ) && isset( $geodata['longitude'] ) ) {
	$map_provider = Loc_Config::map_provider();
	$map_args     = array(
		'latitude'  => $geodata['latitude'] ?? '',
		'longitude' => $geodata['longitude'] ?? '',
		'height'    => 200,
		'width'     => 200,
		'map_zoom'  => $geodata['map_zoom'] ?? '',
		'map_style' => $geodata['map_style'] ?? '',
	);
	if ( $map_provider ) {
		$map_provider->set( array_filter( $map_args ) );
		$map_return = $map_provider->get_the_map();
	}
}

?>

<div class="location-section location-section-main">
	<?php wp_nonce_field( 'location_metabox', 'location_metabox_nonce' ); ?>
	<button class="dashicons-before dashicons-location-alt location-ajax" id="location-title" title="<?php esc_html_e( 'Location', 'simple-location' ); ?>"> <?php esc_html_e( 'Location:', 'simple-location' ); ?></button>
	<span id="location-label"><?php echo esc_html( '' !== (string) $display_name ? $display_name : __( 'None', 'simple-location' ) ); ?></span>
	<a href="#location" class="edit-location hide-if-no-js" role="button"><span aria-hidden="true">Edit</a><span class="screen-reader-text">Location</span>
	<div id="location-fields" class="field-row hide-if-js">
		<label for="address"><?php esc_html_e( 'Textual Description:', 'simple-location' ); ?></label>
		<input type="text" name="address" id="address" value="<?php echo esc_html( $geodata['address'] ?? '' ); ?>" class="widefat" data-role="none" />

	<label for="location"><?php esc_html_e( 'Location:', 'simple-location' ); ?></label>
	<?php
	wp_dropdown_categories(
		array(
			'taxonomy'         => 'location',
			'class'            => 'widefat',
			'hide_empty'       => 0,
			'name'             => 'tax_input[location][]',
			'id'               => 'location_dropdown',
			'selected'         => $location,
			'orderby'          => 'name',
			'hierarchical'     => 1,
			'show_option_none' => __( 'No Location', 'simple-location' ),

		)
	);
	?>

	<?php if ( 'venue' === $sloc_type ) { ?>
		<label for="venue_radius" class="quarter">
			<?php esc_html_e( 'Radius Around Venue:', 'simple-location' ); ?>
			<input class="widefat" type="number" name="venue_radius" id="venue_radius" step="1" min="1" value="<?php echo esc_attr( $geodata['venue_radius'] ?? '' ); ?>" />
		</label>
		<label for="venue_url" class="quarter">
			<?php esc_html_e( 'Website:', 'simple-location' ); ?>
			<input class="widefat" type="url" name="venue_url" id="venue_url" value="<?php echo esc_attr( $geodata['venue_url'] ?? '' ); ?>" />
		</label>
		<label for="venue_alternate">
			<?php esc_html_e( 'Other Pages:', 'simple-location' ); ?>
			<textarea class="widefat" name="venue_alternate" id="venue_alternate" rows="3"><?php echo esc_textarea( implode( "\n", $geodata['venue_alternate'] ?? array() ) ); ?></textarea>
		</label>
		<p class="description"><?php esc_html_e( 'Pages about this venue on other sites, such as OpenStreetMap, Google Maps or Wikipedia, one per line. They are shown on the venue page when its location is public.', 'simple-location' ); ?></p>
		<label for="venue_post_visibility">
			<?php esc_html_e( 'Visibility of Posts Here:', 'simple-location' ); ?>
			<select name="venue_post_visibility" id="venue_post_visibility" class="widefat">
				<option value="" <?php selected( $geodata['post_visibility'] ?? '', '' ); ?>><?php esc_html_e( 'No default', 'simple-location' ); ?></option>
				<?php foreach ( Geo_Base::geo_public() as $sloc_value => $sloc_label ) : ?>
					<option value="<?php echo esc_attr( $sloc_value ); ?>" <?php selected( $geodata['post_visibility'] ?? '', $sloc_value ); ?>><?php echo esc_html( $sloc_label ); ?></option>
				<?php endforeach; ?>
			</select>
		</label>
		<p class="description"><?php esc_html_e( 'The location visibility given to posts made here, such as Private at home. You can still change it on each post.', 'simple-location' ); ?></p>
		<label for="venue_exclude">
			<input type="hidden" name="venue_exclude" value="0" />
			<input type="checkbox" name="venue_exclude" id="venue_exclude" value="1" <?php checked( $geodata['venue_exclude'] ); ?> aria-describedby="venue-exclude-description" />
			<?php esc_html_e( 'Leave out of venue lists and check-in matching', 'simple-location' ); ?>
		</label>
		<p class="description" id="venue-exclude-description"><?php esc_html_e( 'Find Venues and Micropub clients won\'t list this venue, and check-ins won\'t be matched to it by name, link or identifier. Posts can still be given it from the Venue list, a link to its page, or its location.', 'simple-location' ); ?></p>
		<?php Sloc_Venue_Status::fields( get_the_ID() ); ?>
		<?php if ( ! empty( $geodata['suggested_type'] ) ) : ?>
			<label for="venue_type_suggestion">
				<input type="checkbox" name="venue_type_suggestion" id="venue_type_suggestion" value="1" />
				<?php
				printf(
					/* translators: %s: Venue type, such as Food. */
					esc_html( $geodata['suggested_type']['term_id'] ? __( 'Add the type %s', 'simple-location' ) : __( 'Add the new type %s', 'simple-location' ) ),
					esc_html( $geodata['suggested_type']['name'] )
				);
				?>
			</label>
		<?php endif; ?>

	<?php } else { ?>
		<label for="venue_id" class="quarter">
			<?php esc_html_e( 'Venue:', 'simple-location' ); ?>
		<!-- 	 <input class="widefat" type="number" name="venue_id" id="venue_id" step="1" min="1" value="<?php echo esc_attr( $geodata['venue_id'] ?? '' ); ?>" /> -->
			<?php
			$venue_args = array(
				'name'              => 'venue_id',
				'id'                => 'venue_id',
				'show_option_none'  => __( 'No Venue', 'simple-location' ),
				'option_none_value' => '',
				'hierarchical'      => true,
				'post_type'         => 'venue',
				'selected'          => $geodata['venue_id'] ?? '',
			);
			if ( $location ) {
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Venues are listed by location.
				$venue_args['tax_query'] = array(
					array(
						'taxonomy' => 'location',
						'terms'    => $location,
					),
				);
			}
				wp_dropdown_pages( $venue_args ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Core escapes the list.
			?>

		</label>
		<p class="field-row sloc-find-venues">
			<button type="button" class="button find-venues-button" aria-controls="sloc-places"><?php esc_html_e( 'Find Venues', 'simple-location' ); ?></button>
			<span class="description"><?php esc_html_e( 'Venues near the latitude and longitude, on this site and from your venue providers.', 'simple-location' ); ?></span>
		</p>
		<div id="sloc-places" class="sloc-places" aria-live="polite" hidden></div>
	<?php } ?>


		<p class="field-row">
			<label for="plus_code"><?php esc_html_e( 'Plus Code:', 'simple-location' ); ?></label>
			<input type="text" name="plus_code" id="plus_code" class="widefat" value="" autocomplete="off" aria-describedby="plus-code-description" />
			<span id="plus-code-description" class="description"><?php esc_html_e( 'Optional. A Plus Code, such as 87F6XR2P+WH, or a short one with the town after it, such as XR2P+WH Philadelphia. Lookup replaces the location with it.', 'simple-location' ); ?></span>
		</p>

		<label for="latitude" class="quarter">
			<?php esc_html_e( 'Latitude:', 'simple-location' ); ?>
			<input type="text" name="latitude" id="latitude" class="widefat" value="<?php echo esc_html( $geodata['latitude'] ?? '' ); ?>" />
			</label>

		<label for="longitude" class="quarter">
		<?php esc_html_e( 'Longitude:', 'simple-location' ); ?>

		<input type="text" name="longitude" id="longitude" class="widefat" value="<?php echo esc_attr( $geodata['longitude'] ?? '' ); ?>" />
		</label>

		<label for="altitude" class="quarter">
			<?php esc_html_e( 'Altitude:', 'simple-location' ); ?>
			<input class="widefat" type="number" name="altitude" id="altitude" step="0.01" value="<?php echo esc_attr( sloc_round_value( $geodata['altitude'] ?? '', 2 ) ); ?>" />
		</label>

		<p class="field-row">
			<label for="location_icon">
				<?php esc_html_e( 'Icon:', 'simple-location' ); ?>
			</label>
			<select name="location_icon" id="location_icon">
				<?php Geo_Data::icon_select( $geodata['icon'] ?? '', true ); ?>" />
			</select>
		</p>

		<label for="map_zoom"><?php esc_html_e( 'Map Zoom:', 'simple-location' ); ?></label>
		<input type="number" name="map_zoom" id="map_zoom" class="widefat" max="20" min="1" value="<?php echo esc_attr( $geodata['map_zoom'] ?? '' ); ?>" />

		<label for="map_style"><?php esc_html_e( 'Map Style:', 'simple-location' ); ?></label>
		<select name="map_style" id="map_style" class="widefat">
			<?php
			$sloc_families = Map_Provider::get_style_family_names();
			$sloc_style    = Map_Provider::sanitize_map_style( $geodata['map_style'] ?? '' );
			printf(
				'<option value="" %1$s>%2$s</option>',
				selected( $sloc_style, '', false ),
				/* translators: %s: The Map Style setting's style family, such as Standard. */
				esc_html( sprintf( __( 'Default (%s)', 'simple-location' ), $sloc_families[ Map_Provider::sanitize_style_family( get_option( 'sloc_map_style', 'standard' ) ) ] ) )
			);
			foreach ( $sloc_families as $sloc_family => $sloc_name ) {
				printf( '<option value="%1$s" %2$s>%3$s</option>', esc_attr( $sloc_family ), selected( $sloc_style, $sloc_family, false ), esc_html( $sloc_name ) );
			}
			?>
		</select>

	<span id="hide-map"><?php echo wp_kses_post( $map_return ); ?></span>
		<input type="hidden" name="accuracy" id="accuracy" step="0.01" value="<?php echo esc_attr( sloc_round_value( $geodata['accuracy'] ?? '', 2 ) ); ?>" />
		<input type="hidden" name="heading" id="heading" step="0.1" value="<?php echo esc_attr( sloc_round_value( $geodata['heading'] ?? '', 2 ) ); ?>" />
		<input type="hidden" name="speed" id="speed" value="<?php echo esc_attr( $geodata['speed'] ?? '' ); ?>" />

		<p>
			<a href="#location" class="lookup-location hide-if-no-js button button-primary"><?php esc_html_e( 'Lookup', 'simple-location' ); ?></a>
			<a href="#location" class="clear-location-button button-cancel"><?php esc_html_e( 'Clear', 'simple-location' ); ?></a>
			<a href="#location" class="hide-location hide-if-no-js button-secondary"><?php esc_html_e( 'Minimize', 'simple-location' ); ?></a>

		</p>
	</div><!-- #location-fields -->
</div><!-- .location-section -->

<div class="location-section location-section-visibility">
	<span class="dashicons-before dashicons-hidden" id="location-visibility-title" title="<?php esc_html_e( 'Visibility', 'simple-location' ); ?>"> <?php esc_html_e( 'Visibility:', 'simple-location' ); ?></span>
	<span id="location-visibility-label"><?php echo esc_html( $choices[ $public ] ); ?></span>
	<a href="#location-visibility" class="edit-location-visibility hide-if-no-js" role="button"><span aria-hidden="true">Edit</a><span class="screen-reader-text">Location Visibility</span>

	<div id="location-visibility-select" class="hide-if-js">
		<input type="hidden" name="hidden_location_visibility" id="hidden_location_visibility" value="<?php echo esc_attr( $public ); ?>" />
		<select name="geo_public" id="location-visibility" width="90%"><?php echo Geo_Base::geo_public_select( $public, false, $choices ); // phpcs:ignore ?></select>
		<a href="#location-visibility" class="save-location-visibility hide-if-no-js button">OK</a>
		<a href="#location-visibility" class="cancel-location-visibility hide-if-no-js button-cancel">Cancel</a>
	</div><!-- #location-visibility-select -->
</div><!-- .location-section -->
<?php
