<?php
echo "PHP OK\n";
echo "PHP_VERSION: " . PHP_VERSION . "\n";
echo "SAPI: " . php_sapi_name() . "\n";

$cfgPath = __DIR__ . '/assets/img/hero/hero-slides.json';
echo "\n\$cfgPath: $cfgPath\n";
echo "file_exists: " . (file_exists($cfgPath) ? 'yes' : 'no') . "\n";
