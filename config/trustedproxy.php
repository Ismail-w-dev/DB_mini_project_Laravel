<?php

return [

    // Behind a host's proxy (Vercel), the visitor's address is in X-Forwarded-For. Without this, the limits
    // per IP address would count all visitors together. Set to * in the Dockerfile, left empty locally.
    'proxies' => env('TRUSTED_PROXIES'),

];
