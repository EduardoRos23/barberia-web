<?php

declare(strict_types=1);

final class Conexion
{
    public static function obtenerPDO(): PDO
    {
        $host = getenv('DB_HOST') ?: 'mysql-dev';
        $port = getenv('DB_PORT') ?: '3306';
        $database = getenv('DB_NAME') ?: 'db_sistema_u4';
        $username = getenv('DB_USER');
        $password = getenv('DB_PASSWORD');

        if ($username === false || $username === '' || $password === false || $password === '') {
            throw new RuntimeException('Falta configurar DB_USER o DB_PASSWORD en el entorno de PHP.');
        }

        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            $host,
            $port,
            $database
        );

        return new PDO($dsn, $username, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
}
