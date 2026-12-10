<?php

declare(strict_types=1);

require_once __DIR__ . '/Conexion.php';

final class CatalogoRepository
{
    private PDO $pdo;

    private const DEFINICIONES = [
        'servicios' => [
            'tabla' => 'servicios',
            'campos' => ['nombre', 'descripcion', 'precio', 'duracion_minutos', 'activo'],
        ],
        'productos' => [
            'tabla' => 'productos',
            'campos' => ['nombre', 'descripcion', 'precio', 'stock'],
        ],
    ];

    public function __construct()
    {
        $this->pdo = Conexion::obtenerPDO();
    }

    private function definicion(string $tipo): array
    {
        if (!isset(self::DEFINICIONES[$tipo])) {
            throw new InvalidArgumentException('Tipo de catálogo no válido.');
        }

        return self::DEFINICIONES[$tipo];
    }

    public function listar(string $tipo): array
    {
        $def = $this->definicion($tipo);
        $consulta = $this->pdo->query('SELECT * FROM ' . $def['tabla'] . ' ORDER BY id DESC');
        return $consulta->fetchAll();
    }

    public function obtener(string $tipo, int $id): ?array
    {
        $def = $this->definicion($tipo);
        $consulta = $this->pdo->prepare('SELECT * FROM ' . $def['tabla'] . ' WHERE id = :id');
        $consulta->execute([':id' => $id]);
        $registro = $consulta->fetch();
        return $registro === false ? null : $registro;
    }

    public function guardar(string $tipo, array $datos, ?int $id = null): void
    {
        $def = $this->definicion($tipo);
        $campos = $def['campos'];
        $valores = [];
        foreach ($campos as $campo) {
            if (!array_key_exists($campo, $datos)) {
                throw new InvalidArgumentException('Falta un dato requerido.');
            }
            $valores[':' . $campo] = $datos[$campo];
        }

        if ($id === null) {
            $columnas = implode(', ', $campos);
            $marcadores = implode(', ', array_map(static function ($campo) {
                return ':' . $campo;
            }, $campos));
            $sql = 'INSERT INTO ' . $def['tabla'] . ' (' . $columnas . ') VALUES (' . $marcadores . ')';
            $consulta = $this->pdo->prepare($sql);
            $consulta->execute($valores);
            return;
        }

        $asignaciones = implode(', ', array_map(static function ($campo) {
            return $campo . ' = :' . $campo;
        }, $campos));
        $consulta = $this->pdo->prepare(
            'UPDATE ' . $def['tabla'] . ' SET ' . $asignaciones . ' WHERE id = :id'
        );
        $valores[':id'] = $id;
        $consulta->execute($valores);

        if ($consulta->rowCount() === 0 && $this->obtener($tipo, $id) === null) {
            throw new RuntimeException('El registro ya no existe.');
        }
    }

    public function eliminar(string $tipo, int $id): void
    {
        $def = $this->definicion($tipo);
        $consulta = $this->pdo->prepare('DELETE FROM ' . $def['tabla'] . ' WHERE id = :id');
        $consulta->execute([':id' => $id]);

        if ($consulta->rowCount() !== 1) {
            throw new RuntimeException('El registro ya no existe.');
        }
    }
}
