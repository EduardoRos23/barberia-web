<?php

declare(strict_types=1);

require_once __DIR__ . '/auth.php';
requerirAdmin();
require_once __DIR__ . '/CitasRepository.php';

$repo = new CitasRepository();
$error = '';
$flash = $_SESSION['flash_agenda'] ?? '';
unset($_SESSION['flash_agenda']);
$dias = [2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves', 5 => 'Viernes', 6 => 'Sábado'];
$estados = ['confirmada', 'completada', 'cancelada', 'no_asistio'];
$seccionAgenda = isset($_GET['seccion']) && in_array($_GET['seccion'], ['barberos', 'citas'], true)
    ? $_GET['seccion']
    : 'barberos';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validarCsrf(isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) ? $_POST['csrf_token'] : null)) {
        http_response_code(403);
        exit('La solicitud expiró. Recarga la página e inténtalo de nuevo.');
    }
    $accion = isset($_POST['accion']) && is_string($_POST['accion']) ? $_POST['accion'] : '';
    try {
        if ($accion === 'guardar_barbero') {
            $id = filter_var($_POST['barbero_id'] ?? null, FILTER_VALIDATE_INT);
            $nombre = isset($_POST['nombre']) && is_string($_POST['nombre']) ? trim($_POST['nombre']) : '';
            $repo->guardarBarbero($nombre, $id !== false && $id > 0 ? $id : null);
            $_SESSION['flash_agenda'] = 'Barbero guardado.';
        } elseif ($accion === 'estado_barbero') {
            $id = filter_var($_POST['barbero_id'] ?? null, FILTER_VALIDATE_INT);
            if ($id === false || $id < 1) {
                throw new InvalidArgumentException('Barbero no válido.');
            }
            $repo->cambiarEstadoBarbero($id, ($_POST['activo'] ?? '') === '1');
            $_SESSION['flash_agenda'] = 'Estado del barbero actualizado.';
        } elseif ($accion === 'guardar_horario') {
            $id = filter_var($_POST['barbero_id'] ?? null, FILTER_VALIDATE_INT);
            if ($id === false || $id < 1) {
                throw new InvalidArgumentException('Barbero no válido.');
            }
            $entrada = isset($_POST['horario']) && is_array($_POST['horario']) ? $_POST['horario'] : [];
            $horarios = [];
            foreach ($dias as $dia => $etiqueta) {
                $fila = $entrada[$dia] ?? null;
                if (is_array($fila) && ($fila['activo'] ?? '') === '1') {
                    $horarios[$dia] = [
                        'inicio' => is_string($fila['inicio'] ?? null) ? $fila['inicio'] : '',
                        'fin' => is_string($fila['fin'] ?? null) ? $fila['fin'] : '',
                    ];
                }
            }
            $repo->guardarHorarios($id, $horarios);
            $_SESSION['flash_agenda'] = 'Horario semanal actualizado.';
        } elseif ($accion === 'bloquear_fecha') {
            $barberoId = filter_var($_POST['barbero_id'] ?? null, FILTER_VALIDATE_INT);
            $fecha = isset($_POST['fecha']) && is_string($_POST['fecha']) ? $_POST['fecha'] : '';
            $motivo = isset($_POST['motivo']) && is_string($_POST['motivo']) ? trim($_POST['motivo']) : '';
            if ($barberoId === false || $barberoId < 1) {
                throw new InvalidArgumentException('Barbero no válido.');
            }
            $repo->bloquearFecha($barberoId, $fecha, $motivo);
            $_SESSION['flash_agenda'] = 'Día bloqueado.';
        } elseif ($accion === 'quitar_bloqueo') {
            $id = filter_var($_POST['bloqueo_id'] ?? null, FILTER_VALIDATE_INT);
            if ($id === false || $id < 1) {
                throw new InvalidArgumentException('Bloqueo no válido.');
            }
            $repo->eliminarBloqueo($id);
            $_SESSION['flash_agenda'] = 'Bloqueo eliminado.';
        } elseif ($accion === 'reservar') {
            $clienteId = filter_var($_POST['cliente_id'] ?? null, FILTER_VALIDATE_INT);
            $barberoId = filter_var($_POST['barbero_id'] ?? null, FILTER_VALIDATE_INT);
            $servicioId = filter_var($_POST['servicio_id'] ?? null, FILTER_VALIDATE_INT);
            $fecha = isset($_POST['fecha']) && is_string($_POST['fecha']) ? $_POST['fecha'] : '';
            $hora = isset($_POST['hora']) && is_string($_POST['hora']) ? $_POST['hora'] : '';
            if ($clienteId === false || $clienteId < 1 || $barberoId === false || $barberoId < 1 || $servicioId === false || $servicioId < 1) {
                throw new InvalidArgumentException('Selecciona un cliente, servicio y barbero válidos.');
            }
            $repo->crearCita($clienteId, $barberoId, $servicioId, $fecha, $hora);
            $_SESSION['flash_agenda'] = 'Cita confirmada para el cliente.';
        } elseif ($accion === 'estado_cita') {
            $id = filter_var($_POST['cita_id'] ?? null, FILTER_VALIDATE_INT);
            $estado = isset($_POST['estado']) && is_string($_POST['estado']) ? $_POST['estado'] : '';
            if ($id === false || $id < 1 || !in_array($estado, $estados, true)) {
                throw new InvalidArgumentException('Cita o estado no válido.');
            }
            $repo->cambiarEstado($id, $estado);
            $_SESSION['flash_agenda'] = 'Estado de la cita actualizado.';
        } else {
            throw new InvalidArgumentException('Acción no válida.');
        }
        $seccionDestino = in_array($accion, ['reservar', 'estado_cita'], true) ? 'citas' : 'barberos';
        $anclaDestino = $accion === 'estado_cita' ? 'listado-citas' : ($accion === 'quitar_bloqueo' ? 'bloqueos' : $seccionDestino);
        redirigir('agenda-admin.php?seccion=' . $seccionDestino . '#' . $anclaDestino);
    } catch (InvalidArgumentException|PDOException $e) {
        $error = $e instanceof PDOException && $e->getCode() === '23000'
            ? 'Ese barbero ya tiene un bloqueo para esa fecha.'
            : $e->getMessage();
    } catch (Throwable $e) {
        error_log('Error al administrar la agenda: ' . $e->getMessage());
        $error = 'No se pudo completar la operación. Inténtalo más tarde.';
    }
}

$barberos = $repo->listarBarberos();
$horariosPorBarbero = [];
foreach ($repo->listarHorarios() as $h) {
    $horariosPorBarbero[(int) $h['barbero_id']][(int) $h['dia_semana']] = $h;
}
$bloqueos = $repo->listarBloqueos();
$citas = $repo->listarCitas();
$clientes = $repo->listarClientes();
$servicios = $repo->listarServicios();
$disponibles = [];
$consultaCliente = filter_input(INPUT_GET, 'cliente', FILTER_VALIDATE_INT) ?: 0;
$consultaServicio = filter_input(INPUT_GET, 'servicio', FILTER_VALIDATE_INT) ?: 0;
$consultaBarbero = filter_input(INPUT_GET, 'barbero', FILTER_VALIDATE_INT) ?: 0;
$consultaFecha = isset($_GET['fecha']) && is_string($_GET['fecha']) ? $_GET['fecha'] : '';
if ($consultaServicio > 0 && $consultaBarbero > 0 && $consultaFecha !== '') {
    try {
        $disponibles = $repo->horariosDisponibles($consultaBarbero, $consultaServicio, $consultaFecha);
    } catch (InvalidArgumentException $e) {
        $error = $e->getMessage();
    }
}
$zona = new DateTimeZone('America/Mexico_City');
$hoy = new DateTimeImmutable('today', $zona);
?>
<!doctype html>
<html lang="es">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Agenda y equipo | Barbería</title><link rel="stylesheet" href="administracion.css?v=3"></head>
<body>
<header class="barra-superior"><a class="marca" href="index.html">Barbería</a><div class="acciones-superiores"><span>Sesión: <?= escapar((string) ($_SESSION['admin_usuario'] ?? 'administrador')) ?></span><form method="post" action="logout.php"><input type="hidden" name="csrf_token" value="<?= escapar(csrfToken()) ?>"><button class="boton boton-sutil" type="submit">Cerrar sesión</button></form></div></header>
<nav class="nav-admin" aria-label="Secciones de administración">
    <a href="administracion.php?seccion=servicios">Catálogo y productos</a>
    <a href="agenda-admin.php?seccion=barberos" <?= $seccionAgenda === 'barberos' ? 'aria-current="page"' : '' ?>>Barberos</a>
    <a href="agenda-admin.php?seccion=citas" <?= $seccionAgenda === 'citas' ? 'aria-current="page"' : '' ?>>Citas</a>
</nav>
<main class="contenedor">
    <section class="encabezado"><p class="sobrelinea">Panel de administración</p><h1>Agenda y equipo</h1><p>Gestiona barberos, horarios individuales, días bloqueados y citas. Horario de operación: martes a sábado, dentro de 10:00–19:00 (hora de México centro).</p></section>
    <?php if ($flash !== ''): ?><p class="aviso aviso-exito" role="status"><?= escapar($flash) ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="aviso aviso-error" role="alert"><?= escapar($error) ?></p><?php endif; ?>

    <?php if ($seccionAgenda === 'barberos'): ?>
    <section class="formulario-panel" id="barberos" aria-labelledby="titulo-barberos"><p class="sobrelinea">Equipo</p><h2 id="titulo-barberos">Agregar barbero</h2>
        <form method="post" class="formulario"><input type="hidden" name="csrf_token" value="<?= escapar(csrfToken()) ?>"><input type="hidden" name="accion" value="guardar_barbero"><label for="nombre">Nombre</label><input id="nombre" name="nombre" required maxlength="100"><button class="boton boton-primario" type="submit">Agregar</button></form>
        <?php if ($barberos === []): ?><p class="vacio">Agrega el primer barbero para habilitar reservas.</p><?php endif; ?>
        <?php foreach ($barberos as $b): $bid = (int) $b['id']; ?>
        <div class="agenda-item"><form method="post" class="formulario"><input type="hidden" name="csrf_token" value="<?= escapar(csrfToken()) ?>"><input type="hidden" name="accion" value="guardar_barbero"><input type="hidden" name="barbero_id" value="<?= $bid ?>"><label for="nombre-<?= $bid ?>">Nombre del barbero</label><input id="nombre-<?= $bid ?>" name="nombre" value="<?= escapar($b['nombre']) ?>" required maxlength="100"><button class="boton boton-sutil" type="submit">Guardar nombre</button></form>
            <form method="post" class="formulario"><input type="hidden" name="csrf_token" value="<?= escapar(csrfToken()) ?>"><input type="hidden" name="accion" value="estado_barbero"><input type="hidden" name="barbero_id" value="<?= $bid ?>"><input type="hidden" name="activo" value="<?= (int) $b['activo'] === 1 ? '0' : '1' ?>"><button class="boton boton-sutil" type="submit"><?= (int) $b['activo'] === 1 ? 'Desactivar reservas' : 'Activar reservas' ?></button></form>
            <h3>Horario semanal · <?= escapar($b['nombre']) ?></h3>
            <form method="post" class="formulario"><input type="hidden" name="csrf_token" value="<?= escapar(csrfToken()) ?>"><input type="hidden" name="accion" value="guardar_horario"><input type="hidden" name="barbero_id" value="<?= $bid ?>">
                <?php foreach ($dias as $dia => $etiqueta): $h = $horariosPorBarbero[$bid][$dia] ?? null; ?>
                <div class="horario-fila"><label class="check-linea"><input type="checkbox" name="horario[<?= $dia ?>][activo]" value="1" <?= $h !== null ? 'checked' : '' ?>> <?= escapar($etiqueta) ?></label><label>Abre <input type="time" name="horario[<?= $dia ?>][inicio]" min="10:00" max="18:30" step="1800" value="<?= escapar($h['hora_inicio'] ?? '10:00') ?>"></label><label>Cierra <input type="time" name="horario[<?= $dia ?>][fin]" min="10:30" max="19:00" step="1800" value="<?= escapar($h['hora_fin'] ?? '19:00') ?>"></label></div>
                <?php endforeach; ?><button class="boton boton-primario" type="submit">Guardar horario</button>
            </form>
            <form method="post" class="formulario"><input type="hidden" name="csrf_token" value="<?= escapar(csrfToken()) ?>"><input type="hidden" name="accion" value="bloquear_fecha"><input type="hidden" name="barbero_id" value="<?= $bid ?>"><label for="fecha-<?= $bid ?>">Bloquear un día</label><input id="fecha-<?= $bid ?>" name="fecha" type="date" min="<?= $hoy->format('Y-m-d') ?>" required><label for="motivo-<?= $bid ?>">Motivo (opcional)</label><input id="motivo-<?= $bid ?>" name="motivo" maxlength="200"><button class="boton boton-sutil" type="submit">Bloquear fecha</button></form>
        </div><?php endforeach; ?>
    </section>

    <section class="listado-panel" id="bloqueos" aria-labelledby="titulo-bloqueos"><div class="cabecera-listado"><div><p class="sobrelinea">Excepciones</p><h2 id="titulo-bloqueos">Días bloqueados</h2></div></div>
        <?php if ($bloqueos === []): ?><p class="vacio">No hay días bloqueados.</p><?php else: ?><div class="tabla-contenedor"><table><thead><tr><th>Fecha</th><th>Barbero</th><th>Motivo</th><th>Acción</th></tr></thead><tbody><?php foreach ($bloqueos as $x): ?><tr><td data-label="Fecha"><?= escapar($x['fecha']) ?></td><td data-label="Barbero"><?= escapar($x['barbero_nombre']) ?></td><td data-label="Motivo"><?= escapar($x['motivo'] ?: '—') ?></td><td data-label="Acción"><form method="post"><input type="hidden" name="csrf_token" value="<?= escapar(csrfToken()) ?>"><input type="hidden" name="accion" value="quitar_bloqueo"><input type="hidden" name="bloqueo_id" value="<?= (int) $x['id'] ?>"><button class="enlace-accion enlace-peligro" type="submit">Quitar</button></form></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
    </section>

    <?php else: ?>
    <section class="formulario-panel" id="citas" aria-labelledby="titulo-reserva-admin"><p class="sobrelinea">En persona o por teléfono</p><h2 id="titulo-reserva-admin">Agendar para un cliente registrado</h2>
        <?php if ($clientes === [] || $servicios === [] || array_filter($barberos, static fn(array $b): bool => (int) $b['activo'] === 1) === []): ?><p class="vacio">Se requieren clientes registrados, servicios activos y barberos activos.</p><?php else: ?>
        <form method="get" class="formulario"><input type="hidden" name="seccion" value="citas"><label for="cliente">Cliente</label><select id="cliente" name="cliente" required><?php foreach ($clientes as $u): ?><option value="<?= (int) $u['id'] ?>" <?= $consultaCliente === (int) $u['id'] ? 'selected' : '' ?>><?= escapar($u['nombre']) ?> · <?= escapar($u['correo']) ?></option><?php endforeach; ?></select>
            <label for="servicio-admin">Servicio</label><select id="servicio-admin" name="servicio" required><?php foreach ($servicios as $s): ?><option value="<?= (int) $s['id'] ?>" <?= $consultaServicio === (int) $s['id'] ? 'selected' : '' ?>><?= escapar($s['nombre']) ?> · <?= (int) $s['duracion_minutos'] ?> min</option><?php endforeach; ?></select>
            <label for="barbero-admin">Barbero</label><select id="barbero-admin" name="barbero" required><?php foreach ($barberos as $b): if ((int) $b['activo'] !== 1) continue; ?><option value="<?= (int) $b['id'] ?>" <?= $consultaBarbero === (int) $b['id'] ? 'selected' : '' ?>><?= escapar($b['nombre']) ?></option><?php endforeach; ?></select>
            <label for="fecha-admin">Fecha</label><input id="fecha-admin" name="fecha" type="date" min="<?= $hoy->format('Y-m-d') ?>" max="<?= $hoy->modify('+30 days')->format('Y-m-d') ?>" value="<?= escapar($consultaFecha) ?>" required><button class="boton boton-sutil" type="submit">Ver disponibilidad</button>
        </form>
        <?php if ($consultaCliente > 0 && $consultaServicio > 0 && $consultaBarbero > 0 && $consultaFecha !== '' && $disponibles !== []): ?><form method="post" class="formulario"><input type="hidden" name="csrf_token" value="<?= escapar(csrfToken()) ?>"><input type="hidden" name="accion" value="reservar"><input type="hidden" name="cliente_id" value="<?= $consultaCliente ?>"><input type="hidden" name="servicio_id" value="<?= $consultaServicio ?>"><input type="hidden" name="barbero_id" value="<?= $consultaBarbero ?>"><input type="hidden" name="fecha" value="<?= escapar($consultaFecha) ?>"><label for="hora-admin">Horario disponible</label><select id="hora-admin" name="hora" required><?php foreach ($disponibles as $h): ?><option value="<?= escapar($h) ?>"><?= escapar($h) ?></option><?php endforeach; ?></select><button class="boton boton-primario" type="submit">Confirmar cita</button></form><?php elseif ($consultaFecha !== '' && $consultaServicio > 0 && $consultaBarbero > 0): ?><p class="vacio">No hay horarios disponibles para esa selección.</p><?php endif; ?>
        <?php endif; ?>
    </section>

    <section class="listado-panel" id="listado-citas" aria-labelledby="titulo-agenda"><div class="cabecera-listado"><div><p class="sobrelinea">Citas</p><h2 id="titulo-agenda">Agenda completa</h2></div><span class="contador"><?= count($citas) ?> citas</span></div>
        <?php if ($citas === []): ?><p class="vacio">Todavía no hay citas.</p><?php else: ?><div class="tabla-contenedor"><table><thead><tr><th>Fecha y hora</th><th>Cliente</th><th>Servicio</th><th>Barbero</th><th>Estado</th></tr></thead><tbody><?php foreach ($citas as $c): ?><tr><td data-label="Fecha y hora"><?= escapar((new DateTimeImmutable($c['inicio'], $zona))->format('d/m/Y H:i')) ?></td><td data-label="Cliente"><?= escapar($c['cliente_nombre']) ?><br><?= escapar($c['cliente_telefono']) ?></td><td data-label="Servicio"><?= escapar($c['servicio_nombre']) ?> · $<?= number_format((float) $c['servicio_precio'], 2) ?></td><td data-label="Barbero"><?= escapar($c['barbero_nombre']) ?></td><td data-label="Estado"><form method="post" class="formulario-inline"><input type="hidden" name="csrf_token" value="<?= escapar(csrfToken()) ?>"><input type="hidden" name="accion" value="estado_cita"><input type="hidden" name="cita_id" value="<?= (int) $c['id'] ?>"><select name="estado" aria-label="Estado de cita de <?= escapar($c['cliente_nombre']) ?>"><?php foreach ($estados as $estado): ?><option value="<?= escapar($estado) ?>" <?= $c['estado'] === $estado ? 'selected' : '' ?>><?= escapar(str_replace('_', ' ', $estado)) ?></option><?php endforeach; ?></select><button class="enlace-accion" type="submit">Guardar</button></form></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
    </section>
<?php endif; ?>
</main></body></html>
