<?php
declare(strict_types=1);

// Use the same server-backed entry point as the cPanel deployment.
$base = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/odoo/index.php'))), '/');
header('Location: ' . $base . '/php-erp/public/', true, 302);
exit;
