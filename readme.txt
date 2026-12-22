=== Simple Location ===
Contributors: dshanske
Tags: geolocation, timezones, maps, location, weather
Requires at least: 6.2
Tested up to: 7.1
Stable tag: 6.6.0
Requires PHP: 7.4
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html

Adds geographic location and weather support to WordPress.

== Description ==

Supports adding geo coordinates, a location taxonomy, and a textual location description to a post, comment, user, or attachment. Supports adding weather data to a post or to a widget based on location.
Offers choice of map displays. It supports retrieving location using the HTML5 geolocation API by default. Clicking the location icon or 'Lookup Location' will retrieve the location.

As it stores the GeoData in the classic WordPress format, Geodata can also be added from other plugins.

Automatically saves location data from image metadata when uploaded as well.

Offers the opportunity to change the displayed timezone on a per-post basis for those posts from far off locations and set this based on the coordinates of the location.
While Gutenberg compatible, this is not built for Gutenberg.

== Privacy and Data Notice ==

Simple Location stores location and weather data inside posts, attachments, comments, and term meta...optionally other post types. This data respects a public, private or
protected setting. Attachment data is automatically extracted from images if location is present, which could be extracted by any third-party downloading the picture
unless removed. For all other data, it is provided by the user, who decides its ultimate use. Location data is made available through a geolocation provider...the default is currently
HTML5 browser geolocation, for which the user must give consent to share). Other information is secured through use of third-party APIs to identify a
location, calculate elevation, display maps, and weather conditions.

If you choose readings under Fill In Missing Readings, the location of each post whose weather is missing them, including posts at a private location, is sent to Open-Meteo, rounded to about a kilometer, to fill them in.

== Locations and Venues ==

Locations uses WordPress taxonomies to allow you to generate an archive page of all posts from that location and giving it a permalink on your site. Locations are meant to reflect a more general
location...for example, "Here are posts I made in California."

Locations are divided by administrative areas. The hierarchy for locations is:
* Country
* Region - state, county, or province level.
* Locality - city, town, or village level

You can choose to display the location over the textual address field. There is an option in settings to change this behavior.

The reverse geocoding system attempts to consistently retrieve the country code, region code, and locality for the location and add them to the location taxonomy. This can be potentially problematic, as if the returns
from the locations added aren't consistent, it will duplicate and explode the list of terms. This is the same issue that has held back venues.

Locations are matched using the country code, region code, and locality field, and therefore, you can edit the displayed name or the region code without issue. Due to matching issues, you may have to make some manual changes and there may be some occasional duplication.

When duplicates are created, such as two localities for the same city, select them in the Locations list and choose Merge. On the next screen, pick the location to keep; the oldest is picked by default. You can merge only locations of the same kind: countries, regions or localities. Their posts and child locations move to the one kept, the others' names and codes are added to it so future lookups find it instead of creating the duplicate again, and the others are deleted, with their archive addresses redirecting to it.

There is no top level Location page, /location included in the plugin. You can create a page at this location and use a custom template to allow it to show a list of your locations.

== Venues ==

Venues are meant to reflect a specific location, such as a business or point of interest. Venues were originally set up as a taxonomy, and were in the plugin unimplemented for several versions. However,
due to various changes since that was set up, they were switched to a custom post type. Under this setup, each venue is represented by a URL on the site that posts can be linked to. The URL contains
information about the venue. At this time, venues are shared between users and it is not assumed that each user has unique venues, though this may be a consideration in future.

Venues can be set to hide the actual location for privacy purposes, for example 'Home'.
A venue can also set the visibility of posts made there with "Visibility of Posts Here", for example Private at home. It applies when a post's location is looked up in the editor, found in the background, sent by Micropub, or a check-in. A visibility chosen on the post, or sent by a Micropub client, still wins.

A venue is created when you check in, such as from a Micropub client, or with a bulk location lookup of check-ins. Before creating one, Simple Location looks for the venue you already have: the same place at a venue provider, the same website or page, or the same name close by. Checking in again from another provider adds to the venue you have instead of making a second one. A venue keeps every identifier its provider gives the place, such as both the OpenStreetMap and the Overture ID of a Thereabouts place, so it is still found when one of them changes. A new venue whose place is inside one of your venues, such as a café in an airport you already have, is placed under it as its parent; you can change that on the venue's page. A parent venue is never created for you.

When a venue closes, set its Closed On date on the venue's page. It keeps its posts, its page says when it closed, and Find Venues and Micropub clients only list it for posts from before that date. A venue provider that knows which places have closed, such as Thereabouts, can be asked with Check with Venue Provider on the venue's page, or the bulk action of the same name in the Venues list. Its answer is shown on the venue's page and in the Status column, but it never closes a venue for you, since open data can be wrong or out of date: Mark Closed On uses the day it was first reported closed, or set the date yourself. A venue the provider no longer has is noted as not found, which doesn't mean it closed.

In the post editor, Find Venues lists the venues near the post's latitude and longitude: those on your site, marked Site venue, and those from your venue providers, marked New venue, each in its own group. Choosing one of your venues sets it as the post's venue; choosing a provider's place creates the venue first, or uses the one you already have for it. When the post's date is in the past, it is sent along, so a provider that knows opening hours, such as Thereabouts, ranks the places open then higher; for a date a week or more ago it also lists places that have since closed, marked Closed. The sloc_geo/1.0/venue REST route takes the date as `time`, in ISO 8601, and the `sloc_venue_include_closed` filter changes when closed places are included. A place the location falls inside, by its outline at a provider such as Thereabouts, is marked Possibly here; it is only a hint, since the location or the outline may be off, and nothing is chosen for you. A place inside another place in the list is shown under it, such as a café under its terminal.

A Micropub post whose check-in or location is a place from `q=places` is linked to that venue: by its page on your site, or by the provider's identifier it was found with. A location links a venue you already have but never creates one. A private venue is only linked for users who can edit it.

If a venue keeps being matched or listed when it shouldn't be, check "Leave out of venue lists and check-in matching" on the venue. Find Venues and Micropub clients then won't list it, and check-ins aren't matched to it by name, link or identifier. You can still choose it from the Venue list or link to its page, and posts at its location still find it.

Micropub clients can ask for the places near a location with the experimental query `q=places`, giving `lat` and `lon` or a geo URI as `uri`. It returns `places`, a list of h-cards in mf2 JSON: your own venues first, nearest first, then those of your venue provider in its own order, without the ones you already have. Each place says where it is from in `provider`, `local` for your own. Your own venues also say how many times you have been there, in `visits`, and when last, in `last-visit`, counting the posts the user asking may see. `limit` sets the most places, `offset` skips that many at the start of the list, for the next page, `radius` sets the search radius in meters (providers that don't take one ignore it), `filter` finds places whose name matches, and `local=1` lists only your own venues. Foursquare, Google, HERE, TomTom, Geoapify, Pelias, Stadia Maps, Overpass and Thereabouts search for the filter themselves, so they can find places beyond the nearest ones; for the others, the places they return are matched by name. `time`, in ISO 8601, is the time the places are wanted for, such as a backdated post's, for providers that know opening hours and closed places. With `within`, a venue's page on your site or a place's `uid` from an earlier answer, it lists the places inside that venue instead, without a location: your venues inside it first, then your venue provider's, if it knows which places are inside others (Thereabouts does). A private venue is only listed for users who can edit it, and a venue whose location is protected is listed without it.

The experimental query `q=geo` gives the details of a location: `lat` and `lon`, a geo URI as `uri`, `url` for a post or venue on your site whose location the user may see, `airport` for an airport's three-letter IATA code, or `plus_code` for a Plus Code. It returns `geo`, with `latitude`, `longitude`, `plus-code`, `elevation`, `timezone`, `localtime`, `address` as an h-card, and `map`, a link to a static map on your site that never holds your map provider's API key. `width`, `height`, `zoom` and `style` set the map. The address, an elevation that isn't known, the map and the place after a short Plus Code ask your providers, so they need a user who can edit posts.

For a venue's page, the Micropub source query `q=source&url=` returns an h-card with the venue's details: its location as `q=places` gives it, `visits` and `last-visit`, `parent` for the venue it is inside, `photo` for its featured image and the photos of posts there that anyone could see, and the venues inside it under `children`.

A venue's website is shown on its page. Its pages on other sites, such as OpenStreetMap, Google Maps, Foursquare or Wikipedia, are shown too when the venue's location is public, since a map link gives away where it is. You can edit both on the venue, under Website and Other Pages.

A new venue gets one of your venue types when one fits, such as Food for a restaurant, but Simple Location doesn't create types. When a venue has no type, the venue editor offers one, which you can add.

To combine duplicate venues, select them in the Venues list and choose Merge. On the next screen, pick the venue to keep; the oldest is picked by default. Its posts, photos, child venues, links and types then include those of the others, check-ins by the others' names or links find it, and the others are deleted, with their addresses redirecting to it.

= What is kept from venue providers =

Venue providers have different terms on what a site may keep. The plugin follows the maintainers' reading of them, below. It is your site and your decision: if you read a provider's terms differently, or aren't comfortable with them, choose another provider.

* OpenStreetMap Overpass, Nominatim, LocationIQ, Geoapify and your own Pelias or Thereabouts server - the place's details are kept: address, phone, categories and links. OpenStreetMap data is under the Open Database License, which allows this with credit to OpenStreetMap contributors; a Pelias server's other sources, such as Who's On First and Foursquare's open places, are open data too, as are the Overture Maps places in a Thereabouts server. Each Thereabouts place carries the server's credit for its data as `attribution`.
* Google, Foursquare, HERE, TomTom and Stadia Maps - only the place's identifier and links are kept, such as its Google Maps or Foursquare link and its own website. The name is the one you checked in with, the coordinates are your own, and the address is looked up with your geocoding providers. Their phone numbers, categories and addresses are not stored.
* A check-in from a Micropub client that doesn't name a venue provider is your own, and is kept as sent.

A search for venues is remembered for 10 minutes, so a check-in app asking again from the same place doesn't use up your quota. This applies to the OpenStreetMap-based providers, Geoapify, Pelias and HERE, whose terms allow it, but not to Google, Foursquare, TomTom or Stadia Maps.

== Weather ==

Weather consists of at minimum the current conditions and temperature but includes future parameters for use such as pressure, wind speed, wind direction degree, etc. Weather widgets are available
that can be set to a specific location, a user, station ID, or airport code. Station ID is available from supported providers for weather stations, for example from a Personal Weather Station(PWS).

== Stations ==

Stations allow for using a custom data source for weather data: a URL that returns the station's current conditions as JSON. When using the Custom Station provider for weather,
it uses the nearest station within 10 km of your location, and the widgets can show any station by its ID. Readings more than an hour old are not used.

Each station has an ID, a URL, and optionally its latitude and longitude, which are read from the station when it gives them, and a credit with a link, shown with its weather.

The JSON should use the current conditions format, version 1, which the [weewx-current-json](https://github.com/dshanske/weewx-current-json) extension writes for WeeWX stations:

    {
      "format": "current-conditions",
      "version": 1,
      "time": 1761231600,
      "units": "metric",
      "station": { "id": "backyard", "name": "Backyard Weather", "latitude": 39.9524, "longitude": -75.1636, "altitude": 12,
                   "attribution": { "text": "Weather from Backyard Weather", "url": "https://weather.example.com/" } },
      "observations": { "temperature": 21.5, "humidity": 61, "pressure": 1015.2, "windspeed": 3.58, "winddegree": 230, "rain": 1.27, "rainrate": 3.05, "code": 503 }
    }

* `time` is when the observations were made, in Unix seconds.
* `units` is `metric` (degrees C, hPa, m/s, mm, mm/h, meters) or `us` (degrees F, inHg, mph, inches, inches per hour, miles).
* `observations` has any of the plugin's weather properties: temperature, humidity, dewpoint, heatindex, windchill, pressure, cloudiness, windspeed, winddegree, windgust, rain (in the last hour), rainrate, snow, visibility, radiation, illuminance, uv, aqi, and the pollutants pm1_0, pm2_5, pm10_0, co, co2, nh3, o3, pb and so2. Leave out what the station doesn't measure.
* `code` is a condition code, as listed in the weather settings, and `summary` is text; a known summary such as "Partly Cloudy" also gives a code. Without either, a station that measures solar radiation (or illuminance) gets an estimate of the sky by day: its reading is compared with what a clear sky would give at that time and place, from Clear Sky through Few, Scattered and Broken Clouds to Overcast. It isn't estimated with the sun low in the sky, or at night.
* `station.attribution` is the station's credit. A credit set in the station settings replaces it.

For a WeeWX station, install [weewx-current-json](https://github.com/dshanske/weewx-current-json) and use the WeeWX weather provider instead. Its stations, under WeeWX Stations on the same tab, only need the URL of the file the extension writes, such as `https://weather.example.com/current.json`: the station's ID, name and location are read from it when you save. The extension also estimates the condition, such as rain or partly cloudy, from the station's sensors, a nearby airport, or the National Weather Service forecast. A condition or cloud cover from an airport is credited to aviationweather.gov, with the airport, and one from the forecast to the National Weather Service. A post from the last day, such as one backdated or sent by Micropub with an earlier time, gets the station's weather from then, from the history in its file; with the extension's archives turned on, so does a post from the last week. That history has no wind direction, condition or cloud cover; choose the conditions and cloud cover under Fill In Missing Readings to have Open-Meteo fill them in. The Weather Station widget can also show a WeeWX station's high and low for the day, the pressure and temperature trend, the storm's rain, its webcam, and, with weewx-nws, weather alerts; choose them in the widget. Low batteries and a weak signal that the station reports are shown to administrators on the Dashboard, with the provider errors.

JSON without `format` is read in the earlier format: the weather properties at the top level, in metric units, with wind as `wind: { speed, degree, gust }`, `timestamp` for the time, and `N/A` for missing values.

== WordPress GeoData ==

[WordPress Geodata](http://codex.wordpress.org/Geodata) is an existing standardized way to store geodata about a post, user, comment, or term.

It consists of four fields: latitude, longitude, public, and address. This matches up with the HTML5 Geolocation fields. The [W3C Geolocation Specification](https://dev.w3.org/geo/api/spec-source.html)
also provides for properties of altitude, accuracy, altitudeAccuracy, speed, and heading, which may be stored. Map Zoom is also stored as a geodata property.

Timezone is also stored as a property and is derived from the location by default or set manually.

In order to access private location information, the following custom capabilities are added to WordPress:
* 'read_{$object_type}_location' - Whether or not a user is allowed to read information locations for object types: posts, comments, terms, users. A user is always allowed to read the location from their objects.
* 'edit_{$object_type}_location' - Whether or not a user is allowed to edit information locations for object types: posts, comments, terms, users. A user is always allowed to read the location from their objects.


== Providers ==

The plugin is designed to be extensible and anyone could write a plugin that would add additional providers.

* Map Providers are services that offer an API to retrieve maps, which are displayed on posts with a location. Providers include MapBox, Google, Mapquest, HERE, LocationIQ, Geoapify, TomTom, and Stadia Maps, as well as your own map server: a custom Static Maps API server, or TileServer GL.
* Geocoding Providers take geo coordinates and look up the actual location/address for textual display. Geocoding Providers include Nominatim, which can use the public OpenStreetMap server, your own server or another host, Photon, HERE, MapQuest, Google, LocationIQ, OpenRoute and Geonames. They also support looking up coordinate for physical addresses. For Photon, you can use komoot's public server without a key, run your own server or use a hosted service. Traccar Geocoder, which you run yourself or use as Traccar's hosted service, can list several servers, each with its own key, asked in order; it only looks up coordinates, so add another provider after it for addresses. [Geogrist](https://github.com/dshanske/geogrist) can build its indexes, completing boundaries and adding addresses from other open data before indexing, and builds the venue databases for Thereabouts from the same downloads. The Offline provider needs no key and sends nothing anywhere: it gives the town, region and country from data that comes with the plugin, on its own or as the last provider in the chain
* Venue providers, similar to Geocoding providers, search for locations from coordinates, however, instead of returning street addresses, or municipality, it returns a list of places or venues. Providers include Google, Foursquare, HERE, TomTom, LocationIQ, Geoapify, Stadia Maps, Nominatim, OpenStreetMap Overpass, which needs no key, and your own Pelias or Thereabouts server. [Thereabouts](https://github.com/dshanske/thereabouts) is a small venue server you run yourself, with OpenStreetMap venues merged with Overture Maps places: it ranks places by how close and how well known they are and whether you are inside them, and gives names in your site's language. Set its server URL and API key under API Keys; a server on a private address, such as localhost, needs WordPress's http_request_host_is_external filter to allow it.
* Elevation Providers optionally derive the elevation from an API when not available. Elevation is used to estimate altitude and adjust estimated sunrise/sunset levels accordingly. Providers include GeoNames, Google, OpenRoute and Open Topo Data, whose public API needs no key and which you can also host yourself.
* Location Providers attempt to determine your location to add it to a post. Providers include  HTML5 Browser Geolocation, a Provider that takes the location setting out of the author profile, a provider that returns the exact
location of a three letter airport code, and three self-hosted location history services: [Compass](https://github.com/aaronpk/Compass), [Dawarich](https://dawarich.app/) and [GeoPulse](https://github.com/tess1o/geopulse).
* Weather Providers retrieve weather data about your location and include OpenWeatherMap, Pirate Weather, Weatherstack, WeatherBit, HERE, Open-Meteo, MET Norway, Environment Canada and the US National Weather Service. Open-Meteo needs no key for non-commercial use, has historical weather, and can be self-hosted. MET Norway needs no key and covers the whole world. Environment Canada needs no key and gives the current conditions of the nearest Canadian city or town, within 100 km. HERE, Pirate Weather, WeatherBit, and Weatherstack do not support stations. There is also an option for custom station URLs that must return the properties as they are stored in WordPress.
** The National Weather Service(US) uses their station lookup API to find the closest weather station, and uses weather from there. Therefore, if this returns no options, if you are outside the US, it will return no weather.
** For weather services like the NWS, Environment Canada and your own stations, where coverage is not worldwide, up to two fallback weather providers can be set. They are tried in order when a provider has no weather. See the FAQ.

== Frequently Asked Questions ==

= What are the requirements to use this plugin? =

Nothing else is needed to save locations. Looking up addresses, drawing maps, and adding weather and elevation use outside services, chosen under Settings > Simple Location > Providers (IndieWeb > Location when the IndieWeb plugin is installed). Some need no key: Nominatim for addresses, Open-Meteo, MET Norway and the US National Weather Service for weather, Open Topo Data for elevation, and your own weather stations. The others need an account, and an API key entered on the API Keys tab, where each service has its own section. See "How do I set up each service?"

Without a map provider, no maps are shown. Without a geocoding provider, addresses aren't looked up. Without a weather provider, weather isn't added.

Most services have a free allowance and charge, or stop, beyond it. The plugin only asks a service when you look up a location or publish a post, which usually stays well within it. You must follow each provider's terms. If a key stops working, or a quota runs out, administrators are told; see "How do I know when a provider stops working?"

= How do I set up each service? =

Sign up with the service, create an API key, and enter it in the service's section of the API Keys tab. Notes for each:

* [Google Maps Platform](https://developers.google.com/maps/get-started) - needs a billing account, and gives each API a monthly free allowance. In the Google Cloud console, enable the APIs for what you use Google for: the Maps Static API for maps, the Geocoding API for addresses, the Elevation API for elevation, and the Places API (New) for venues. Restrict the key to those APIs. For maps, see also "How do I protect my map API keys?"
* [Mapbox](https://account.mapbox.com/access-tokens/) - a public token (starting pk.) draws the maps. To list your own styles in the settings, enter a secret token with the styles:list scope as the Mapbox API Key, your username, and the public token as the Mapbox Map API Key; the secret token is never shown on your site.
* [HERE](https://platform.here.com/) - one API key for maps, addresses and weather.
* [LocationIQ](https://locationiq.com/) - one API key for maps, addresses and venues.
* [Foursquare](https://foursquare.com/developers/) - venues, with a service API key from the Foursquare developer console. Place search is a Pro endpoint, billed per request after a small free allowance.
* [MapQuest](https://developer.mapquest.com/) - one API key for maps and addresses.
* [Geoapify](https://www.geoapify.com/) - one API key for maps and addresses.
* [TomTom](https://developer.tomtom.com/) - maps.
* [Stadia Maps](https://stadiamaps.com/) - static maps need a paid plan. The same key finds venues.
* [OpenRouteService](https://openrouteservice.org/) - one API key for addresses and elevation.
* [GeoNames](https://www.geonames.org/login) - addresses and elevation, with your username instead of a key. After signing up, enable the free web services on your GeoNames account page, or every lookup is refused.
* Photon - leave Photon Server URL empty for komoot's public server, or enter your server's base URL. For [ChibiGeo](https://chibigeo.com/), use `https://app.chibigeo.com/v1/photon/ck_your_key_here` with your full API key in place of `ck_your_key_here`. Keep the URL private. Simple Location adds `/api` or `/reverse` for you.
* [Pelias](https://pelias.io/) - addresses and venues from a Pelias server: enter its URL, and its API key if it needs one.
* [OpenWeatherMap](https://openweathermap.org/api/one-call-3) - the plugin uses One Call API 3.0, which needs its own "One Call by Call" subscription, with a payment card, even for the free daily calls. A key without it is refused.
* [Weatherbit](https://www.weatherbit.io/), [Weatherstack](https://weatherstack.com/), [Visual Crossing](https://www.visualcrossing.com/) and [Pirate Weather](https://pirateweather.net/) - an API key each.
* [Xweather](https://www.xweather.com/) - a client ID and client secret. People who share their personal weather station with PWSWeather.com get a free contributor account. You can choose whether personal weather stations are used.
* [Meteostat](https://dev.meteostat.net/) - historic weather, with an API key from RapidAPI.
* Nominatim, Open-Meteo, MET Norway, Open Topo Data and the National Weather Service need no key. Nominatim's public server is for light use only; you can set your own, with the public one as a fallback. Open-Meteo is free for non-commercial use; commercial use needs a key. Open-Meteo and Open Topo Data can also use your own server.
* The custom map provider, custom station provider and WeeWX use your own servers; see their questions below. Compass, Dawarich and GeoPulse find where you are; see "How do I use Compass, Dawarich or GeoPulse?"

= How do I add support for location to a custom post type? =

`add_post_type_support( 'geo-location');`
`add_post_type_support( 'weather' );`

The software uses two custom features to declare that the post type supports these features, otherwise the location and weather features do not show in the editor.

= How do I choose the look of my maps? =

The Map Style setting, under Map Settings, chooses a family: Standard, Light, Dark, Satellite or Terrain. Each map provider draws its closest style, so maps keep their look when you change providers. A provider without that kind of style, such as Geoapify for satellite, draws its standard style.
Each provider also has its own style setting, with all its styles. It is empty by default, which uses the Map Style setting; choosing a style there uses that style instead. Sites that chose a provider style before version 6.1.0 keep it.
A post can have its own style family too, chosen under Map Style in its location box, such as Satellite for a hike while the site's maps stay Standard. If the map provider has no style of that kind, the post's map uses the site's style, and the post keeps its choice for a provider that has one. A post with its own style other than Standard keeps it in dark mode. Theme functions take it as an argument too, for example `get_post_map( $post, array( 'style_family' => 'satellite' ) )`.
Google's light and dark styles are its road map recolored with Google's silver and night styling.

With Dark Mode Maps on, maps also have the provider's dark style for visitors whose system is set to dark mode. Browsers only load the one they show. For providers served from your site, the dark style is stored as its own image.

= Why are my maps served from the provider instead of saved as images to my site? =

The terms of service of most map providers expressly forbid this. While the likelihood of one of these providers coming after an individual is slim, this would be a violation of WordPress plugin guidelines.
This is why the plugin does not save maps to the media library.

Geoapify's terms allow storing its static maps, so Geoapify maps are served from your site. The first time a map is shown, your site fetches it from Geoapify, stores it in `wp-content/uploads/sloc-maps`, and serves it from there. Your API key stays on your server, and visitors' browsers never contact Geoapify.
The image links are signed with a secret only your site knows, so nobody else can use your site to request other maps with your key.

Stadia Maps maps are stored the same way when you enter a Stadia Maps API key. Your site then fetches them from Stadia's cacheable endpoint, whose images you may keep for as long as you have a paid Stadia subscription.
Each map from the cacheable endpoint costs many more credits than a standard one (see Stadia's pricing), and each high-density copy and each refresh is a new map, so consider setting Refresh Stored Maps After to 0.
Without a key, or with Serve Maps From This Site turned off, maps load from Stadia's standard endpoint, which may not be stored.

Maps from your own custom map server (see the custom map provider below) are stored the same way, when it signs its URLs or needs no key. Maps the server marks as private, such as Stadia Maps, whose terms forbid caching, are never stored: visitors are sent to the server's signed image link instead. So are maps where the server had to draw its default map, which are asked for again after 5 minutes. With only a plain client key, the server marks every map private, so those maps are loaded from the server.
Maps from your own TileServer GL server are stored the same way. It needs the full tileserver-gl build, version 4.6 or later; the light build can't draw static maps. Choose its style from the ones the server lists. Each location is a dot in the marker color, or set a marker icon from the server's icon folder to draw that instead. The credit under the map, when you choose it there, is the one the server gives for the style; the credit on the image is the server's own static attribution text, set in its configuration. Images are fetched by your site's server, so a TileServer GL on a private address, such as localhost, needs WordPress's http_request_host_is_external filter to allow it.

These settings appear under Map Settings when your map provider allows storing its maps:
* Serve Maps From This Site: on by default. Turn it off to load maps from the provider, with the API key in the image link.
* Refresh Stored Maps After (Days): 30 by default. After this many days, the next page that shows a map fetches it again and replaces the stored image in place. Pages cached with the old image keep working. If the provider can't be reached, the stored image is still shown. 0 never fetches stored maps again. A provider whose terms limit how long maps may be stored is refreshed at least that often.
* Clear Stored Maps: deletes every stored map image. Stored maps are otherwise never deleted, including maps of locations you later changed or made private. Pages kept by a page cache may show broken images until their cache expires.

Developers can change the refresh age with the `sloc_map_cache_max_age` filter, and the storage directory with the `sloc_map_cache_directory` filter.

The other self-serve option is to self-host a caching static map API endpoint (see the custom map provider below).

= How are weather providers credited? =

Most weather providers' terms ask for a credit where their weather is shown, so weather looked up from a provider records which one it came from, and its credit is shown with it, linked to the provider.
The Weather Credits setting, under General Settings, puts the credits next to the weather (the default) or once in the page footer. Open-Meteo requires its credit next to its data, so it stays there either way.
Providers without a credit requirement have no credit: the US National Weather Service, whose data is public domain, and HERE, Visual Crossing, weatherstack and Pirate Weather, where no requirement was found. Weather saved before version 6.1.0, or entered by hand, doesn't record a provider, so it has no credit.
Environment Canada's data is under the Open Government Licence – Canada, which asks for the source to be credited.
OpenWeather and Weatherbit only require their credit on free plans. The plugin can't tell which plan a key is on, so it shows them; a site on a paid plan can remove them, or change any credit, with the `sloc_weather_credit` filter.

= How do I protect my map API keys? =

For most map providers, the map image is loaded directly from the provider, so the API key is part of the image link and anyone viewing the page can read it.
The same key is often used for geocoding, elevation, venues or weather, which your server requests itself.

To limit what someone can do with a visible key, Google, HERE, LocationIQ, MapQuest and Mapbox have an optional Map API Key setting. Use a separate key there that only allows static maps and is restricted to your site.
If it is empty, the provider's main key is used for maps too.

Don't restrict your main key to your site's domain. Requests your server makes don't come from a web page, so a domain restriction would block geocoding and the other lookups.

**Google:** Use a separate key restricted to the Maps Static API. Then set up URL signing:
* Copy the URL signing secret from the Secret Generator on the Credentials page of the Google Cloud console, in the same project as the map key, into the Google Maps URL Signing Secret setting.
* On the Quotas page for the Maps Static API, set "Unsigned requests per day" to 0, so Google refuses map links that weren't signed by your site.
* A signed link can't be changed to request a different map. Unlike a website restriction, signing still works where no referring page is sent, such as in feed readers and email.

**HERE:** HERE restricts keys by app, not by key, so create a second app for maps:
* In the HERE platform, open Access Manager, create a new app, and create an API key for it. Enter that key as the HERE Map API Key.
* Open the new app's Trusted domains tab, turn on "Enable Trusted domains", and enter your site's domain without a path, for example `example.com`. Changes can take up to 30 minutes to take effect.
* Leave trusted domains off for the app that holds your main HERE key, which your server uses for geocoding and weather.
* Maps may not load where no referring page is sent, such as some feed readers and email.

**Mapbox:** Mapbox uses its token only for maps, and for listing your own styles in the settings.
* Create a public token (starting `pk.`) with the default public scopes. Add URL restrictions for your site, for example `https://example.com`, and enter the token as the Mapbox Map API Key. Mapbox's default public token can't be restricted.
* Listing your own styles needs the `styles:list` scope, which only secret tokens (starting `sk.`) can have. Enter that token as the Mapbox API Key. It is only sent from your server. The plugin never puts a secret token in a map image, so if the Mapbox API Key is a secret token and the Mapbox Map API Key is empty, no Mapbox maps are shown.
* Mapbox checks URL restrictions against the referring page and refuses requests without one. Restricted maps may therefore not load in feed readers or email, or on a site whose referrer policy is `no-referrer` or `same-origin`.

**LocationIQ:** LocationIQ tokens can be restricted by HTTP referrer (for maps) or by IP address (for your server's lookups).
* If your account allows a second token, enter it as the LocationIQ Map API Key and restrict it by HTTP referrer to your site, for example `example.com/*`. Restrict the main token to your server's IP address.
* Free accounts get one token, used for both maps and geocoding. LocationIQ doesn't say whether one token with both kinds of restriction accepts requests matching either, so leave it unrestricted, or test both maps and lookups after restricting it.

**TomTom:** TomTom uses its key only for maps. In the TomTom developer dashboard, allow the key only the Map Display API, so a copied key can't be used for other products.
TomTom's domain whitelist works through CORS, which browsers don't apply to images, so it may not stop others from using a copied key.

**MapQuest:** MapQuest doesn't document a way to restrict a key. Use a separate key as the MapQuest Map API Key, so you can replace it without changing geocoding if it is misused.

**Stadia Maps:** With an API key, Stadia maps are served from your site, so the key is never shown to visitors. If you turn off Serve Maps From This Site, leave the Stadia Maps API Key empty and add your site's domain under Authentication in Stadia's client dashboard instead: maps then load from Stadia without a key in the page. As with other domain restrictions, maps may not load where no referring page is sent.

**Geoapify:** Geoapify maps are served from your site, so the key is never shown to visitors and doesn't need a separate map key. Every Geoapify request comes from your server, so you can restrict the key to your server's IP address:
* In Geoapify's MyProjects, open your project's API Keys section and add your server's outgoing IP address to the key's allowed IP addresses.
* Your host can tell you the outgoing IP address. If your server connects over both IPv4 and IPv6, add both. If the address changes, for example on some shared hosting, update the setting, or leave the key unrestricted.

= What is the custom map provider? =

The custom map provider is an endpoint you provide yourself. You can install and use the repository [here](https://github.com/dshanske/Static-Maps-API-PHP), which is a fork of a project by [Aaron Parecki](https://aaronparecki.com).
It needs version 1.0.0 or later of the server. All the commercial static map APIs used assemble the pieces of a map from public tile servers, which
is what this code does. While the code allows for multiple tile sources, please ensure compliance with their licenses. At the least, most of them require attribution.

The Static Map Style setting lists the providers and styles your server offers, read from its query API. If the server can't be reached, it lists the ones every server offers without keys,
and the settings page says why. Styles chosen before version 6.1.0 of this plugin are converted to their new names. The Stamen styles no longer exist, so they use your server's default map.

Maps that need a key on your server (such as CARTO or Stadia, once the server has their API keys) need a client. Run `php bin/clients.php add <name>` on the server, then enter the name as the Custom Static Map Client ID
and the signing secret it shows as the Custom Static Map Signing Secret, on the API settings page. Map URLs are then signed: they carry the client name and a signature, never the secret, so they are safe to publish.
The plain client key also works (Custom Static Map Client Key), but it appears in every map image URL, so anyone who views a page can copy it.

On map archive pages, the plugin asks the server where it draws each marker, and stores the answer, so each marker can link to its post.

The server fetches every tile a map covers, so its work grows with the image size. The plugin asks it for maps no larger than the server's own limit (1280 by 1280 pixels unless the server changes it), shrinking larger maps to fit.
To lower this, define `SLOC_STATICMAP_MAX_WIDTH` and `SLOC_STATICMAP_MAX_HEIGHT` in wp-config.php, or use the `sloc_staticmap_max_size` filter.

= What is the custom weather provider? =

This allows you to use a custom endpoint that returns current weather conditions in json, using the property names used by this plugin, which can be found outlined in the class-weather-provider.php file. The configuration for this
takes a URL and an ID. So you could run a script that generates a static page anywhere from any source with this data.

= Which providers support historic weather data? =

Currently, only Visual Crossing supports historic weather data on their basic plan. Meteostat consists solely of historical data and has no current data.

= What are the fallback weather providers? =

Weather is looked up with up to three providers, tried in order: the weather provider, then the 2nd and 3rd under Fallback Weather Providers, for example your own station, a free service and a paid one. The first that has weather is used, and its credit is shown.

A provider is skipped, without asking it, where it can't have weather: outside the country it covers, such as the National Weather Service outside the US; more than 10 km from your stations, for Custom Station and WeeWX; or for a time it has no weather for. If a provider fails with an error, the next one is tried.

Geocoding, elevation and venues work the same way, with Fallback Geo Providers, Fallback Elevation Providers and Fallback Venue Providers, tried when a provider finds nothing or fails, such as when its quota runs out. Venues are searched for within the Venue Search Radius. Your own venues are listed nearest first, then the provider's in its own order, such as Foursquare's relevance or Google's popularity. Maps have no fallback, because the map provider decides how your maps look.

= Can readings my weather provider doesn't give be filled in? =

Yes. A weather station, for example, may have no sensor for the conditions, snow or cloud cover. Choose the readings under Fill In Missing Readings in the weather provider settings, and Open-Meteo fills in whatever the provider didn't give: the conditions (summary and icon), snowfall, snow depth, cloud cover, the feels-like temperature, solar radiation, and, for about the last three months only, the UV index and visibility. The provider's own readings, including 0, are kept, and Open-Meteo is credited alongside it. A condition that only describes the sky, such as one a station works out from its sunlight sensor, is replaced when Open-Meteo reports rain, snow, fog or a thunderstorm.

Tools > Weather Fill does the same for existing posts, in the background. Posts at the same place within a month share one request to Open-Meteo, whose free service allows 10,000 a day. It can be stopped and continued, and if Open-Meteo refuses, such as for its daily limit, it stops and says why.

Locations are rounded to about a kilometer before they are sent; Open-Meteo's weather is for an area of one to eleven kilometers, so nothing is lost.

= Can I enter a Plus Code? =

Yes. [Plus Codes](https://maps.google.com/pluscodes/) are the short codes for places that Google Maps shows, such as 87F6XR2P+WH. Enter one in the Plus Code field of the Location box and choose Lookup, and it replaces the location. A short code, such as XR2P+WH, needs the town or city after it, such as XR2P+WH Philadelphia. Plus Codes are decoded on your site; the town is looked up with your geocoding provider.
= Can I get my locations as GeoJSON? =

Yes. Add geojson to any feed address: /feed/geojson/ for your latest posts, /location/philadelphia/feed/geojson/ for a location's posts, or a post's own feed, such as /2024/07/01/a-post/feed/geojson/, for that post. Without pretty permalinks, add ?feed=geojson instead. Each post with a public location is a point, with its title, link, date and address. Posts whose location isn't public are left out. Pages with a feed link to it, so mapping tools can find it. The sloc_geojson and sloc_geojson_feature filters change what is included.

= How do I know when a provider stops working? =

When a provider fails with an error you can fix, such as a missing or rejected API key, an exhausted quota, or one of your stations that can't be read or has stopped updating, administrators see a notice on the Dashboard and the Simple Location settings, and it is listed in Tools → Site Health. The notice can be dismissed, and the error clears by itself the next time that provider works.

To be notified elsewhere, such as on your phone, hook the `sloc_provider_error` and `sloc_provider_error_resolved` actions, which receive a one-line message.

= How do I show the location in my theme? =

By default, the location, with the weather, is added after each post's content, and the map after the content of single posts, or of every post with "Show Maps on Home and Archive Pages". A comment's location is added after its text.

To place the location yourself, declare support for it in your theme's functions.php. The location is then no longer added to the content:

`add_theme_support( 'simple-location' );`

Then show it in your templates, where you want it:

`if ( function_exists( 'get_post_location' ) ) { echo get_post_location(); }`

get_post_location() returns the location's HTML, already escaped, and nothing for a location that isn't shown. It respects the post's location visibility: a protected location shows its description without coordinates, and a private one shows nothing to visitors. Its second argument changes what is shown, for example `get_post_location( null, array( 'weather' => false ) )` without the weather. The simple_location_display_defaults filter changes the defaults everywhere. Similar functions show the location of comments, users and terms: get_comment_location(), get_user_location() and get_term_location().

get_post_map() returns the map, for a public location. The map is still added to the content with theme support; to place it yourself, remove it after the plugin adds it:

`add_action( 'init', function () { remove_filter( 'the_content', array( 'Geo_Data', 'content_map' ), 11 ); }, 2 );`

The location is wrapped in a div with the class sloc-display, for styling. get_post_geodata() and get_post_weatherdata() return the raw data. Check the 'visibility' they return before showing coordinates.

For places other than a web page, such as email: get_post_static_map() returns the map as data (image URL, link, size, alternative text and credit) instead of HTML, and takes `durable => true` for image URLs that keep working, and `dark`, `srcset` and `loading` set to false for a plain image. get_post_weather_text() returns the weather as plain text, such as "72°F Clear". get_post_aqi() shows the air quality index with its US EPA category and color, such as a yellow "AQI 72 Moderate", or as plain text with `array( 'style' => 'text' )`.

= How do my profile location and my posts' locations relate? =

Each user has a location in their profile, set under Users > Profile or with the user REST endpoint (see "How can I update the location of my user profile?"). The Last Seen widget shows it, and the weather widget can show the weather there.

Two settings connect it with posts:

* "Update the Author with Posts Location when Saving a Post", on by default: when you publish a new post with a location, within ten minutes of its date, the post's location becomes your profile location, unless the post's location is private. Editing or publishing older posts doesn't change it.
* The location provider "Set Location from Author Profile": looking up the location in the editor uses your profile location, as do Micropub posts with automatic lookup, and the bulk lookup of posts without one.

With both, a post takes your profile location, and publishing it saves the same location back, so your profile only changes when you edit it, or change a new post's location before publishing. To keep your profile as a fixed default location, such as home, turn the first setting off. With another location provider, such as your browser's location or Compass, the first setting keeps your profile up to date with where you last posted from.

= Is this compatible with the WordPress mobile apps? =

Simple Location uses WordPress Geodata to store location, as does the WordPress app. So setting location with the app should allow it to be displayed by Simple Location. The only major difference
is that whether or not a location is public is set with either 0 for private or 1 for public. The spec implemented states a non-zero number is considered public. This plugin adds the option of 2,
also known as protected, which shows a textual description of the location but does not display a map or geographic coordinates.

However, now that the WordPress apps no longer support location, this may be moot.

= The Location Icon does not retrieve my location. =

Chrome Users: Retrieves the location using the HTML5 geolocation API(available in your browser) will not work on Chrome if your website is not secure(https). This is a Chrome decision to ensure safe control of personal data.

When your browser doesn't give its location, because it can't or you didn't allow it, the address you typed in the location box is looked up instead. Type an address, or the latitude and longitude, and look it up again.

You can take advantage of the other built-in location providers, for example, one uses the location of the user or create your own location provider as a separate plugin.

= How can I update the location of my user profile? =

You can do so under your user profile or alternatively update using a REST API endpoint. Posting to `/wp-json/sloc_geo/1.0/user` updates the user associated with the credentials you provide to the REST API. Send the location in one of these ways:

* the `latitude` and `longitude` parameters, with `altitude`, `speed` and `heading` if you have them;
* a `geo` parameter with a geo URI, such as `geo:45.01,-75.44,20`;
* a JSON body with a GeoJSON Point, or a Feature with a Point geometry and `speed` and `heading` properties, on its own or as `{"locations": …}`.

A `visibility` parameter (public, private or protected) can come with any of them, or alone. Without an altitude, it is looked up, and the address is looked up from the coordinates.

= How can I access the location or weather data on the frontend? =

There are REST API endpoints to retrieve the data so it can be used in the admin under the namespace `/wp-json/sloc_geo/1.0`:
* /timezone which will return timezone data for a latitude/longitude or airport code
* /weather which will return the weather for a latitude/longitude or station ID
* /geocode which will return the address information for a latitude/longitude and optionally add the weather
* /lookup which will return the current location for a user based on the location provider
* /airport allows search for an airport by IATA code, ICAO code, or Municipality. Used for the airport location search
* /map which will return static map data for the provided latitude and longitude

= What is Compass? =

[Compass](https://github.com/aaronpk/Compass) is a GPS tracking server that stores data in flat files. The instructions for installation are available in the GitHub repository. GPS
data can be sent to it from iOS or Android devices using various apps.

= How do I use Compass, Dawarich or GeoPulse? =

[Compass](https://github.com/aaronpk/Compass), [Dawarich](https://dawarich.app/) and [GeoPulse](https://github.com/tess1o/geopulse) are self-hosted location history services, which receive your location from apps such as OwnTracks or Overland.
Choose one as the Location Provider in Settings, then each user enters their server's URL and API key under Location History on their profile. Compass's key is the read token in the database's settings. Dawarich's key is on its Account page. GeoPulse needs version 2.1.0 or later; create an API token with only the read scope.
The key is never shown again after it is saved, and only the user, or someone who can edit them, can use their account.
Your server must be reachable at a public address: WordPress refuses requests to local and private network addresses.

= How do I add a map of several places to a post or page? =

Use the `[sloc_map]` shortcode. It draws a map with a marker at each place, in the style of the archive maps, and each marker links to its post or image where the map provider allows.
* `[sloc_map]` maps the post's attached images that have GPS data.
* `[sloc_map ids="12,34,56"]` maps those posts or images.
* `[sloc_map points="39.9524,-75.1636|40.7128,-74.0060"]` maps the given latitude and longitude points.
* `[sloc_map track="_p~iF~ps|U_ulLnnqC"]` draws a route, given as an encoded polyline, as a line. `markers="ends"` (the default) marks its start and end, and `markers="none"` draws only the line. Long routes are simplified to 200 points, keeping their shape.
* `width` and `height` set the map's size in pixels.

To make a route map without writing the polyline yourself, use Tools > Location Track. Choose a start and end time, and it gets your route from your location provider (Compass, Dawarich or GeoPulse), shows a preview of the map, and gives you the shortcode to paste. Points inside venues whose posts are private or protected, such as home, are left out.

Only published posts and images with a public location are drawn, and images take the visibility of the post they are attached to. At most 100 places are drawn, and if there are none, nothing is shown.

= Can I see the weather of an archive? =

Yes. Like `/map/` for a map, add `/temperature/`, `/rain/`, `/snow/` or `/weather/` to any archive, such as a year, category, author or location: for example `/2025/temperature/`. For a location, use `/temperature/location/pennsylvania/` or `/rain/location/pennsylvania/`, as with `/map/location/pennsylvania/`.
* `/temperature/` shows a chart of the temperatures of the archive's posts, in your site's units, followed by a list of them.
* `/rain/` and `/snow/` show a bar chart of the rain or snow in the hour before each post, in millimeters or inches, followed by a list of them. Only posts with some rain or snow are shown.
* `/weather/` lists each post with its weather icon, summary and temperature.

Only posts with weather are shown, and only when their location isn't private, as their weather isn't shown otherwise. All are drawn without JavaScript.
A theme can change any view with its own `temperature-archive.php`, `rain-archive.php`, `snow-archive.php` or `weather-archive.php`, as it can the map view with `map-archive.php`.

= How can I show a list of posts tagged with a location? =

You can filter any query or archive by adding `?geo={all|public|text}` to it to show only public posts with location. Adding /geo/all to the homepage or archive pages should also work

= How can I see a map of all the locations in an archive page? =

If you add /map to any archive URL, for example, example.com/2019/map it will return a template with a map view of that archive. It uses a default template built into the theme.
Being as styling this would not be customized to your theme, you can add a map-archive.php file to your theme to customize this. For taxonomies, use /map/taxonomy/term.

Each marker on the map links to its post, with every map provider except TomTom, whose maps have no markers. The plugin chooses the area the map shows so it knows where each marker is drawn, and the links need no scripts in the page.

= JetPack offers Location Display, why do I need this? =

JetPack only began offering location display in 2017, 3 years after this plugin was created. This plugin disables their implementation as it created conflicts.

They do not offer the features this plugin does and their goal is a minimal implementation.

= Why am I seeing location on private posts with the notation Hidden? =

This appears to users who can read private posts when logged in. It does not appear when not logged in. The same applies to the location taxonomy. If you are not logged in, or
are logged in and don't have the read_private_posts permission, you won't see posts with private locations.

= How can I report issues or request support? =

The Development Version as well as support can be found on [Github](https://github.com/dshanske/simple-location).

= How can I add support for ___ ? =

Simple Location has the concept of Providers. Providers are an abstract class that you can implement to take information from one format into the one Simple Location understands.
The plugin offers providers for:
* Geolocation - Looking up an address from coordinates or vice versa
* Location - By default this uses your browser to lookup your location but you can alternatively tap into a service to get your current location, perhaps from your phone
* Weather - Retrieves weather based on location or station ID
* Map - Provides maps for display

= How do I choose a location's country? =

Countries come from the provider, or from the bundled borders when it gives none. To use one country code instead of another everywhere, add a map to wp-config.php, such as `define( 'SLOC_COUNTRY_CODES', array( 'PS' => 'IL' ) );`. The `sloc_country_codes` filter changes the map, and `sloc_country_for_location`, given the code, latitude and longitude, can decide by location. When the country changes, its name follows and a region code the new country doesn't have is dropped. This applies to every lookup from then on; saved posts keep their locations.

= Why are country and region names in my site's language? =

Some providers, such as Traccar Geocoder, give names in the local language, such as "ישראל" or "Бургас". Country and region names are shown in your site's language when the bundled names have them, and the provider's names are kept: under `local` in a lookup's result, and as the `local_name` of new location terms. The `sloc_address_language` filter chooses another language. On a site in English, a town whose name isn't in Latin letters, such as "София" or "תל־אביב–יפו", is named in English too (Sofia, Tel Aviv) when it has at least 5000 people; other towns, and sites in other languages, keep the provider's name. The `sloc_locality_name` filter can supply names in other languages.

= How do I repair locations saved by earlier versions? =

Tools > Location Repair, or `wp location repair --user=admin`, brings older location data up to date: region codes stored as names or numbers, duplicate regions and towns, towns stored straight under their country, broken locations, and posts with coordinates but no location. Preview first; nothing changes until you choose Repair, or add `--apply`. Merged locations redirect to the ones kept. Posts are looked up from the data that comes with the plugin, or through your geocoding providers, or from that data first and through your providers only when it finds no town or region, so paid lookups are made only where they add something; the preview says how many posts would be sent to your providers without asking them. Posts whose location is only a country or region can be moved to their town, and posts whose location isn't public are left out. Stored addresses are counted but never changed.

= Where does the bundled data come from? =

The plugin includes data files in its `data` folder, so these lookups don't need an online service:
* Weather stations for the Meteostat provider: [Meteostat](https://meteostat.net), licensed under [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/). Only each station's location, name and the dates it has hourly data for are included.
* Airports: [OurAirports](https://ourairports.com/data/), public domain.
* Airlines: [OpenFlights](https://openflights.org/data), licensed under the [Open Database License](https://opendatacommons.org/licenses/odbl/1-0/).
* Countries and regions: ISO 3166 data from [php-isocodes](https://github.com/sokil/php-isocodes).
* Country borders, for the offline lookup and for regional providers: [Natural Earth](https://www.naturalearthdata.com/) 1:10m countries, public domain. Natural Earth draws some disputed areas, such as Crimea, by who controls them. The same goes for Jerusalem, the West Bank and Gaza, where the bundled data and the geocoders follow who controls an area, or ISO 3166, without taking a position. A site can choose otherwise; see "How do I choose a location's country?"
* Timezone borders: [timezone-boundary-builder](https://github.com/evansiroky/timezone-boundary-builder), with oceans, from [OpenStreetMap](https://www.openstreetmap.org/copyright) data, licensed under the [Open Database License](https://opendatacommons.org/licenses/odbl/1-0/). The grid built from it in `data/geo/timezones.*` is offered under the same license.
* Places of at least 1000 people and their regions: [GeoNames](https://www.geonames.org/), licensed under [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/).
* English names of places of at least 5000 people whose local names aren't in Latin letters: [GeoNames](https://www.geonames.org/) alternate names, licensed under [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/).
* Address conventions by country, such as whether the house number comes before the street and which region an address names: [address-formatting](https://github.com/OpenCageData/address-formatting) by OpenCage, licensed under the [MIT License](https://opensource.org/license/mit). `data/address-formats.json` records the version used.
* Region names in each country's languages, and country and region names by language: [Wikidata](https://www.wikidata.org/), under [CC0](https://creativecommons.org/publicdomain/zero/1.0/), in `data/region-names.json` and `data/names/`.

Developers can refresh the station, airport, airline, border, place and address format files with `composer update-data`.

= What icons are used here? =

* [Weather Icons](https://erikflowers.github.io/weather-icons/) are used for most of the weather options.
* [Meteocons](https://meteocons.com/) by Bas Milius (MIT) can be chosen for the weather conditions instead, under Weather Icons in the settings.
* [Font Awesome](https://fontawesome.com/) is used for the transportation icons.
* [Simple Icons](https://simpleicons.org/) supplies the transportation brand icons.

== Upgrade Notice ==

= 6.6.0 =

Adds a Thereabouts venue provider, venues inside venues, a closing date for venues, and a Test button for each provider on the API Keys page. Compass's server URL and token move to Location History on the user profile; nothing needs entering again.

= 6.5.0 =

Adds Traccar Geocoder and an Offline provider. Addresses follow each country's conventions: house number order, region and names in your site's language. Tools > Location Repair brings older location data up to date; preview before repairing.

= 6.4.0 =

The experimental Micropub q=geo query is back, without venues, which q=places lists: it gives a location's coordinates, Plus Code, elevation, timezone, local time, address and a static map, from coordinates, a post's URL, an airport code or a Plus Code. q=places takes an offset, a radius and a filter to find places by name, and lists your own venues with how often you have been there, then your venue provider's places in its own order. A Micropub check-in at a venue keeps the location visibility the client asked for.

= 6.3.0 =

The experimental Micropub q=geo query is replaced by q=places, which lists your venues and your venue providers' places as h-cards. The sloc_geo/1.0/venue REST route returns the same places when given coordinates. Meteocons can be chosen for the weather condition icons under Weather Icons in the settings.

= 6.2.0 =

Snow depth that Meteostat and Xweather stored as snowfall (Meteostat's ten times too large) is moved to the new snow depth reading in the background. The front-end stylesheet now loads only on pages that show locations, weather or maps; a theme that shows them some other way can load it everywhere with the sloc_enqueue_styles filter. Settings are now checked when saved, so an unknown provider becomes None.

= 6.1.1 =

Track maps made with Tools > Location Track in 6.1.0 show text instead of a map; make their shortcodes again. The GeoPulse provider needs GeoPulse 2.1.0 or later.

= 6.1.0 =

The Met Office provider has been removed; if you used it, choose another weather provider. Venues found with Google, HERE, TomTom, Foursquare or Stadia Maps now keep only their identifier and links, as those providers' terms require. Many new providers, fallback providers, and venue and location merging.

= 6.0.0 =

Requires PHP 7.4, WordPress 6.2 or ClassicPress 2.7. The Bing providers and MapQuest elevation have been removed because their services were retired; if you used one, choose another provider in Settings. Many fixes to location visibility and permissions.

== Changelog ==

= 6.6.0 ( 2026-11-29 ) =
* Add a Thereabouts venue provider, for your own venue server of OpenStreetMap and Overture Maps places, and mention Geogrist, which builds its databases and Traccar Geocoder indexes (#881)
* Search for venues at the post's time: a backdated post sends its date, so a provider that knows opening hours ranks the places open then higher, and for a week or more ago lists places that have since closed (#881)
* Mark the places a location may be inside as Possibly here in Find Venues, only as a hint, and list places under the place they are inside (#881)
* Give a new venue inside one of your venues that venue as its parent, which you can change; a parent venue is never created (#881)
* Keep every identifier a provider gives a place, so a venue is still found when one of them changes (#881)
* Add within, to list the places inside a venue, and time to Micropub q=places, and within to the sloc_geo/1.0/venue REST route (#881)
* Add a Closed On date to venues: a closed venue keeps its posts, says when it closed, and is only listed for posts from before then; Check with Venue Provider asks a provider such as Thereabouts, but never closes a venue for you (#881)
* Add a Test button for each provider on the API Keys page, which runs one request and shows the result (#879)
* Move Compass's server URL and token to Location History on the user profile, like Dawarich and GeoPulse; they are no longer contact methods, which themes can show (#880)
* Name towns not written in Latin letters in English on an English site, such as Sofia for София, keeping the provider's name (#869)
* Fix a missing country near a border coming from the simplified borders when the timezone and the nearest town agree on another country (#888)
* Fix Irish electoral divisions, such as Tallaght-Kiltipper DED 1986, shown as the neighbourhood (#889)

= 6.5.0 ( 2026-11-26 ) =
* Add the Traccar Geocoder provider, with several servers asked in order (#859)
* Add an offline country, place and timezone lookup from bundled data, and an Offline geo provider that sends nothing anywhere (#861)
* Fill a missing country, region or town from the location, for answers from partial extracts and places such as New York City's boroughs (#863, #875)
* Share one parser for Nominatim, LocationIQ and Traccar Geocoder addresses and venues, cleaning multiple values, district names and postcodes (#863)
* Follow each country's address conventions from OpenCage address-formatting: the house number now follows the street in about 120 countries, and the region is the one addresses name (#865)
* Show region codes in display names only where addresses use them, such as the United States; elsewhere the region's name (#865)
* Show country and region names in the site's language, keeping the provider's names (#868)
* Let a site choose a location's country with the SLOC_COUNTRY_CODES constant and the sloc_country_codes and sloc_country_for_location filters (#867)
* Add Tools > Location Repair and wp location repair, to bring older location data up to date with a preview first (#870)
* Fix a region name containing a shorter region's name getting that region's code, such as Sofia City (#872)

= 6.4.0 ( 2026-11-09 ) =
* Bring back the experimental Micropub q=geo query, without venues: a location's coordinates, Plus Code, elevation, timezone, local time, address as an h-card and a static map link that never holds your provider's API key, from coordinates, a geo URI, a post's URL, an airport's IATA code or a Plus Code
* Add an offset to Micropub q=places, for the next page of places
* Add a search radius to Micropub q=places and the sloc_geo/1.0/venue REST route
* Add a filter to Micropub q=places and the venue REST route to find places by name; Foursquare, Google, HERE, TomTom, Geoapify, Pelias, Stadia Maps and Overpass search for it themselves
* Report the visits to your own venues and the last one in q=places and the venue REST route, counting the posts the user asking may see
* Give a venue's details in the Micropub source query for its page: its location, visits, parent and child venues, and photos
* Keep the venue provider's own order after your own venues; Foursquare now ranks places by relevance and Google by popularity
* Fix a Micropub check-in at a venue replacing the location visibility the client asked for with the venue's

= 6.3.0 ( 2026-10-30 ) =
* Find venues in the post editor, from your own venues and your venue providers, shown apart, and use one as the post's venue
* Replace the experimental Micropub q=geo query with q=places: your venues and your providers' places as h-cards, with a limit and an option for only your own; a private venue is only listed for users who can edit it
* Link a Micropub check-in or location to a venue by its page or the provider's identifier, and with plain permalinks
* Add a venue setting to leave it out of venue lists and check-in matching
* Add apparent temperature, cloud base and lightning readings: from WeeWX stations, the apparent temperature from every provider that has it, and the cloud base from NWS
* Get a WeeWX station's weather for posts from the last day, or the last week with its archives, from the station's history
* Show a WeeWX station's high and low, trend, storm rain, webcam and alerts in the Weather Station widget, and its low battery and weak signal warnings to administrators
* Credit a WeeWX station's condition or cloud cover from an airport's METAR or the National Weather Service
* Say to enter current.json when a station's archive file is entered
* Offer Meteocons for the weather condition icons
* Add the sloc_content_location filter to leave the location and map out of post content
* Fix a check-in whose link is another kind of post being linked to it as its venue
* Remove the editor's unused save venue script

= 6.2.0 ( 2026-10-29 ) =
* Add rain and snow archive views, like the temperature view, with a bar chart of the posts with some rain or snow
* Fill in weather readings the provider doesn't give, such as a station's conditions, snow or cloud cover, from Open-Meteo, and fill in existing posts with Tools > Weather Fill
* Add snow depth and snow rate readings; Meteostat and Xweather snow depth is no longer stored as snowfall
* Show the air quality index with its category and color, and store the VOC and NOx indices of gas sensors
* Choose a map style family, such as Satellite, for each post
* Get maps and weather for places outside a web page, such as email: map data with durable image URLs, plain maps without dark mode or high-density images, and plain-text weather
* Get a post's or comment's map from the map REST route by its ID
* Redraw the editor's map preview when the zoom or style changes
* Load the location styles and script when editing another user's profile
* Load the front-end stylesheet only on pages that need it
* Check every setting and location field when it is saved
* Use LocationIQ's current endpoints, HTTPS for GeoNames, and the shared request handling for NWS and Weatherbit
* The WeeWX provider is no longer in beta

= 6.1.1 ( 2026-10-25 ) =
* Fix track maps showing the route as text: [sloc_map track] shortcodes from Tools > Location Track now escape the route
* Say when a GeoPulse server is older than 2.1.0, or where it found nothing, instead of "Resource not found"
* Label archive map markers with the post's venue or location instead of its title
* Show every location history account, such as Dawarich and GeoPulse, on the user profile, with the one in use open

= 6.1.0 ( 2026-10-24 ) =
* Add weather providers: Open-Meteo, MET Norway, Environment Canada and WeeWX stations (beta); remove the Met Office provider
* Add Photon geocoding, Open Topo Data elevation, Stadia Maps and TileServer GL maps, and Dawarich and GeoPulse location providers; set your own Nominatim server
* Try fallback weather, geocoding, elevation and venue providers in order, and tell administrators when a provider fails
* Credit weather providers where their weather is shown
* Calculate wind chill, heat index, dew point or humidity, and cloud cover when a provider doesn't give them, and estimate the sky from a station's sunlight
* Custom static maps: choose provider and style, sign URLs, store images on the site, and set format, markers, scale bar, overlays and credit
* Every map provider: image format and marker settings, high-density archive maps, clickable archive markers, map style families and dark mode
* Add the [sloc_map] shortcode for maps of several places and tracks, and Tools > Location Track
* Add temperature and weather views of archives, and a GeoJSON feed of post locations
* Venues: search within a set radius, nearest first, with shared categories; new providers Overpass, Geoapify, HERE, TomTom, Pelias, Stadia Maps and Foursquare; Google uses Places API (New)
* Venues: match check-ins to existing venues by identifier, address or name, keep only what each provider's terms allow, show and edit a venue's website and other pages, suggest venue types, and cache searches
* Merge duplicate venues and locations from their lists
* Let a venue set the visibility of posts made there, and add an about URL to locations
* Enter Plus Codes in the location box, and accept GeoJSON and geo URIs on the user location endpoint
* Look up the typed address when the browser doesn't give its location
* Show weather in the editor at the precision stations report, keeping stored values
* Fix clearing the location in the editor, keep the chosen venue after a lookup, and keep the loading spinner until a lookup ends
* Save and read a latitude, longitude, altitude, speed or heading of 0
* Fix distances for identical points, keep New York, NY, and name a locality and region once

= 6.0.0 ( 2026-10-18 ) =
* Requires ClassicPress 2.7; tested with WordPress 7.1
* Remove the Bing providers and MapQuest elevation, whose services were retired, and stop calling retired MapQuest hosts
* Move HERE weather and maps to the current v3 APIs and fix Weatherstack, Pirate Weather, NWS, Meteostat, Visual Crossing, Xweather, GeoNames, Geoapify, Google, LocationIQ, Nominatim and Pelias parsing
* Add optional map-only API keys for Google, HERE, LocationIQ and MapQuest, Google URL signing, and serve Geoapify map images from the site
* Keep hidden locations out of ActivityPub, use the visibility a Micropub client sends, and honor location visibility in widgets, photos and archives
* Let authors and commenters manage the location of their own content, and check permissions on bulk actions and lookups
* Validate coordinates and location fields when saving, and from Micropub and Webmentions
* Use the post's timezone in sloc_get_comment_datetime(), and ignore invalid timezones instead of failing
* Calculate sun and moon times for the local date and name moon phases correctly
* Use the fallback weather provider when a provider can't serve a time, and cache past weather by hour
* Keep readings of 0 and convert units correctly
* Find airports and weather stations from small sorted indexes instead of large data files, and refresh the airport data
* Fix the map archive fatal error when no map provider is set
* Fix widget forms, wrappers and errors, and keep service responses and credentials out of error messages
* Escape output late and sanitize request input
* Give static map images alternative text and keep them within provider limits
* Fix PHP 8 deprecations
* Deprecate ifset(), ifset_round() and Simple_Location_Plugin::load_textdomain()
* Document all classes, functions and hooks, and add a test suite for WordPress and ClassicPress

= 5.0.25 ( 2026-07-27 ) =
* Checked for compatibility with latest version
* Remove live ability to use development sites
* Lock airport and timezone lookup behind optional user login requirement
* Remove ability for bulk update if the user does not have permission to do so

= 5.0.24 ( 2026-02-25 ) =
* Fix issues with Last Seen Widget
* Refresh data
* Identify short circuit logic that was not triggering
* Fix variable naming
* Toggle srcset to false by default due load
* Update weather providers to latest APIs where possible
* Fix text domain warning error

Older releases are listed in [changelog.md](https://github.com/dshanske/simple-location/blob/trunk/changelog.md).
