
## class-elevation-provider.php

- [`sloc_elevation_provider_defaults`](sloc_elevation_provider_defaults) Filters the default arguments of elevation providers.

## class-geo-base.php

- [`simple_location_sidebox`](simple_location_sidebox) Fires after the location metabox is shown, so other plugins can add to it.
- [`sloc_post_types`](sloc_post_types) Filters the post types that get the location metabox and admin column.

## class-geo-data.php

- [`simple_location_display_defaults`](simple_location_display_defaults) Filters the default arguments for displaying a location.
- [`sloc_content_location`](sloc_content_location) Filters whether to add the location and map to the current post's content.
- [`sloc_geo_taxonomies`](sloc_geo_taxonomies) Filters the taxonomies whose terms get geo meta registered.
- [`sloc_show_hidden_location`](sloc_show_hidden_location) Filters whether a hidden location is shown to the current user.

## class-geo-provider-traccar-geocoder.php

- [`sloc_traccar_geocoder_usable`](sloc_traccar_geocoder_usable) Filters whether a Traccar Geocoder server's answer is used, or the next server asked.

## class-geo-provider.php

- [`location_display_name`](location_display_name) This filter is documented in includes/class-geo-provider.php
- [`sloc_display_region_codes`](sloc_display_region_codes) Filters the regions whose code is shown after a locality of the same name.
- [`sloc_geo_provider_defaults`](sloc_geo_provider_defaults) This filter is documented in includes/class-geo-provider.php

## class-loc-config.php

- [`default_sloc_aspect_ratios`](default_sloc_aspect_ratios) Filters the aspect ratios offered for maps.

## class-location-provider.php

- [`sloc_location_provider_defaults`](sloc_location_provider_defaults) Filters the default arguments of location providers.

## class-map-provider-staticmap.php

- [`sloc_staticmap_max_size`](sloc_staticmap_max_size) Filters the largest map size requested from the custom static map server.

## class-map-provider.php

- [`sloc_archive_marker_title`](sloc_archive_marker_title) Filters the label of an archive map marker, shown when hovering over it and read by screen readers.
- [`sloc_map_alt`](sloc_map_alt) Filters the alternative text of a static map image.
- [`sloc_map_language`](sloc_map_language) Filters the language of map labels, for map providers that can translate them.

## class-post-venue.php

- [`pre_at_venue`](pre_at_venue) Short-circuits the checking for a venue if it is not stored as normal.
- [`pre_nearby_venue`](pre_nearby_venue) Short-circuits the checking for a venue if it is not stored as normal.
- [`sloc_find_venue`](sloc_find_venue) Filters the venue a check-in is at.
- [`sloc_places`](sloc_places) Filters the places near a location.
- [`sloc_places_within`](sloc_places_within) Filters the places inside a venue.
- [`sloc_venue_alternate_hosts`](sloc_venue_alternate_hosts) Filters the hosts of sites with pages about places.
- [`sloc_venue_links`](sloc_venue_links) Filters the links shown for a venue.
- [`sloc_venue_storage`](sloc_venue_storage) Filters what may be kept of a check-in's venue.
- [`sloc_venue_type`](sloc_venue_type) Filters the venue type given to a new venue.

## class-rest-geo.php

- [~~`sloc_local_api_protected`~~](sloc_local_api_protected) **DEPRECATED** Use `sloc_local_api_public` instead
- [`sloc_local_api_public`](sloc_local_api_public) Filters whether the local airport and timezone lookup endpoints are open to everyone.

## class-sloc-address-finisher.php

- [`sloc_country_codes`](sloc_country_codes) Filters the country codes used instead of others.
- [`sloc_country_for_location`](sloc_country_for_location) Filters the country of a location.

## class-sloc-address-format.php

- [`sloc_address_format_file`](sloc_address_format_file) Filters the path of the address format table.
- [`sloc_address_language`](sloc_address_language) Filters the language country and region names are shown in.
- [`sloc_address_names_dir`](sloc_address_names_dir) This filter is documented in includes/class-sloc-address-format.php
- [`sloc_locality_name`](sloc_locality_name) Filters the name in a language of a locality whose name isn't written in Latin letters.
- [`sloc_region_names_file`](sloc_region_names_file) Filters the path of the region names built from Wikidata.

## class-sloc-geojson.php

- [`sloc_geojson`](sloc_geojson) Filters the GeoJSON FeatureCollection of a feed.
- [`sloc_geojson_feature`](sloc_geojson_feature) Filters a post's GeoJSON feature. Return null to leave the post out.

## class-sloc-map-cache.php

- [`sloc_map_cache_directory`](sloc_map_cache_directory) Filters where stored map images are kept.
- [`sloc_map_cache_max_age`](sloc_map_cache_max_age) Filters how many days a stored map image is used before it is fetched again from the provider.

## class-sloc-offline-geo.php

- [`sloc_offline_geo_dir`](sloc_offline_geo_dir) Filters the directory of the offline geographic data: the country and timezone grids, places and regions.

## class-sloc-provider-chain.php

- [`sloc_provider_chain`](sloc_provider_chain) Filters the providers a lookup tries, in order.

## class-sloc-provider-errors.php

- [`sloc_provider_error`](sloc_provider_error) Fires when a provider starts failing with an error an administrator can fix.
- [`sloc_provider_error_actionable`](sloc_provider_error_actionable) Filters whether a provider error is recorded for administrators to fix.
- [`sloc_provider_error_message`](sloc_provider_error_message) Filters the one-line message about a provider error, or the provider's recovery.
- [`sloc_provider_error_resolved`](sloc_provider_error_resolved) Fires when a provider with a recorded error answers again.

## class-venue-provider-google.php

- [`sloc_google_venue_fields`](sloc_google_venue_fields) Filters the place fields asked of Google. Fields beyond Nearby Search Pro, such as websiteUri, cost more.

## class-venue-provider-here.php

- [`sloc_venue_cache_time`](sloc_venue_cache_time) Filters how long a venue provider's search results are cached, in seconds.

## class-venue-provider.php

- [`sloc_venue_category`](sloc_venue_category) Filters the shared category and location icon a provider's venue is given.
- [`sloc_venue_include_closed`](sloc_venue_include_closed) Filters whether a venue search includes places that have since closed, for providers that know them.
- [`sloc_venue_provider_defaults`](sloc_venue_provider_defaults) Filters the default arguments of venue providers.

## class-weather-data.php

- [`sloc_weather_text`](sloc_weather_text) Filters the weather of an object as plain text.

## class-weather-provider.php

- [`sloc_condition_from_sunlight`](sloc_condition_from_sunlight) Filters the condition estimated from the sunlight measured.
- [`sloc_weather_credit`](sloc_weather_credit) Filters the credit shown with a weather provider's weather.
- [`sloc_weather_provider_defaults`](sloc_weather_provider_defaults) Filters the default arguments of weather providers.

## simple-location.php

- [`sloc_enqueue_styles`](sloc_enqueue_styles) Filters whether the front-end stylesheet is enqueued in the head of the current page.

## trait-sloc-osm-address.php

- [`sloc_osm_region_keys`](sloc_osm_region_keys) Filters the address keys a Nominatim-format answer's region is taken from, in order.

## trait-weather-info.php

- [`sloc_aqi_category`](sloc_aqi_category) Filters the category of an air quality index, such as for another scale or other colors.
