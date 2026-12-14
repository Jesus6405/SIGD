<?php
header('Content-Type: application/json; charset=utf-8');
require_once '../config/conexion.php';
require_once '../config/auth.php';

// Valida y formatea un número decimal positivo dentro de la precisión esperada.
function parsearDecimalPositivo($valor, int $maxEnteros, int $maxDecimales): ?string
{
    if ($valor === null || is_bool($valor)) 
    {
        return null;
    }

    $str = trim((string)$valor);
    if ($str === '') 
    {
        return null;
    }

    $patron = '/^\d{1,' . $maxEnteros . '}(\.\d{1,' . $maxDecimales . '})?$/';
    if (!preg_match($patron, $str)) 
    {
        return null;
    }

    if ((float)$str <= 0) 
    {
        return null;
    }

    return number_format((float)$str, $maxDecimales, '.', '');
}

// Valida una fecha y hora en formatos ISO/MySQL comunes y la normaliza a 'Y-m-d H:i:s'.
function parsearFechaHoraPago(?string $fecha): ?string
{
    $str = trim((string)$fecha);
    if ($str === '') 
    {
        return null;
    }

    $formatos = ['Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d\TH:i:s', 'Y-m-d\TH:i'];
    foreach ($formatos as $fmt) 
    {
        $dt = DateTimeImmutable::createFromFormat($fmt, $str);
        if ($dt && $dt->format($fmt) === $str) 
        {
            return $dt->format('Y-m-d H:i:s');
        }
    }

    return null;
}

// Valida un entero de cuota dentro del rango TINYINT positivo (1..127).
function parsearCuota($valor): ?int
{
    if (is_bool($valor) || filter_var($valor, FILTER_VALIDATE_INT) === false) 
    {
        return null;
    }
    $num = (int)$valor;
    return ($num >= 1 && $num <= 127) ? $num : null;
}

// Valida los campos principales del pago.
function validarDatosPago(array $data, bool $esCreacion): ?string
{
    if ((int)($data['id_jugador'] ?? 0) <= 0) 
    {
        return 'Debe seleccionar un jugador válido';
    }
    if ((int)($data['id_concepto_pago'] ?? 0) <= 0) 
    {
        return 'Debe seleccionar un concepto de pago válido';
    }
    if ((int)($data['id_moneda'] ?? 0) <= 0) 
    {
        return 'Debe seleccionar una moneda válida';
    }
    if ((int)($data['id_metodo_pago'] ?? 0) <= 0) 
    {
        return 'Debe seleccionar un método de pago válido';
    }

    if (parsearDecimalPositivo($data['monto'] ?? null, 8, 2) === null) 
    {
        return 'El monto es obligatorio, debe ser mayor a 0 y tener máximo 2 decimales';
    }

    $tasaRaw = $data['tasa_cambio'] ?? null;
    if ($tasaRaw !== null && trim((string)$tasaRaw) !== '') 
    {
        if (parsearDecimalPositivo($tasaRaw, 6, 4) === null) 
        {
            return 'La tasa de cambio debe ser mayor a 0 y tener máximo 4 decimales';
        }
    }

    $numCuota = parsearCuota($data['numero_cuota'] ?? 1);
    $totalCuotas = parsearCuota($data['total_cuotas'] ?? 1);
    if ($numCuota === null || $totalCuotas === null) 
    {
        return 'Las cuotas deben ser números enteros entre 1 y 127';
    }
    if ($numCuota > $totalCuotas) 
    {
        return 'El número de cuota no puede ser mayor al total de cuotas';
    }

    $referencia = trim((string)($data['referencia'] ?? ''));
    if (mb_strlen($referencia) > 50) 
    {
        return 'La referencia no puede superar los 50 caracteres';
    }

    $fechaRaw = trim((string)($data['fecha_pago'] ?? ''));
    if ($fechaRaw !== '') 
    {
        if (parsearFechaHoraPago($fechaRaw) === null) 
        {
            return 'La fecha de pago no tiene un formato válido';
        }
    } 
    elseif (!$esCreacion) 
    {
        return 'La fecha de pago es obligatoria';
    }

    return null;
}

// Verifica que jugador, concepto, moneda y método existan y estén activos.
function validarReferenciasPago(PDO $pdo, int $idJugador, int $idConcepto, int $idMoneda, int $idMetodo): ?string
{
    $checks = [
        ['tabla' => 'jugadores',      'pk' => 'id_jugador',       'id' => $idJugador,  'msg' => 'El jugador seleccionado no existe o está inactivo'],
        ['tabla' => 'conceptos_pago', 'pk' => 'id_concepto_pago', 'id' => $idConcepto, 'msg' => 'El concepto de pago seleccionado no existe o está inactivo'],
        ['tabla' => 'monedas',        'pk' => 'id_moneda',        'id' => $idMoneda,   'msg' => 'La moneda seleccionada no existe o está inactiva'],
        ['tabla' => 'metodos_pago',   'pk' => 'id_metodo_pago',   'id' => $idMetodo,   'msg' => 'El método de pago seleccionado no existe o está inactivo'],
    ];

    foreach ($checks as $chk) 
    {
        $stmt = $pdo->prepare("SELECT {$chk['pk']} FROM {$chk['tabla']} WHERE {$chk['pk']} = :id AND borrado_en IS NULL LIMIT 1");
        $stmt->execute([':id' => $chk['id']]);
        if (!$stmt->fetch()) 
        {
            return $chk['msg'];
        }
    }

    return null;
}

$metodo = $_SERVER['REQUEST_METHOD'];

// Solo Administrador y Asistente pueden consultar o gestionar registros financieros
$usuarioSesion = requerirRol(['Administrador', 'Asistente']);
$id_usuario_sesion = (int)$usuarioSesion['id_usuario'];

try 
{
    switch ($metodo) 
    {
        // Leer (Catálogos, detalle único o listado general)
        case 'GET':
            if (isset($_GET['catalogos'])) 
            {
                $jugadores = $pdo->query(
                    "SELECT j.id_jugador, j.nacionalidad, j.dni, j.nombre, j.apellido,
                            c.nombre AS categoria_nombre
                     FROM jugadores j
                     LEFT JOIN categorias c ON j.id_categoria = c.id_categoria AND c.borrado_en IS NULL
                     WHERE j.borrado_en IS NULL
                     ORDER BY j.nombre ASC, j.apellido ASC"
                )->fetchAll();

                $conceptos = $pdo->query(
                    "SELECT id_concepto_pago, nombre
                     FROM conceptos_pago
                     WHERE borrado_en IS NULL
                     ORDER BY nombre ASC"
                )->fetchAll();

                $monedas = $pdo->query(
                    "SELECT id_moneda, codigo, nombre, simbolo
                     FROM monedas
                     WHERE borrado_en IS NULL
                     ORDER BY codigo ASC"
                )->fetchAll();

                $metodos = $pdo->query(
                    "SELECT id_metodo_pago, nombre
                     FROM metodos_pago
                     WHERE borrado_en IS NULL
                     ORDER BY nombre ASC"
                )->fetchAll();

                echo json_encode([
                    'jugadores' => $jugadores,
                    'conceptos' => $conceptos,
                    'monedas'   => $monedas,
                    'metodos'   => $metodos,
                ]);
                break;
            }

            if (isset($_GET['id'])) 
            {
                $id = (int)$_GET['id'];
                $stmt = $pdo->prepare(
                    "SELECT id_pago, id_jugador, id_concepto_pago, id_moneda, id_metodo_pago,
                            monto, tasa_cambio, numero_cuota, total_cuotas, referencia, fecha_pago,
                            creado_en, modificado_en
                     FROM pagos
                     WHERE id_pago = :id AND borrado_en IS NULL
                     LIMIT 1"
                );
                $stmt->execute([':id' => $id]);
                $pago = $stmt->fetch();

                if (!$pago) 
                {
                    http_response_code(404);
                    echo json_encode(['error' => 'Pago no encontrado']);
                    exit;
                }

                echo json_encode($pago);
            } 
            else 
            {
                $sql = "SELECT p.id_pago, p.id_jugador, p.id_concepto_pago, p.id_moneda, p.id_metodo_pago,
                               p.monto, p.tasa_cambio, p.numero_cuota, p.total_cuotas, p.referencia, p.fecha_pago,
                               CONCAT(j.nombre, ' ', j.apellido) AS jugador_nombre_completo,
                               j.nacionalidad AS jugador_nacionalidad,
                               j.dni AS jugador_dni,
                               cp.nombre AS concepto_nombre,
                               m.codigo AS moneda_codigo,
                               m.simbolo AS moneda_simbolo,
                               mp.nombre AS metodo_nombre
                        FROM pagos p
                        LEFT JOIN jugadores j ON p.id_jugador = j.id_jugador AND j.borrado_en IS NULL
                        LEFT JOIN conceptos_pago cp ON p.id_concepto_pago = cp.id_concepto_pago AND cp.borrado_en IS NULL
                        LEFT JOIN monedas m ON p.id_moneda = m.id_moneda AND m.borrado_en IS NULL
                        LEFT JOIN metodos_pago mp ON p.id_metodo_pago = mp.id_metodo_pago AND mp.borrado_en IS NULL
                        WHERE p.borrado_en IS NULL
                        ORDER BY p.fecha_pago DESC, p.id_pago DESC";
                $stmt = $pdo->query($sql);
                echo json_encode($stmt->fetchAll());
            }
            break;

        // Crear
        case 'POST':
            $data = json_decode(file_get_contents('php://input'), true);
            if (!is_array($data)) 
            {
                http_response_code(400);
                echo json_encode(['error' => 'Cuerpo de petición inválido']);
                exit;
            }

            $errorValidacion = validarDatosPago($data, true);
            if ($errorValidacion !== null) 
            {
                http_response_code(400);
                echo json_encode(['error' => $errorValidacion]);
                exit;
            }

            $idJugador = (int)$data['id_jugador'];
            $idConcepto = (int)$data['id_concepto_pago'];
            $idMoneda = (int)$data['id_moneda'];
            $idMetodo = (int)$data['id_metodo_pago'];

            $errorRefs = validarReferenciasPago($pdo, $idJugador, $idConcepto, $idMoneda, $idMetodo);
            if ($errorRefs !== null) 
            {
                http_response_code(400);
                echo json_encode(['error' => $errorRefs]);
                exit;
            }

            $monto = parsearDecimalPositivo($data['monto'], 8, 2);
            $tasaRaw = trim((string)($data['tasa_cambio'] ?? ''));
            $tasaCambio = $tasaRaw !== '' ? parsearDecimalPositivo($tasaRaw, 6, 4) : null;
            $numeroCuota = parsearCuota($data['numero_cuota'] ?? 1);
            $totalCuotas = parsearCuota($data['total_cuotas'] ?? 1);
            $refTrim = trim((string)($data['referencia'] ?? ''));
            $referencia = $refTrim !== '' ? $refTrim : null;
            $fechaRaw = trim((string)($data['fecha_pago'] ?? ''));
            $fechaPago = $fechaRaw !== '' ? parsearFechaHoraPago($fechaRaw) : date('Y-m-d H:i:s');

            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                "INSERT INTO pagos
                 (id_jugador, id_concepto_pago, id_moneda, id_metodo_pago, monto, tasa_cambio, numero_cuota, total_cuotas, referencia, fecha_pago)
                 VALUES
                 (:id_jugador, :id_concepto, :id_moneda, :id_metodo, :monto, :tasa_cambio, :numero_cuota, :total_cuotas, :referencia, :fecha_pago)"
            );
            $stmt->execute([
                ':id_jugador'   => $idJugador,
                ':id_concepto'  => $idConcepto,
                ':id_moneda'    => $idMoneda,
                ':id_metodo'    => $idMetodo,
                ':monto'        => $monto,
                ':tasa_cambio'  => $tasaCambio,
                ':numero_cuota' => $numeroCuota,
                ':total_cuotas' => $totalCuotas,
                ':referencia'   => $referencia,
                ':fecha_pago'   => $fechaPago,
            ]);
            $idNuevo = (int)$pdo->lastInsertId();

            registrarLog($pdo, $id_usuario_sesion, 'pagos', $idNuevo, 'INSERT');

            $pdo->commit();
            http_response_code(201);
            echo json_encode(['mensaje' => 'Pago registrado con éxito', 'id' => $idNuevo]);
            break;

        // Actualizar
        case 'PUT':
            $data = json_decode(file_get_contents('php://input'), true);
            if (!is_array($data)) 
            {
                http_response_code(400);
                echo json_encode(['error' => 'Cuerpo de petición inválido']);
                exit;
            }

            $id = (int)($data['id_pago'] ?? 0);
            if ($id <= 0) 
            {
                http_response_code(400);
                echo json_encode(['error' => 'ID de pago inválido']);
                exit;
            }

            $stmtExiste = $pdo->prepare("SELECT id_pago FROM pagos WHERE id_pago = :id AND borrado_en IS NULL LIMIT 1");
            $stmtExiste->execute([':id' => $id]);
            if (!$stmtExiste->fetch()) 
            {
                http_response_code(404);
                echo json_encode(['error' => 'Pago no encontrado']);
                exit;
            }

            $errorValidacion = validarDatosPago($data, false);
            if ($errorValidacion !== null) 
            {
                http_response_code(400);
                echo json_encode(['error' => $errorValidacion]);
                exit;
            }

            $idJugador = (int)$data['id_jugador'];
            $idConcepto = (int)$data['id_concepto_pago'];
            $idMoneda = (int)$data['id_moneda'];
            $idMetodo = (int)$data['id_metodo_pago'];

            $errorRefs = validarReferenciasPago($pdo, $idJugador, $idConcepto, $idMoneda, $idMetodo);
            if ($errorRefs !== null) 
            {
                http_response_code(400);
                echo json_encode(['error' => $errorRefs]);
                exit;
            }

            $monto = parsearDecimalPositivo($data['monto'], 8, 2);
            $tasaRaw = trim((string)($data['tasa_cambio'] ?? ''));
            $tasaCambio = $tasaRaw !== '' ? parsearDecimalPositivo($tasaRaw, 6, 4) : null;
            $numeroCuota = parsearCuota($data['numero_cuota'] ?? 1);
            $totalCuotas = parsearCuota($data['total_cuotas'] ?? 1);
            $refTrim = trim((string)($data['referencia'] ?? ''));
            $referencia = $refTrim !== '' ? $refTrim : null;
            $fechaPago = parsearFechaHoraPago((string)$data['fecha_pago']);

            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                "UPDATE pagos
                 SET id_jugador = :id_jugador,
                     id_concepto_pago = :id_concepto,
                     id_moneda = :id_moneda,
                     id_metodo_pago = :id_metodo,
                     monto = :monto,
                     tasa_cambio = :tasa_cambio,
                     numero_cuota = :numero_cuota,
                     total_cuotas = :total_cuotas,
                     referencia = :referencia,
                     fecha_pago = :fecha_pago
                 WHERE id_pago = :id AND borrado_en IS NULL"
            );
            $stmt->execute([
                ':id_jugador'   => $idJugador,
                ':id_concepto'  => $idConcepto,
                ':id_moneda'    => $idMoneda,
                ':id_metodo'    => $idMetodo,
                ':monto'        => $monto,
                ':tasa_cambio'  => $tasaCambio,
                ':numero_cuota' => $numeroCuota,
                ':total_cuotas' => $totalCuotas,
                ':referencia'   => $referencia,
                ':fecha_pago'   => $fechaPago,
                ':id'           => $id,
            ]);

            registrarLog($pdo, $id_usuario_sesion, 'pagos', $id, 'UPDATE');

            $pdo->commit();
            echo json_encode(['mensaje' => 'Pago actualizado con éxito']);
            break;

        // Borrado lógico
        case 'DELETE':
            $id = (int)($_GET['id'] ?? 0);
            if ($id <= 0) 
            {
                http_response_code(400);
                echo json_encode(['error' => 'ID inválido']);
                exit;
            }

            $stmtExiste = $pdo->prepare("SELECT id_pago FROM pagos WHERE id_pago = :id AND borrado_en IS NULL LIMIT 1");
            $stmtExiste->execute([':id' => $id]);
            if (!$stmtExiste->fetch()) 
            {
                http_response_code(404);
                echo json_encode(['error' => 'Pago no encontrado']);
                exit;
            }

            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                "UPDATE pagos SET borrado_en = NOW() WHERE id_pago = :id AND borrado_en IS NULL"
            );
            $stmt->execute([':id' => $id]);

            registrarLog($pdo, $id_usuario_sesion, 'pagos', $id, 'SOFT_DELETE');

            $pdo->commit();
            echo json_encode(['mensaje' => 'Pago eliminado correctamente']);
            break;

        default:
            http_response_code(405);
            echo json_encode(['error' => 'Método HTTP no permitido']);
            break;
    }
} 
catch (\PDOException $e) 
{
    if ($pdo->inTransaction()) 
    {
        $pdo->rollBack();
    }
    http_response_code(500);
    echo json_encode(['error' => 'Error de Base de Datos: ' . $e->getMessage()]);
}
