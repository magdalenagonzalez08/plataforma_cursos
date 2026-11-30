<?php
require_once "../config/conexion.php";
require_once "../includes/sesion.php";

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    verificar_csrf();
    $correo = trim($_POST["correo"] ?? "");
    $password = $_POST["password"] ?? "";

    if (!filter_var($correo, FILTER_VALIDATE_EMAIL) || $password === "") {
        $error = "Introduce un correo y una contraseña válidos.";
    } else {

        $sql = "SELECT u.id, u.nombres, u.apellidos,
                       u.correo, u.password_hash, r.nombre AS rol
                FROM usuarios u
                INNER JOIN usuario_rol ur ON u.id = ur.usuario_id
                INNER JOIN roles r ON ur.rol_id = r.id
                WHERE u.correo = :correo
                  AND u.estado = 'activo'
                LIMIT 1";

        $consulta = $conexion->prepare($sql);
        $consulta->execute(["correo" => $correo]);

        $usuario = $consulta->fetch();

        if ($usuario && password_verify($password, $usuario["password_hash"])) {

            session_regenerate_id(true);
            unset($_SESSION["csrf_token"]);
            csrf_token();

            $_SESSION["usuario_id"] = $usuario["id"];
            $_SESSION["nombre"] = $usuario["nombres"];
            $_SESSION["rol"] = $usuario["rol"];

            header("Location: ../index.php");
            exit;

        } else {
            $error = "Correo o contraseña incorrectos.";
        }
    }
}
?>

<?php
require_once __DIR__ . "/../includes/layout.php";

layout_auth_inicio([
    "titulo" => "Iniciar sesión",
    "descripcion" => "Accede a la Plataforma de Cursos con tu correo y contraseña.",
]);
?>
            <h1 class="auth__titulo">Iniciar sesión</h1>
            <p class="auth__subtitulo">Accede con tu correo y contraseña.</p>

            <?php alertas("", $error); ?>

            <form method="POST" class="formulario">
                <input type="hidden" name="csrf_token" value="<?php echo h(csrf_token()); ?>">
                <div class="campo">
                    <label for="correo">Correo electrónico</label>
                    <input type="email" id="correo" name="correo" required autofocus autocomplete="username" value="<?php echo h($_POST["correo"] ?? ""); ?>">
                </div>

                <div class="campo">
                    <label for="password">Contraseña</label>
                    <div class="campo__control">
                        <input type="password" id="password" name="password" required autocomplete="current-password">
                        <button type="button" class="campo__accion" data-ver-clave="password" aria-pressed="false">Mostrar</button>
                    </div>
                </div>

                <button type="submit" class="boton boton--primario boton--completo">Ingresar</button>
            </form>

            <div class="auth__pie">
                <a href="<?php echo ruta("auth/recuperar.php"); ?>">¿Olvidaste tu contraseña?</a>
                <a href="<?php echo ruta("auth/registro.php"); ?>">Crear una cuenta</a>
                <a href="<?php echo ruta("cursos/catalogo.php"); ?>">Ver el catálogo</a>
            </div>
            <div class="auth__nota"><?php nota_tecnica("acceso"); ?></div>
<?php layout_auth_fin(); ?>
