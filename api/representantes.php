<?php
header('Content-Type: application/json; charset=utf-8');
require_once '../config/conexion.php';
require_once '../config/auth.php';

// Valores permitidos para la nacionalidad
const NACIONALIDADES = ['V', 'E'];

// Valida nacionalidad y número de cédula. Devuelve el mensaje de error o null si es válido
function validarDocumento(array $data): ?string
{
    if (!in_array(strtoupper(trim($data['nacionalidad'] ?? '')), NACIONALIDADES, true)) 
    {
        return 'La nacionalidad debe ser V o E';
    }
    if (!preg_match('/^\d{5,10}$/', trim((string)($data['dni'] ?? '')))) 
    {
        return 'La cédula debe contener solo dígitos (entre 5 y 10)';
    }
    return null;
}

// Valida código de área (0XXX) y número (7 dígitos) de cada teléfono. Devuelve el mensaje de error o null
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

$metodo = $_SERVER['REQUEST_METHOD'];

// Proteger endpoints: GET para cualquier autenticado; escritura solo Administrador o Asistente
$usuarioSesion = requerirAutenticacion();
if (in_array($metodo, ['POST', 'PUT', 'DELETE'], true)) 
{
    $usuarioSesion = requerirRol(['Administrador', 'Asistente']);
}
$id_usuario_sesion = (int)$usuarioSesion['id_usuario'];

try 
{
    switch ($metodo) 
    {
        // Leer (Listado general o detalle único)
        case 'GET':
            if (isset($_GET['id'])) 
            {
                $id = (int)$_GET['id'];

                // Consultar datos del representante
                $stmt = $pdo->prepare("SELECT * FROM representantes WHERE id_representante = :id AND borrado_en IS NULL");
                $stmt->execute([':id' => $id]);
                $rep = $stmt->fetch();

                if (!$rep) 
                {
                    http_response_code(404);
                    echo json_encode(['error' => 'Representante no encontrado']);
                    exit;
                }

                // Consultar teléfonos asociados activos
                $stmtTel = $pdo->prepare("SELECT id_telefono_representante, codigo_area, numero, tipo, es_principal 
                                          FROM telefonos_representante 
                                          WHERE id_representante = :id AND borrado_en IS NULL");
                $stmtTel->execute([':id' => $id]);
                $rep['telefonos'] = $stmtTel->fetchAll();

                // Consultar emails asociados activos
                $stmtEml = $pdo->prepare("SELECT id_email_representante, email, tipo, es_principal 
                                          FROM emails_representante 
                                          WHERE id_representante = :id AND borrado_en IS NULL");
                $stmtEml->execute([':id' => $id]);
                $rep['emails'] = $stmtEml->fetchAll();

                echo json_encode($rep);
            }
            else 
            {
                // Listado general con teléfono (código + número) y email principal
                $sql = "SELECT r.id_representante, r.nacionalidad, r.dni, r.nombre, r.apellido, r.direccion,
                               (SELECT CONCAT(codigo_area, numero) FROM telefonos_representante WHERE id_representante = r.id_representante AND borrado_en IS NULL ORDER BY es_principal DESC LIMIT 1) AS telefono_principal,
                               (SELECT email FROM emails_representante WHERE id_representante = r.id_representante AND borrado_en IS NULL ORDER BY es_principal DESC LIMIT 1) AS email_principal
                        FROM representantes r
                        WHERE r.borrado_en IS NULL
                        ORDER BY r.id_representante DESC";
                $stmt = $pdo->query($sql);
                echo json_encode($stmt->fetchAll());
            }
            break;

        // Crear
        case 'POST':
            $data = json_decode(file_get_contents('php://input'), true);

            if (empty($data['dni']) || empty($data['nombre']) || empty($data['apellido'])) 
            {
                http_response_code(400);
                echo json_encode(['error' => 'DNI, Nombre y Apellido son obligatorios']);
                exit;
            }

            $errorValidacion = validarDocumento($data) ?? validarTelefonos((array)($data['telefonos'] ?? []));
            if ($errorValidacion !== null) 
            {
                http_response_code(400);
                echo json_encode(['error' => $errorValidacion]);
                exit;
            }

            $pdo->beginTransaction();

            // Insertar datos principales
            $stmt = $pdo->prepare("INSERT INTO representantes (nacionalidad, dni, nombre, apellido, direccion) 
                                   VALUES (:nacionalidad, :dni, :nombre, :apellido, :direccion)");
            $stmt->execute([
                ':nacionalidad' => strtoupper(trim($data['nacionalidad'])),
                ':dni'          => trim((string)$data['dni']),
                ':nombre'       => trim($data['nombre']),
                ':apellido'     => trim($data['apellido']),
                ':direccion'    => trim($data['direccion'] ?? '')
            ]);
            $id_representante = $pdo->lastInsertId();

            // Insertar teléfonos
            if (!empty($data['telefonos']) && is_array($data['telefonos'])) {
                $stmtTel = $pdo->prepare("INSERT INTO telefonos_representante (id_representante, codigo_area, numero, tipo, es_principal) 
                                          VALUES (:id_rep, :codigo_area, :numero, :tipo, :es_principal)");
                foreach ($data['telefonos'] as $tel) {
                    if (!empty($tel['numero'])) 
                    {
                        $stmtTel->execute([
                            ':id_rep'       => $id_representante,
                            ':codigo_area'  => trim($tel['codigo_area']),
                            ':numero'       => trim($tel['numero']),
                            ':tipo'         => trim($tel['tipo'] ?? 'Móvil'),
                            ':es_principal' => !empty($tel['es_principal']) ? 1 : 0
                        ]);
                    }
                }
            }

            // Insertar emails
            if (!empty($data['emails']) && is_array($data['emails'])) {
                $stmtEml = $pdo->prepare("INSERT INTO emails_representante (id_representante, email, tipo, es_principal) 
                                          VALUES (:id_rep, :email, :tipo, :es_principal)");
                foreach ($data['emails'] as $eml) {
                    if (!empty($eml['email'])) 
                    {
                        $stmtEml->execute([
                            ':id_rep'       => $id_representante,
                            ':email'        => trim($eml['email']),
                            ':tipo'         => trim($eml['tipo'] ?? 'Personal'),
                            ':es_principal' => !empty($eml['es_principal']) ? 1 : 0
                        ]);
                    }
                }
            }

            // Registrar log de auditoría
            registrarLog($pdo, $id_usuario_sesion, 'representantes', $id_representante, 'INSERT');

            $pdo->commit();
            http_response_code(201);
            echo json_encode(['mensaje' => 'Representante registrado con éxito', 'id' => $id_representante]);
            break;

        // Actualizar
        case 'PUT':
            $data = json_decode(file_get_contents('php://input'), true);
            $id = (int)($data['id_representante'] ?? 0);

            if ($id <= 0 || empty($data['dni']) || empty($data['nombre']) || empty($data['apellido'])) 
            {
                http_response_code(400);
                echo json_encode(['error' => 'Datos incompletos para actualizar']);
                exit;
            }

            $errorValidacion = validarDocumento($data) ?? validarTelefonos((array)($data['telefonos'] ?? []));
            if ($errorValidacion !== null) 
            {
                http_response_code(400);
                echo json_encode(['error' => $errorValidacion]);
                exit;
            }

            $pdo->beginTransaction();

            // Actualizar tabla padre
            $stmt = $pdo->prepare("UPDATE representantes 
                                   SET nacionalidad = :nacionalidad, dni = :dni, nombre = :nombre, apellido = :apellido, direccion = :direccion 
                                   WHERE id_representante = :id AND borrado_en IS NULL");
            $stmt->execute([
                ':nacionalidad' => strtoupper(trim($data['nacionalidad'])),
                ':dni'          => trim((string)$data['dni']),
                ':nombre'       => trim($data['nombre']),
                ':apellido'     => trim($data['apellido']),
                ':direccion'    => trim($data['direccion'] ?? ''),
                ':id'           => $id
            ]);

            // Gestión inteligente de teléfonos (solo soft delete y nuevo registro si el código o el número se modifican)
            if (isset($data['telefonos']) && is_array($data['telefonos'])) 
            {
                $stmtCurrTel = $pdo->prepare("SELECT id_telefono_representante, codigo_area, numero, tipo, es_principal 
                                              FROM telefonos_representante 
                                              WHERE id_representante = :id AND borrado_en IS NULL");
                $stmtCurrTel->execute([':id' => $id]);
                $currTelefonos = $stmtCurrTel->fetchAll();

                $activosPorId = [];
                foreach ($currTelefonos as $t) 
                {
                    $activosPorId[$t['id_telefono_representante']] = $t;
                }

                $idsMantenidos = [];

                $stmtInsertTel = $pdo->prepare("INSERT INTO telefonos_representante (id_representante, codigo_area, numero, tipo, es_principal) 
                                                VALUES (:id_rep, :codigo_area, :numero, :tipo, :es_principal)");
                $stmtSoftDeleteTel = $pdo->prepare("UPDATE telefonos_representante 
                                                    SET borrado_en = NOW() 
                                                    WHERE id_telefono_representante = :id_tel AND borrado_en IS NULL");
                $stmtUpdateTel = $pdo->prepare("UPDATE telefonos_representante 
                                                SET tipo = :tipo, es_principal = :es_principal 
                                                WHERE id_telefono_representante = :id_tel AND borrado_en IS NULL");

                foreach ($data['telefonos'] as $tel) 
                {
                    $cod = trim($tel['codigo_area'] ?? '');
                    $num = trim($tel['numero'] ?? '');
                    if ($num === '') 
                    {
                        continue;
                    }
                    $tipo = trim($tel['tipo'] ?? 'Móvil');
                    $esPrincipal = !empty($tel['es_principal']) ? 1 : 0;
                    $idTel = !empty($tel['id_telefono_representante']) ? (int)$tel['id_telefono_representante'] : null;

                    if ($idTel && isset($activosPorId[$idTel])) 
                    {
                        $actual = $activosPorId[$idTel];
                        $idsMantenidos[] = $idTel;

                        if (trim($actual['codigo_area']) !== $cod || trim($actual['numero']) !== $num) {
                            // Si el código o el número se modifican: soft delete del anterior e inserción del nuevo
                            $stmtSoftDeleteTel->execute([':id_tel' => $idTel]);
                            $stmtInsertTel->execute([
                                ':id_rep'       => $id,
                                ':codigo_area'  => $cod,
                                ':numero'       => $num,
                                ':tipo'         => $tipo,
                                ':es_principal' => $esPrincipal
                            ]);
                        } 
                        else 
                        {
                            // El número no cambió: mantener sin soft delete, actualizar tipo/principal si cambiaron
                            if (trim($actual['tipo']) !== $tipo || (int)$actual['es_principal'] !== $esPrincipal) 
                            {
                                $stmtUpdateTel->execute([
                                    ':tipo'         => $tipo,
                                    ':es_principal' => $esPrincipal,
                                    ':id_tel'       => $idTel
                                ]);
                            }
                        }
                    } 
                    else 
                    {
                        // Teléfono sin ID: buscar coincidencia por código y número exactos entre los activos no emparejados
                        $encontradoId = null;
                        foreach ($activosPorId as $actId => $actVal) 
                        {
                            if (!in_array($actId, $idsMantenidos) && trim($actVal['codigo_area']) === $cod && trim($actVal['numero']) === $num) 
                            {
                                $encontradoId = $actId;
                                break;
                            }
                        }

                        if ($encontradoId !== null) 
                        {
                            $idsMantenidos[] = $encontradoId;
                            $actual = $activosPorId[$encontradoId];
                            if (trim($actual['tipo']) !== $tipo || (int)$actual['es_principal'] !== $esPrincipal) 
                            {
                                $stmtUpdateTel->execute([
                                    ':tipo'         => $tipo,
                                    ':es_principal' => $esPrincipal,
                                    ':id_tel'       => $encontradoId
                                ]);
                            }
                        } 
                        else 
                        {
                            // Registro nuevo
                            $stmtInsertTel->execute([
                                ':id_rep'       => $id,
                                ':codigo_area'  => $cod,
                                ':numero'       => $num,
                                ':tipo'         => $tipo,
                                ':es_principal' => $esPrincipal
                            ]);
                        }
                    }
                }

                // Soft delete a los teléfonos eliminados en el formulario
                foreach ($activosPorId as $actId => $actVal) 
                {
                    if (!in_array($actId, $idsMantenidos)) 
                    {
                        $stmtSoftDeleteTel->execute([':id_tel' => $actId]);
                    }
                }
            }

            // Gestión inteligente de emails (solo soft delete y nuevo registro si el correo se modifica)
            if (isset($data['emails']) && is_array($data['emails'])) 
            {
                $stmtCurrEml = $pdo->prepare("SELECT id_email_representante, email, tipo, es_principal 
                                              FROM emails_representante 
                                              WHERE id_representante = :id AND borrado_en IS NULL");
                $stmtCurrEml->execute([':id' => $id]);
                $currEmails = $stmtCurrEml->fetchAll();

                $activosPorIdEml = [];
                foreach ($currEmails as $e) 
                {
                    $activosPorIdEml[$e['id_email_representante']] = $e;
                }

                $idsMantenidosEml = [];

                $stmtInsertEml = $pdo->prepare("INSERT INTO emails_representante (id_representante, email, tipo, es_principal) 
                                                VALUES (:id_rep, :email, :tipo, :es_principal)");
                $stmtSoftDeleteEml = $pdo->prepare("UPDATE emails_representante 
                                                    SET borrado_en = NOW() 
                                                    WHERE id_email_representante = :id_eml AND borrado_en IS NULL");
                $stmtUpdateEml = $pdo->prepare("UPDATE emails_representante 
                                                SET tipo = :tipo, es_principal = :es_principal 
                                                WHERE id_email_representante = :id_eml AND borrado_en IS NULL");

                foreach ($data['emails'] as $eml) 
                {
                    $correo = trim($eml['email'] ?? '');
                    if ($correo === '') 
                    {
                        continue;
                    }
                    $tipo = trim($eml['tipo'] ?? 'Personal');
                    $esPrincipal = !empty($eml['es_principal']) ? 1 : 0;
                    $idEml = !empty($eml['id_email_representante']) ? (int)$eml['id_email_representante'] : null;

                    if ($idEml && isset($activosPorIdEml[$idEml])) 
                    {
                        $actual = $activosPorIdEml[$idEml];
                        $idsMantenidosEml[] = $idEml;

                        if (trim($actual['email']) !== $correo) 
                        {
                            // Si el correo se modifica: soft delete del anterior e inserción del nuevo
                            $stmtSoftDeleteEml->execute([':id_eml' => $idEml]);
                            $stmtInsertEml->execute([
                                ':id_rep'       => $id,
                                ':email'        => $correo,
                                ':tipo'         => $tipo,
                                ':es_principal' => $esPrincipal
                            ]);
                        } 
                        else 
                        {
                            // El correo no cambió: mantener sin soft delete, actualizar tipo/principal si cambiaron
                            if (trim($actual['tipo']) !== $tipo || (int)$actual['es_principal'] !== $esPrincipal) {
                                $stmtUpdateEml->execute([
                                    ':tipo'         => $tipo,
                                    ':es_principal' => $esPrincipal,
                                    ':id_eml'       => $idEml
                                ]);
                            }
                        }
                    } 
                    else 
                    {
                        // Email sin ID: buscar coincidencia por correo exacto entre los activos no emparejados
                        $encontradoId = null;
                        foreach ($activosPorIdEml as $actId => $actVal) 
                        {
                            if (!in_array($actId, $idsMantenidosEml) && trim($actVal['email']) === $correo) 
                            {
                                $encontradoId = $actId;
                                break;
                            }
                        }

                        if ($encontradoId !== null) 
                        {
                            $idsMantenidosEml[] = $encontradoId;
                            $actual = $activosPorIdEml[$encontradoId];
                            if (trim($actual['tipo']) !== $tipo || (int)$actual['es_principal'] !== $esPrincipal) 
                            {
                                $stmtUpdateEml->execute([
                                    ':tipo'         => $tipo,
                                    ':es_principal' => $esPrincipal,
                                    ':id_eml'       => $encontradoId
                                ]);
                            }
                        } 
                        else 
                        {
                            // Registro nuevo
                            $stmtInsertEml->execute([
                                ':id_rep'       => $id,
                                ':email'        => $correo,
                                ':tipo'         => $tipo,
                                ':es_principal' => $esPrincipal
                            ]);
                        }
                    }
                }

                // Soft delete a los emails eliminados en el formulario
                foreach ($activosPorIdEml as $actId => $actVal) 
                {
                    if (!in_array($actId, $idsMantenidosEml)) 
                    {
                        $stmtSoftDeleteEml->execute([':id_eml' => $actId]);
                    }
                }
            }

            // Registrar log de auditoría
            registrarLog($pdo, $id_usuario_sesion, 'representantes', $id, 'UPDATE');

            $pdo->commit();
            echo json_encode(['mensaje' => 'Representante actualizado con éxito']);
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

            $pdo->beginTransaction();

            // Soft delete en la tabla padre
            $stmt = $pdo->prepare("UPDATE representantes SET borrado_en = NOW() WHERE id_representante = :id AND borrado_en IS NULL");
            $stmt->execute([':id' => $id]);

            // Soft delete en teléfonos e emails vinculados
            $pdo->prepare("UPDATE telefonos_representante SET borrado_en = NOW() WHERE id_representante = :id AND borrado_en IS NULL")->execute([':id' => $id]);
            $pdo->prepare("UPDATE emails_representante SET borrado_en = NOW() WHERE id_representante = :id AND borrado_en IS NULL")->execute([':id' => $id]);

            // Registrar log de auditoría
            registrarLog($pdo, $id_usuario_sesion, 'representantes', $id, 'SOFT_DELETE');

            $pdo->commit();
            echo json_encode(['mensaje' => 'Representante eliminado correctamente']);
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