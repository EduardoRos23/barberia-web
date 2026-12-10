<?php

declare(strict_types=1);

require_once __DIR__ . '/auth.php';

$adminUser = getenv('ADMIN_USERNAME');
$adminHash = getenv('ADMIN_PASSWORD_HASH');
if ($adminUser === false || $adminUser === '' || $adminHash === false || $adminHash === '') {
    http_response_code(500);
    exit('Configuración incompleta: faltan ADMIN_USERNAME y/o ADMIN_PASSWORD_HASH en el entorno.');
}

if (!empty($_SESSION['admin_autenticado'])) {
    redirigir('administracion.php');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validarCsrf(isset($_POST['csrf_token']) ? (string) $_POST['csrf_token'] : null)) {
        http_response_code(403);
        $error = 'La solicitud expiró. Recarga la página e inténtalo de nuevo.';
    } else {
        $usuario = trim((string) ($_POST['usuario'] ?? ''));
        $contrasena = (string) ($_POST['contrasena'] ?? '');

        if (hash_equals($adminUser, $usuario) && password_verify($contrasena, $adminHash)) {
            $mantenerCsrf = !empty($_SESSION['cliente_id']);
            session_regenerate_id(true);
            $_SESSION['admin_autenticado'] = true;
            $_SESSION['admin_usuario'] = $adminUser;
            if (!$mantenerCsrf) {
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            }
            redirigir('administracion.php');
        }

        $error = 'Usuario o contraseña incorrectos.';
    }
} elseif ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET, POST');
    http_response_code(405);
    exit('Método no permitido.');
}
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Acceso administrativo | Barbería</title>
    <link rel="stylesheet" href="administracion.css?v=3">
</head>
<body class="pagina-acceso">
    <main class="panel panel-acceso">
        <a class="volver" href="index.html">← Volver al sitio</a>
        <p class="sobrelinea">Barbería · Administración</p>
        <h1>Iniciar sesión</h1>
        <p class="intro">Acceso privado para gestionar servicios y productos.</p>
        <?php if ($error !== ''): ?>
            <p class="alerta" role="alert"><?= escapar($error) ?></p>
        <?php endif; ?>
        <form method="post" action="login.php" class="formulario">
            <input type="hidden" name="csrf_token" value="<?= escapar(csrfToken()) ?>">
            <label for="usuario">Usuario</label>
            <input id="usuario" name="usuario" type="text" autocomplete="username" required maxlength="100">
            <label for="contrasena">Contraseña</label>
            <input id="contrasena" name="contrasena" type="password" autocomplete="current-password" required>
            <button class="boton boton-primario" type="submit">Entrar</button>
        </form>
    </main>
</body>
</html>
