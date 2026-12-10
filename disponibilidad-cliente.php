<?php

declare(strict_types=1);

require_once __DIR__ . '/auth.php';
requerirCliente();
require_once __DIR__ . '/CitasRepository.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    exit;
}

$servicioId = filter_input(INPUT_GET, 'servicio', FILTER_VALIDATE_INT);
$barberoId = filter_input(INPUT_GET, 'barbero', FILTER_VALIDATE_INT);
if ($servicioId === false || $servicioId === null || $servicioId < 1
    || $barberoId === false || $barberoId === null || $barberoId < 1) {
    http_response_code(400);
    echo json_encode(['error' => 'Selecciona un servicio y un barbero válidos.'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $repo = new CitasRepository();
    if (isset($_GET['fecha'])) {
        $fecha = is_string($_GET['fecha']) ? $_GET['fecha'] : '';
        echo json_encode([
            'fecha' => $fecha,
            'horarios' => $repo->horariosDisponibles($barberoId, $servicioId, $fecha),
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        exit;
    }

    echo json_encode($repo->resumenDisponibilidad($servicioId, $barberoId), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
} catch (InvalidArgumentException $e) {
    http_response_code(400);
    echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('Error al consultar disponibilidad de cliente: ' . $e->getMessage());
    http_response_code(503);
    echo json_encode(['error' => 'No se pudo consultar la agenda.'], JSON_UNESCAPED_UNICODE);
}
