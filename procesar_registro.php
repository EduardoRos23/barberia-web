<?php

declare(strict_types=1);

require_once __DIR__ . '/Conexion.php';

header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('Método no permitido.');
}

$valor = static function (string $campo): string {
    return isset($_POST[$campo]) && is_string($_POST[$campo]) ? trim($_POST[$campo]) : '';
};
$longitud = static function (string $texto): int {
    return function_exists('mb_strlen') ? mb_strlen($texto, 'UTF-8') : strlen($texto);
};

$nombre = $valor('nombre');
$fechaTexto = $valor('fecha_nacimiento');
$telefono = $valor('telefono');
$correo = $valor('correo');
$password = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';
$confirmacion = isset($_POST['password_confirmacion']) && is_string($_POST['password_confirmacion'])
    ? $_POST['password_confirmacion']
    : '';
$errores = [];

if ($longitud($nombre) < 3 || $longitud($nombre) > 100) {
    $errores[] = 'El nombre debe tener entre 3 y 100 caracteres.';
}
if (!preg_match('/^[0-9]{10}$/D', $telefono)) {
    $errores[] = 'El teléfono debe tener exactamente 10 dígitos.';
}
if (strlen($correo) > 254 || filter_var($correo, FILTER_VALIDATE_EMAIL) === false) {
    $errores[] = 'Ingresa un correo electrónico válido.';
}

$fecha = DateTimeImmutable::createFromFormat('!Y-m-d', $fechaTexto);
$erroresFecha = DateTimeImmutable::getLastErrors();
$fechaValida = $fecha !== false
    && ($erroresFecha === false || ($erroresFecha['warning_count'] === 0 && $erroresFecha['error_count'] === 0))
    && $fecha->format('Y-m-d') === $fechaTexto;
if (!$fechaValida || $fecha < new DateTimeImmutable('1930-01-01')
    || $fecha > (new DateTimeImmutable('today'))->modify('-18 years')) {
    $errores[] = 'Debes indicar una fecha válida y tener al menos 18 años.';
}

if ($longitud($password) < 8
    || preg_match('/[A-Z]/', $password) !== 1
    || preg_match('/[a-z]/', $password) !== 1
    || preg_match('/[0-9]/', $password) !== 1
    || preg_match('/[^A-Za-z0-9]/', $password) !== 1) {
    $errores[] = 'La contraseña debe tener al menos 8 caracteres, mayúscula, minúscula, número y símbolo.';
}
if ($password !== $confirmacion) {
    $errores[] = 'Las contraseñas no coinciden.';
}
if ($valor('terminos') !== 'aceptado') {
    $errores[] = 'Debes aceptar los términos y condiciones.';
}

if ($errores === []) {
    try {
        $consulta = Conexion::obtenerPDO()->prepare(
            'INSERT INTO usuarios (nombre, fecha_nacimiento, telefono, correo, password_hash) '
            . 'VALUES (:nombre, :fecha_nacimiento, :telefono, :correo, :password_hash)'
        );
        $consulta->execute([
            ':nombre' => $nombre,
            ':fecha_nacimiento' => $fechaTexto,
            ':telefono' => $telefono,
            ':correo' => $correo,
            ':password_hash' => password_hash($password, PASSWORD_DEFAULT),
        ]);
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') {
            $errores[] = 'Ya existe una cuenta con ese correo electrónico.';
        } else {
            error_log('Error al registrar usuario: ' . $e->getMessage());
            http_response_code(503);
            $errores[] = 'No se pudo completar el registro. Inténtalo más tarde.';
        }
    } catch (Throwable $e) {
        error_log('Error al registrar usuario: ' . $e->getMessage());
        http_response_code(503);
        $errores[] = 'No se pudo completar el registro. Inténtalo más tarde.';
    }
}

if ($errores !== []) {
    if (http_response_code() === false || http_response_code() === 200) {
        http_response_code(422);
    }
    ?>
    <!doctype html>
    <html lang="es">
    <head>
        <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="#171815"><title>No se pudo registrar | Estudio Barbero</title>
        <link rel="stylesheet" href="landing.css"><link rel="stylesheet" href="registro.css">
    </head>
    <body class="landing">
        <a class="skip-link" href="#contenido">Saltar al contenido</a>
        <header class="site-header"><div class="container site-header__top">
            <a class="brand" href="index.html" aria-label="Estudio Barbero, inicio"><span class="brand__mark" aria-hidden="true">N.</span><span class="brand__text">ESTUDIO <strong>BARBERO</strong><small>QUERÉTARO · MÉXICO</small></span></a>
            <a class="button button--small button--outline" href="registro.html">Volver al registro</a>
        </div></header>
        <main id="contenido" class="container register-result"><section class="register-result-panel" aria-labelledby="resultado-title">
            <p class="eyebrow eyebrow--dark">REGISTRO DE CLIENTE</p><h1 id="resultado-title">No se pudo completar el registro</h1>
            <ul><?php foreach ($errores as $error): ?><li><?= htmlspecialchars($error, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></li><?php endforeach; ?></ul>
            <a class="button button--dark" href="registro.html">Revisar mis datos</a>
        </section></main>
        <footer class="site-footer"><div class="container site-footer__inner"><a class="brand brand--footer" href="index.html"><span class="brand__mark" aria-hidden="true">N.</span><span class="brand__text">ESTUDIO <strong>BARBERO</strong><small>QUERÉTARO · MÉXICO</small></span></a><p>© 2026 Estudio Barbero. <span>Nombre provisional · todos los derechos reservados.</span></p><a class="back-top" href="#contenido">Volver arriba ↑</a></div></footer>
    </body>
    </html>
    <?php
    exit;
}
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#171815"><title>Registro completado | Estudio Barbero</title>
    <link rel="stylesheet" href="landing.css"><link rel="stylesheet" href="registro.css">
</head>
<body class="landing">
    <a class="skip-link" href="#contenido">Saltar al contenido</a>
    <header class="site-header"><div class="container site-header__top">
        <a class="brand" href="index.html" aria-label="Estudio Barbero, inicio"><span class="brand__mark" aria-hidden="true">N.</span><span class="brand__text">ESTUDIO <strong>BARBERO</strong><small>QUERÉTARO · MÉXICO</small></span></a>
        <a class="button button--small button--outline" href="index.html">Volver al sitio</a>
    </div></header>
    <main id="contenido" class="container register-result"><section class="register-result-panel" aria-labelledby="resultado-title">
        <p class="eyebrow eyebrow--dark">REGISTRO DE CLIENTE</p><h1 id="resultado-title">Tu cuenta está lista.</h1>
        <p>Tu cuenta fue creada correctamente. Inicia sesión para reservar y consultar tus citas.</p>
        <a class="button button--dark" href="cliente-login.php">Iniciar sesión y reservar</a>
    </section></main>
    <footer class="site-footer"><div class="container site-footer__inner"><a class="brand brand--footer" href="index.html"><span class="brand__mark" aria-hidden="true">N.</span><span class="brand__text">ESTUDIO <strong>BARBERO</strong><small>QUERÉTARO · MÉXICO</small></span></a><p>© 2026 Estudio Barbero. <span>Nombre provisional · todos los derechos reservados.</span></p><a class="back-top" href="#contenido">Volver arriba ↑</a></div></footer>
</body>
</html>
