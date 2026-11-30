<?php
require_once "../config/conexion.php";
require_once "../includes/sesion.php";
require_once "../includes/layout.php";

$token = trim($_GET["token"] ?? $_POST["token"] ?? "");
$mensaje = "";
$error = "";

function buscar_token_recuperacion(PDO $conexion, string $token, bool $bloquear = false)
{
    if ($token === "" || !preg_match('/^[a-f0-9]{64}$/', $token)) return false;
    $hash = hash("sha256", $token);
    $sql = "SELECT id, usuario_id FROM recuperacion_contrasena WHERE token_hash = ? AND usado_en IS NULL AND invalidado_en IS NULL AND vence_en > NOW() LIMIT 1" . ($bloquear ? " FOR UPDATE" : "");
    $q = $conexion->prepare($sql);
    $q->execute([$hash]);
    return $q->fetch();
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    verificar_csrf();
    $token = trim($_POST["token"] ?? "");
    $password = $_POST["password"] ?? "";
    $confirmacion = $_POST["password_confirmacion"] ?? "";
    if (strlen($password) < 8) {
        $error = "La contraseña debe tener al menos 8 caracteres.";
    } elseif ($password !== $confirmacion) {
        $error = "Las contraseñas no coinciden.";
    } else {
        try {
            $conexion->beginTransaction();
            $recuperacion = buscar_token_recuperacion($conexion, $token, true);
            if (!$recuperacion) throw new Exception("El enlace de recuperación no es válido, ya fue utilizado o venció.");
            $q = $conexion->prepare("UPDATE usuarios SET password_hash = ?, actualizado_en = NOW() WHERE id = ? AND estado = 'activo'");
            $q->execute([password_hash($password, PASSWORD_DEFAULT), (int)$recuperacion["usuario_id"]]);
            if ($q->rowCount() !== 1) throw new Exception("No se pudo actualizar la contraseña.");
            $q = $conexion->prepare("UPDATE recuperacion_contrasena SET usado_en = NOW() WHERE id = ? AND usado_en IS NULL AND invalidado_en IS NULL");
            $q->execute([(int)$recuperacion["id"]]);
            if ($q->rowCount() !== 1) throw new Exception("El enlace ya fue utilizado.");
            $q = $conexion->prepare("UPDATE recuperacion_contrasena SET invalidado_en = NOW() WHERE usuario_id = ? AND id <> ? AND usado_en IS NULL AND invalidado_en IS NULL");
            $q->execute([(int)$recuperacion["usuario_id"], (int)$recuperacion["id"]]);
            $conexion->commit();
            $mensaje = "Tu contraseña fue actualizada correctamente. Ya puedes iniciar sesión.";
            $token = "";
        } catch (PDOException $e) {
            if ($conexion->inTransaction()) $conexion->rollBack();
            error_log("Restablecimiento de contraseña: " . $e->getMessage());
            $error = "No se pudo restablecer la contraseña. Solicita un nuevo enlace.";
        } catch (Throwable $e) {
            if ($conexion->inTransaction()) $conexion->rollBack();
            $error = $e->getMessage();
        }
    }
}

$tokenValido = $token !== "" && buscar_token_recuperacion($conexion, $token);
layout_auth_inicio(["titulo" => "Restablecer contraseña", "descripcion" => "Crea una nueva contraseña para tu cuenta."]);
?>
<h1 class="auth__titulo">Restablecer contraseña</h1><p class="auth__subtitulo">Crea una nueva contraseña segura para continuar.</p>
<?php alertas($mensaje, $error); ?>
<?php if ($mensaje): ?><div class="auth__pie"><a class="boton boton--primario boton--chico" href="<?php echo ruta("auth/login.php"); ?>">Iniciar sesión</a></div><?php elseif (!$tokenValido): ?><div class="alerta alerta--error" role="alert"><?php echo icono("alerta", "icono alerta__icono"); ?><p class="alerta__texto">El enlace de recuperación no es válido, ya fue utilizado o venció.</p></div><div class="auth__pie"><a href="<?php echo ruta("auth/recuperar.php"); ?>">Solicitar un nuevo enlace</a></div><?php else: ?>
<form method="POST" class="formulario"><input type="hidden" name="csrf_token" value="<?php echo h(csrf_token()); ?>"><input type="hidden" name="token" value="<?php echo h($token); ?>"><div class="campo"><label for="password">Nueva contraseña</label><div class="campo__control"><input type="password" id="password" name="password" minlength="8" required autocomplete="new-password"><button type="button" class="campo__accion" data-ver-clave="password" aria-pressed="false">Mostrar</button></div><span class="campo__ayuda">Mínimo 8 caracteres.</span></div><div class="campo"><label for="password_confirmacion">Confirmar contraseña</label><div class="campo__control"><input type="password" id="password_confirmacion" name="password_confirmacion" minlength="8" required autocomplete="new-password"><button type="button" class="campo__accion" data-ver-clave="password_confirmacion" aria-pressed="false">Mostrar</button></div></div><button type="submit" class="boton boton--primario boton--completo">Guardar nueva contraseña</button></form><div class="auth__pie"><a href="<?php echo ruta("auth/login.php"); ?>">Volver a iniciar sesión</a></div><?php endif; ?>
<?php layout_auth_fin(); ?>
