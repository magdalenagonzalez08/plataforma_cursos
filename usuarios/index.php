<?php
require_once "../config/conexion.php";
require_once "../includes/sesion.php";
verificarRol(["administrador"]);

$mensaje = "";
$error = "";

function asegurar_perfil_usuario(PDO $conexion, int $usuarioId, string $rol, array $datos = [])
{
    if ($rol === "participante") {
        $q = $conexion->prepare("SELECT usuario_id FROM participantes WHERE usuario_id = ?");
        $q->execute([$usuarioId]);
        if (!$q->fetchColumn()) {
            $identificacion = trim((string)($datos["identificacion"] ?? ""));
            if ($identificacion === "") $identificacion = "USR-" . $usuarioId;
            $q = $conexion->prepare("INSERT INTO participantes (usuario_id, identificacion) VALUES (?, ?)");
            $q->execute([$usuarioId, $identificacion]);
        }
    }

    if ($rol === "instructor") {
        $q = $conexion->prepare("SELECT usuario_id FROM instructores WHERE usuario_id = ?");
        $q->execute([$usuarioId]);
        if (!$q->fetchColumn()) {
            $q = $conexion->prepare("INSERT INTO instructores (usuario_id, especialidad, biografia) VALUES (?, ?, ?)");
            $q->execute([$usuarioId, trim((string)($datos["especialidad"] ?? "")), trim((string)($datos["biografia"] ?? ""))]);
        }
    }
}

function rol_id(PDO $conexion, string $rol): int
{
    $q = $conexion->prepare("SELECT id FROM roles WHERE nombre = ? LIMIT 1");
    $q->execute([$rol]);
    $id = (int)$q->fetchColumn();
    if ($id <= 0) throw new Exception("El rol solicitado no existe en la base de datos.");
    return $id;
}

function proteger_instructor_asignado(PDO $conexion, int $usuarioId, string $rolNuevo, string $estadoNuevo): void
{
    if ($rolNuevo === "instructor" && $estadoNuevo === "activo") {
        return;
    }

    $q = $conexion->prepare("SELECT COUNT(*) FROM curso_instructor WHERE instructor_id = ?");
    $q->execute([$usuarioId]);
    if ((int)$q->fetchColumn() > 0) {
        throw new Exception("Antes de cambiar el rol o desactivar la cuenta, desasigna al instructor de sus cursos y asigna otro responsable activo cuando corresponda.");
    }
}

function proteger_ultimo_admin(PDO $conexion, int $usuarioId, string $rolNuevo, string $estadoNuevo): void
{
    $q = $conexion->prepare(
        "SELECT u.id
         FROM usuarios u
         INNER JOIN usuario_rol ur ON ur.usuario_id = u.id
         INNER JOIN roles r ON r.id = ur.rol_id
         WHERE r.nombre = 'administrador' AND u.estado = 'activo'
         FOR UPDATE"
    );
    $q->execute();
    $administradoresActivos = array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN));
    $seguiraActivo = $rolNuevo === "administrador" && $estadoNuevo === "activo";
    if (in_array($usuarioId, $administradoresActivos, true) && !$seguiraActivo && count($administradoresActivos) <= 1) {
        throw new Exception("No puedes quitar o desactivar al último administrador activo.");
    }
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    verificar_csrf();
    $accion = $_POST["accion"] ?? "";
    $id = (int)($_POST["id"] ?? 0);
    try {
        if ($accion === "crear") {
            $correo = strtolower(trim($_POST["correo"] ?? ""));
            $nombres = trim($_POST["nombres"] ?? "");
            $apellidos = trim($_POST["apellidos"] ?? "");
            $password = $_POST["password"] ?? "";
            $rol = $_POST["rol"] ?? "participante";
            if (!filter_var($correo, FILTER_VALIDATE_EMAIL) || $nombres === "" || $apellidos === "" || strlen($password) < 8 || !in_array($rol, ["administrador", "participante", "instructor"], true)) throw new Exception("Verifica los datos del usuario.");
            $conexion->beginTransaction();
            $q = $conexion->prepare("INSERT INTO usuarios (correo, password_hash, nombres, apellidos, estado) VALUES (?, ?, ?, ?, 'activo')");
            $q->execute([$correo, password_hash($password, PASSWORD_DEFAULT), $nombres, $apellidos]);
            $uid = (int)$conexion->lastInsertId();
            $q = $conexion->prepare("INSERT INTO usuario_rol (usuario_id, rol_id) VALUES (?, ?)");
            $q->execute([$uid, rol_id($conexion, $rol)]);
            asegurar_perfil_usuario($conexion, $uid, $rol, $_POST);
            $conexion->commit();
            $mensaje = "Usuario creado correctamente.";
        } elseif ($accion === "editar") {
            if ($id <= 0) throw new Exception("Usuario inválido.");
            $correo = strtolower(trim($_POST["correo"] ?? ""));
            $nombres = trim($_POST["nombres"] ?? "");
            $apellidos = trim($_POST["apellidos"] ?? "");
            $estado = $_POST["estado"] ?? "activo";
            $rol = $_POST["rol"] ?? "participante";
            $password = $_POST["password"] ?? "";
            if (!filter_var($correo, FILTER_VALIDATE_EMAIL) || $nombres === "" || $apellidos === "" || !in_array($estado, ["activo", "inactivo", "bloqueado"], true) || !in_array($rol, ["administrador", "participante", "instructor"], true)) throw new Exception("Verifica los datos del usuario.");
            if ($password !== "" && strlen($password) < 8) throw new Exception("La contraseña debe tener al menos 8 caracteres.");
            $conexion->beginTransaction();
            $q = $conexion->prepare("SELECT id FROM usuarios WHERE id = ? FOR UPDATE");
            $q->execute([$id]);
            if (!$q->fetchColumn()) throw new Exception("El usuario no existe.");
            proteger_ultimo_admin($conexion, $id, $rol, $estado);
            proteger_instructor_asignado($conexion, $id, $rol, $estado);
            $q = $conexion->prepare("UPDATE usuarios SET correo = ?, nombres = ?, apellidos = ?, estado = ?, actualizado_en = NOW() WHERE id = ?");
            $q->execute([$correo, $nombres, $apellidos, $estado, $id]);
            $q = $conexion->prepare("DELETE FROM usuario_rol WHERE usuario_id = ?");
            $q->execute([$id]);
            $q = $conexion->prepare("INSERT INTO usuario_rol (usuario_id, rol_id) VALUES (?, ?)");
            $q->execute([$id, rol_id($conexion, $rol)]);
            asegurar_perfil_usuario($conexion, $id, $rol, $_POST);
            if ($password !== "") {
                $q = $conexion->prepare("UPDATE usuarios SET password_hash = ? WHERE id = ?");
                $q->execute([password_hash($password, PASSWORD_DEFAULT), $id]);
            }
            $conexion->commit();
            $mensaje = "Usuario actualizado correctamente. El perfil anterior se conserva para proteger su historial.";
        } elseif ($accion === "estado") {
            if ($id <= 0) throw new Exception("Usuario inválido.");
            if ($id === (int)$_SESSION["usuario_id"]) throw new Exception("No puedes cambiar el estado de tu propia cuenta desde esta pantalla.");
            $estado = $_POST["estado"] ?? "";
            if (!in_array($estado, ["activo", "inactivo", "bloqueado"], true)) throw new Exception("Estado inválido.");
            $conexion->beginTransaction();
            $q = $conexion->prepare("SELECT id FROM usuarios WHERE id = ? FOR UPDATE");
            $q->execute([$id]);
            if (!$q->fetchColumn()) throw new Exception("El usuario no existe.");
            $q = $conexion->prepare("SELECT
                    EXISTS (SELECT 1 FROM usuario_rol ur INNER JOIN roles r ON r.id = ur.rol_id WHERE ur.usuario_id = ? AND r.nombre = 'administrador') AS es_admin,
                    EXISTS (SELECT 1 FROM usuario_rol ur INNER JOIN roles r ON r.id = ur.rol_id WHERE ur.usuario_id = ? AND r.nombre = 'instructor') AS es_instructor
                FROM usuarios WHERE id = ?");
            $q->execute([$id, $id, $id]);
            $rolesActuales = $q->fetch();
            $rolActual = !empty($rolesActuales["es_admin"]) ? "administrador" : (!empty($rolesActuales["es_instructor"]) ? "instructor" : "participante");
            proteger_ultimo_admin($conexion, $id, $rolActual, $estado);
            proteger_instructor_asignado($conexion, $id, $rolActual, $estado);
            $q = $conexion->prepare("UPDATE usuarios SET estado = ?, actualizado_en = NOW() WHERE id = ?");
            $q->execute([$estado, $id]);
            $conexion->commit();
            $mensaje = "Estado actualizado.";
        } else {
            throw new Exception("Operación no válida.");
        }
    } catch (PDOException $e) {
        if ($conexion->inTransaction()) $conexion->rollBack();
        error_log("Usuarios: " . $e->getMessage());
        $error = $e->getCode() === "23000" ? "El correo o la identificación ya existe o incumple una restricción." : "No se pudo completar la operación.";
    } catch (Exception $e) {
        if ($conexion->inTransaction()) $conexion->rollBack();
        $error = $e->getMessage();
    }
}

$editar = null;
if (isset($_GET["editar"])) {
    $q = $conexion->prepare("SELECT u.id, u.correo, u.nombres, u.apellidos, u.estado, r.nombre AS rol FROM usuarios u LEFT JOIN usuario_rol ur ON ur.usuario_id = u.id LEFT JOIN roles r ON r.id = ur.rol_id WHERE u.id = ?");
    $q->execute([(int)$_GET["editar"]]);
    $editar = $q->fetch();
}
$usuarios = $conexion->query("SELECT u.id, u.correo, u.nombres, u.apellidos, u.estado, COALESCE(GROUP_CONCAT(r.nombre ORDER BY r.nombre SEPARATOR ', '), 'Sin rol') AS rol FROM usuarios u LEFT JOIN usuario_rol ur ON ur.usuario_id = u.id LEFT JOIN roles r ON r.id = ur.rol_id GROUP BY u.id ORDER BY u.id DESC")->fetchAll();
require_once __DIR__ . "/../includes/layout.php";
layout_inicio(["titulo" => "Usuarios", "resumen" => "Administra cuentas, estados y roles de acceso.", "activo" => "usuarios", "nota" => "usuarios"]);
alertas($mensaje, $error);
?>
<div class="dos-columnas"><section class="panel"><h2 class="panel__titulo"><?php echo $editar ? "Editar usuario" : "Crear usuario"; ?></h2><form method="POST" class="formulario"><input type="hidden" name="csrf_token" value="<?php echo h(csrf_token()); ?>"><input type="hidden" name="accion" value="<?php echo $editar ? "editar" : "crear"; ?>"><input type="hidden" name="id" value="<?php echo (int)($editar["id"] ?? 0); ?>"><div class="campo"><label>Correo</label><input type="email" name="correo" required value="<?php echo h($editar["correo"] ?? ""); ?>"></div><div class="formulario__fila"><div class="campo"><label>Nombres</label><input name="nombres" required value="<?php echo h($editar["nombres"] ?? ""); ?>"></div><div class="campo"><label>Apellidos</label><input name="apellidos" required value="<?php echo h($editar["apellidos"] ?? ""); ?>"></div></div><?php if (!$editar): ?><div class="campo"><label>Contraseña inicial</label><input type="password" name="password" minlength="8" required></div><div class="campo"><label>Rol</label><select name="rol"><option value="participante">Participante</option><option value="instructor">Instructor</option><option value="administrador">Administrador</option></select></div><div class="campo"><label>Identificación, si es participante</label><input name="identificacion" placeholder="8-000-0000"></div><div class="formulario__fila"><div class="campo"><label>Especialidad, si es instructor</label><input name="especialidad"></div><div class="campo"><label>Biografía, si es instructor</label><input name="biografia"></div></div><?php else: ?><div class="campo"><label>Nueva contraseña, opcional</label><input type="password" name="password" minlength="8"></div><div class="campo"><label>Estado</label><select name="estado"><?php foreach (["activo", "inactivo", "bloqueado"] as $e): ?><option value="<?php echo $e; ?>" <?php echo ($editar["estado"] ?? "") === $e ? "selected" : ""; ?>><?php echo ucfirst($e); ?></option><?php endforeach; ?></select></div><div class="campo"><label>Rol</label><select name="rol"><?php foreach (["participante", "instructor", "administrador"] as $r): ?><option value="<?php echo $r; ?>" <?php echo (($editar["rol"] ?? "") === $r) ? "selected" : ""; ?>><?php echo ucfirst($r); ?></option><?php endforeach; ?></select></div><div class="campo"><label>Identificación, si se crea el perfil de participante</label><input name="identificacion" placeholder="Se genera automáticamente si se deja vacío"></div><div class="formulario__fila"><div class="campo"><label>Especialidad, si se crea el perfil de instructor</label><input name="especialidad"></div><div class="campo"><label>Biografía, si se crea el perfil de instructor</label><input name="biografia"></div></div><?php endif; ?><div class="formulario__acciones"><button class="boton boton--primario" type="submit"><?php echo $editar ? "Guardar cambios" : "Crear usuario"; ?></button><?php if ($editar): ?><a class="boton boton--secundario" href="<?php echo ruta("usuarios/index.php"); ?>">Cancelar</a><?php endif; ?></div></form></section><section class="seccion"><div class="seccion__cabecera"><h2 class="seccion__titulo">Usuarios registrados</h2><span class="contador"><?php echo count($usuarios); ?> en total</span></div><div class="tabla-wrap"><table class="tabla"><thead><tr><th>ID</th><th>Usuario</th><th>Rol</th><th>Estado</th><th>Acciones</th></tr></thead><tbody><?php foreach ($usuarios as $u): ?><tr><td class="id"><?php echo (int)$u["id"]; ?></td><td><span class="fuerte"><?php echo h($u["nombres"] . " " . $u["apellidos"]); ?></span><br><span class="secundario"><?php echo h($u["correo"]); ?></span></td><td><?php echo h($u["rol"]); ?></td><td><?php echo h($u["estado"]); ?></td><td class="acciones"><a class="boton boton--secundario boton--chico" href="?editar=<?php echo (int)$u["id"]; ?>">Editar</a><?php if ((int)$u["id"] !== (int)$_SESSION["usuario_id"]): ?><form method="POST" style="display:inline"><input type="hidden" name="csrf_token" value="<?php echo h(csrf_token()); ?>"><input type="hidden" name="accion" value="estado"><input type="hidden" name="id" value="<?php echo (int)$u["id"]; ?>"><input type="hidden" name="estado" value="<?php echo $u["estado"] === "activo" ? "inactivo" : "activo"; ?>"><button class="boton boton--secundario boton--chico" type="submit"><?php echo $u["estado"] === "activo" ? "Desactivar" : "Activar"; ?></button></form><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div></section></div>
<?php layout_fin(); ?>
