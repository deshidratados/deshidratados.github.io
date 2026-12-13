<?php
// /api/admin/newsletter.php
//
// GET                     → historial de envíos (20 más recientes)
// GET ?subscribers=1      → correos suscritos (para envíos masivos)
// DELETE ?id=...          → borrar un envío del historial
// DELETE ?all=1           → vaciar el historial
// POST { subject, html }  → enviar el boletín a todos los suscriptores
//
// El envío usa mail() del hosting. En ETECSA conviene configurar SMTP
// autenticado (Brevo) en una fase posterior; esta implementación deja el
// contrato listo y registra el resultado en newsletter_history.

declare(strict_types=1);
require_once __DIR__ . '/guard.php';

$method = strtoupper($_SERVER['REQUEST_METHOD']);

function newsletter_row_out(array $row)
{
    return [
        'id'               => $row['id'],
        'subject'          => $row['subject'],
        'html'             => $row['html'],
        'sent_at'          => iso_dt($row['sent_at']),
        'recipients_count' => (int) $row['recipients_count'],
    ];
}

if ($method === 'GET') {
    if (!empty($_GET['subscribers'])) {
        $emails = [];
        foreach (fetch_all('SELECT email FROM subscribers ORDER BY created_at') as $row) {
            $emails[] = $row['email'];
        }
        json_out(['emails' => $emails]);
    }

    $rows = [];
    foreach (fetch_all('SELECT * FROM newsletter_history ORDER BY sent_at DESC, id DESC LIMIT 20') as $row) {
        $rows[] = newsletter_row_out($row);
    }
    json_out(['history' => $rows]);
}

if ($method === 'DELETE') {
    if (!empty($_GET['all'])) {
        db()->exec('DELETE FROM newsletter_history');
        json_out(['ok' => true]);
    }
    $id = isset($_GET['id']) ? clean_str($_GET['id'], 36) : '';
    if ($id === '') {
        fail('Falta el id del envío.', 422);
    }
    $st = db()->prepare('DELETE FROM newsletter_history WHERE id = ?');
    $st->execute([$id]);
    if ($st->rowCount() === 0) {
        fail('Envío no encontrado.', 404);
    }
    json_out(['ok' => true]);
}

if ($method === 'POST') {
    $body = body_json();
    $subject = clean_str(isset($body['subject']) ? $body['subject'] : '', 255);
    $html = isset($body['html']) ? (string) $body['html'] : '';
    if ($subject === '' || trim($html) === '') {
        fail('Faltan el asunto o el contenido del boletín.', 422);
    }

    $emails = [];
    foreach (fetch_all('SELECT email FROM subscribers ORDER BY created_at') as $row) {
        $email = trim((string) $row['email']);
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $emails[] = $email;
        }
    }
    $emails = array_values(array_unique(array_map('strtolower', $emails)));

    if (!$emails) {
        fail('Todavía no hay suscriptores.', 422);
    }

    $from = fetch_value('SELECT `value` FROM settings WHERE `key` = ?', ['newsletter_from']);
    if (!$from) {
        $from = 'no-reply@' . (isset($_SERVER['HTTP_HOST']) ? preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST']) : 'localhost');
    }
    $fromHeader = 'Salud & Vida · Deshidratados <' . $from . '>';
    $headers = [
        'MIME-Version: 1.0',
        'Content-Type: text/html; charset=UTF-8',
        'From: ' . $fromHeader,
    ];

    $sent = 0;
    $errors = [];
    foreach ($emails as $email) {
        $ok = @mail($email, $subject, $html, implode("\r\n", $headers));
        if ($ok) {
            $sent++;
        } else {
            $errors[] = ['email' => $email, 'error' => 'mail() falló'];
        }
    }

    // El historial se registra aunque algunos correos fallen: deja constancia
    // del contenido enviado y de cuántos lo recibieron.
    insert_row('newsletter_history', [
        'id'               => uuid_v4(),
        'subject'          => $subject,
        'html'             => $html,
        'recipients_count' => $sent,
        'sent_by'          => isset($ADMIN['email']) ? $ADMIN['email'] : 'admin',
    ]);

    json_out([
        'ok'      => count($errors) === 0,
        'sent'    => $sent,
        'failed'  => count($errors),
        'total'   => count($emails),
        'errors'  => $errors,
    ]);
}

fail('Método no permitido.', 405);
