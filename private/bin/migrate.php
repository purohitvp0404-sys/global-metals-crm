<?php
if (PHP_SAPI !== 'cli') exit(1);
require dirname(__DIR__) . '/core.php';
require PRIVATE_DIR . '/modules.php';
$db = connect(require PRIVATE_DIR . '/config.php');
if ((int)scalar("SELECT GET_LOCK('global_metals_schema_migration',30)") !== 1) exit(2);
try { migrateModules(); echo "CRM module migration complete.\n"; }
finally { scalar("SELECT RELEASE_LOCK('global_metals_schema_migration')"); }
