<?php
// Run from private/bin after applying the v1.0.2 file overlay.
if (PHP_SAPI !== 'cli') exit(1);
require __DIR__ . '/migrate.php';
