<?php

declare(strict_types=1);

require_once __DIR__ . '/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('Método no permitido.');
}

if (!validarCsrf(isset($_POST['csrf_token']) ? (string) $_POST['csrf_token'] : null)) {
    http_response_code(403);
    exit('Solicitud no válida. Recarga la página e inténtalo de nuevo.');
}

unset($_SESSION['admin_autenticado'], $_SESSION['admin_usuario']);
session_regenerate_id(true);
if (empty($_SESSION['cliente_id'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
redirigir('login.php');
