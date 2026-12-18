<?php
header('Content-Type: application/json; charset=utf-8');
require_once '../config/conexion.php';
require_once '../config/auth.php';

$metodo = $_SERVER['REQUEST_METHOD'];
if ($metodo !== 'GET') 
{
    http_response_code(405);
    echo json_encode(['error' => 'Método HTTP no permitido']);
    exit;
}

$usuarioSesion = requerirAutenticacion();
$usuarioActual = sincronizarSesionUsuario($pdo, (int)$usuarioSesion['id_usuario']);

if ($usuarioActual === null) 
{
    http_response_code(401);
    echo json_encode(['error' => 'Sesión inválida o usuario inactivo.']);
    exit;
}

$mesActual = (int)date('n');
$anioActual = (int)date('Y');

try 
{
    $tarjetas = [];

    if (tienePermisoModulo($usuarioActual, 'jugadores')) 
    {
        $row = $pdo->query(
            "SELECT fn_contar_jugadores_activos() AS activos,
                    fn_contar_jugadores_total() AS total"
        )->fetch();

        $activos = (int)($row['activos'] ?? 0);
        $total = (int)($row['total'] ?? 0);

        $tarjetas[] = [
            'clave'   => 'jugadores',
            'titulo'  => 'Jugadores Activos',
            'valor'   => (string)$activos,
            'detalle' => "{$total} " . ($total === 1 ? 'jugador inscrito en total' : 'jugadores inscritos en total'),
            'ruta'    => 'jugadores.html',
            'color'   => 'green',
        ];
    }

    if (tienePermisoModulo($usuarioActual, 'representantes')) 
    {
        $row = $pdo->query("SELECT fn_contar_representantes() AS total")->fetch();
        $total = (int)($row['total'] ?? 0);

        $tarjetas[] = [
            'clave'   => 'representantes',
            'titulo'  => 'Representantes',
            'valor'   => (string)$total,
            'detalle' => 'Representantes legales activos',
            'ruta'    => 'representantes.html',
            'color'   => 'blue',
        ];
    }

    if (tienePermisoModulo($usuarioActual, 'entrenadores')) 
    {
        $row = $pdo->query("SELECT fn_contar_entrenadores() AS total")->fetch();
        $total = (int)($row['total'] ?? 0);

        $tarjetas[] = [
            'clave'   => 'entrenadores',
            'titulo'  => 'Entrenadores',
            'valor'   => (string)$total,
            'detalle' => 'Personal técnico contratado',
            'ruta'    => 'entrenadores.html',
            'color'   => 'indigo',
        ];
    }

    if (tienePermisoModulo($usuarioActual, 'categorias')) 
    {
        $row = $pdo->query("SELECT fn_contar_categorias() AS total")->fetch();
        $total = (int)($row['total'] ?? 0);

        $tarjetas[] = [
            'clave'   => 'categorias',
            'titulo'  => 'Categorías',
            'valor'   => (string)$total,
            'detalle' => 'Categorías deportivas activas',
            'ruta'    => 'categorias.html',
            'color'   => 'purple',
        ];
    }

    if (tienePermisoModulo($usuarioActual, 'material_deportivo')) 
    {
        $row = $pdo->query(
            "SELECT fn_contar_material_buen_estado() AS buen_estado,
                    fn_contar_material_reemplazar() AS por_reemplazar"
        )->fetch();

        $buenEstado = (int)($row['buen_estado'] ?? 0);
        $porReemplazar = (int)($row['por_reemplazar'] ?? 0);

        $tarjetas[] = [
            'clave'   => 'material_deportivo',
            'titulo'  => 'Material Deportivo',
            'valor'   => (string)$buenEstado,
            'detalle' => "En buen estado · {$porReemplazar} por reemplazar",
            'ruta'    => 'material_deportivo.html',
            'color'   => $porReemplazar > 0 ? 'amber' : 'green',
        ];
    }

    if (tienePermisoModulo($usuarioActual, 'pagos')) 
    {
        $stmtPagosMes = $pdo->prepare("SELECT fn_contar_pagos_mes(:mes, :anio) AS total_mes");
        $stmtPagosMes->execute([
            ':mes'  => $mesActual,
            ':anio' => $anioActual,
        ]);
        $rowPagosMes = $stmtPagosMes->fetch();
        $totalPagosMes = (int)($rowPagosMes['total_mes'] ?? 0);

        $stmtMonedas = $pdo->prepare(
            "SELECT codigo, simbolo,
                    fn_total_recaudado_mes_moneda(:mes, :anio, id_moneda) AS total_recaudado
             FROM monedas
             WHERE borrado_en IS NULL
             ORDER BY codigo ASC"
        );
        $stmtMonedas->execute([
            ':mes'  => $mesActual,
            ':anio' => $anioActual,
        ]);
        $recaudadoPorMoneda = $stmtMonedas->fetchAll();

        $detallesMoneda = [];
        foreach ($recaudadoPorMoneda as $mon) 
        {
            $monto = (float)($mon['total_recaudado'] ?? 0);
            $simbolo = trim((string)($mon['simbolo'] ?? ''));
            $codigo = trim((string)($mon['codigo'] ?? ''));
            $detallesMoneda[] = "{$codigo}: {$simbolo} " . number_format($monto, 2, ',', '.');
        }

        $tarjetas[] = [
            'clave'   => 'pagos',
            'titulo'  => 'Pagos del Mes',
            'valor'   => (string)$totalPagosMes,
            'detalle' => !empty($detallesMoneda) ? implode(' · ', $detallesMoneda) : 'Sin monedas configuradas',
            'ruta'    => 'pagos.html',
            'color'   => 'blue',
        ];
    }

    if (tienePermisoModulo($usuarioActual, 'usuarios')) 
    {
        $row = $pdo->query("SELECT fn_contar_usuarios() AS total")->fetch();
        $total = (int)($row['total'] ?? 0);

        $tarjetas[] = [
            'clave'   => 'usuarios',
            'titulo'  => 'Usuarios del Sistema',
            'valor'   => (string)$total,
            'detalle' => 'Cuentas activas con acceso',
            'ruta'    => 'usuarios.html',
            'color'   => 'slate',
        ];
    }

    $ultimosPagos = null;
    if (tienePermisoModulo($usuarioActual, 'pagos')) 
    {
        $ultimosPagos = $pdo->query(
            "SELECT id_pago, monto, fecha_pago, jugador_nombre, concepto_nombre, moneda_codigo, moneda_simbolo
             FROM vw_dashboard_ultimos_pagos"
        )->fetchAll();
    }

    $resumenCategorias = null;
    if (tienePermisoModulo($usuarioActual, 'categorias')) 
    {
        $resumenCategorias = $pdo->query(
            "SELECT id_categoria, nombre, edad_min, edad_max, total_jugadores
             FROM vw_dashboard_resumen_categorias"
        )->fetchAll();
    }

    echo json_encode([
        'periodo'            => [
            'mes'  => $mesActual,
            'anio' => $anioActual,
        ],
        'tarjetas'           => $tarjetas,
        'ultimos_pagos'      => $ultimosPagos,
        'resumen_categorias' => $resumenCategorias,
    ]);
} 
catch (\PDOException $e) 
{
    http_response_code(500);
    echo json_encode(['error' => 'Error de Base de Datos: ' . $e->getMessage()]);
}
