<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';

require_csrf();
admin_logout();
header('Location: /admin/login.php');
exit;
