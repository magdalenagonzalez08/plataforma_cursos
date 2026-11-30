<?php
require_once "../config/conexion.php";
require_once "../includes/sesion.php";
verificarRol(["administrador"]);

$mensaje = "";
$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    verificar_csrf();
    $id = (int)($_POST["id"] ?? 0);
    $accion = $_POST["accion"] ?? "";

    try {
        if ($accion === "crear") {
            $usuarioId = (int)($_POST["usuario_id"] ?? 0);
            $identificacion = trim($_POST["identificacion"] ?? "");
            $telefono = trim($_POST["telefono"] ?? "");
            $fechaNacimiento = ($_POST["fecha_nacimiento"] ?? "") ?: null;
            $genero = ($_POST["genero"] ?? "") ?: null;
            $generosPermitidos = [null, "femenino", "masculino", "no_binario", "otro", "no_especificado"];
            if ($usuarioId <= 0 || $identificacion === "" || !in_array($genero, $generosPermitidos, true)) {
                throw new Exception("Completa los datos del participante.");
            }

            $conexion->beginTransaction();
            $q = $conexion->prepare("SELECT id, estado FROM usuarios WHERE id = ? FOR UPDATE");
            $q->execute([$usuarioId]);
            $usuario = $q->fetch();
            if (!$usuario || $usuario["estado"] !== "activo") {
                throw new Exception("Selecciona una cuenta activa.");
            }

            $q = $conexion->prepare("SELECT 1 FROM usuario_rol ur INNER JOIN roles r ON r.id = ur.rol_id WHERE ur.usuario_id = ? AND r.nombre IN ('administrador', 'instructor') LIMIT 1");
            $q->execute([$usuarioId]);
            if ($q->fetchColumn()) {
                throw new Exception("La cuenta seleccionada pertenece a otro rol. Ajusta el rol desde la administración de usuarios.");
            }

            $q = $conexion->prepare("SELECT 1 FROM participantes WHERE usuario_id = ?");
            $q->execute([$usuarioId]);
            if ($q->fetchColumn()) throw new Exception("El usuario ya tiene un perfil de participante.");

            $q = $conexion->prepare("INSERT INTO participantes (usuario_id, identificacion, telefono, fecha_nacimiento, genero) VALUES (?, ?, ?, ?, ?)");
            $q->execute([$usuarioId, $identificacion, $telefono !== "" ? $telefono : null, $fechaNacimiento, $genero]);
            $q = $conexion->prepare("SELECT id FROM roles WHERE nombre = 'participante' LIMIT 1");
            $q->execute();
            $rolParticipante = (int)$q->fetchColumn();
            if ($rolParticipante <= 0) throw new Exception("El rol de participante no está configurado.");
            $q = $conexion->prepare("DELETE FROM usuario_rol WHERE usuario_id = ?");
            $q->execute([$usuarioId]);
            $q = $conexion->prepare("INSERT INTO usuario_rol (usuario_id, rol_id) VALUES (?, ?)");
            $q->execute([$usuarioId, $rolParticipante]);
            $conexion->commit();
            $mensaje = "Participante registrado y rol sincronizado.";
        } elseif ($accion === "editar") {
            if ($id <= 0) throw new Exception("Participante inválido.");
            $identificacion = trim($_POST["identificacion"] ?? "");
            $genero = ($_POST["genero"] ?? "") ?: null;
            $generosPermitidos = [null, "femenino", "masculino", "no_binario", "otro", "no_especificado"];
            if ($identificacion === "" || !in_array($genero, $generosPermitidos, true)) throw new Exception("Verifica los datos del participante.");
            $q = $conexion->prepare("UPDATE participantes SET identificacion = ?, telefono = ?, fecha_nacimiento = ?, genero = ? WHERE usuario_id = ?");
            $q->execute([$identificacion, trim($_POST["telefono"] ?? "") ?: null, ($_POST["fecha_nacimiento"] ?? "") ?: null, $genero, $id]);
            if ($q->rowCount() === 0) {
                $q = $conexion->prepare("SELECT 1 FROM participantes WHERE usuario_id = ?");
                $q->execute([$id]);
                if (!$q->fetchColumn()) throw new Exception("El perfil de participante no existe.");
            }
            $mensaje = "Participante actualizado.";
        } elseif ($accion === "estado") {
            if ($id <= 0) throw new Exception("Participante inválido.");
            $estado = $_POST["estado"] ?? "";
            if (!in_array($estado, ["activo", "inactivo", "bloqueado"], true)) throw new Exception("Estado inválido.");
            $conexion->beginTransaction();
            $q = $conexion->prepare("SELECT u.id FROM usuarios u INNER JOIN participantes p ON p.usuario_id = u.id WHERE u.id = ? FOR UPDATE");
            $q->execute([$id]);
            if (!$q->fetchColumn()) throw new Exception("El perfil de participante no existe.");
            $q = $conexion->prepare("SELECT COUNT(*) FROM usuario_rol ur INNER JOIN roles r ON r.id = ur.rol_id WHERE ur.usuario_id = ? AND r.nombre IN ('administrador', 'instructor')");
            $q->execute([$id]);
            if ((int)$q->fetchColumn() > 0) throw new Exception("El estado de esta cuenta debe administrarse desde el módulo de usuarios para proteger sus otros permisos.");
            $q = $conexion->prepare("UPDATE usuarios SET estado = ?, actualizado_en = NOW() WHERE id = ?");
            $q->execute([$estado, $id]);
            $conexion->commit();
            $mensaje = "Estado actualizado.";
        } else {
            throw new Exception("Operación no válida.");
        }
    } catch (PDOException $e) {
        if ($conexion->inTransaction()) $conexion->rollBack();
        error_log("Participantes: " . $e->getMessage());
        $error = $e->getCode() === "23000" ? "La identificación ya existe o el registro está relacionado con otros datos." : "No se pudo completar la operación.";
    } catch (Exception $e) {
        if ($conexion->inTransaction()) $conexion->rollBack();
        $error = $e->getMessage();
    }
}

$editar = null;
if (isset($_GET["editar"])) {
    $q = $conexion->prepare("SELECT p.*, u.nombres, u.apellidos, u.correo, u.estado FROM participantes p INNER JOIN usuarios u ON u.id = p.usuario_id WHERE p.usuario_id = ?");
    $q->execute([(int)$_GET["editar"]]);
    $editar = $q->fetch();
}
$usuarios = $conexion->query("SELECT DISTINCT u.id, u.nombres, u.apellidos, u.correo FROM usuarios u LEFT JOIN participantes p ON p.usuario_id = u.id LEFT JOIN usuario_rol ur ON ur.usuario_id = u.id LEFT JOIN roles r ON r.id = ur.rol_id WHERE p.usuario_id IS NULL AND u.estado = 'activo' AND (r.nombre IS NULL OR r.nombre = 'participante') ORDER BY u.nombres")->fetchAll();
$lista = $conexion->query("SELECT p.*, u.nombres, u.apellidos, u.correo, u.estado, (SELECT COUNT(*) FROM matriculas m WHERE m.participante_id = p.usuario_id) AS matriculas FROM participantes p INNER JOIN usuarios u ON u.id = p.usuario_id ORDER BY u.nombres")->fetchAll();
require_once __DIR__ . "/../includes/layout.php";
layout_inicio(["titulo" => "Participantes", "resumen" => "Administra perfiles, identificaciones y estado de los participantes.", "activo" => "participantes", "nota" => "participantes"]);
alertas($mensaje, $error);
?>
<div class="dos-columnas">
    <section class="panel">
        <h2 class="panel__titulo"><?php echo $editar ? "Editar participante" : "Registrar participante"; ?></h2>
        <form method="POST" class="formulario">
            <input type="hidden" name="csrf_token" value="<?php echo h(csrf_token()); ?>">
            <input type="hidden" name="accion" value="<?php echo $editar ? "editar" : "crear"; ?>">
            <input type="hidden" name="id" value="<?php echo (int)($editar["usuario_id"] ?? 0); ?>">
            <?php if (!$editar): ?>
                <div class="campo"><label>Usuario</label><select name="usuario_id" required><option value="">Seleccionar usuario</option><?php foreach ($usuarios as $u): ?><option value="<?php echo (int)$u["id"]; ?>"><?php echo h($u["nombres"] . " " . $u["apellidos"] . " | " . $u["correo"]); ?></option><?php endforeach; ?></select></div>
            <?php else: ?>
                <p class="campo__ayuda"><strong><?php echo h($editar["nombres"] . " " . $editar["apellidos"]); ?></strong> · <?php echo h($editar["correo"]); ?></p>
            <?php endif; ?>
            <div class="campo"><label>Identificación</label><input name="identificacion" required value="<?php echo h($editar["identificacion"] ?? ""); ?>"></div>
            <div class="formulario__fila"><div class="campo"><label>Teléfono</label><input name="telefono" value="<?php echo h($editar["telefono"] ?? ""); ?>"></div><div class="campo"><label>Fecha de nacimiento</label><input type="date" name="fecha_nacimiento" value="<?php echo h($editar["fecha_nacimiento"] ?? ""); ?>"></div></div>
            <div class="campo"><label>Género</label><select name="genero"><option value="">No especificado</option><?php foreach (["femenino", "masculino", "no_binario", "otro", "no_especificado"] as $genero): ?><option value="<?php echo h($genero); ?>" <?php echo ($editar["genero"] ?? "") === $genero ? "selected" : ""; ?>><?php echo h(ucfirst(str_replace("_", " ", $genero))); ?></option><?php endforeach; ?></select></div>
            <div class="formulario__acciones"><button class="boton boton--primario" type="submit">Guardar</button><?php if ($editar): ?><a class="boton boton--secundario" href="<?php echo ruta("participantes/index.php"); ?>">Cancelar</a><?php endif; ?></div>
        </form>
    </section>
    <section class="seccion">
        <div class="seccion__cabecera"><h2 class="seccion__titulo">Participantes registrados</h2><span class="contador"><?php echo count($lista); ?> en total</span></div>
        <div class="tabla-wrap"><table class="tabla"><thead><tr><th>Participante</th><th>Identificación</th><th>Matrículas</th><th>Estado</th><th>Acciones</th></tr></thead><tbody>
        <?php foreach ($lista as $participante): ?>
            <tr><td><span class="fuerte"><?php echo h($participante["nombres"] . " " . $participante["apellidos"]); ?></span><br><span class="secundario"><?php echo h($participante["correo"]); ?></span></td><td><?php echo h($participante["identificacion"]); ?></td><td><?php echo (int)$participante["matriculas"]; ?></td><td><?php echo h($participante["estado"]); ?></td><td class="acciones"><a class="boton boton--secundario boton--chico" href="?editar=<?php echo (int)$participante["usuario_id"]; ?>">Editar</a><?php if ($participante["estado"] === "activo"): ?><form method="POST" style="display:inline"><input type="hidden" name="csrf_token" value="<?php echo h(csrf_token()); ?>"><input type="hidden" name="accion" value="estado"><input type="hidden" name="id" value="<?php echo (int)$participante["usuario_id"]; ?>"><input type="hidden" name="estado" value="inactivo"><button class="boton boton--secundario boton--chico" type="submit">Desactivar</button></form><?php else: ?><form method="POST" style="display:inline"><input type="hidden" name="csrf_token" value="<?php echo h(csrf_token()); ?>"><input type="hidden" name="accion" value="estado"><input type="hidden" name="id" value="<?php echo (int)$participante["usuario_id"]; ?>"><input type="hidden" name="estado" value="activo"><button class="boton boton--secundario boton--chico" type="submit">Activar</button></form><?php endif; ?></td></tr>
        <?php endforeach; ?>
        </tbody></table><?php if (!$lista) estado_vacio("Sin participantes", "Registra o asigna una cuenta para comenzar."); ?></div>
    </section>
</div>
<?php layout_fin(); ?>
