<?php
// ============================================================
// Ejemplo de configuración para ETECSA.
// Copiar como config/config.php (fuera de public/ y de api/) y
// rellenar con los datos reales del panel de hosting.
// ============================================================

return [
    'env' => 'production',

    'db' => [
        'host'    => 'localhost',
        'port'    => 3306,
        'name'    => 'usuario_deshidratados',
        'user'    => 'usuario_deshidratados',
        'pass'    => 'CAMBIAR_ESTA_CLAVE',
        'charset' => 'utf8mb4',
    ],

    // Carpeta física donde se guardan las imágenes subidas.
    'uploads' => dirname(__DIR__) . '/public/uploads',

    // Ruta pública con la que se sirven esas imágenes.
    'uploads_url' => '/uploads',

    // ========================================================
    // Pagos. Las credenciales NUNCA se envían al navegador.
    // ========================================================
    'payments' => [
        'enzona' => [
            // Cambia a true cuando estén las credenciales del comercio.
            'enabled'         => false,
            // Solo para pruebas locales: simula el pago sin llamar a Enzona.
            // Se activa únicamente si 'env' es local, development o testing.
            'mock'            => false,
            'env'             => 'sandbox', // sandbox | production
            'consumer_key'    => '',
            'consumer_secret' => '',
            'merchant_uuid'   => '',
            'terminal_id'     => '',
            // Opcional: fuerza una base distinta (ej. https://apisandbox.enzona.net).
            'api_base'        => '',
        ],
    ],
];
