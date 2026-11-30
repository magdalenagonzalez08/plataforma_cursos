<?php
require_once "../config/conexion.php";
require_once "../includes/sesion.php";
verificarRol(["administrador"]);

$mensaje = "";
$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    verificar_csrf();
    $accion = $_POST["accion"] ?? "";
    $id = (int)($_POST["id"] ?? 0);
    try {
        if ($accion === "perfil") {
            if ($id <= 0) throw new Exception("Instructor inválido.");
            $q = $conexion->prepare("UPDATE instructores SET especialidad = ?, biografia = ? WHERE usuario_id = ?");
            $q->execute([trim($_POST["especialidad"] ?? ""), trim($_POST["biografia"] ?? ""), $id]);
            $mensaje = "Perfil del instructor actualizado.";
        } elseif ($accion === "crear") {
            $usuarioId = (int)($_POST["usuario_id"] ?? 0);
            if ($usuarioId <= 0) throw new Exception("Selecciona un usuario.");
            $conexion->beginTransaction();
            $q = $conexion->prepare("SELECT id, estado FROM usuarios WHERE id = ? FOR UPDATE");
            $q->execute([$usuarioId]);
            $usuario = $q->fetch();
            if (!$usuario || $usuario["estado"] !== "activo") throw new Exception("El usuario no existe o está inactivo.");
            $q = $conexion->prepare("SELECT id FROM roles WHERE nombre = 'instructor' LIMIT 1");
            $q->execute();
            $rolInstructor = (int)$q->fetchColumn();
            if ($rolInstructor <= 0) throw new Exception("El rol de instructor no está configurado.");
            $q = $conexion->prepare("SELECT r.nombre FROM usuario_rol ur INNER JOIN roles r ON r.id = ur.rol_id WHERE ur.usuario_id = ? AND r.nombre = 'administrador' LIMIT 1 FOR UPDATE");
            $q->execute([$usuarioId]);
            if ($q->fetchColumn()) throw new Exception("No se puede convertir una cuenta administradora desde el registro de instructores.");
            $q = $conexion->prepare("INSERT INTO instructores (usuario_id, especialidad, biografia) VALUES (?, ?, ?)");
            $q->execute([$usuarioId, trim($_POST["especialidad"] ?? ""), trim($_POST["biografia"] ?? "")]);
            $q = $conexion->prepare("DELETE FROM usuario_rol WHERE usuario_id = ?");
            $q->execute([$usuarioId]);
            $q = $conexion->prepare("INSERT INTO usuario_rol (usuario_id, rol_id) VALUES (?, ?)");
            $q->execute([$usuarioId, $rolInstructor]);
            $conexion->commit();
            $mensaje = "Instructor registrado y rol sincronizado.";
        } elseif ($accion === "asignar") {
            $cursoId = (int)($_POST["curso_id"] ?? 0);
            $instructorId = (int)($_POST["instructor_id"] ?? 0);
            $responsable = isset($_POST["responsable"]) ? 1 : 0;
            if ($cursoId <= 0 || $instructorId <= 0) throw new Exception("Selecciona instructor y curso.");
            $conexion->beginTransaction();
            $q = $conexion->prepare("SELECT u.id, u.estado, EXISTS (SELECT 1 FROM usuario_rol ur INNER JOIN roles r ON r.id = ur.rol_id WHERE ur.usuario_id = u.id AND r.nombre = 'instructor') AS tiene_rol_instructor FROM usuarios u WHERE u.id = ? FOR UPDATE");
            $q->execute([$instructorId]);
            $usuario = $q->fetch();
            $q = $conexion->prepare("SELECT usuario_id FROM instructores WHERE usuario_id = ?");
            $q->execute([$instructorId]);
            if (!$usuario || $usuario["estado"] !== "activo" || (int)$usuario["tiene_rol_instructor"] !== 1 || !$q->fetchColumn()) throw new Exception("El instructor debe tener perfil, rol de instructor y una cuenta activa.");
            $q = $conexion->prepare("SELECT id FROM cursos WHERE id = ? FOR UPDATE");
            $q->execute([$cursoId]);
            if (!$q->fetchColumn()) throw new Exception("El curso no existe.");
            if ($responsable) {
                $q = $conexion->prepare("UPDATE curso_instructor SET es_responsable = 0 WHERE curso_id = ? AND es_responsable = 1");
                $q->execute([$cursoId]);
            }
            $q = $conexion->prepare("INSERT INTO curso_instructor (curso_id, instructor_id, es_responsable) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE es_responsable = VALUES(es_responsable)");
            $q->execute([$cursoId, $instructorId, $responsable]);
            $conexion->commit();
            $mensaje = $responsable ? "Instructor asignado como responsable." : "Asignación guardada correctamente.";
        } elseif ($accion === "desasignar") {
            $cursoId = (int)($_POST["curso_id"] ?? 0);
            $instructorId = (int)($_POST["instructor_id"] ?? 0);
            if ($cursoId <= 0 || $instructorId <= 0) throw new Exception("Asignación inválida.");
            $conexion->beginTransaction();
            $q = $conexion->prepare("SELECT estado FROM cursos WHERE id = ? FOR UPDATE");
            $q->execute([$cursoId]);
            $estadoCurso = $q->fetchColumn();
            if ($estadoCurso === false) throw new Exception("El curso no existe.");
            $q = $conexion->prepare("SELECT es_responsable FROM curso_instructor WHERE curso_id = ? AND instructor_id = ? FOR UPDATE");
            $q->execute([$cursoId, $instructorId]);
            $esResponsable = $q->fetchColumn();
            if ($esResponsable === false) throw new Exception("La asignación no existe.");
            if ((int)$esResponsable === 1 && $estadoCurso === "publicado") {
                $q = $conexion->prepare("SELECT COUNT(*) FROM curso_instructor ci INNER JOIN usuarios u ON u.id = ci.instructor_id WHERE ci.curso_id = ? AND ci.instructor_id <> ? AND ci.es_responsable = 1 AND u.estado = 'activo'");
                $q->execute([$cursoId, $instructorId]);
                if ((int)$q->fetchColumn() === 0) throw new Exception("No puedes quitar al responsable de un curso publicado sin asignar primero otro responsable activo.");
            }
            $q = $conexion->prepare("DELETE FROM curso_instructor WHERE curso_id = ? AND instructor_id = ?");
            $q->execute([$cursoId, $instructorId]);
            $conexion->commit();
            $mensaje = "Asignación eliminada.";
        } else {
            throw new Exception("Operación no válida.");
        }
    } catch (PDOException $e) {
        if ($conexion->inTransaction()) $conexion->rollBack();
        error_log("Instructores: " . $e->getMessage());
        $error = $e->getCode() === "23000" ? "El usuario ya tiene perfil o la asignación incumple una restricción." : "No se pudo completar la operación.";
    } catch (Exception $e) {
        if ($conexion->inTransaction()) $conexion->rollBack();
        $error = $e->getMessage();
    }
}

$editar = null;
if (isset($_GET["editar"])) {
    $q = $conexion->prepare("SELECT i.*, u.nombres, u.apellidos, u.correo FROM instructores i INNER JOIN usuarios u ON u.id = i.usuario_id WHERE i.usuario_id = ?");
    $q->execute([(int)$_GET["editar"]]);
    $editar = $q->fetch();
}
$usuarios = $conexion->query("SELECT DISTINCT u.id, u.nombres, u.apellidos, u.correo FROM usuarios u LEFT JOIN instructores i ON i.usuario_id = u.id LEFT JOIN usuario_rol ur ON ur.usuario_id = u.id LEFT JOIN roles r ON r.id = ur.rol_id WHERE i.usuario_id IS NULL AND u.estado = 'activo' AND (r.nombre IS NULL OR r.nombre = 'participante') ORDER BY u.nombres")->fetchAll();
$instructores = $conexion->query("SELECT i.*, u.nombres, u.apellidos, u.correo, u.estado FROM instructores i INNER JOIN usuarios u ON u.id = i.usuario_id ORDER BY u.nombres")->fetchAll();
$cursos = $conexion->query("SELECT id, titulo, estado FROM cursos ORDER BY titulo")->fetchAll();
$asignaciones = $conexion->query("SELECT ci.curso_id, ci.instructor_id, ci.es_responsable, c.titulo AS curso, c.estado AS estado_curso, u.nombres, u.apellidos, u.estado AS estado_usuario FROM curso_instructor ci INNER JOIN cursos c ON c.id = ci.curso_id INNER JOIN instructores i ON i.usuario_id = ci.instructor_id INNER JOIN usuarios u ON u.id = i.usuario_id ORDER BY c.titulo, u.nombres")->fetchAll();
require_once __DIR__ . "/../includes/layout.php";
layout_inicio(["titulo" => "Instructores", "resumen" => "Gestiona perfiles y asignaciones de instructores.", "activo" => "instructores", "nota" => "instructores"]);
alertas($mensaje, $error);
?>
<div class="dos-columnas"><section class="panel"><h2 class="panel__titulo"><?php echo $editar ? "Editar instructor" : "Registrar instructor"; ?></h2><form method="POST" class="formulario"><input type="hidden" name="csrf_token" value="<?php echo h(csrf_token()); ?>"><input type="hidden" name="accion" value="<?php echo $editar ? "perfil" : "crear"; ?>"><input type="hidden" name="id" value="<?php echo (int)($editar["usuario_id"] ?? 0); ?>"><?php if (!$editar): ?><div class="campo"><label>Usuario</label><select name="usuario_id" required><option value="">Seleccionar usuario</option><?php foreach ($usuarios as $u): ?><option value="<?php echo (int)$u["id"]; ?>"><?php echo h($u["nombres"] . " " . $u["apellidos"] . " | " . $u["correo"]); ?></option><?php endforeach; ?></select></div><?php else: ?><p class="campo__ayuda"><strong><?php echo h($editar["nombres"] . " " . $editar["apellidos"]); ?></strong> · <?php echo h($editar["correo"]); ?></p><?php endif; ?><div class="campo"><label>Especialidad</label><input name="especialidad" value="<?php echo h($editar["especialidad"] ?? ""); ?>"></div><div class="campo"><label>Biografía</label><textarea name="biografia"><?php echo h($editar["biografia"] ?? ""); ?></textarea></div><div class="formulario__acciones"><button class="boton boton--primario" type="submit">Guardar</button><?php if ($editar): ?><a class="boton boton--secundario" href="<?php echo ruta("instructores/index.php"); ?>">Cancelar</a><?php endif; ?></div></form></section><section class="seccion"><div class="seccion__cabecera"><h2 class="seccion__titulo">Instructores</h2><span class="contador"><?php echo count($instructores); ?> en total</span></div><div class="tabla-wrap"><table class="tabla"><thead><tr><th>Instructor</th><th>Especialidad</th><th>Estado</th><th>Cursos asignados</th><th>Acción</th></tr></thead><tbody><?php foreach ($instructores as $i): ?><tr><td><span class="fuerte"><?php echo h($i["nombres"] . " " . $i["apellidos"]); ?></span><br><span class="secundario"><?php echo h($i["correo"]); ?></span></td><td><?php echo h($i["especialidad"] ?? ""); ?></td><td><?php echo h($i["estado"]); ?></td><td><?php $q = $conexion->prepare("SELECT COUNT(*) FROM curso_instructor WHERE instructor_id = ?"); $q->execute([$i["usuario_id"]]); echo (int)$q->fetchColumn(); ?></td><td><a class="boton boton--secundario boton--chico" href="?editar=<?php echo (int)$i["usuario_id"]; ?>">Editar</a></td></tr><?php endforeach; ?></tbody></table></div></section></div>
<section class="seccion"><div class="seccion__cabecera"><h2 class="seccion__titulo">Asignar instructor a curso</h2></div><form method="POST" class="formulario"><input type="hidden" name="csrf_token" value="<?php echo h(csrf_token()); ?>"><input type="hidden" name="accion" value="asignar"><div class="formulario__fila"><div class="campo"><label>Instructor activo</label><select name="instructor_id" required><?php foreach ($instructores as $i): if ($i["estado"] !== "activo") continue; ?><option value="<?php echo (int)$i["usuario_id"]; ?>"><?php echo h($i["nombres"] . " " . $i["apellidos"]); ?></option><?php endforeach; ?></select></div><div class="campo"><label>Curso</label><select name="curso_id" required><?php foreach ($cursos as $c): ?><option value="<?php echo (int)$c["id"]; ?>"><?php echo h($c["titulo"] . " · " . $c["estado"]); ?></option><?php endforeach; ?></select></div></div><label class="casilla"><input type="checkbox" name="responsable">Establecer como instructor responsable</label><button class="boton boton--primario" type="submit">Guardar asignación</button></form><div class="tabla-wrap" style="margin-top:var(--e-6)"><table class="tabla"><thead><tr><th>Curso</th><th>Instructor</th><th>Responsable</th><th>Acción</th></tr></thead><tbody><?php foreach ($asignaciones as $a): ?><tr><td><?php echo h($a["curso"]); ?></td><td><?php echo h($a["nombres"] . " " . $a["apellidos"]); ?><?php if ($a["estado_usuario"] !== "activo"): ?><span class="secundario"> · Inactivo</span><?php endif; ?></td><td><?php echo $a["es_responsable"] ? "Sí" : "No"; ?></td><td><form method="POST"><input type="hidden" name="csrf_token" value="<?php echo h(csrf_token()); ?>"><input type="hidden" name="accion" value="desasignar"><input type="hidden" name="curso_id" value="<?php echo (int)$a["curso_id"]; ?>"><input type="hidden" name="instructor_id" value="<?php echo (int)$a["instructor_id"]; ?>"><button class="boton boton--secundario boton--chico" type="submit">Quitar</button></form></td></tr><?php endforeach; ?></tbody></table></div></section>
<?php layout_fin(); ?>
