<?php

declare(strict_types=1);

require_once __DIR__ . '/CitasRepository.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    exit;
}

try {
    echo json_encode((new CitasRepository())->resumenDisponibilidad(), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    error_log('Error al consultar disponibilidad pública: ' . $e->getMessage());
    http_response_code(503);
    echo json_encode(['error' => 'No se pudo consultar la agenda.'], JSON_UNESCAPED_UNICODE);
}
