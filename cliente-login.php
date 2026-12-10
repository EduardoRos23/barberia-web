<?php

declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/Conexion.php';

if (!empty($_SESSION['cliente_id'])) {
    redirigir('mis-citas.php');
}
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validarCsrf(isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) ? $_POST['csrf_token'] : null)) {
        http_response_code(403);
        $error = 'La solicitud expiró. Recarga la página e inténtalo de nuevo.';
    } else {
        $correo = isset($_POST['correo']) && is_string($_POST['correo']) ? trim($_POST['correo']) : '';
        $password = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';
        if ($correo === '' || strlen($correo) > 254 || filter_var($correo, FILTER_VALIDATE_EMAIL) === false || $password === '') {
            $error = 'Correo o contraseña incorrectos.';
        } else {
            try {
                $consulta = Conexion::obtenerPDO()->prepare('SELECT id, nombre, password_hash FROM usuarios WHERE correo = :correo');
                $consulta->execute([':correo' => $correo]);
                $cliente = $consulta->fetch();
                if ($cliente !== false && password_verify($password, $cliente['password_hash'])) {
                    $mantenerCsrf = !empty($_SESSION['admin_autenticado']);
                    session_regenerate_id(true);
                    $_SESSION['cliente_id'] = (int) $cliente['id'];
                    $_SESSION['cliente_nombre'] = (string) $cliente['nombre'];
                    if (!$mantenerCsrf) {
                        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                    }
                    redirigir('mis-citas.php');
                }
                $error = 'Correo o contraseña incorrectos.';
            } catch (Throwable $e) {
                error_log('Error al iniciar sesión de cliente: ' . $e->getMessage());
                http_response_code(503);
                $error = 'No se pudo iniciar sesión. Inténtalo más tarde.';
            }
        }
    }
} elseif ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET, POST');
    http_response_code(405);
    exit('Método no permitido.');
}
?>
<!doctype html>
<html lang="es">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Acceso de cliente | Barbería</title><link rel="stylesheet" href="administracion.css?v=3"></head>
<body class="pagina-acceso"><main class="panel panel-acceso">
    <a class="volver" href="index.html">← Volver al sitio</a>
    <p class="sobrelinea">Barbería · Clientes</p><h1>Iniciar sesión</h1>
    <p class="intro">Entra para reservar y gestionar tus citas.</p>
    <?php if ($error !== ''): ?><p class="aviso aviso-error" role="alert"><?= escapar($error) ?></p><?php endif; ?>
    <form method="post" action="cliente-login.php" class="formulario">
        <input type="hidden" name="csrf_token" value="<?= escapar(csrfToken()) ?>">
        <label for="correo">Correo electrónico</label><input id="correo" name="correo" type="email" autocomplete="username" required maxlength="254">
        <label for="password">Contraseña</label><input id="password" name="password" type="password" autocomplete="current-password" required>
        <button class="boton boton-primario" type="submit">Entrar</button>
    </form>
    <p class="intro">¿Aún no tienes cuenta? <a href="registro.html">Regístrate aquí</a>.</p>
</main></body></html>
