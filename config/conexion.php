<?php
// Las credenciales se cargan desde config.local.php (excluido del repositorio).
// Usa config.example.php como plantilla.
$archivoConfig = __DIR__ . '/config.local.php';
if (!is_file($archivoConfig)) 
{
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'Falta el archivo config/config.local.php. Cópialo desde config/config.example.php.']);
    exit;
}
$config = require $archivoConfig;

$host    = $config['db_host'] ?? 'localhost';
$db      = $config['db_name'] ?? 'gestion_deportiva_db';
$user    = $config['db_user'] ?? '';
$pass    = $config['db_pass'] ?? '';
$charset = $config['db_charset'] ?? 'utf8mb4';

$dsn = "mysql:host=$host;dbname=$db;charset=$charset";
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try 
{
    $pdo = new PDO($dsn, $user, $pass, $options);
} 
catch (\PDOException $e) 
{
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'Error de conexión: ' . $e->getMessage()]);
    exit;
}

// Función auxiliar para registrar acciones en logs_auditoria
function registrarLog($pdo, $id_usuario, $tabla, $id_registro, $operacion) 
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    $sql = "INSERT INTO logs_auditoria (id_usuario, tabla_afectada, id_registro_afectado, operacion, ip) 
            VALUES (:id_usuario, :tabla, :id_registro, :operacion, :ip)";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':id_usuario'     => $id_usuario,
        ':tabla'          => $tabla,
        ':id_registro'    => $id_registro,
        ':operacion'      => $operacion,
        ':ip'             => $ip
    ]);
}