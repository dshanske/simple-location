
Filters whether a venue search includes places that have since closed, for providers that know them.


a week or more ago.

## Auto-generated Example

```php
add_filter(
   'sloc_venue_include_closed',
    function(
        bool $closed,
        DateTimeImmutable $time = null,
        Venue_Provider $provider
    ) {
        // Your code here.
        return $closed;
    },
    10,
    3
);
```

## Parameters

- *`bool`* `$closed` Whether to include them. By default, when the search is for a time
- *`DateTimeImmutable|null`* `$time` Time the search is for, or null for now.
- *`Venue_Provider`* `$provider` Venue provider.

## Files

- [includes/class-venue-provider.php:616](https://github.com/dshanske/simple-location/blob/trunk/includes/class-venue-provider.php#L616)
```php
apply_filters( 'sloc_venue_include_closed', $closed, $this->time, $this )
```



[← All Hooks](Hooks)
