
Filters the name in a language of a locality whose name isn't written in Latin letters.

## Auto-generated Example

```php
add_filter(
   'sloc_locality_name',
    function(
        string|null,
        string $name,
        string $country_code,
        string $language
    ) {
        // Your code here.
        return string|null;
    },
    10,
    4
);
```

## Parameters

- `string|null` $found        Name, or null if it isn't known. Other variable names: `$is_string_found_found_null`
- *`string`* `$name` Locality, as a provider gave it.
- *`string`* `$country_code` Country code.
- *`string`* `$language` Language code.

## Files

- [includes/class-sloc-address-format.php:313](https://github.com/dshanske/simple-location/blob/trunk/includes/class-sloc-address-format.php#L313)
```php
apply_filters( 'sloc_locality_name', is_string( $found ) && '' !== $found ? $found : null, $name, $country, $language )
```



[← All Hooks](Hooks)
