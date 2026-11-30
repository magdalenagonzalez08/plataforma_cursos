<?php
require_once "../config/conexion.php";
require_once "../includes/sesion.php";
require_once "../includes/layout.php";

$mensaje = "";
$error = "";
$enlaceLocal = "";
$esLocal = es_localhost();

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    verificar_csrf();
    $correo = strtolower(trim($_POST["correo"] ?? ""));
    if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
        $error = "Introduce un correo electrónico válido.";
    } else {
        $ahora = time();
        $_SESSION["recuperacion_intentos"] = array_values(array_filter($_SESSION["recuperacion_intentos"] ?? [], static fn($t) => ($ahora - (int)$t) < 900));
        if (count($_SESSION["recuperacion_intentos"]) >= 5) {
            $error = "Se alcanzó el límite local de solicitudes. Inténtalo más tarde.";
        } else {
            $_SESSION["recuperacion_intentos"][] = $ahora;
            try {
                $q = $conexion->prepare("SELECT id, correo FROM usuarios WHERE correo = ? AND estado = 'activo' LIMIT 1");
                $q->execute([$correo]);
                $usuario = $q->fetch();
                if ($usuario) {
                    $conexion->beginTransaction();
                    $q = $conexion->prepare("UPDATE recuperacion_contrasena SET invalidado_en = NOW() WHERE usuario_id = ? AND usado_en IS NULL AND invalidado_en IS NULL");
                    $q->execute([$usuario["id"]]);
                    $token = bin2hex(random_bytes(32));
                    $hash = hash("sha256", $token);
                    $q = $conexion->prepare("INSERT INTO recuperacion_contrasena (usuario_id, token_hash, vence_en) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 30 MINUTE))");
                    $q->execute([$usuario["id"], $hash]);
                    $conexion->commit();
                    if ($esLocal) {
                        $enlaceLocal = ruta("auth/restablecer.php") . "?token=" . rawurlencode($token);
                        $_SESSION["enlace_recuperacion_local"] = $enlaceLocal;
                    }
                }
                $mensaje = "Si el correo está registrado, se ha generado una solicitud de recuperación válida durante 30 minutos.";
            } catch (PDOException $e) {
                if ($conexion->inTransaction()) $conexion->rollBack();
                error_log("Recuperación de contraseña: " . $e->getMessage());
                $error = "No se pudo generar la solicitud de recuperación.";
            }
        }
    }
}

if ($esLocal && isset($_SESSION["enlace_recuperacion_local"])) {
    $enlaceLocal = (string)$_SESSION["enlace_recuperacion_local"];
    unset($_SESSION["enlace_recuperacion_local"]);
}
layout_auth_inicio(["titulo" => "Recuperar contraseña", "descripcion" => "Solicita un enlace para restablecer tu contraseña."]);
?>
<h1 class="auth__titulo">Recuperar contraseña</h1>
<p class="auth__subtitulo">Introduce el correo asociado a tu cuenta. En la instalación local, el enlace de prueba aparece en esta misma pantalla y no requiere SMTP.</p>
<?php alertas($mensaje, $error); ?>
<?php if ($enlaceLocal !== ""): ?><div class="alerta alerta--ok" role="status"><p class="alerta__texto">Enlace local de recuperación. Caduca en 30 minutos y solo puede utilizarse una vez.</p><p><a href="<?php echo h($enlaceLocal); ?>">Abrir enlace para restablecer la contraseña</a></p></div><?php endif; ?>
<form method="POST" class="formulario"><input type="hidden" name="csrf_token" value="<?php echo h(csrf_token()); ?>"><div class="campo"><label for="correo">Correo electrónico</label><input type="email" id="correo" name="correo" required autocomplete="email" value="<?php echo h($_POST["correo"] ?? ""); ?>"></div><button type="submit" class="boton boton--primario boton--completo">Generar enlace de recuperación</button></form>
<div class="auth__pie"><a href="<?php echo ruta("auth/login.php"); ?>">Volver a iniciar sesión</a></div>
<?php layout_auth_fin(); ?>
