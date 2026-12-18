<?php
header('Content-Type: application/json; charset=utf-8');
require_once '../config/conexion.php';
require_once '../config/auth.php';

// Valores permitidos para la nacionalidad
const NACIONALIDADES = ['V', 'E'];

// Valida nacionalidad y número de cédula. Devuelve el mensaje de error o null si es válido.
function validarDocumento(array $data): ?string
{
    if (!in_array(strtoupper(trim((string)($data['nacionalidad'] ?? ''))), NACIONALIDADES, true)) 
    {
        return 'La nacionalidad debe ser V o E';
    }
    if (!preg_match('/^\d{5,10}$/', trim((string)($data['dni'] ?? '')))) 
    {
        return 'La cédula debe contener solo dígitos (entre 5 y 10)';
    }
    return null;
}

// Valida nombre, apellido y fecha de contratación del entrenador.
function validarDatosEntrenador(array $data): ?string
{
    $nombre = trim((string)($data['nombre'] ?? ''));
    if ($nombre === '' || mb_strlen($nombre) > 50) 
    {
        return 'El nombre es obligatorio (máximo 50 caracteres)';
    }

    $apellido = trim((string)($data['apellido'] ?? ''));
    if ($apellido === '' || mb_strlen($apellido) > 50) 
    {
        return 'El apellido es obligatorio (máximo 50 caracteres)';
    }

    $fecha = trim((string)($data['fecha_contratacion'] ?? ''));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) 
    {
        return 'La fecha de contratación es obligatoria y debe tener formato YYYY-MM-DD';
    }
    $dt = DateTimeImmutable::createFromFormat('Y-m-d', $fecha);
    if (!$dt || $dt->format('Y-m-d') !== $fecha) 
    {
        return 'La fecha de contratación no es válida';
    }

    return null;
}

// Valida código de área (0XXX) y número (7 dígitos) de cada teléfono. Devuelve el mensaje de error o null.
function validarTelefonos(array $telefonos): ?string
{
    foreach ($telefonos as $tel) 
    {
        $cod = trim((string)($tel['codigo_area'] ?? ''));
        $num = trim((string)($tel['numero'] ?? ''));
        if ($cod === '' && $num === '') 
        {
            continue;
        }
        if (!preg_match('/^0\d{3}$/', $cod)) 
        {
            return "Código de área inválido: '$cod' (Ej: 0414)";
        }
        if (!preg_match('/^\d{7}$/', $num)) 
        {
            return "Número telefónico inválido: '$num' (debe tener 7 dígitos)";
        }
    }
    return null;
}

// Valida el formato y longitud de cada correo electrónico.
function validarEmails(array $emails): ?string
{
    foreach ($emails as $eml) 
    {
        $correo = trim((string)($eml['email'] ?? ''));
        if ($correo === '') 
        {
            continue;
        }
        if (mb_strlen($correo) > 100 || !filter_var($correo, FILTER_VALIDATE_EMAIL)) 
        {
            return "Correo electrónico inválido: '$correo'";
        }
    }
    return null;
}

// Verifica que la combinación (nacionalidad, dni) no exista en otro entrenador.
function validarUnicidadDocumento(PDO $pdo, string $nacionalidad, string $dni, ?int $idExcluir = null): ?string
{
    $sql = "SELECT id_entrenador FROM entrenadores WHERE nacionalidad = :nac AND dni = :dni";
    $params = [
        ':nac' => $nacionalidad,
        ':dni' => $dni,
    ];
    if ($idExcluir !== null) 
    {
        $sql .= " AND id_entrenador != :id";
        $params[':id'] = $idExcluir;
    }
    $sql .= " LIMIT 1";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    if ($stmt->fetch()) 
    {
        return 'Ya existe un entrenador registrado con esa cédula';
    }

    return null;
}

// Valida que el usuario opcional a vincular exista, esté activo y no esté asignado a otro entrenador.
function validarUsuarioParaVincular(PDO $pdo, ?int $idUsuario, ?int $idEntrenadorActual = null): ?string
{
    if ($idUsuario === null) 
    {
        return null;
    }

    $stmt = $pdo->prepare(
        "SELECT id_usuario, id_entrenador
         FROM usuarios
         WHERE id_usuario = :id AND borrado_en IS NULL
         LIMIT 1"
    );
    $stmt->execute([':id' => $idUsuario]);
    $usr = $stmt->fetch();

    if (!$usr) 
    {
        return 'El usuario seleccionado no existe o está inactivo';
    }

    if ($usr['id_entrenador'] !== null && (int)$usr['id_entrenador'] !== (int)$idEntrenadorActual) 
    {
        return 'El usuario seleccionado ya se encuentra vinculado a otro entrenador';
    }

    return null;
}

// Obtiene el correo principal efectivo a partir del arreglo de emails enviado en el formulario.
function obtenerEmailPrincipalPayload(array $emails): ?string
{
    $primeroValido = null;
    foreach ($emails as $eml) 
    {
        $correo = trim((string)($eml['email'] ?? ''));
        if ($correo === '') 
        {
            continue;
        }
        if ($primeroValido === null) 
        {
            $primeroValido = $correo;
        }
        if (!empty($eml['es_principal'])) 
        {
            return $correo;
        }
    }

    return $primeroValido;
}

// Verifica que el correo principal del entrenador no colisione con otra cuenta en usuarios.
function validarEmailUnicoParaUsuarioVinculado(PDO $pdo, ?int $idUsuarioObjetivo, ?string $emailPrincipal): ?string
{
    if ($idUsuarioObjetivo === null || $emailPrincipal === null) 
    {
        return null;
    }

    $stmt = $pdo->prepare(
        "SELECT id_usuario
         FROM usuarios
         WHERE email = :email AND id_usuario != :id_usr
         LIMIT 1"
    );
    $stmt->execute([
        ':email'  => $emailPrincipal,
        ':id_usr' => $idUsuarioObjetivo,
    ]);

    if ($stmt->fetch()) 
    {
        return 'El correo principal del entrenador ya está registrado en otra cuenta de usuario';
    }

    return null;
}

// Vincula o desvincula un usuario evitando que el trigger inverso sobrescriba al entrenador recién guardado.
function asignarEntrenadorAUsuario(PDO $pdo, int $idUsuario, ?int $idEntrenador): void
{
    $pdo->exec("SET @sigd_sync_origen = 'entrenador'");
    try 
    {
        if ($idEntrenador === null) 
        {
            $stmt = $pdo->prepare("UPDATE usuarios SET id_entrenador = NULL WHERE id_usuario = :id_usr");
            $stmt->execute([':id_usr' => $idUsuario]);
        } 
        else 
        {
            $stmt = $pdo->prepare(
                "UPDATE usuarios SET id_entrenador = :id_ent WHERE id_usuario = :id_usr AND borrado_en IS NULL"
            );
            $stmt->execute([
                ':id_ent' => $idEntrenador,
                ':id_usr' => $idUsuario,
            ]);
        }
    } 
    finally 
    {
        $pdo->exec("SET @sigd_sync_origen = NULL");
    }
}

// Sincroniza nombre, apellido y correo principal desde el entrenador hacia su usuario vinculado activo.
function sincronizarUsuarioVinculadoDesdeEntrenador(PDO $pdo, int $idEntrenador, string $nombre, string $apellido, int $idUsuarioSesion): bool
{
    $stmtUsrSync = $pdo->prepare(
        "SELECT id_usuario, nombre, apellido, email
         FROM usuarios
         WHERE id_entrenador = :id AND borrado_en IS NULL
         LIMIT 1"
    );
    $stmtUsrSync->execute([':id' => $idEntrenador]);
    $usrSync = $stmtUsrSync->fetch();

    if (!$usrSync) 
    {
        return false;
    }

    $stmtEmlPrincipal = $pdo->prepare(
        "SELECT email
         FROM emails_entrenador
         WHERE id_entrenador = :id AND borrado_en IS NULL
         ORDER BY es_principal DESC, id_email_entrenador ASC
         LIMIT 1"
    );
    $stmtEmlPrincipal->execute([':id' => $idEntrenador]);
    $emailPrincipal = $stmtEmlPrincipal->fetchColumn();
    $emailPrincipal = is_string($emailPrincipal) && $emailPrincipal !== '' ? $emailPrincipal : null;

    $difiereDatos = trim((string)$usrSync['nombre']) !== $nombre
        || trim((string)$usrSync['apellido']) !== $apellido
        || ($emailPrincipal !== null && trim((string)$usrSync['email']) !== $emailPrincipal);

    if (!$difiereDatos) 
    {
        return false;
    }

    $idUsrSync = (int)$usrSync['id_usuario'];
    $stmtSyncProc = $pdo->prepare("CALL sp_sincronizar_usuario_desde_entrenador(:id_ent)");
    $stmtSyncProc->execute([':id_ent' => $idEntrenador]);
    $stmtSyncProc->closeCursor();

    registrarLog($pdo, $idUsuarioSesion, 'usuarios', $idUsrSync, 'UPDATE');

    if ($idUsrSync === $idUsuarioSesion) 
    {
        $_SESSION['usuario']['nombre'] = $nombre;
        $_SESSION['usuario']['apellido'] = $apellido;
        return true;
    }

    return false;
}

$metodo = $_SERVER['REQUEST_METHOD'];

// Proteger endpoints según permisos dinámicos del módulo entrenadores
$requiereEscritura = in_array($metodo, ['POST', 'PUT', 'DELETE'], true);
$usuarioSesion = requerirPermiso($pdo, 'entrenadores', $requiereEscritura);
$id_usuario_sesion = (int)$usuarioSesion['id_usuario'];
$puedeGestionarUsuarios = tienePermisoModulo($usuarioSesion, 'usuarios', true);

try 
{
    switch ($metodo) 
    {
        // Leer (Catálogos para vinculación, detalle único o listado general)
        case 'GET':
            if (isset($_GET['catalogos'])) 
            {
                requerirPermiso($pdo, 'usuarios', true);

                $usuarios = $pdo->query(
                    "SELECT u.id_usuario, u.usuario, u.nombre, u.apellido, u.email, u.id_entrenador,
                            r.nombre AS rol_nombre
                     FROM usuarios u
                     INNER JOIN roles_usuario r ON u.id_rol_usuario = r.id_rol_usuario
                     WHERE u.borrado_en IS NULL AND r.borrado_en IS NULL
                     ORDER BY u.usuario ASC"
                )->fetchAll();

                echo json_encode(['usuarios' => $usuarios]);
                break;
            }

            if (isset($_GET['id'])) 
            {
                $id = (int)$_GET['id'];

                $stmt = $pdo->prepare(
                    "SELECT e.*,
                            u.id_usuario AS id_usuario_vinculado,
                            u.usuario AS usuario_vinculado
                     FROM entrenadores e
                     LEFT JOIN usuarios u ON u.id_entrenador = e.id_entrenador AND u.borrado_en IS NULL
                     WHERE e.id_entrenador = :id AND e.borrado_en IS NULL
                     LIMIT 1"
                );
                $stmt->execute([':id' => $id]);
                $ent = $stmt->fetch();

                if (!$ent) 
                {
                    http_response_code(404);
                    echo json_encode(['error' => 'Entrenador no encontrado']);
                    exit;
                }

                // Consultar teléfonos asociados activos
                $stmtTel = $pdo->prepare(
                    "SELECT id_telefono_entrenador, codigo_area, numero, tipo, es_principal
                     FROM telefonos_entrenador
                     WHERE id_entrenador = :id AND borrado_en IS NULL"
                );
                $stmtTel->execute([':id' => $id]);
                $ent['telefonos'] = $stmtTel->fetchAll();

                // Consultar emails asociados activos
                $stmtEml = $pdo->prepare(
                    "SELECT id_email_entrenador, email, tipo, es_principal
                     FROM emails_entrenador
                     WHERE id_entrenador = :id AND borrado_en IS NULL"
                );
                $stmtEml->execute([':id' => $id]);
                $ent['emails'] = $stmtEml->fetchAll();

                echo json_encode($ent);
            } 
            else 
            {
                // Listado general con teléfono principal, email principal y usuario vinculado (si existe)
                $sql = "SELECT e.id_entrenador, e.nacionalidad, e.dni, e.nombre, e.apellido, e.fecha_contratacion,
                               u.id_usuario AS id_usuario_vinculado,
                               u.usuario AS usuario_vinculado,
                               (SELECT CONCAT(codigo_area, numero)
                                FROM telefonos_entrenador
                                WHERE id_entrenador = e.id_entrenador AND borrado_en IS NULL
                                ORDER BY es_principal DESC, id_telefono_entrenador ASC
                                LIMIT 1) AS telefono_principal,
                               (SELECT email
                                FROM emails_entrenador
                                WHERE id_entrenador = e.id_entrenador AND borrado_en IS NULL
                                ORDER BY es_principal DESC, id_email_entrenador ASC
                                LIMIT 1) AS email_principal
                        FROM entrenadores e
                        LEFT JOIN usuarios u ON u.id_entrenador = e.id_entrenador AND u.borrado_en IS NULL
                        WHERE e.borrado_en IS NULL
                        ORDER BY e.id_entrenador DESC";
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

            $errorValidacion = validarDocumento($data)
                ?? validarDatosEntrenador($data)
                ?? validarTelefonos((array)($data['telefonos'] ?? []))
                ?? validarEmails((array)($data['emails'] ?? []));

            if ($errorValidacion !== null) 
            {
                http_response_code(400);
                echo json_encode(['error' => $errorValidacion]);
                exit;
            }

            $nacionalidad = strtoupper(trim((string)$data['nacionalidad']));
            $dni = trim((string)$data['dni']);
            $nombre = trim((string)$data['nombre']);
            $apellido = trim((string)$data['apellido']);
            $fechaContratacion = trim((string)$data['fecha_contratacion']);

            $errorUnicidad = validarUnicidadDocumento($pdo, $nacionalidad, $dni);
            if ($errorUnicidad !== null) 
            {
                http_response_code(409);
                echo json_encode(['error' => $errorUnicidad]);
                exit;
            }

            $gestionarUsuario = $puedeGestionarUsuarios && array_key_exists('id_usuario_vinculado', $data);
            $idUsuarioVinculado = ($gestionarUsuario && !empty($data['id_usuario_vinculado']))
                ? (int)$data['id_usuario_vinculado']
                : null;

            if ($idUsuarioVinculado !== null) 
            {
                $errorUsuario = validarUsuarioParaVincular($pdo, $idUsuarioVinculado);
                if ($errorUsuario !== null) 
                {
                    http_response_code(409);
                    echo json_encode(['error' => $errorUsuario]);
                    exit;
                }
            }

            $emailPrincipal = obtenerEmailPrincipalPayload((array)($data['emails'] ?? []));
            $errorEmailUsuario = validarEmailUnicoParaUsuarioVinculado($pdo, $idUsuarioVinculado, $emailPrincipal);
            if ($errorEmailUsuario !== null) 
            {
                http_response_code(409);
                echo json_encode(['error' => $errorEmailUsuario]);
                exit;
            }

            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                "INSERT INTO entrenadores (nacionalidad, dni, nombre, apellido, fecha_contratacion)
                 VALUES (:nacionalidad, :dni, :nombre, :apellido, :fecha_contratacion)"
            );
            $stmt->execute([
                ':nacionalidad'       => $nacionalidad,
                ':dni'                => $dni,
                ':nombre'             => $nombre,
                ':apellido'           => $apellido,
                ':fecha_contratacion' => $fechaContratacion,
            ]);
            $id_entrenador = (int)$pdo->lastInsertId();

            // Insertar teléfonos
            if (!empty($data['telefonos']) && is_array($data['telefonos'])) 
            {
                $stmtTel = $pdo->prepare(
                    "INSERT INTO telefonos_entrenador (id_entrenador, codigo_area, numero, tipo, es_principal)
                     VALUES (:id_ent, :codigo_area, :numero, :tipo, :es_principal)"
                );
                foreach ($data['telefonos'] as $tel) 
                {
                    $cod = trim((string)($tel['codigo_area'] ?? ''));
                    $num = trim((string)($tel['numero'] ?? ''));
                    if ($cod !== '' && $num !== '') 
                    {
                        $stmtTel->execute([
                            ':id_ent'       => $id_entrenador,
                            ':codigo_area'  => $cod,
                            ':numero'       => $num,
                            ':tipo'         => trim((string)($tel['tipo'] ?? 'Móvil')),
                            ':es_principal' => !empty($tel['es_principal']) ? 1 : 0,
                        ]);
                    }
                }
            }

            // Insertar emails
            if (!empty($data['emails']) && is_array($data['emails'])) 
            {
                $stmtEml = $pdo->prepare(
                    "INSERT INTO emails_entrenador (id_entrenador, email, tipo, es_principal)
                     VALUES (:id_ent, :email, :tipo, :es_principal)"
                );
                foreach ($data['emails'] as $eml) 
                {
                    $correo = trim((string)($eml['email'] ?? ''));
                    if ($correo !== '') 
                    {
                        $stmtEml->execute([
                            ':id_ent'       => $id_entrenador,
                            ':email'        => $correo,
                            ':tipo'         => trim((string)($eml['tipo'] ?? 'Personal')),
                            ':es_principal' => !empty($eml['es_principal']) ? 1 : 0,
                        ]);
                    }
                }
            }

            // Vincular opcionalmente una cuenta de usuario disponible y sincronizar campos comunes
            $sesionActualizada = false;
            if ($idUsuarioVinculado !== null) 
            {
                asignarEntrenadorAUsuario($pdo, $idUsuarioVinculado, $id_entrenador);
                registrarLog($pdo, $id_usuario_sesion, 'usuarios', $idUsuarioVinculado, 'UPDATE');

                if ($idUsuarioVinculado === $id_usuario_sesion) 
                {
                    $_SESSION['usuario']['id_entrenador'] = $id_entrenador;
                    $sesionActualizada = true;
                }

                if (sincronizarUsuarioVinculadoDesdeEntrenador($pdo, $id_entrenador, $nombre, $apellido, $id_usuario_sesion)) 
                {
                    $sesionActualizada = true;
                }
            }

            registrarLog($pdo, $id_usuario_sesion, 'entrenadores', $id_entrenador, 'INSERT');

            $pdo->commit();
            http_response_code(201);
            echo json_encode([
                'mensaje'            => 'Entrenador registrado con éxito',
                'id'                 => $id_entrenador,
                'sesion_actualizada' => $sesionActualizada,
            ]);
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

            $id = (int)($data['id_entrenador'] ?? 0);
            if ($id <= 0) 
            {
                http_response_code(400);
                echo json_encode(['error' => 'ID de entrenador inválido']);
                exit;
            }

            $stmtExiste = $pdo->prepare("SELECT id_entrenador FROM entrenadores WHERE id_entrenador = :id AND borrado_en IS NULL LIMIT 1");
            $stmtExiste->execute([':id' => $id]);
            if (!$stmtExiste->fetch()) 
            {
                http_response_code(404);
                echo json_encode(['error' => 'Entrenador no encontrado']);
                exit;
            }

            $errorValidacion = validarDocumento($data)
                ?? validarDatosEntrenador($data)
                ?? validarTelefonos((array)($data['telefonos'] ?? []))
                ?? validarEmails((array)($data['emails'] ?? []));

            if ($errorValidacion !== null) 
            {
                http_response_code(400);
                echo json_encode(['error' => $errorValidacion]);
                exit;
            }

            $nacionalidad = strtoupper(trim((string)$data['nacionalidad']));
            $dni = trim((string)$data['dni']);
            $nombre = trim((string)$data['nombre']);
            $apellido = trim((string)$data['apellido']);
            $fechaContratacion = trim((string)$data['fecha_contratacion']);

            $errorUnicidad = validarUnicidadDocumento($pdo, $nacionalidad, $dni, $id);
            if ($errorUnicidad !== null) 
            {
                http_response_code(409);
                echo json_encode(['error' => $errorUnicidad]);
                exit;
            }

            $gestionarUsuario = $puedeGestionarUsuarios && array_key_exists('id_usuario_vinculado', $data);
            $idUsuarioVinculado = ($gestionarUsuario && !empty($data['id_usuario_vinculado']))
                ? (int)$data['id_usuario_vinculado']
                : null;

            if ($gestionarUsuario && $idUsuarioVinculado !== null) 
            {
                $errorUsuario = validarUsuarioParaVincular($pdo, $idUsuarioVinculado, $id);
                if ($errorUsuario !== null) 
                {
                    http_response_code(409);
                    echo json_encode(['error' => $errorUsuario]);
                    exit;
                }
            }

            $idUsuarioEfectivo = $idUsuarioVinculado;
            if (!$gestionarUsuario) 
            {
                $stmtUsrEfectivo = $pdo->prepare("SELECT id_usuario FROM usuarios WHERE id_entrenador = :id AND borrado_en IS NULL LIMIT 1");
                $stmtUsrEfectivo->execute([':id' => $id]);
                $usrEfectivoRow = $stmtUsrEfectivo->fetch();
                $idUsuarioEfectivo = $usrEfectivoRow ? (int)$usrEfectivoRow['id_usuario'] : null;
            }

            if (isset($data['emails']) && is_array($data['emails'])) 
            {
                $emailPrincipal = obtenerEmailPrincipalPayload($data['emails']);
                $errorEmailUsuario = validarEmailUnicoParaUsuarioVinculado($pdo, $idUsuarioEfectivo, $emailPrincipal);
                if ($errorEmailUsuario !== null) 
                {
                    http_response_code(409);
                    echo json_encode(['error' => $errorEmailUsuario]);
                    exit;
                }
            }

            $pdo->beginTransaction();

            // Actualizar tabla padre
            $stmt = $pdo->prepare(
                "UPDATE entrenadores
                 SET nacionalidad = :nacionalidad, dni = :dni, nombre = :nombre,
                     apellido = :apellido, fecha_contratacion = :fecha_contratacion
                 WHERE id_entrenador = :id AND borrado_en IS NULL"
            );
            $stmt->execute([
                ':nacionalidad'       => $nacionalidad,
                ':dni'                => $dni,
                ':nombre'             => $nombre,
                ':apellido'           => $apellido,
                ':fecha_contratacion' => $fechaContratacion,
                ':id'                 => $id,
            ]);

            // Gestión inteligente de teléfonos (solo soft delete y nuevo registro si el código o el número se modifican)
            if (isset($data['telefonos']) && is_array($data['telefonos'])) 
            {
                $stmtCurrTel = $pdo->prepare(
                    "SELECT id_telefono_entrenador, codigo_area, numero, tipo, es_principal
                     FROM telefonos_entrenador
                     WHERE id_entrenador = :id AND borrado_en IS NULL"
                );
                $stmtCurrTel->execute([':id' => $id]);
                $currTelefonos = $stmtCurrTel->fetchAll();

                $activosPorId = [];
                foreach ($currTelefonos as $t) 
                {
                    $activosPorId[$t['id_telefono_entrenador']] = $t;
                }

                $idsMantenidos = [];

                $stmtInsertTel = $pdo->prepare(
                    "INSERT INTO telefonos_entrenador (id_entrenador, codigo_area, numero, tipo, es_principal)
                     VALUES (:id_ent, :codigo_area, :numero, :tipo, :es_principal)"
                );
                $stmtSoftDeleteTel = $pdo->prepare(
                    "UPDATE telefonos_entrenador
                     SET borrado_en = NOW()
                     WHERE id_telefono_entrenador = :id_tel AND borrado_en IS NULL"
                );
                $stmtUpdateTel = $pdo->prepare(
                    "UPDATE telefonos_entrenador
                     SET tipo = :tipo, es_principal = :es_principal
                     WHERE id_telefono_entrenador = :id_tel AND borrado_en IS NULL"
                );

                foreach ($data['telefonos'] as $tel) 
                {
                    $cod = trim((string)($tel['codigo_area'] ?? ''));
                    $num = trim((string)($tel['numero'] ?? ''));
                    if ($cod === '' || $num === '') 
                    {
                        continue;
                    }
                    $tipo = trim((string)($tel['tipo'] ?? 'Móvil'));
                    $esPrincipal = !empty($tel['es_principal']) ? 1 : 0;
                    $idTel = !empty($tel['id_telefono_entrenador']) ? (int)$tel['id_telefono_entrenador'] : null;

                    if ($idTel && isset($activosPorId[$idTel])) 
                    {
                        $actual = $activosPorId[$idTel];
                        $idsMantenidos[] = $idTel;

                        if (trim($actual['codigo_area']) !== $cod || trim($actual['numero']) !== $num) 
                        {
                            $stmtSoftDeleteTel->execute([':id_tel' => $idTel]);
                            $stmtInsertTel->execute([
                                ':id_ent'       => $id,
                                ':codigo_area'  => $cod,
                                ':numero'       => $num,
                                ':tipo'         => $tipo,
                                ':es_principal' => $esPrincipal,
                            ]);
                        } 
                        else 
                        {
                            if (trim((string)$actual['tipo']) !== $tipo || (int)$actual['es_principal'] !== $esPrincipal) 
                            {
                                $stmtUpdateTel->execute([
                                    ':tipo'         => $tipo,
                                    ':es_principal' => $esPrincipal,
                                    ':id_tel'       => $idTel,
                                ]);
                            }
                        }
                    } 
                    else 
                    {
                        $encontradoId = null;
                        foreach ($activosPorId as $actId => $actVal) 
                        {
                            if (!in_array($actId, $idsMantenidos, true) && trim($actVal['codigo_area']) === $cod && trim($actVal['numero']) === $num) 
                            {
                                $encontradoId = $actId;
                                break;
                            }
                        }

                        if ($encontradoId !== null) 
                        {
                            $idsMantenidos[] = $encontradoId;
                            $actual = $activosPorId[$encontradoId];
                            if (trim((string)$actual['tipo']) !== $tipo || (int)$actual['es_principal'] !== $esPrincipal) 
                            {
                                $stmtUpdateTel->execute([
                                    ':tipo'         => $tipo,
                                    ':es_principal' => $esPrincipal,
                                    ':id_tel'       => $encontradoId,
                                ]);
                            }
                        } 
                        else 
                        {
                            $stmtInsertTel->execute([
                                ':id_ent'       => $id,
                                ':codigo_area'  => $cod,
                                ':numero'       => $num,
                                ':tipo'         => $tipo,
                                ':es_principal' => $esPrincipal,
                            ]);
                        }
                    }
                }

                // Soft delete a los teléfonos eliminados en el formulario
                foreach ($activosPorId as $actId => $actVal) 
                {
                    if (!in_array($actId, $idsMantenidos, true)) 
                    {
                        $stmtSoftDeleteTel->execute([':id_tel' => $actId]);
                    }
                }
            }

            // Gestión inteligente de emails (solo soft delete y nuevo registro si el correo se modifica)
            if (isset($data['emails']) && is_array($data['emails'])) 
            {
                $stmtCurrEml = $pdo->prepare(
                    "SELECT id_email_entrenador, email, tipo, es_principal
                     FROM emails_entrenador
                     WHERE id_entrenador = :id AND borrado_en IS NULL"
                );
                $stmtCurrEml->execute([':id' => $id]);
                $currEmails = $stmtCurrEml->fetchAll();

                $activosPorIdEml = [];
                foreach ($currEmails as $e) 
                {
                    $activosPorIdEml[$e['id_email_entrenador']] = $e;
                }

                $idsMantenidosEml = [];

                $stmtInsertEml = $pdo->prepare(
                    "INSERT INTO emails_entrenador (id_entrenador, email, tipo, es_principal)
                     VALUES (:id_ent, :email, :tipo, :es_principal)"
                );
                $stmtSoftDeleteEml = $pdo->prepare(
                    "UPDATE emails_entrenador
                     SET borrado_en = NOW()
                     WHERE id_email_entrenador = :id_eml AND borrado_en IS NULL"
                );
                $stmtUpdateEml = $pdo->prepare(
                    "UPDATE emails_entrenador
                     SET tipo = :tipo, es_principal = :es_principal
                     WHERE id_email_entrenador = :id_eml AND borrado_en IS NULL"
                );

                foreach ($data['emails'] as $eml) 
                {
                    $correo = trim((string)($eml['email'] ?? ''));
                    if ($correo === '') 
                    {
                        continue;
                    }
                    $tipo = trim((string)($eml['tipo'] ?? 'Personal'));
                    $esPrincipal = !empty($eml['es_principal']) ? 1 : 0;
                    $idEml = !empty($eml['id_email_entrenador']) ? (int)$eml['id_email_entrenador'] : null;

                    if ($idEml && isset($activosPorIdEml[$idEml])) 
                    {
                        $actual = $activosPorIdEml[$idEml];
                        $idsMantenidosEml[] = $idEml;

                        if (trim($actual['email']) !== $correo) 
                        {
                            $stmtSoftDeleteEml->execute([':id_eml' => $idEml]);
                            $stmtInsertEml->execute([
                                ':id_ent'       => $id,
                                ':email'        => $correo,
                                ':tipo'         => $tipo,
                                ':es_principal' => $esPrincipal,
                            ]);
                        } 
                        else 
                        {
                            if (trim((string)$actual['tipo']) !== $tipo || (int)$actual['es_principal'] !== $esPrincipal) 
                            {
                                $stmtUpdateEml->execute([
                                    ':tipo'         => $tipo,
                                    ':es_principal' => $esPrincipal,
                                    ':id_eml'       => $idEml,
                                ]);
                            }
                        }
                    } 
                    else 
                    {
                        $encontradoId = null;
                        foreach ($activosPorIdEml as $actId => $actVal) 
                        {
                            if (!in_array($actId, $idsMantenidosEml, true) && trim($actVal['email']) === $correo) 
                            {
                                $encontradoId = $actId;
                                break;
                            }
                        }

                        if ($encontradoId !== null) 
                        {
                            $idsMantenidosEml[] = $encontradoId;
                            $actual = $activosPorIdEml[$encontradoId];
                            if (trim((string)$actual['tipo']) !== $tipo || (int)$actual['es_principal'] !== $esPrincipal) 
                            {
                                $stmtUpdateEml->execute([
                                    ':tipo'         => $tipo,
                                    ':es_principal' => $esPrincipal,
                                    ':id_eml'       => $encontradoId,
                                ]);
                            }
                        } 
                        else 
                        {
                            $stmtInsertEml->execute([
                                ':id_ent'       => $id,
                                ':email'        => $correo,
                                ':tipo'         => $tipo,
                                ':es_principal' => $esPrincipal,
                            ]);
                        }
                    }
                }

                // Soft delete a los emails eliminados en el formulario
                foreach ($activosPorIdEml as $actId => $actVal) 
                {
                    if (!in_array($actId, $idsMantenidosEml, true)) 
                    {
                        $stmtSoftDeleteEml->execute([':id_eml' => $actId]);
                    }
                }
            }

            // Sincronizar vinculación opcional 1:1 con usuarios
            $sesionActualizada = false;
            if ($gestionarUsuario) 
            {
                $stmtCurrUsr = $pdo->prepare("SELECT id_usuario FROM usuarios WHERE id_entrenador = :id LIMIT 1");
                $stmtCurrUsr->execute([':id' => $id]);
                $currUsrRow = $stmtCurrUsr->fetch();
                $idUsuarioActual = $currUsrRow ? (int)$currUsrRow['id_usuario'] : null;

                if ($idUsuarioActual !== $idUsuarioVinculado) 
                {
                    if ($idUsuarioActual !== null) 
                    {
                        asignarEntrenadorAUsuario($pdo, $idUsuarioActual, null);
                        registrarLog($pdo, $id_usuario_sesion, 'usuarios', $idUsuarioActual, 'UPDATE');

                        if ($idUsuarioActual === $id_usuario_sesion) 
                        {
                            $_SESSION['usuario']['id_entrenador'] = null;
                            $sesionActualizada = true;
                        }
                    }

                    if ($idUsuarioVinculado !== null) 
                    {
                        asignarEntrenadorAUsuario($pdo, $idUsuarioVinculado, $id);
                        registrarLog($pdo, $id_usuario_sesion, 'usuarios', $idUsuarioVinculado, 'UPDATE');

                        if ($idUsuarioVinculado === $id_usuario_sesion) 
                        {
                            $_SESSION['usuario']['id_entrenador'] = $id;
                            $sesionActualizada = true;
                        }
                    }
                }
            }

            // Sincronizar campos comunes (nombre, apellido y correo principal) hacia el usuario vinculado activo
            if (sincronizarUsuarioVinculadoDesdeEntrenador($pdo, $id, $nombre, $apellido, $id_usuario_sesion)) 
            {
                $sesionActualizada = true;
            }

            registrarLog($pdo, $id_usuario_sesion, 'entrenadores', $id, 'UPDATE');

            $pdo->commit();
            echo json_encode([
                'mensaje'            => 'Entrenador actualizado con éxito',
                'sesion_actualizada' => $sesionActualizada,
            ]);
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

            $stmtExiste = $pdo->prepare("SELECT id_entrenador FROM entrenadores WHERE id_entrenador = :id AND borrado_en IS NULL LIMIT 1");
            $stmtExiste->execute([':id' => $id]);
            if (!$stmtExiste->fetch()) 
            {
                http_response_code(404);
                echo json_encode(['error' => 'Entrenador no encontrado']);
                exit;
            }

            $pdo->beginTransaction();

            // Soft delete en tabla padre, teléfonos e emails vinculados
            $pdo->prepare("UPDATE entrenadores SET borrado_en = NOW() WHERE id_entrenador = :id AND borrado_en IS NULL")
                ->execute([':id' => $id]);
            $pdo->prepare("UPDATE telefonos_entrenador SET borrado_en = NOW() WHERE id_entrenador = :id AND borrado_en IS NULL")
                ->execute([':id' => $id]);
            $pdo->prepare("UPDATE emails_entrenador SET borrado_en = NOW() WHERE id_entrenador = :id AND borrado_en IS NULL")
                ->execute([':id' => $id]);

            // Liberar vinculación 1:1 en usuarios si existiera (emulando ON DELETE SET NULL en borrado lógico)
            $stmtUsr = $pdo->prepare("SELECT id_usuario FROM usuarios WHERE id_entrenador = :id");
            $stmtUsr->execute([':id' => $id]);
            $usuariosVinculados = $stmtUsr->fetchAll();

            if (!empty($usuariosVinculados)) 
            {
                $pdo->prepare("UPDATE usuarios SET id_entrenador = NULL WHERE id_entrenador = :id")
                    ->execute([':id' => $id]);

                foreach ($usuariosVinculados as $uRow) 
                {
                    $idUsr = (int)$uRow['id_usuario'];
                    registrarLog($pdo, $id_usuario_sesion, 'usuarios', $idUsr, 'UPDATE');

                    if ($idUsr === $id_usuario_sesion) 
                    {
                        $_SESSION['usuario']['id_entrenador'] = null;
                    }
                }
            }

            registrarLog($pdo, $id_usuario_sesion, 'entrenadores', $id, 'SOFT_DELETE');

            $pdo->commit();
            echo json_encode(['mensaje' => 'Entrenador eliminado correctamente']);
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
