<?php
// POST /api/admin/uploads.php  (multipart/form-data)
// Campos: file, slug (opcional)
// Guarda la imagen en public/uploads/products/<slug>/ y devuelve su URL.

declare(strict_types=1);
require_once __DIR__ . '/guard.php';

require_method('POST');

if (!isset($_FILES['file']) || !is_array($_FILES['file'])) {
    fail('No llegó ningún archivo.', 422);
}

$file = $_FILES['file'];
if ($file['error'] !== UPLOAD_ERR_OK) {
    $messages = [
        UPLOAD_ERR_INI_SIZE   => 'La imagen supera el límite del servidor.',
        UPLOAD_ERR_FORM_SIZE  => 'La imagen supera el límite del formulario.',
        UPLOAD_ERR_PARTIAL    => 'La subida se interrumpió.',
        UPLOAD_ERR_NO_FILE    => 'No se seleccionó ningún archivo.',
        UPLOAD_ERR_NO_TMP_DIR => 'Falta la carpeta temporal del servidor.',
        UPLOAD_ERR_CANT_WRITE => 'El servidor no pudo escribir la imagen.',
    ];
    fail(isset($messages[$file['error']]) ? $messages[$file['error']] : 'Error al subir la imagen.', 422);
}

$maxBytes = 8 * 1024 * 1024;
if ($file['size'] <= 0 || $file['size'] > $maxBytes) {
    fail('La imagen debe pesar menos de 8 MB.', 422);
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($file['tmp_name']);
$allowed = [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/webp' => 'webp',
    'image/gif'  => 'gif',
];
if (!isset($allowed[$mime])) {
    fail('Formato no permitido. Usa JPG, PNG, WEBP o GIF.', 422);
}

$slug = slugify(isset($_POST['slug']) ? $_POST['slug'] : 'general');
if ($slug === '') {
    $slug = 'general';
}

$uploadsDir = cfg('uploads', APP_ROOT . '/public/uploads');
$uploadsUrl = cfg('uploads_url', '/uploads');
$dir = rtrim($uploadsDir, '/') . '/products/' . $slug;
if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
    fail('No se pudo crear la carpeta de imágenes.', 500);
}

$name = date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.' . $allowed[$mime];
$target = $dir . '/' . $name;

if (!move_uploaded_file($file['tmp_name'], $target)) {
    fail('No se pudo guardar la imagen.', 500);
}
@chmod($target, 0664);

json_out([
    'ok'   => true,
    'url'  => rtrim($uploadsUrl, '/') . '/products/' . $slug . '/' . $name,
    'path' => 'products/' . $slug . '/' . $name,
]);
