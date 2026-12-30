<?php

return [
    'sites' => array_values(array_filter(array_map(
        fn (string $site): string => strtolower(trim($site)),
        explode(',', env('ANALYTICS_SITES', 'tobias-hopp.de,rezeptbuch.tobias-hopp.de'))
    ))),
];
