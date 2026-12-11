<?php
require_once __DIR__ . '/Conexion.php';

header('Content-Type: application/json; charset=utf-8');

try {
    $pdo = Conexion::obtenerPDO();
    $db = $pdo->query('SELECT DATABASE()')->fetchColumn();
    error_log("Seed connecting to database: $db");;

    // Insertar servicios
    $servicios = [
        ['Corte clásico', 'Corte de cabello tradicional con tijera y máquina', 120.00, 30, 1],
        ['Corte + Barba', 'Corte de cabello y arreglo de barba completo', 180.00, 45, 1],
        ['Afeitado tradicional', 'Afeitado con navaja, toallas calientes y bálsamo', 150.00, 30, 1],
        ['Barba completa', 'Arreglo y modelado de barba con productos premium', 100.00, 20, 1],
        ['Corte infantil', 'Corte para niños menores de 12 años', 100.00, 25, 1],
        ['Tratamiento capilar', 'Hidratación y nutrición profunda del cabello', 200.00, 40, 1],
    ];

    foreach ($servicios as $s) {
        $stmt = $pdo->prepare('INSERT INTO servicios (nombre, descripcion, precio, duracion_minutos, activo) VALUES (?, ?, ?, ?, ?)');
        $stmt->execute($s);
    }

    // Insertar productos
    $productos = [
        ['Aceite para barba', 'Aceite hidratante con jojoba y argán', 250.00, 15],
        ['Bálsamo para barba', 'Bálsamo modelador con cera de abeja', 280.00, 10],
        ['Champú sólido', 'Champú natural sin sulfatos', 180.00, 20],
        ['Peine de madera', 'Peine antiestático de sándalo', 120.00, 25],
    ];

    foreach ($productos as $p) {
        $stmt = $pdo->prepare('INSERT INTO productos (nombre, descripcion, precio, stock) VALUES (?, ?, ?, ?)');
        $stmt->execute($p);
    }

    // Insertar barberos
    $barberos = [
        ['Carlos Méndez', 1],
        ['Roberto Silva', 1],
        ['Andrés López', 1],
    ];

    foreach ($barberos as $b) {
        $stmt = $pdo->prepare('INSERT INTO barberos (nombre, activo) VALUES (?, ?)');
        $stmt->execute($b);
    }

    // Insertar horarios (martes a sábado, 10:00-19:00)
    // dia_semana: 1=lunes, 2=martes... 6=sábado, 7=domingo
    $horarios = [
        [1, 2, '10:00:00', '19:00:00'], // Carlos - martes
        [1, 3, '10:00:00', '19:00:00'],
        [1, 4, '10:00:00', '19:00:00'],
        [1, 5, '10:00:00', '19:00:00'],
        [1, 6, '10:00:00', '19:00:00'],
        [2, 2, '10:00:00', '19:00:00'], // Roberto - martes
        [2, 3, '10:00:00', '19:00:00'],
        [2, 4, '10:00:00', '19:00:00'],
        [2, 5, '10:00:00', '19:00:00'],
        [2, 6, '10:00:00', '19:00:00'],
        [3, 2, '10:00:00', '19:00:00'], // Andrés - martes
        [3, 3, '10:00:00', '19:00:00'],
        [3, 4, '10:00:00', '19:00:00'],
        [3, 5, '10:00:00', '19:00:00'],
        [3, 6, '10:00:00', '19:00:00'],
    ];

    foreach ($horarios as $h) {
        $stmt = $pdo->prepare('INSERT INTO horarios_barberos (barbero_id, dia_semana, hora_inicio, hora_fin) VALUES (?, ?, ?, ?)');
        $stmt->execute($h);
    }

    // Verificar
    $serviciosCount = $pdo->query('SELECT COUNT(*) FROM servicios')->fetchColumn();
    $productosCount = $pdo->query('SELECT COUNT(*) FROM productos')->fetchColumn();
    $barberosCount = $pdo->query('SELECT COUNT(*) FROM barberos')->fetchColumn();
    $horariosCount = $pdo->query('SELECT COUNT(*) FROM horarios_barberos')->fetchColumn();

    echo json_encode([
        'success' => true,
        'message' => 'Datos de prueba insertados',
        'counts' => [
            'servicios' => (int)$serviciosCount,
            'productos' => (int)$productosCount,
            'barberos' => (int)$barberosCount,
            'horarios' => (int)$horariosCount,
        ]
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage(),
        'trace' => $e->getTraceAsString(),
        'database' => $db ?? 'unknown'
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
}