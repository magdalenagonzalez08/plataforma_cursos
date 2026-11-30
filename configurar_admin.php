<?php
require_once "config/conexion.php";
require_once "includes/sesion.php";
require_once "includes/layout.php";

if (!es_localhost()) {
    http_response_code(404);
    exit("Recurso no disponible.");
}

$cuentasDemo = [
    "admin@plataforma.local" => ["campo" => "password_admin", "nombre" => "Administrador"],
    "participante@plataforma.local" => ["campo" => "password_participante", "nombre" => "Participante"],
    "instructor@plataforma.local" => ["campo" => "password_instructor", "nombre" => "Instructor"]
];
$q = $conexion->prepare("SELECT correo, password_hash FROM usuarios WHERE correo IN (?, ?, ?)");
$q->execute(array_keys($cuentasDemo));
$filas = $q->fetchAll();
$pendientes = [];
foreach ($filas as $fila) {
    if ($fila["password_hash"] === "PENDIENTE_HASH_PHP") $pendientes[$fila["correo"]] = true;
}

$mensaje = "";
$error = "";
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    verificar_csrf();
    if (!$pendientes) {
        $error = "Las cuentas de demostración ya fueron inicializadas. Este procedimiento quedó deshabilitado.";
    } else {
        $claves = [];
        foreach ($cuentasDemo as $correo => $config) {
            if (!isset($pendientes[$correo])) continue;
            $clave = $_POST[$config["campo"]] ?? "";
            if (strlen($clave) < 8) $error = "Define una contraseña de al menos ocho caracteres para cada cuenta pendiente.";
            $claves[$correo] = $clave;
        }
        if ($error === "") {
            try {
                $conexion->beginTransaction();
                foreach ($claves as $correo => $clave) {
                    $q = $conexion->prepare("UPDATE usuarios SET password_hash = ?, actualizado_en = NOW() WHERE correo = ? AND password_hash = 'PENDIENTE_HASH_PHP'");
                    $q->execute([password_hash($clave, PASSWORD_DEFAULT), $correo]);
                    if ($q->rowCount() !== 1) throw new Exception("Una cuenta ya no está pendiente o fue modificada durante la inicialización.");
                }
                $conexion->commit();
                $mensaje = "Las cuentas pendientes fueron inicializadas. El procedimiento quedó deshabilitado para esas cuentas.";
                $pendientes = [];
            } catch (PDOException $e) {
                if ($conexion->inTransaction()) $conexion->rollBack();
                error_log("Inicialización de cuentas: " . $e->getMessage());
                $error = "No se pudo completar la inicialización.";
            } catch (Exception $e) {
                if ($conexion->inTransaction()) $conexion->rollBack();
                $error = $e->getMessage();
            }
        }
    }
}

layout_auth_inicio(["titulo" => "Inicialización local", "descripcion" => "Configura las contraseñas de las cuentas de demostración."]);
?>
<h1 class="auth__titulo">Inicialización de cuentas</h1>
<p class="auth__subtitulo">Este procedimiento solo funciona desde localhost y únicamente modifica cuentas de demostración que todavía conservan el valor pendiente.</p>
<?php alertas($mensaje, $error); ?>
<?php if (!$pendientes): ?><div class="alerta alerta--ok"><p class="alerta__texto">No quedan cuentas pendientes de inicialización.</p></div><?php else: ?>
<form method="POST" class="formulario"><input type="hidden" name="csrf_token" value="<?php echo h(csrf_token()); ?>">
<?php foreach ($cuentasDemo as $correo => $config): if (!isset($pendientes[$correo])) continue; ?><div class="campo"><label for="<?php echo h($config["campo"]); ?>">Contraseña de <?php echo h($config["nombre"]); ?> (<?php echo h($correo); ?>)</label><input type="password" id="<?php echo h($config["campo"]); ?>" name="<?php echo h($config["campo"]); ?>" minlength="8" autocomplete="new-password" required></div><?php endforeach; ?>
<button type="submit" class="boton boton--primario boton--completo">Inicializar cuentas pendientes</button></form><?php endif; ?>
<div class="auth__pie"><a href="<?php echo ruta("auth/login.php"); ?>">Volver al inicio de sesión</a></div>
<?php layout_auth_fin(); ?>
