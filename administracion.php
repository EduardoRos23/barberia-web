<?php

declare(strict_types=1);

require_once __DIR__ . '/auth.php';
requerirAdmin();
require_once __DIR__ . '/CatalogoRepository.php';

$tipos = ['servicios', 'productos'];
$seccion = isset($_GET['seccion']) && in_array($_GET['seccion'], $tipos, true)
    ? $_GET['seccion']
    : 'servicios';
$etiquetas = ['servicios' => 'Servicios', 'productos' => 'Productos'];
$errores = [];
$flash = $_SESSION['flash'] ?? '';
unset($_SESSION['flash']);
$valores = [
    'nombre' => '',
    'descripcion' => '',
    'precio' => '',
    'duracion_minutos' => '',
    'activo' => '1',
    'stock' => '',
];
$idEdicion = null;
$repositorio = null;
$registros = ['servicios' => [], 'productos' => []];
$errorBaseDatos = false;

function textoPost(string $nombre): string
{
    $valor = $_POST[$nombre] ?? '';
    return is_string($valor) ? trim($valor) : '';
}

function longitudTexto(string $texto): int
{
    return function_exists('mb_strlen') ? mb_strlen($texto, 'UTF-8') : strlen($texto);
}

if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    http_response_code(405);
    exit('Método no permitido.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tipo = textoPost('tipo');
    $accion = textoPost('accion');
    if (!in_array($tipo, $tipos, true) || !in_array($accion, ['crear', 'actualizar', 'eliminar'], true)) {
        http_response_code(400);
        exit('Solicitud no válida.');
    }
    $seccion = $tipo;

    if (!validarCsrf(isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) ? $_POST['csrf_token'] : null)) {
        http_response_code(403);
        exit('La solicitud expiró. Recarga la página e inténtalo de nuevo.');
    }

    try {
        $repositorio = new CatalogoRepository();
        $idTexto = textoPost('id');
        $id = null;
        if ($accion !== 'crear') {
            if (!preg_match('/^[1-9][0-9]*$/', $idTexto) || (float) $idTexto > PHP_INT_MAX) {
                throw new InvalidArgumentException('Identificador no válido.');
            }
            $id = (int) $idTexto;
            if ($repositorio->obtener($tipo, $id) === null) {
                throw new InvalidArgumentException('No se encontró el registro solicitado.');
            }
        }

        if ($accion === 'eliminar') {
            $repositorio->eliminar($tipo, $id);
            $_SESSION['flash'] = 'Registro eliminado.';
            redirigir('administracion.php?seccion=' . $tipo . '#listado');
        }

        $valores['nombre'] = textoPost('nombre');
        $valores['descripcion'] = textoPost('descripcion');
        $valores['precio'] = textoPost('precio');
        $valores['activo'] = isset($_POST['activo']) ? '1' : '0';
        if ($tipo === 'servicios') {
            $valores['duracion_minutos'] = textoPost('duracion_minutos');
        } else {
            $valores['stock'] = textoPost('stock');
        }

        if ($valores['nombre'] === '' || longitudTexto($valores['nombre']) > 120) {
            $errores['nombre'] = 'El nombre es obligatorio y debe tener 120 caracteres o menos.';
        }
        if (longitudTexto($valores['descripcion']) > 1000) {
            $errores['descripcion'] = 'La descripción debe tener 1000 caracteres o menos.';
        }
        if (!preg_match('/^(?:0|[1-9][0-9]*)(?:\.[0-9]{1,2})?$/', $valores['precio'])
            || (float) $valores['precio'] > 99999999.99) {
            $errores['precio'] = 'Ingresa un precio entre 0 y 99 999 999.99, con máximo dos decimales.';
        }

        if ($tipo === 'servicios') {
            $duracion = filter_var($valores['duracion_minutos'], FILTER_VALIDATE_INT);
            if ($duracion === false || $duracion < 1 || $duracion > 1440) {
                $errores['duracion_minutos'] = 'La duración debe ser un número entero entre 1 y 1440 minutos.';
            }
        } else {
            $stock = filter_var($valores['stock'], FILTER_VALIDATE_INT);
            if ($stock === false || $stock < 0 || $stock > 2147483647) {
                $errores['stock'] = 'Las existencias deben ser un entero entre 0 y 2 147 483 647.';
            }
        }

        if ($errores === []) {
            $datos = [
                'nombre' => $valores['nombre'],
                'descripcion' => $valores['descripcion'],
                'precio' => number_format((float) $valores['precio'], 2, '.', ''),
            ];
            if ($tipo === 'servicios') {
                $datos['duracion_minutos'] = (int) $valores['duracion_minutos'];
                $datos['activo'] = $valores['activo'] === '1' ? 1 : 0;
            } else {
                $datos['stock'] = (int) $valores['stock'];
            }
            $repositorio->guardar($tipo, $datos, $accion === 'actualizar' ? $id : null);
            $_SESSION['flash'] = $accion === 'crear' ? 'Registro creado.' : 'Cambios guardados.';
            redirigir('administracion.php?seccion=' . $tipo . '#formulario');
        }
        $idEdicion = $accion === 'actualizar' ? $id : null;
    } catch (InvalidArgumentException $e) {
        if ($errores === []) {
            $errores['general'] = $e->getMessage();
        }
    } catch (Throwable $e) {
        error_log('Error en administración del catálogo: ' . $e->getMessage());
        $errorBaseDatos = true;
    }
} else {
    $editar = isset($_GET['editar']) && is_string($_GET['editar']) ? $_GET['editar'] : '';
    if ($editar !== '') {
        if (!preg_match('/^[1-9][0-9]*$/', $editar) || (float) $editar > PHP_INT_MAX) {
            $errores['general'] = 'El identificador solicitado no es válido.';
        } else {
            $idEdicion = (int) $editar;
        }
    }
}

try {
    $repositorio = $repositorio ?: new CatalogoRepository();
    foreach ($tipos as $tipoLista) {
        $registros[$tipoLista] = $repositorio->listar($tipoLista);
    }
    if ($_SERVER['REQUEST_METHOD'] === 'GET' && $idEdicion !== null) {
        $registro = $repositorio->obtener($seccion, $idEdicion);
        if ($registro === null) {
            $errores['general'] = 'No se encontró el registro solicitado.';
            $idEdicion = null;
        } else {
            foreach ($valores as $campo => $valor) {
                if (array_key_exists($campo, $registro)) {
                    $valores[$campo] = (string) $registro[$campo];
                }
            }
        }
    }
} catch (Throwable $e) {
    error_log('Error al consultar el catálogo: ' . $e->getMessage());
    $errorBaseDatos = true;
}

function campoError(array $errores, string $campo): string
{
    return isset($errores[$campo]) ? '<span class="error-campo">' . escapar($errores[$campo]) . '</span>' : '';
}
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Administrar catálogo | Barbería</title>
    <link rel="stylesheet" href="administracion.css?v=3">
</head>
<body>
<header class="barra-superior">
    <a class="marca" href="index.html">Barbería</a>
    <div class="acciones-superiores">
        <a href="agenda-admin.php">Agenda y equipo</a>
        <span>Sesión: <?= escapar((string) ($_SESSION['admin_usuario'] ?? 'administrador')) ?></span>
        <form method="post" action="logout.php">
            <input type="hidden" name="csrf_token" value="<?= escapar(csrfToken()) ?>">
            <button class="boton boton-sutil" type="submit">Cerrar sesión</button>
        </form>
    </div>
</header>
<nav class="nav-admin" aria-label="Secciones de administración">
    <a href="administracion.php?seccion=servicios" aria-current="page">Catálogo y productos</a>
    <a href="agenda-admin.php?seccion=barberos">Barberos</a>
    <a href="agenda-admin.php?seccion=citas">Citas</a>
</nav>
<main class="contenedor">
    <section class="encabezado">
        <p class="sobrelinea">Panel de administración</p>
        <h1>Catálogo de la barbería</h1>
        <p>Gestiona primero los servicios que ofrece la barbería y lleva el control de los productos disponibles.</p>
    </section>

    <?php if ($flash !== ''): ?><p class="aviso aviso-exito" role="status"><?= escapar((string) $flash) ?></p><?php endif; ?>
    <?php if ($errorBaseDatos): ?><p class="aviso aviso-error" role="alert">No se pudo completar la operación. Verifica la conexión y configuración del servidor.</p><?php endif; ?>
    <?php if (isset($errores['general'])): ?><p class="aviso aviso-error" role="alert"><?= escapar($errores['general']) ?></p><?php endif; ?>

    <nav class="pestanas" aria-label="Secciones del catálogo">
        <?php foreach ($tipos as $tipoNav): ?>
            <a class="pestana <?= $seccion === $tipoNav ? 'activa' : '' ?>" href="administracion.php?seccion=<?= escapar($tipoNav) ?>" <?= $seccion === $tipoNav ? 'aria-current="page"' : '' ?>><?= escapar($etiquetas[$tipoNav]) ?> <span><?= count($registros[$tipoNav]) ?></span></a>
        <?php endforeach; ?>
    </nav>

    <div class="disposicion">
        <section class="formulario-panel" id="formulario" aria-labelledby="titulo-formulario">
            <p class="sobrelinea"><?= $idEdicion === null ? 'Nuevo registro' : 'Edición' ?></p>
            <h2 id="titulo-formulario"><?= $idEdicion === null ? 'Agregar ' . escapar(strtolower($etiquetas[$seccion])) : 'Editar registro' ?></h2>
            <form class="formulario" method="post" action="administracion.php?seccion=<?= escapar($seccion) ?>">
                <input type="hidden" name="csrf_token" value="<?= escapar(csrfToken()) ?>">
                <input type="hidden" name="tipo" value="<?= escapar($seccion) ?>">
                <input type="hidden" name="accion" value="<?= $idEdicion === null ? 'crear' : 'actualizar' ?>">
                <?php if ($idEdicion !== null): ?><input type="hidden" name="id" value="<?= (int) $idEdicion ?>"><?php endif; ?>
                <label for="nombre">Nombre</label>
                <input id="nombre" name="nombre" type="text" required maxlength="120" value="<?= escapar($valores['nombre']) ?>">
                <?= campoError($errores, 'nombre') ?>

                <label for="descripcion">Descripción</label>
                <textarea id="descripcion" name="descripcion" rows="4" maxlength="1000"><?= escapar($valores['descripcion']) ?></textarea>
                <?= campoError($errores, 'descripcion') ?>

                <label for="precio">Precio (MXN)</label>
                <input id="precio" name="precio" type="number" min="0" max="99999999.99" step="0.01" required value="<?= escapar($valores['precio']) ?>">
                <?= campoError($errores, 'precio') ?>

                <?php if ($seccion === 'servicios'): ?>
                    <label for="duracion_minutos">Duración (minutos)</label>
                    <input id="duracion_minutos" name="duracion_minutos" type="number" min="1" max="1440" step="1" required value="<?= escapar($valores['duracion_minutos']) ?>">
                    <?= campoError($errores, 'duracion_minutos') ?>
                    <label class="check-linea"><input type="checkbox" name="activo" value="1" <?= $valores['activo'] === '1' ? 'checked' : '' ?>> Servicio activo</label>
                <?php else: ?>
                    <label for="stock">Existencias</label>
                    <input id="stock" name="stock" type="number" min="0" max="2147483647" step="1" required value="<?= escapar($valores['stock']) ?>">
                    <?= campoError($errores, 'stock') ?>
                <?php endif; ?>
                <div class="botones-formulario">
                    <button class="boton boton-primario" type="submit"><?= $idEdicion === null ? 'Agregar registro' : 'Guardar cambios' ?></button>
                    <?php if ($idEdicion !== null): ?><a class="boton boton-sutil" href="administracion.php?seccion=<?= escapar($seccion) ?>">Cancelar</a><?php endif; ?>
                </div>
            </form>
        </section>

        <section class="listado-panel" id="listado" aria-labelledby="titulo-listado">
            <div class="cabecera-listado">
                <div><p class="sobrelinea">Catálogo</p><h2 id="titulo-listado"><?= escapar($etiquetas[$seccion]) ?></h2></div>
                <span class="contador"><?= count($registros[$seccion]) ?> registros</span>
            </div>
            <?php if ($registros[$seccion] === []): ?>
                <p class="vacio">Todavía no hay <?= escapar(strtolower($etiquetas[$seccion])) ?>. Usa el formulario para agregar el primero.</p>
            <?php else: ?>
                <div class="tabla-contenedor">
                    <table>
                        <thead><tr><th>Nombre</th><th>Descripción</th><th>Precio</th><th><?= $seccion === 'servicios' ? 'Duración / estado' : 'Existencias' ?></th><th>Acciones</th></tr></thead>
                        <tbody>
                        <?php foreach ($registros[$seccion] as $fila): ?>
                            <tr>
                                <td data-label="Nombre"><strong><?= escapar((string) $fila['nombre']) ?></strong></td>
                                <td data-label="Descripción"><?= (string) ($fila['descripcion'] ?? '') !== '' ? escapar((string) $fila['descripcion']) : '—' ?></td>
                                <td data-label="Precio">$<?= number_format((float) $fila['precio'], 2) ?></td>
                                <?php if ($seccion === 'servicios'): ?>
                                    <td data-label="Duración / estado"><?= (int) $fila['duracion_minutos'] ?> min · <?= (int) $fila['activo'] === 1 ? 'Activo' : 'Inactivo' ?></td>
                                <?php else: ?>
                                    <td data-label="Existencias"><?= (int) $fila['stock'] ?></td>
                                <?php endif; ?>
                                <td data-label="Acciones" class="acciones-fila">
                                    <a class="enlace-accion" href="administracion.php?seccion=<?= escapar($seccion) ?>&amp;editar=<?= (int) $fila['id'] ?>">Editar</a>
                                    <form method="post" action="administracion.php?seccion=<?= escapar($seccion) ?>" onsubmit="return confirm('¿Eliminar este registro? Esta acción no se puede deshacer.');">
                                        <input type="hidden" name="csrf_token" value="<?= escapar(csrfToken()) ?>">
                                        <input type="hidden" name="tipo" value="<?= escapar($seccion) ?>">
                                        <input type="hidden" name="accion" value="eliminar">
                                        <input type="hidden" name="id" value="<?= (int) $fila['id'] ?>">
                                        <button class="enlace-accion enlace-peligro" type="submit">Eliminar</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </div>
</main>
<?php if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($errores !== [] || $errorBaseDatos)): ?><script>document.getElementById('formulario')?.scrollIntoView();</script><?php endif; ?>
</body>
</html>
