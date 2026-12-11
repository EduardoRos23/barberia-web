<?php
require_once __DIR__ . '/Conexion.php';

header('Content-Type: application/json');

try {
    $pdo = Conexion::obtenerConexion();

    // Leer el archivo SQL
    $sql = file_get_contents(__DIR__ . '/db_sistema_u4.sql');
    if ($sql === false) {
        throw new Exception('No se pudo leer db_sistema_u4.sql');
    }

    // Ejecutar migración
    $pdo->exec($sql);

    // Verificar tablas creadas
    $stmt = $pdo->query("SHOW TABLES");
    $tables = $stmt->fetchAll(PDO::FETCH_COLUMN);

    echo json_encode([
        'success' => true,
        'message' => 'Migración completada',
        'tables' => $tables
    ], JSON_PRETTY_PRINT);

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage(),
        'trace' => $e->getTraceAsString()
    ], JSON_PRETTY_PRINT);
}