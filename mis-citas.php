<?php

declare(strict_types=1);

require_once __DIR__ . '/auth.php';
requerirCliente();
require_once __DIR__ . '/CitasRepository.php';

$repo = new CitasRepository();
$clienteId = $_SESSION['cliente_id'];
$error = '';
$servicioId = filter_input(INPUT_GET, 'servicio', FILTER_VALIDATE_INT) ?: 0;
$barberoId = filter_input(INPUT_GET, 'barbero', FILTER_VALIDATE_INT) ?: 0;
$fecha = isset($_GET['fecha']) && is_string($_GET['fecha']) ? $_GET['fecha'] : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validarCsrf(isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) ? $_POST['csrf_token'] : null)) {
        http_response_code(403);
        exit('La solicitud expiró. Recarga la página e inténtalo de nuevo.');
    }
    $accion = isset($_POST['accion']) && is_string($_POST['accion']) ? $_POST['accion'] : '';
    try {
        if ($accion === 'reservar') {
            $servicioId = filter_var($_POST['servicio_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
            $barberoId = filter_var($_POST['barbero_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
            $fecha = isset($_POST['fecha']) && is_string($_POST['fecha']) ? $_POST['fecha'] : '';
            $hora = isset($_POST['hora']) && is_string($_POST['hora']) ? $_POST['hora'] : '';
            $repo->crearCita($clienteId, $barberoId, $servicioId, $fecha, $hora);
            $_SESSION['flash_citas'] = 'Cita confirmada.';
            redirigir('mis-citas.php');
        }
        if ($accion === 'cancelar') {
            $citaId = filter_var($_POST['cita_id'] ?? null, FILTER_VALIDATE_INT);
            if ($citaId === false || $citaId === null || $citaId < 1) {
                throw new InvalidArgumentException('La cita seleccionada no es válida.');
            }
            $repo->cancelarCitaCliente($citaId, $clienteId);
            $_SESSION['flash_citas'] = 'Cita cancelada.';
            redirigir('mis-citas.php');
        }
        throw new InvalidArgumentException('Acción no válida.');
    } catch (InvalidArgumentException|RuntimeException $e) {
        $error = $e->getMessage();
    } catch (Throwable $e) {
        error_log('Error al gestionar citas de cliente: ' . $e->getMessage());
        $error = 'No se pudo completar la operación. Inténtalo más tarde.';
    }
}

$servicios = $repo->listarServicios();
$barberos = $repo->listarBarberos(true);
$horarios = [];
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $servicioId > 0 && $barberoId > 0 && $fecha !== '') {
    try {
        $horarios = $repo->horariosDisponibles($barberoId, $servicioId, $fecha);
    } catch (InvalidArgumentException $e) {
        $error = $e->getMessage();
    }
}
$citas = $repo->listarCitas($clienteId);
$flash = $_SESSION['flash_citas'] ?? '';
unset($_SESSION['flash_citas']);
$zona = new DateTimeZone('America/Mexico_City');
$hoy = new DateTimeImmutable('today', $zona);
$fechaMin = $hoy->format('Y-m-d');
$fechaMax = $hoy->modify('+30 days')->format('Y-m-d');
?>
<!doctype html>
<html lang="es">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Mis citas | Barbería</title><link rel="stylesheet" href="administracion.css?v=3"></head>
<body>
<header class="barra-superior"><a class="marca" href="index.html">Barbería</a><div class="acciones-superiores"><span>Hola, <?= escapar((string) $_SESSION['cliente_nombre']) ?></span><form method="post" action="cliente-logout.php"><input type="hidden" name="csrf_token" value="<?= escapar(csrfToken()) ?>"><button class="boton boton-sutil" type="submit">Cerrar sesión</button></form></div></header>
<main class="contenedor">
    <section class="encabezado"><p class="sobrelinea">Tu agenda</p><h1>Reserva o consulta tus citas</h1><p>Los horarios se muestran en hora de México centro. Las citas se confirman automáticamente si siguen disponibles.</p></section>
    <?php if ($flash !== ''): ?><p class="aviso aviso-exito" role="status"><?= escapar($flash) ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="aviso aviso-error" role="alert"><?= escapar($error) ?></p><?php endif; ?>
    <section class="formulario-panel booking-panel" aria-labelledby="titulo-reserva">
        <p class="sobrelinea">Nueva reserva</p><h2 id="titulo-reserva">Elige servicio, barbero y horario</h2>
        <?php if ($servicios === [] || $barberos === []): ?><p class="vacio">Aún no hay servicios o barberos disponibles para reservar.</p><?php else: ?>
        <form method="get" action="mis-citas.php" class="formulario" data-booking-filter>
            <div class="booking-choices">
                <div><label for="servicio">1. Servicio</label><select id="servicio" name="servicio" required><option value="">Selecciona un servicio</option><?php foreach ($servicios as $s): ?><option value="<?= (int) $s['id'] ?>" <?= $servicioId === (int) $s['id'] ? 'selected' : '' ?>><?= escapar($s['nombre']) ?> · <?= (int) $s['duracion_minutos'] ?> min · $<?= number_format((float) $s['precio'], 2) ?></option><?php endforeach; ?></select></div>
                <div><label for="barbero">2. Barbero</label><select id="barbero" name="barbero" required><option value="">Selecciona un barbero</option><?php foreach ($barberos as $b): ?><option value="<?= (int) $b['id'] ?>" <?= $barberoId === (int) $b['id'] ? 'selected' : '' ?>><?= escapar($b['nombre']) ?></option><?php endforeach; ?></select></div>
            </div>
            <div class="booking-calendar" data-booking-calendar hidden>
                <div class="booking-calendar__header"><div><span class="calendar-card__kicker">DISPONIBILIDAD PARA TU SELECCIÓN</span><h3 data-booking-month>Elige servicio y barbero</h3></div><div class="calendar-nav"><button type="button" data-booking-prev aria-label="Mes anterior" disabled>‹</button><button type="button" data-booking-next aria-label="Mes siguiente" disabled>›</button></div></div>
                <p class="booking-status" data-booking-status role="status" aria-live="polite">Selecciona un servicio y un barbero para consultar los días.</p>
                <div class="booking-calendar__weekdays" aria-hidden="true"><span>Lun</span><span>Mar</span><span>Mié</span><span>Jue</span><span>Vie</span><span>Sáb</span><span>Dom</span></div>
                <div class="booking-calendar__days" data-booking-days role="group" aria-label="Días disponibles para el servicio y barbero seleccionados"></div>
                <ul class="calendar-legend" aria-label="Leyenda de disponibilidad"><li><span class="availability-dot availability-dot--open" aria-hidden="true"></span>Hay horarios</li><li><span class="availability-dot availability-dot--full" aria-hidden="true"></span>Sin cupo</li><li><span class="availability-dot availability-dot--closed" aria-hidden="true"></span>Sin atención</li></ul>
                <p class="availability-note">Los días verdes tienen al menos un horario libre para este servicio y barbero. La reserva se confirma al enviar.</p>
            </div>
            <div class="booking-fallback-date" data-booking-fallback>
                <label for="fecha">Fecha (próximos 30 días)</label><input id="fecha" name="fecha" type="date" min="<?= escapar($fechaMin) ?>" max="<?= escapar($fechaMax) ?>" value="<?= escapar($fecha) ?>" required>
                <button class="boton boton-sutil" type="submit">Consultar horarios manualmente</button>
            </div>
        </form>
        <p class="booking-server-empty vacio" data-booking-server-empty <?= $fecha !== '' && $horarios === [] ? '' : 'hidden' ?>>No hay horarios disponibles para esa selección. Elige otra fecha.</p>
        <form method="post" action="mis-citas.php" class="formulario booking-confirm" data-booking-form <?= $horarios === [] ? 'hidden' : '' ?>>
            <input type="hidden" name="csrf_token" value="<?= escapar(csrfToken()) ?>"><input type="hidden" name="accion" value="reservar">
            <input type="hidden" name="servicio_id" value="<?= $servicioId > 0 ? $servicioId : '' ?>" data-booking-service><input type="hidden" name="barbero_id" value="<?= $barberoId > 0 ? $barberoId : '' ?>" data-booking-barber><input type="hidden" name="fecha" value="<?= escapar($fecha) ?>" data-booking-date>
            <div data-booking-time-panel><label for="hora">3. Horario disponible</label><select id="hora" name="hora" required data-booking-time><option value="">Selecciona una hora</option><?php foreach ($horarios as $h): ?><option value="<?= escapar($h) ?>"><?= escapar($h) ?></option><?php endforeach; ?></select></div>
            <button class="boton boton-primario" type="submit" data-booking-submit <?= $horarios === [] ? 'disabled' : '' ?>>Confirmar cita</button>
            <p class="ayuda">Inicios cada 30 minutos, con 10 minutos de margen entre servicios. La agenda se valida de nuevo al confirmar.</p>
        </form>
        <?php endif; ?>
    </section>
    <section class="listado-panel" aria-labelledby="titulo-citas"><div class="cabecera-listado"><div><p class="sobrelinea">Historial</p><h2 id="titulo-citas">Mis citas</h2></div></div>
        <p class="vacio">Para cambiar una cita, cancélala con al menos 24 horas de anticipación y reserva un nuevo horario.</p>
        <?php if ($citas === []): ?><p class="vacio">Todavía no tienes citas.</p><?php else: ?><div class="tabla-contenedor"><table><thead><tr><th>Fecha y hora</th><th>Servicio</th><th>Barbero</th><th>Estado</th><th>Acciones</th></tr></thead><tbody>
        <?php foreach ($citas as $c): ?><tr><td data-label="Fecha y hora"><?= escapar((new DateTimeImmutable($c['inicio'], $zona))->format('d/m/Y H:i')) ?></td><td data-label="Servicio"><?= escapar($c['servicio_nombre']) ?> · $<?= number_format((float) $c['servicio_precio'], 2) ?></td><td data-label="Barbero"><?= escapar($c['barbero_nombre']) ?></td><td data-label="Estado"><?= escapar(str_replace('_', ' ', $c['estado'])) ?></td><td data-label="Acciones" class="acciones-fila"><?php if ($c['estado'] === 'confirmada' && new DateTimeImmutable($c['inicio'], $zona) >= new DateTimeImmutable('+24 hours', $zona)): ?><form method="post" action="mis-citas.php" onsubmit="return confirm('¿Cancelar esta cita?');"><input type="hidden" name="csrf_token" value="<?= escapar(csrfToken()) ?>"><input type="hidden" name="accion" value="cancelar"><input type="hidden" name="cita_id" value="<?= (int) $c['id'] ?>"><button class="enlace-accion enlace-peligro" type="submit">Cancelar</button></form><?php else: ?>—<?php endif; ?></td></tr><?php endforeach; ?>
        </tbody></table></div><?php endif; ?>
    </section>
</main><script src="disponibilidad-cliente.js?v=2" defer></script></body></html>
