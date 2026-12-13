<?php
// Guardián común de los endpoints de administración.
// Deja en $ADMIN la cuenta autenticada y valida el token CSRF.

declare(strict_types=1);
require_once dirname(__DIR__) . '/bootstrap.php';

$ADMIN = require_admin();
require_csrf();
