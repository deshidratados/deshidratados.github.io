<?php
// POST /api/admin/logout.php

declare(strict_types=1);
require_once dirname(__DIR__) . '/bootstrap.php';

require_method('POST');
require_same_origin();

if (current_admin()) {
    require_csrf();
}
logout_admin();

json_out(['ok' => true]);
