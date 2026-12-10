<?php

declare(strict_types=1);

require_once __DIR__ . '/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('Método no permitido.');
}
if (!validarCsrf(isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) ? $_POST['csrf_token'] : null)) {
    http_response_code(403);
    exit('Solicitud no válida. Recarga la página e inténtalo de nuevo.');
}
$mantenerCsrf = !empty($_SESSION['admin_autenticado']);
unset($_SESSION['cliente_id'], $_SESSION['cliente_nombre']);
session_regenerate_id(true);
if (!$mantenerCsrf) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
redirigir('cliente-login.php');
