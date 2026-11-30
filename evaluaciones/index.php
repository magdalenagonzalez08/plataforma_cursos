<?php
require_once "../config/conexion.php";
require_once "../includes/sesion.php";
verificarRol(["administrador", "instructor"]);

$mensaje = "";
$error = "";
$esAdmin = ($_SESSION["rol"] ?? "") === "administrador";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    verificar_csrf();
    $accion = $_POST["accion"] ?? "crear";
    $id = (int)($_POST["id"] ?? 0);
    try {
        if ($accion === "eliminar") {
            $q = $conexion->prepare("SELECT curso_id FROM evaluaciones WHERE id = ?");
            $q->execute([$id]);
            $cursoAnterior = (int)$q->fetchColumn();
            if (!$cursoAnterior) throw new Exception("La evaluación no existe.");
            exigir_permiso_curso($conexion, $cursoAnterior);
            $q = $conexion->prepare("DELETE FROM evaluaciones WHERE id = ?");
            $q->execute([$id]);
            $mensaje = "Evaluación eliminada correctamente.";
        } else {
            $cursoId = (int)($_POST["curso_id"] ?? 0);
            $titulo = trim($_POST["titulo"] ?? "");
            $descripcion = trim($_POST["descripcion"] ?? "");
            $tipo = $_POST["tipo"] ?? "practica";
            $minima = (float)($_POST["calificacion_minima"] ?? 70);
            $intentos = (int)($_POST["intentos_maximos"] ?? 1);
            $activa = isset($_POST["activa"]) ? 1 : 0;
            if ($cursoId <= 0 || $titulo === "" || !in_array($tipo, ["diagnostica", "practica", "final"], true) || $minima < 0 || $minima > 100 || $intentos < 1) throw new Exception("Verifica los datos de la evaluación.");
            exigir_permiso_curso($conexion, $cursoId);
            if ($accion === "editar") {
                $q = $conexion->prepare("SELECT curso_id FROM evaluaciones WHERE id = ?");
                $q->execute([$id]);
                $cursoAnterior = (int)$q->fetchColumn();
                if (!$cursoAnterior) throw new Exception("La evaluación no existe.");
                exigir_permiso_curso($conexion, $cursoAnterior);
                $q = $conexion->prepare("UPDATE evaluaciones SET curso_id = ?, titulo = ?, descripcion = ?, tipo = ?, calificacion_minima = ?, intentos_maximos = ?, activa = ?, actualizado_en = NOW() WHERE id = ?");
                $q->execute([$cursoId, $titulo, $descripcion, $tipo, $minima, $intentos, $activa, $id]);
                $mensaje = "Evaluación actualizada correctamente.";
            } elseif ($accion === "crear") {
                $q = $conexion->prepare("INSERT INTO evaluaciones (curso_id, titulo, descripcion, tipo, calificacion_minima, intentos_maximos, activa) VALUES (?, ?, ?, ?, ?, ?, ?)");
                $q->execute([$cursoId, $titulo, $descripcion, $tipo, $minima, $intentos, $activa]);
                $mensaje = "Evaluación creada correctamente.";
            } else {
                throw new Exception("Operación no válida.");
            }
        }
    } catch (PDOException $e) {
        error_log("Evaluaciones: " . $e->getMessage());
        $error = $e->getCode() === "23000" ? "No se puede eliminar porque la evaluación tiene preguntas, intentos o respuestas relacionadas." : "No se pudo completar la operación.";
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

$editar = null;
if (isset($_GET["editar"])) {
    $q = $conexion->prepare("SELECT * FROM evaluaciones WHERE id = ?");
    $q->execute([(int)$_GET["editar"]]);
    $editar = $q->fetch();
    if ($editar) exigir_permiso_curso($conexion, (int)$editar["curso_id"]);
}
if ($esAdmin) {
    $cursos = $conexion->query("SELECT id, titulo FROM cursos ORDER BY titulo")->fetchAll();
    $evaluaciones = $conexion->query("SELECT e.*, c.titulo AS curso FROM evaluaciones e INNER JOIN cursos c ON c.id = e.curso_id ORDER BY e.id DESC")->fetchAll();
} else {
    $q = $conexion->prepare("SELECT c.id, c.titulo FROM cursos c INNER JOIN curso_instructor ci ON ci.curso_id = c.id WHERE ci.instructor_id = ? ORDER BY c.titulo");
    $q->execute([(int)$_SESSION["usuario_id"]]);
    $cursos = $q->fetchAll();
    $q = $conexion->prepare("SELECT e.*, c.titulo AS curso FROM evaluaciones e INNER JOIN cursos c ON c.id = e.curso_id INNER JOIN curso_instructor ci ON ci.curso_id = c.id WHERE ci.instructor_id = ? ORDER BY e.id DESC");
    $q->execute([(int)$_SESSION["usuario_id"]]);
    $evaluaciones = $q->fetchAll();
}
require_once __DIR__ . "/../includes/layout.php";
layout_inicio(["titulo" => "Evaluaciones", "resumen" => "Crea y administra evaluaciones y sus reglas de calificación.", "activo" => "evaluaciones", "nota" => "evaluaciones", "acciones" => '<a class="boton boton--secundario" href="' . ruta("evaluaciones/preguntas.php") . '">Banco de preguntas</a> <a class="boton boton--secundario" href="' . ruta("evaluaciones/revisar.php") . '">Revisar respuestas</a>']);
alertas($mensaje, $error);
?>
<div class="dos-columnas"><section class="panel"><h2 class="panel__titulo"><?php echo $editar ? "Editar evaluación" : "Crear evaluación"; ?></h2><form method="POST" class="formulario"><input type="hidden" name="csrf_token" value="<?php echo h(csrf_token()); ?>"><input type="hidden" name="accion" value="<?php echo $editar ? "editar" : "crear"; ?>"><input type="hidden" name="id" value="<?php echo (int)($editar["id"] ?? 0); ?>"><div class="campo"><label>Curso</label><select name="curso_id" required><option value="">Seleccionar curso</option><?php foreach ($cursos as $c): ?><option value="<?php echo (int)$c["id"]; ?>" <?php echo ((int)($editar["curso_id"] ?? 0) === (int)$c["id"]) ? "selected" : ""; ?>><?php echo h($c["titulo"]); ?></option><?php endforeach; ?></select></div><div class="campo"><label>Título</label><input name="titulo" required value="<?php echo h($editar["titulo"] ?? ""); ?>"></div><div class="campo"><label>Descripción</label><textarea name="descripcion"><?php echo h($editar["descripcion"] ?? ""); ?></textarea></div><div class="campo"><label>Tipo</label><select name="tipo"><?php foreach (["diagnostica", "practica", "final"] as $tipo): ?><option value="<?php echo $tipo; ?>" <?php echo ($editar["tipo"] ?? "practica") === $tipo ? "selected" : ""; ?>><?php echo ucfirst($tipo); ?></option><?php endforeach; ?></select></div><div class="formulario__fila"><div class="campo"><label>Calificación mínima</label><input type="number" name="calificacion_minima" min="0" max="100" step="0.01" value="<?php echo h($editar["calificacion_minima"] ?? 70); ?>"></div><div class="campo"><label>Intentos máximos</label><input type="number" name="intentos_maximos" min="1" value="<?php echo h($editar["intentos_maximos"] ?? 1); ?>"></div></div><label class="casilla"><input type="checkbox" name="activa" <?php echo (($editar["activa"] ?? 1) ? "checked" : ""); ?>>Evaluación activa</label><div class="formulario__acciones"><button class="boton boton--primario" type="submit">Guardar</button><?php if ($editar): ?><a class="boton boton--secundario" href="<?php echo ruta("evaluaciones/index.php"); ?>">Cancelar</a><?php endif; ?></div></form></section><section class="seccion"><div class="seccion__cabecera"><h2 class="seccion__titulo">Evaluaciones registradas</h2><span class="contador"><?php echo count($evaluaciones); ?> en total</span></div><div class="tabla-wrap"><table class="tabla"><thead><tr><th>ID</th><th>Curso</th><th>Evaluación</th><th>Tipo</th><th>Nota</th><th>Intentos</th><th>Estado</th><th>Acciones</th></tr></thead><tbody><?php foreach ($evaluaciones as $e): ?><tr><td><?php echo (int)$e["id"]; ?></td><td><?php echo h($e["curso"]); ?></td><td class="fuerte"><?php echo h($e["titulo"]); ?></td><td><?php echo h($e["tipo"]); ?></td><td><?php echo h($e["calificacion_minima"]); ?></td><td><?php echo (int)$e["intentos_maximos"]; ?></td><td><?php echo $e["activa"] ? "Activa" : "Inactiva"; ?></td><td class="acciones"><a class="boton boton--secundario boton--chico" href="?editar=<?php echo (int)$e["id"]; ?>">Editar</a><a class="boton boton--secundario boton--chico" href="<?php echo ruta("evaluaciones/preguntas.php?evaluacion_id=" . (int)$e["id"]); ?>">Preguntas</a><form method="POST" style="display:inline"><input type="hidden" name="csrf_token" value="<?php echo h(csrf_token()); ?>"><input type="hidden" name="accion" value="eliminar"><input type="hidden" name="id" value="<?php echo (int)$e["id"]; ?>"><button class="boton boton--secundario boton--chico" type="submit" onclick="return confirm('¿Eliminar esta evaluación?')">Eliminar</button></form></td></tr><?php endforeach; ?></tbody></table></div></section></div>
<?php layout_fin(); ?>
