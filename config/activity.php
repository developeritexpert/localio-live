<?php

return [
    // Explicit cutover only. Do not switch stores automatically during a Redis outage.
    'driver' => env('ACTIVITY_TRACKING_DRIVER', 'redis'),
];
