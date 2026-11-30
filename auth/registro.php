<?php
require_once "../config/conexion.php";
require_once "../includes/sesion.php";

$mensaje = "";
$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    verificar_csrf();
    $nombres = trim($_POST["nombres"] ?? "");
    $apellidos = trim($_POST["apellidos"] ?? "");
    $correo = trim($_POST["correo"] ?? "");
    $identificacion = trim($_POST["identificacion"] ?? "");
    $telefono = trim($_POST["telefono"] ?? "");
    $fecha_nacimiento = $_POST["fecha_nacimiento"] ?? "";
    $password = $_POST["password"] ?? "";

    if (
        $nombres === "" ||
        $apellidos === "" ||
        !filter_var($correo, FILTER_VALIDATE_EMAIL) ||
        $identificacion === "" ||
        $telefono === "" ||
        $fecha_nacimiento === "" ||
        strlen($password) < 8
    ) {
        $error = "Completa todos los campos. La contraseña debe tener al menos 8 caracteres.";
    } else {

        try {
            $conexion->beginTransaction();

            $consulta = $conexion->prepare(
                "SELECT id FROM usuarios WHERE correo = ?"
            );
            $consulta->execute([$correo]);

            if ($consulta->fetch()) {
                throw new Exception("El correo electrónico ya está registrado.");
            }

            $consulta = $conexion->prepare(
                "SELECT usuario_id FROM participantes WHERE identificacion = ?"
            );
            $consulta->execute([$identificacion]);

            if ($consulta->fetch()) {
                throw new Exception("La identificación ya está registrada.");
            }

            $password_hash = password_hash($password, PASSWORD_DEFAULT);

            $consulta = $conexion->prepare(
                "INSERT INTO usuarios
                (correo, password_hash, nombres, apellidos, estado)
                VALUES (?, ?, ?, ?, 'activo')"
            );

            $consulta->execute([
                $correo,
                $password_hash,
                $nombres,
                $apellidos
            ]);

            $usuario_id = $conexion->lastInsertId();

            $consulta = $conexion->prepare(
                "INSERT INTO participantes
                (usuario_id, identificacion, telefono,
                 fecha_nacimiento, genero)
                VALUES (?, ?, ?, ?, 'no_especificado')"
            );

            $consulta->execute([
                $usuario_id,
                $identificacion,
                $telefono,
                $fecha_nacimiento
            ]);

            $consulta = $conexion->prepare(
                "INSERT INTO usuario_rol (usuario_id, rol_id)
                SELECT ?, id FROM roles
                WHERE nombre = 'participante'"
            );

            $consulta->execute([$usuario_id]);

            if ($consulta->rowCount() !== 1) {
                throw new Exception("No se encontró el rol de participante.");
            }

            $conexion->commit();

            $mensaje = "Registro completado correctamente. Ya puedes iniciar sesión.";

        } catch (PDOException $e) {

            if ($conexion->inTransaction()) {
                $conexion->rollBack();
            }

            error_log("Registro: " . $e->getMessage());
            $error = "No fue posible completar el registro. Verifica los datos.";

        } catch (Exception $e) {

            if ($conexion->inTransaction()) {
                $conexion->rollBack();
            }

            $error = "No fue posible completar el registro. Verifica los datos.";
        }
    }
}
?>

<?php
require_once __DIR__ . "/../includes/layout.php";

$previo = $error !== "" ? $_POST : [];

layout_auth_inicio([
    "titulo" => "Registro de participantes",
    "descripcion" => "Crea tu cuenta de participante para matricularte en los cursos.",
    "ancho" => "ancho",
]);
?>
            <h1 class="auth__titulo">Registro de participantes</h1>

            <?php if ($mensaje !== ""): ?>
                <?php alertas($mensaje, ""); ?>
                <a class="boton boton--primario" href="<?php echo ruta("auth/login.php"); ?>">Iniciar sesión</a>
            <?php else: ?>
                <p class="auth__subtitulo">Completa los datos para crear tu cuenta.</p>

                <?php alertas("", $error); ?>

                <form method="POST" class="formulario">
                    <input type="hidden" name="csrf_token" value="<?php echo h(csrf_token()); ?>">
                    <div class="formulario__fila">
                        <div class="campo">
                            <label for="nombres">Nombres</label>
                            <input type="text" id="nombres" name="nombres" required autocomplete="given-name" value="<?php echo h($previo["nombres"] ?? ""); ?>">
                        </div>
                        <div class="campo">
                            <label for="apellidos">Apellidos</label>
                            <input type="text" id="apellidos" name="apellidos" required autocomplete="family-name" value="<?php echo h($previo["apellidos"] ?? ""); ?>">
                        </div>
                    </div>

                    <div class="campo">
                        <label for="correo">Correo electrónico</label>
                        <input type="email" id="correo" name="correo" required autocomplete="email" value="<?php echo h($previo["correo"] ?? ""); ?>">
                    </div>

                    <div class="formulario__fila">
                        <div class="campo">
                            <label for="identificacion">Identificación</label>
                            <input type="text" id="identificacion" name="identificacion" required value="<?php echo h($previo["identificacion"] ?? ""); ?>">
                        </div>
                        <div class="campo">
                            <label for="telefono">Teléfono</label>
                            <input type="text" id="telefono" name="telefono" required autocomplete="tel" value="<?php echo h($previo["telefono"] ?? ""); ?>">
                        </div>
                    </div>

                    <div class="formulario__fila">
                        <div class="campo">
                            <label for="fecha_nacimiento">Fecha de nacimiento</label>
                            <input type="date" id="fecha_nacimiento" name="fecha_nacimiento" required autocomplete="bday" value="<?php echo h($previo["fecha_nacimiento"] ?? ""); ?>">
                        </div>
                        <div class="campo">
                            <label for="password">Contraseña</label>
                            <div class="campo__control">
                                <input type="password" id="password" name="password" minlength="8" required autocomplete="new-password">
                                <button type="button" class="campo__accion" data-ver-clave="password" aria-pressed="false">Mostrar</button>
                            </div>
                            <span class="campo__ayuda">Mínimo 8 caracteres.</span>
                        </div>
                    </div>

                    <button type="submit" class="boton boton--primario boton--completo">Registrarme</button>
                </form>

                <div class="auth__pie">
                    <span>¿Ya tienes cuenta? <a href="<?php echo ruta("auth/login.php"); ?>">Iniciar sesión</a></span>
                </div>
            <?php endif; ?>
            <div class="auth__nota"><?php nota_tecnica("registro"); ?></div>
<?php layout_auth_fin(); ?>
