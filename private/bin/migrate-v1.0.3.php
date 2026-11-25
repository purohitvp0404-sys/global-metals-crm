<?php
// Run from private/bin after applying the v1.0.3 overlay.
if (PHP_SAPI !== 'cli') exit(1);
require __DIR__ . '/migrate.php';
