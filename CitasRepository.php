<?php

declare(strict_types=1);

require_once __DIR__ . '/Conexion.php';

final class CitasRepository
{
    private PDO $pdo;
    private DateTimeZone $zona;

    public function __construct()
    {
        $this->pdo = Conexion::obtenerPDO();
        $this->zona = new DateTimeZone('America/Mexico_City');
    }

    private function adquirirBloqueoBarbero(int $barberoId): string
    {
        $nombre = 'agenda:barbero:' . $barberoId;
        $consulta = $this->pdo->prepare('SELECT GET_LOCK(:nombre, 5)');
        $consulta->execute([':nombre' => $nombre]);
        if ((int) $consulta->fetchColumn() !== 1) {
            throw new RuntimeException('No se pudo actualizar la agenda. Inténtalo de nuevo.');
        }
        return $nombre;
    }

    private function liberarBloqueo(string $nombre): void
    {
        $consulta = $this->pdo->prepare('SELECT RELEASE_LOCK(:nombre)');
        $consulta->execute([':nombre' => $nombre]);
    }

    public function listarServicios(): array
    {
        return $this->pdo->query(
            'SELECT id, nombre, precio, duracion_minutos FROM servicios WHERE activo = 1 ORDER BY nombre'
        )->fetchAll();
    }

    public function listarBarberos(bool $soloActivos = false): array
    {
        $sql = 'SELECT id, nombre, activo FROM barberos' . ($soloActivos ? ' WHERE activo = 1' : '') . ' ORDER BY nombre';
        return $this->pdo->query($sql)->fetchAll();
    }

    public function listarClientes(): array
    {
        return $this->pdo->query('SELECT id, nombre, correo FROM usuarios ORDER BY nombre')->fetchAll();
    }

    public function listarCitas(?int $usuarioId = null): array
    {
        $sql = 'SELECT c.*, u.nombre AS cliente_nombre, u.telefono AS cliente_telefono, '
            . 'b.nombre AS barbero_nombre FROM citas c '
            . 'JOIN usuarios u ON u.id = c.usuario_id JOIN barberos b ON b.id = c.barbero_id';
        if ($usuarioId !== null) {
            $consulta = $this->pdo->prepare($sql . ' WHERE c.usuario_id = :usuario_id ORDER BY c.inicio DESC');
            $consulta->execute([':usuario_id' => $usuarioId]);
            return $consulta->fetchAll();
        }
        return $this->pdo->query($sql . ' ORDER BY c.inicio DESC')->fetchAll();
    }

    public static function intervalosSeTraslapan(
        DateTimeImmutable $inicio,
        DateTimeImmutable $fin,
        DateTimeImmutable $citaInicio,
        DateTimeImmutable $citaFin
    ): bool {
        return $inicio < $citaFin->modify('+10 minutes') && $citaInicio < $fin->modify('+10 minutes');
    }

    public function horariosDisponibles(int $barberoId, int $servicioId, string $fecha): array
    {
        $dia = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha, $this->zona);
        $erroresFecha = DateTimeImmutable::getLastErrors();
        if ($dia === false || ($erroresFecha !== false && ($erroresFecha['warning_count'] || $erroresFecha['error_count']))
            || $dia->format('Y-m-d') !== $fecha) {
            throw new InvalidArgumentException('La fecha no es válida.');
        }

        $hoy = new DateTimeImmutable('today', $this->zona);
        if ($dia < $hoy || $dia > $hoy->modify('+30 days')) {
            return [];
        }

        $servicio = $this->pdo->prepare('SELECT duracion_minutos FROM servicios WHERE id = :id AND activo = 1');
        $servicio->execute([':id' => $servicioId]);
        $duracion = $servicio->fetchColumn();
        if ($duracion === false) {
            return [];
        }

        $horario = $this->pdo->prepare(
            'SELECT h.hora_inicio, h.hora_fin FROM horarios_barberos h '
            . 'JOIN barberos b ON b.id = h.barbero_id AND b.activo = 1 '
            . 'WHERE h.barbero_id = :barbero_id AND h.dia_semana = :dia'
        );
        $horario->execute([':barbero_id' => $barberoId, ':dia' => (int) $dia->format('N')]);
        $horas = $horario->fetch();
        if ($horas === false) {
            return [];
        }

        $bloqueo = $this->pdo->prepare('SELECT 1 FROM bloqueos_barberos WHERE barbero_id = :barbero_id AND fecha = :fecha');
        $bloqueo->execute([':barbero_id' => $barberoId, ':fecha' => $fecha]);
        if ($bloqueo->fetchColumn()) {
            return [];
        }

        $ocupadas = $this->pdo->prepare(
            "SELECT inicio, fin FROM citas WHERE barbero_id = :barbero_id AND inicio >= :desde AND inicio < :hasta AND estado <> 'cancelada'"
        );
        $ocupadas->execute([
            ':barbero_id' => $barberoId,
            ':desde' => $fecha . ' 00:00:00',
            ':hasta' => $dia->modify('+1 day')->format('Y-m-d') . ' 00:00:00',
        ]);
        $citas = $ocupadas->fetchAll();

        $inicio = new DateTimeImmutable($fecha . ' ' . $horas['hora_inicio'], $this->zona);
        $cierre = new DateTimeImmutable($fecha . ' ' . $horas['hora_fin'], $this->zona);
        $citasDisponibles = [];
        for ($slot = $inicio; $slot < $cierre; $slot = $slot->modify('+30 minutes')) {
            $fin = $slot->modify('+' . (int) $duracion . ' minutes');
            $finConMargen = $fin->modify('+10 minutes');
            if ($finConMargen > $cierre || ($fecha === $hoy->format('Y-m-d') && $slot <= new DateTimeImmutable('now', $this->zona))) {
                continue;
            }

            $ocupado = false;
            foreach ($citas as $cita) {
                $citaInicio = new DateTimeImmutable($cita['inicio'], $this->zona);
                $citaFin = new DateTimeImmutable($cita['fin'], $this->zona);
                if (self::intervalosSeTraslapan($slot, $fin, $citaInicio, $citaFin)) {
                    $ocupado = true;
                    break;
                }
            }
            if (!$ocupado) {
                $citasDisponibles[] = $slot->format('H:i');
            }
        }
        return $citasDisponibles;
    }

    public function resumenDisponibilidad(?int $servicioId = null, ?int $barberoId = null): array
    {
        if (($servicioId === null) !== ($barberoId === null)) {
            throw new InvalidArgumentException('Selecciona un servicio y un barbero para consultar la agenda.');
        }

        $desde = new DateTimeImmutable('today', $this->zona);
        $hasta = $desde->modify('+30 days');
        $finRango = $hasta->modify('+1 day');
        if ($servicioId !== null && $barberoId !== null) {
            $servicio = $this->pdo->prepare('SELECT duracion_minutos FROM servicios WHERE id = :id AND activo = 1');
            $servicio->execute([':id' => $servicioId]);
            $duracionMinima = $servicio->fetchColumn();
            if ($duracionMinima === false) {
                throw new InvalidArgumentException('El servicio seleccionado ya no está disponible.');
            }

            $barbero = $this->pdo->prepare('SELECT 1 FROM barberos WHERE id = :id AND activo = 1');
            $barbero->execute([':id' => $barberoId]);
            if ($barbero->fetchColumn() === false) {
                throw new InvalidArgumentException('El barbero seleccionado ya no está disponible.');
            }
        } else {
            $duracionMinima = $this->pdo->query('SELECT MIN(duracion_minutos) FROM servicios WHERE activo = 1')->fetchColumn();
        }

        $sqlHorarios = 'SELECT h.barbero_id, h.dia_semana, h.hora_inicio, h.hora_fin '
            . 'FROM horarios_barberos h JOIN barberos b ON b.id = h.barbero_id WHERE b.activo = 1';
        if ($barberoId !== null) {
            $sqlHorarios .= ' AND h.barbero_id = :barbero_id';
        }
        $consultaHorarios = $this->pdo->prepare($sqlHorarios);
        $consultaHorarios->execute($barberoId === null ? [] : [':barbero_id' => $barberoId]);
        $horariosPorBarbero = [];
        foreach ($consultaHorarios->fetchAll() as $horario) {
            $horariosPorBarbero[(int) $horario['barbero_id']][(int) $horario['dia_semana']] = $horario;
        }

        $bloqueos = $this->pdo->prepare(
            'SELECT barbero_id, fecha FROM bloqueos_barberos WHERE fecha >= :desde AND fecha <= :hasta'
        );
        $bloqueos->execute([':desde' => $desde->format('Y-m-d'), ':hasta' => $hasta->format('Y-m-d')]);
        $fechasBloqueadas = [];
        foreach ($bloqueos->fetchAll() as $bloqueo) {
            $fechasBloqueadas[(int) $bloqueo['barbero_id'] . '|' . $bloqueo['fecha']] = true;
        }

        $sqlOcupadas = "SELECT barbero_id, inicio, fin FROM citas WHERE inicio >= :desde AND inicio < :hasta AND estado <> 'cancelada'";
        if ($barberoId !== null) {
            $sqlOcupadas .= ' AND barbero_id = :barbero_id';
        }
        $ocupadas = $this->pdo->prepare($sqlOcupadas);
        $parametrosOcupadas = [
            ':desde' => $desde->format('Y-m-d 00:00:00'),
            ':hasta' => $finRango->format('Y-m-d 00:00:00'),
        ];
        if ($barberoId !== null) {
            $parametrosOcupadas[':barbero_id'] = $barberoId;
        }
        $ocupadas->execute($parametrosOcupadas);
        $citasPorBarbero = [];
        foreach ($ocupadas->fetchAll() as $cita) {
            $fechaCita = substr($cita['inicio'], 0, 10);
            $citasPorBarbero[(int) $cita['barbero_id']][$fechaCita][] = $cita;
        }

        $dias = [];
        $ahora = new DateTimeImmutable('now', $this->zona);
        for ($dia = $desde; $dia <= $hasta; $dia = $dia->modify('+1 day')) {
            $fecha = $dia->format('Y-m-d');
            $hayHorario = false;
            $hayDisponibilidad = false;
            if ($duracionMinima !== false && $duracionMinima !== null) {
                foreach ($horariosPorBarbero as $barberoId => $horarios) {
                    $horario = $horarios[(int) $dia->format('N')] ?? null;
                    if ($horario === null) {
                        continue;
                    }
                    $hayHorario = true;
                    if (isset($fechasBloqueadas[$barberoId . '|' . $fecha])) {
                        continue;
                    }

                    $inicio = new DateTimeImmutable($fecha . ' ' . $horario['hora_inicio'], $this->zona);
                    $cierre = new DateTimeImmutable($fecha . ' ' . $horario['hora_fin'], $this->zona);
                    for ($slot = $inicio; $slot < $cierre; $slot = $slot->modify('+30 minutes')) {
                        $fin = $slot->modify('+' . (int) $duracionMinima . ' minutes');
                        if ($fin->modify('+10 minutes') > $cierre || ($fecha === $desde->format('Y-m-d') && $slot <= $ahora)) {
                            continue;
                        }

                        $ocupado = false;
                        foreach ($citasPorBarbero[$barberoId][$fecha] ?? [] as $cita) {
                            if (self::intervalosSeTraslapan(
                                $slot,
                                $fin,
                                new DateTimeImmutable($cita['inicio'], $this->zona),
                                new DateTimeImmutable($cita['fin'], $this->zona)
                            )) {
                                $ocupado = true;
                                break;
                            }
                        }
                        if (!$ocupado) {
                            $hayDisponibilidad = true;
                            break 2;
                        }
                    }
                }
            }

            $dias[$fecha] = $duracionMinima === false || $duracionMinima === null
                ? 'sin_servicios'
                : ($hayDisponibilidad ? 'disponible' : ($hayHorario ? 'sin_cupo' : 'sin_atencion'));
        }

        return ['desde' => $desde->format('Y-m-d'), 'hasta' => $hasta->format('Y-m-d'), 'dias' => $dias];
    }

    public function crearCita(int $usuarioId, int $barberoId, int $servicioId, string $fecha, string $hora): void
    {
        if (!preg_match('/^\\d{4}-\\d{2}-\\d{2}$/D', $fecha)) {
            throw new InvalidArgumentException('La fecha no es válida.');
        }
        $lock = $this->adquirirBloqueoBarbero($barberoId);

        try {
            $this->pdo->beginTransaction();

            $servicio = $this->pdo->prepare(
                'SELECT nombre, precio, duracion_minutos FROM servicios WHERE id = :id AND activo = 1'
            );
            $servicio->execute([':id' => $servicioId]);
            $datosServicio = $servicio->fetch();
            if ($datosServicio === false) {
                throw new InvalidArgumentException('El servicio seleccionado ya no está disponible.');
            }

            $inicio = new DateTimeImmutable($fecha . ' ' . $hora, $this->zona);
            $fin = $inicio->modify('+' . (int) $datosServicio['duracion_minutos'] . ' minutes');
            $finConMargen = $fin->modify('+10 minutes');

            $horario = $this->pdo->prepare(
                'SELECT h.hora_inicio, h.hora_fin FROM horarios_barberos h '
                . 'JOIN barberos b ON b.id = h.barbero_id AND b.activo = 1 '
                . 'WHERE h.barbero_id = :barbero_id AND h.dia_semana = :dia'
            );
            $horario->execute([':barbero_id' => $barberoId, ':dia' => (int) (new DateTimeImmutable($fecha, $this->zona))->format('N')]);
            $horas = $horario->fetch();
            if ($horas === false) {
                throw new InvalidArgumentException('El barbero no tiene horario ese día.');
            }
            $apertura = new DateTimeImmutable($fecha . ' ' . $horas['hora_inicio'], $this->zona);
            $cierre = new DateTimeImmutable($fecha . ' ' . $horas['hora_fin'], $this->zona);
            if ($inicio < $apertura || $finConMargen > $cierre) {
                throw new InvalidArgumentException('El horario está fuera del turno del barbero.');
            }

            $bloqueo = $this->pdo->prepare('SELECT 1 FROM bloqueos_barberos WHERE barbero_id = :barbero_id AND fecha = :fecha');
            $bloqueo->execute([':barbero_id' => $barberoId, ':fecha' => $fecha]);
            if ($bloqueo->fetchColumn()) {
                throw new InvalidArgumentException('La fecha está bloqueada para este barbero.');
            }

            $ahora = new DateTimeImmutable('now', $this->zona);
            $hoy = $ahora->format('Y-m-d');
            if ($fecha === $hoy && $inicio <= $ahora) {
                throw new InvalidArgumentException('Ese horario ya pasó.');
            }

            $ocupadas = $this->pdo->prepare(
                "SELECT inicio, fin FROM citas WHERE barbero_id = :barbero_id AND inicio >= :desde AND inicio < :hasta AND estado <> 'cancelada'"
            );
            $ocupadas->execute([
                ':barbero_id' => $barberoId,
                ':desde' => $fecha . ' 00:00:00',
                ':hasta' => (new DateTimeImmutable($fecha, $this->zona))->modify('+1 day')->format('Y-m-d') . ' 00:00:00',
            ]);
            $citas = $ocupadas->fetchAll();

            foreach ($citas as $cita) {
                $citaInicio = new DateTimeImmutable($cita['inicio'], $this->zona);
                $citaFin = new DateTimeImmutable($cita['fin'], $this->zona);
                if (self::intervalosSeTraslapan($inicio, $fin, $citaInicio, $citaFin)) {
                    throw new InvalidArgumentException('Ese horario ya no está disponible. Elige otro.');
                }
            }

            $insertar = $this->pdo->prepare(
                'INSERT INTO citas (usuario_id, servicio_id, barbero_id, inicio, fin, servicio_nombre, servicio_precio, servicio_duracion) '
                . "VALUES (:usuario_id, :servicio_id, :barbero_id, :inicio, :fin, :nombre, :precio, :duracion)"
            );
            $insertar->execute([
                ':usuario_id' => $usuarioId,
                ':servicio_id' => $servicioId,
                ':barbero_id' => $barberoId,
                ':inicio' => $inicio->format('Y-m-d H:i:s'),
                ':fin' => $fin->format('Y-m-d H:i:s'),
                ':nombre' => $datosServicio['nombre'],
                ':precio' => $datosServicio['precio'],
                ':duracion' => (int) $datosServicio['duracion_minutos'],
            ]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        } finally {
            $this->liberarBloqueo($lock);
        }
    }

    public function cancelarCitaCliente(int $citaId, int $usuarioId): void
    {
        $limite = (new DateTimeImmutable('now', $this->zona))->modify('+24 hours')->format('Y-m-d H:i:s');
        $consulta = $this->pdo->prepare(
            "UPDATE citas SET estado = 'cancelada' WHERE id = :id AND usuario_id = :usuario_id "
            . "AND estado = 'confirmada' AND inicio >= :limite"
        );
        $consulta->execute([':id' => $citaId, ':usuario_id' => $usuarioId, ':limite' => $limite]);
        if ($consulta->rowCount() !== 1) {
            throw new InvalidArgumentException('No se pudo cancelar: la cita no existe, ya cambió de estado o faltan menos de 24 horas.');
        }
    }

    public function cambiarEstado(int $citaId, string $estado): void
    {
        if (!in_array($estado, ['confirmada', 'completada', 'cancelada', 'no_asistio'], true)) {
            throw new InvalidArgumentException('Estado no válido.');
        }
        $consulta = $this->pdo->prepare(
            "UPDATE citas SET estado = :estado WHERE id = :id AND estado = 'confirmada'"
        );
        $consulta->execute([':estado' => $estado, ':id' => $citaId]);
        if ($consulta->rowCount() === 0) {
            $estadoActual = $this->pdo->prepare('SELECT estado FROM citas WHERE id = :id');
            $estadoActual->execute([':id' => $citaId]);
            $actual = $estadoActual->fetchColumn();
            if ($actual === false) {
                throw new InvalidArgumentException('No se encontró la cita.');
            }
            if ($actual !== $estado) {
                throw new InvalidArgumentException('Solo se puede cambiar el estado de una cita confirmada.');
            }
        }
    }

    public function guardarBarbero(string $nombre, ?int $id = null): int
    {
        $longitudNombre = function_exists('mb_strlen') ? mb_strlen($nombre, 'UTF-8') : strlen($nombre);
        if ($nombre === '' || $longitudNombre > 100) {
            throw new InvalidArgumentException('El nombre del barbero es obligatorio (máximo 100 caracteres).');
        }
        if ($id === null) {
            $consulta = $this->pdo->prepare('INSERT INTO barberos (nombre) VALUES (:nombre)');
            $consulta->execute([':nombre' => $nombre]);
            return (int) $this->pdo->lastInsertId();
        }
        $consulta = $this->pdo->prepare('UPDATE barberos SET nombre = :nombre WHERE id = :id');
        $consulta->execute([':nombre' => $nombre, ':id' => $id]);
        return $id;
    }

    public function cambiarEstadoBarbero(int $id, bool $activo): void
    {
        $lock = $this->adquirirBloqueoBarbero($id);
        try {
            $consulta = $this->pdo->prepare('UPDATE barberos SET activo = :activo WHERE id = :id');
            $consulta->execute([':activo' => $activo ? 1 : 0, ':id' => $id]);
        } finally {
            $this->liberarBloqueo($lock);
        }
    }

    public function guardarHorarios(int $barberoId, array $horarios): void
    {
        foreach ($horarios as $dia => $horario) {
            $inicio = is_array($horario) && is_string($horario['inicio'] ?? null) ? $horario['inicio'] : '';
            $fin = is_array($horario) && is_string($horario['fin'] ?? null) ? $horario['fin'] : '';
            if ((int) $dia < 2 || (int) $dia > 6 || !preg_match('/^(?:1[0-8]|[1][0-8]):(?:00|30)$/', $inicio)
                || !preg_match('/^(?:1[0-8]|19):(?:00|30)$/', $fin) || $inicio >= $fin) {
                throw new InvalidArgumentException('Los horarios deben estar entre 10:00 y 19:00, de martes a sábado.');
            }
            $horarios[$dia] = ['inicio' => $inicio, 'fin' => $fin];
        }
        $lock = $this->adquirirBloqueoBarbero($barberoId);
        try {
            $this->pdo->beginTransaction();
            $citasFuturas = $this->pdo->prepare(
                "SELECT inicio, fin FROM citas WHERE barbero_id = :id AND estado = 'confirmada' AND inicio >= :ahora"
            );
            $citasFuturas->execute([
                ':id' => $barberoId,
                ':ahora' => (new DateTimeImmutable('now', $this->zona))->format('Y-m-d H:i:s'),
            ]);
            foreach ($citasFuturas->fetchAll() as $cita) {
                $inicioCita = new DateTimeImmutable($cita['inicio'], $this->zona);
                $diaCita = (int) $inicioCita->format('N');
                $horario = $horarios[$diaCita] ?? null;
                if ($horario === null || $inicioCita->format('H:i') < $horario['inicio']
                    || (new DateTimeImmutable($cita['fin'], $this->zona))->modify('+10 minutes')->format('H:i') > $horario['fin']) {
                    throw new InvalidArgumentException('No se puede cambiar el horario: hay citas confirmadas fuera del nuevo horario.');
                }
            }
            $borrar = $this->pdo->prepare('DELETE FROM horarios_barberos WHERE barbero_id = :id');
            $borrar->execute([':id' => $barberoId]);
            $insertar = $this->pdo->prepare(
                'INSERT INTO horarios_barberos (barbero_id, dia_semana, hora_inicio, hora_fin) VALUES (:barbero_id, :dia, :inicio, :fin)'
            );
            foreach ($horarios as $dia => $horario) {
                $insertar->execute([
                    ':barbero_id' => $barberoId,
                    ':dia' => (int) $dia,
                    ':inicio' => $horario['inicio'],
                    ':fin' => $horario['fin'],
                ]);
            }
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        } finally {
            $this->liberarBloqueo($lock);
        }
    }

    public function bloquearFecha(int $barberoId, string $fecha, string $motivo): void
    {
        $dia = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha, $this->zona);
        if ($dia === false || $dia->format('Y-m-d') !== $fecha || $dia < new DateTimeImmutable('today', $this->zona)) {
            throw new InvalidArgumentException('La fecha del bloqueo no es válida.');
        }
        $longitudMotivo = function_exists('mb_strlen') ? mb_strlen($motivo, 'UTF-8') : strlen($motivo);
        if ($longitudMotivo > 200) {
            throw new InvalidArgumentException('El motivo no debe superar 200 caracteres.');
        }
        $lock = $this->adquirirBloqueoBarbero($barberoId);
        try {
            $this->pdo->beginTransaction();
            $citas = $this->pdo->prepare(
                "SELECT 1 FROM citas WHERE barbero_id = :barbero_id AND inicio >= :desde AND inicio < :hasta AND estado = 'confirmada' LIMIT 1"
            );
            $citas->execute([
                ':barbero_id' => $barberoId,
                ':desde' => $fecha . ' 00:00:00',
                ':hasta' => $dia->modify('+1 day')->format('Y-m-d') . ' 00:00:00',
            ]);
            if ($citas->fetchColumn()) {
                throw new InvalidArgumentException('No se puede bloquear la fecha porque ya hay citas confirmadas.');
            }
            $consulta = $this->pdo->prepare(
                'INSERT INTO bloqueos_barberos (barbero_id, fecha, motivo) VALUES (:barbero_id, :fecha, :motivo)'
            );
            $consulta->execute([':barbero_id' => $barberoId, ':fecha' => $fecha, ':motivo' => $motivo]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        } finally {
            $this->liberarBloqueo($lock);
        }
    }

    public function eliminarBloqueo(int $id): void
    {
        $consulta = $this->pdo->prepare('DELETE FROM bloqueos_barberos WHERE id = :id');
        $consulta->execute([':id' => $id]);
    }

    public function listarHorarios(): array
    {
        return $this->pdo->query(
            'SELECT h.*, b.nombre AS barbero_nombre FROM horarios_barberos h JOIN barberos b ON b.id = h.barbero_id ORDER BY b.nombre, h.dia_semana'
        )->fetchAll();
    }

    public function listarBloqueos(): array
    {
        return $this->pdo->query(
            'SELECT x.*, b.nombre AS barbero_nombre FROM bloqueos_barberos x JOIN barberos b ON b.id = x.barbero_id ORDER BY x.fecha'
        )->fetchAll();
    }
}
