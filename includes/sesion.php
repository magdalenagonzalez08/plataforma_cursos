<?php

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');

    $https = !empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off';
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $https,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);

    session_start();
}

function ruta_login_sesion()
{
    if (function_exists('ruta')) {
        return ruta('auth/login.php');
    }

    $directorioProyecto = realpath(__DIR__ . '/..');
    $directorioPublico = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
    $prefijo = '';
    if ($directorioProyecto && $directorioPublico) {
        $prefijo = str_replace('\\', '/', substr($directorioProyecto, strlen($directorioPublico)));
    }

    $destino = '/' . trim($prefijo, '/') . '/auth/login.php';
    return preg_replace('#^//#', '/', $destino);
}

function verificarSesion()
{
    global $conexion;

    if (empty($_SESSION['usuario_id'])) {
        header('Location: ' . ruta_login_sesion());
        exit;
    }

    if (isset($conexion) && $conexion instanceof PDO) {
        try {
            $consulta = $conexion->prepare(
                'SELECT u.estado, u.nombres, r.nombre AS rol
                 FROM usuarios u
                 INNER JOIN usuario_rol ur ON ur.usuario_id = u.id
                 INNER JOIN roles r ON r.id = ur.rol_id
                 WHERE u.id = ?
                 ORDER BY ur.rol_id'
            );
            $consulta->execute([(int)$_SESSION['usuario_id']]);
            $rolesActuales = $consulta->fetchAll();
        } catch (PDOException $e) {
            error_log('Validación de sesión: ' . $e->getMessage());
            http_response_code(503);
            exit('No fue posible validar la sesión. Inténtalo nuevamente.');
        }

        if (count($rolesActuales) !== 1 || $rolesActuales[0]['estado'] !== 'activo') {
            $_SESSION = [];
            if (ini_get('session.use_cookies')) {
                $parametros = session_get_cookie_params();
                setcookie(session_name(), '', time() - 42000, $parametros['path'], $parametros['domain'], $parametros['secure'], $parametros['httponly']);
            }
            session_destroy();
            header('Location: ' . ruta_login_sesion());
            exit;
        }

        $rolActual = (string)$rolesActuales[0]['rol'];
        if (($_SESSION['rol'] ?? '') !== $rolActual) {
            session_regenerate_id(true);
            unset($_SESSION['csrf_token']);
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            $_SESSION['rol'] = $rolActual;
        }
        $_SESSION['nombre'] = (string)$rolesActuales[0]['nombres'];
    }
}
function csrf_token()
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function verificar_csrf()
{
    $token = $_POST['csrf_token'] ?? '';

    if (!is_string($token) || $token === '' || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
        http_response_code(419);
        exit('La sesión del formulario venció. Recarga la página e inténtalo nuevamente.');
    }
}

function verificarRol($rolesPermitidos)
{
    verificarSesion();

    if (!in_array($_SESSION['rol'] ?? '', $rolesPermitidos, true)) {
        http_response_code(403);
        require_once __DIR__ . '/layout.php';
        pagina_error(403, 'Acceso restringido', 'No tienes permiso para acceder a esta sección.');
        exit;
    }
}

function es_localhost()
{
    $host = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
    $host = preg_replace('/:\\d+$/', '', $host);
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');

    return in_array($host, ['localhost', '127.0.0.1', '::1'], true)
        && in_array($ip, ['127.0.0.1', '::1'], true);
}

function instructor_puede_curso(PDO $conexion, $cursoId)
{
    if (($_SESSION['rol'] ?? '') === 'administrador') {
        return true;
    }

    if (($_SESSION['rol'] ?? '') !== 'instructor' || (int)$cursoId <= 0) {
        return false;
    }

    $consulta = $conexion->prepare(
        'SELECT 1 FROM curso_instructor WHERE curso_id = ? AND instructor_id = ? LIMIT 1'
    );
    $consulta->execute([(int)$cursoId, (int)$_SESSION['usuario_id']]);

    return (bool)$consulta->fetchColumn();
}

function exigir_permiso_curso(PDO $conexion, $cursoId)
{
    if (!instructor_puede_curso($conexion, $cursoId)) {
        http_response_code(403);
        exit('No tienes autorización para administrar este curso.');
    }
}

function curso_de_modulo(PDO $conexion, $moduloId)
{
    $consulta = $conexion->prepare('SELECT curso_id FROM modulos WHERE id = ? LIMIT 1');
    $consulta->execute([(int)$moduloId]);
    $valor = $consulta->fetchColumn();

    return $valor === false ? 0 : (int)$valor;
}

function curso_de_leccion(PDO $conexion, $leccionId)
{
    $consulta = $conexion->prepare('SELECT curso_id FROM lecciones WHERE id = ? LIMIT 1');
    $consulta->execute([(int)$leccionId]);
    $valor = $consulta->fetchColumn();

    return $valor === false ? 0 : (int)$valor;
}

if (($_SERVER["REQUEST_METHOD"] ?? "GET") === "POST") {
    verificar_csrf();
}
