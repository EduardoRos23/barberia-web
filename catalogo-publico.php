<?php

declare(strict_types=1);

require_once __DIR__ . '/CatalogoRepository.php';
require_once __DIR__ . '/CitasRepository.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
header('X-Content-Type-Options: nosniff');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    echo json_encode(['error' => 'Método no permitido.'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $repositorio = new CatalogoRepository();
    $citasRepo = new CitasRepository();

    $servicios = array_values(array_filter(
        $repositorio->listar('servicios'),
        static fn(array $servicio): bool => (int) $servicio['activo'] === 1
    ));
    $productos = $repositorio->listar('productos');
    $barberos = $citasRepo->listarBarberos(true);

    $respuesta = [
        'servicios' => array_map(static fn(array $servicio): array => [
            'nombre' => (string) $servicio['nombre'],
            'descripcion' => (string) ($servicio['descripcion'] ?? ''),
            'precio' => (float) $servicio['precio'],
            'duracion_minutos' => (int) $servicio['duracion_minutos'],
        ], $servicios),
        'productos' => array_map(static fn(array $producto): array => [
            'nombre' => (string) $producto['nombre'],
            'descripcion' => (string) ($producto['descripcion'] ?? ''),
            'precio' => (float) $producto['precio'],
            'disponible' => (int) $producto['stock'] > 0,
        ], $productos),
        'barberos' => array_map(static fn(array $barbero): array => [
            'id' => (int) $barbero['id'],
            'nombre' => (string) $barbero['nombre'],
        ], $barberos),
    ];

    echo json_encode($respuesta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    error_log('Error al cargar el catálogo público: ' . $e->getMessage());
    http_response_code(503);
    echo json_encode(['error' => 'El catálogo no está disponible por el momento.'], JSON_UNESCAPED_UNICODE);
}
