<?php

// Vercel entry point: every request that is not a static file in public/ lands here.
//
// Vercel runs this file as /api/index.php. Without the overrides below, Symfony would
// treat "/api" as the app's base path, so /api/sales would be routed as /sales.
// Pretending the script is public/index.php keeps the routes exactly as they are locally.
$_SERVER['SCRIPT_FILENAME'] = __DIR__.'/../public/index.php';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['PHP_SELF'] = '/index.php';

require __DIR__.'/../public/index.php';
