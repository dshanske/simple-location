
Filters the places inside a venue.

## Auto-generated Example

```php
add_filter(
   'sloc_places_within',
    function(
        array[],
        string $within,
        array
    ) {
        // Your code here.
        return array[];
    },
    10,
    3
);
```

## Parameters

- `array[]` $places Places as mf2 h-cards, the site's venues first. Other variable names: `$array_map_array_merge`
- *`string`* `$within` Venue page or identifier.
- `array` $args   Arguments: 'limit', 'offset', 'filter', 'local', 'provider' and 'time'. Other variable names: `$args`

## Files

- [includes/class-post-venue.php:877](https://github.com/dshanske/simple-location/blob/trunk/includes/class-post-venue.php#L877)
```php
apply_filters( 'sloc_places_within', array_map( array( __CLASS__, 'jf2_to_mf2' ), array_merge( $cards, $items ) ), $within, $args )
```



[← All Hooks](Hooks)
