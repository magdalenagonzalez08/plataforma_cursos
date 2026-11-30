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
    $cursoId = (int)($_POST["curso_id"] ?? 0);
    try {
        if ($accion === "eliminar") {
            $cursoAnterior = curso_de_modulo($conexion, $id);
            if (!$cursoAnterior) throw new Exception("El módulo no existe.");
            exigir_permiso_curso($conexion, $cursoAnterior);
            $q = $conexion->prepare("DELETE FROM modulos WHERE id = ? AND curso_id = ?");
            $q->execute([$id, $cursoAnterior]);
            $mensaje = "Módulo eliminado correctamente.";
        } else {
            $titulo = trim($_POST["titulo"] ?? "");
            $descripcion = trim($_POST["descripcion"] ?? "");
            $orden = (int)($_POST["orden"] ?? 1);
            if ($cursoId <= 0 || $titulo === "" || $orden < 1) throw new Exception("Completa correctamente los datos del módulo.");
            exigir_permiso_curso($conexion, $cursoId);
            if ($accion === "editar") {
                $cursoAnterior = curso_de_modulo($conexion, $id);
                if (!$cursoAnterior) throw new Exception("El módulo no existe.");
                exigir_permiso_curso($conexion, $cursoAnterior);
                $q = $conexion->prepare("UPDATE modulos SET curso_id = ?, titulo = ?, descripcion = ?, orden = ?, actualizado_en = NOW() WHERE id = ?");
                $q->execute([$cursoId, $titulo, $descripcion, $orden, $id]);
                $mensaje = "Módulo actualizado correctamente.";
            } elseif ($accion === "crear") {
                $q = $conexion->prepare("INSERT INTO modulos (curso_id, titulo, descripcion, orden) VALUES (?, ?, ?, ?)");
                $q->execute([$cursoId, $titulo, $descripcion, $orden]);
                $mensaje = "Módulo registrado correctamente.";
            } else {
                throw new Exception("Operación no válida.");
            }
        }
    } catch (PDOException $e) {
        error_log("Módulos: " . $e->getMessage());
        $error = $e->getCode() === "23000" ? "No se puede eliminar: hay lecciones o registros relacionados, o el orden ya está ocupado." : "No se pudo completar la operación.";
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

$editar = null;
if (isset($_GET["editar"])) {
    $q = $conexion->prepare("SELECT * FROM modulos WHERE id = ?");
    $q->execute([(int)$_GET["editar"]]);
    $editar = $q->fetch();
    if ($editar) exigir_permiso_curso($conexion, (int)$editar["curso_id"]);
}

if ($esAdmin) {
    $cursos = $conexion->query("SELECT id, titulo FROM cursos ORDER BY titulo")->fetchAll();
    $modulos = $conexion->query("SELECT m.id, m.curso_id, m.titulo, m.descripcion, m.orden, c.titulo AS curso FROM modulos m INNER JOIN cursos c ON c.id = m.curso_id ORDER BY c.titulo, m.orden")->fetchAll();
} else {
    $q = $conexion->prepare("SELECT c.id, c.titulo FROM cursos c INNER JOIN curso_instructor ci ON ci.curso_id = c.id WHERE ci.instructor_id = ? ORDER BY c.titulo");
    $q->execute([(int)$_SESSION["usuario_id"]]);
    $cursos = $q->fetchAll();
    $q = $conexion->prepare("SELECT m.id, m.curso_id, m.titulo, m.descripcion, m.orden, c.titulo AS curso FROM modulos m INNER JOIN cursos c ON c.id = m.curso_id INNER JOIN curso_instructor ci ON ci.curso_id = c.id WHERE ci.instructor_id = ? ORDER BY c.titulo, m.orden");
    $q->execute([(int)$_SESSION["usuario_id"]]);
    $modulos = $q->fetchAll();
}
require_once __DIR__ . "/../includes/layout.php";
layout_inicio(["titulo" => "Módulos", "resumen" => "Divide cada curso en secciones ordenadas.", "activo" => "modulos", "nota" => "modulos"]);
alertas($mensaje, $error);
?>
<div class="dos-columnas"><section class="panel"><h2 class="panel__titulo"><?php echo $editar ? "Editar módulo" : "Crear módulo"; ?></h2><form method="POST" class="formulario"><input type="hidden" name="csrf_token" value="<?php echo h(csrf_token()); ?>"><input type="hidden" name="accion" value="<?php echo $editar ? "editar" : "crear"; ?>"><input type="hidden" name="id" value="<?php echo (int)($editar["id"] ?? 0); ?>"><div class="campo"><label>Curso</label><select name="curso_id" required><option value="">Seleccionar curso</option><?php foreach ($cursos as $c): ?><option value="<?php echo (int)$c["id"]; ?>" <?php echo ((int)($editar["curso_id"] ?? 0) === (int)$c["id"]) ? "selected" : ""; ?>><?php echo h($c["titulo"]); ?></option><?php endforeach; ?></select></div><div class="campo"><label>Título</label><input name="titulo" required value="<?php echo h($editar["titulo"] ?? ""); ?>"></div><div class="campo"><label>Descripción</label><textarea name="descripcion"><?php echo h($editar["descripcion"] ?? ""); ?></textarea></div><div class="campo"><label>Orden</label><input type="number" name="orden" min="1" required value="<?php echo h($editar["orden"] ?? 1); ?>"></div><div class="formulario__acciones"><button class="boton boton--primario" type="submit">Guardar</button><?php if ($editar): ?><a class="boton boton--secundario" href="<?php echo ruta("cursos/modulos.php"); ?>">Cancelar</a><?php endif; ?></div></form></section><section class="seccion"><div class="seccion__cabecera"><h2 class="seccion__titulo">Módulos registrados</h2><span class="contador"><?php echo count($modulos); ?> en total</span></div><div class="tabla-wrap"><table class="tabla"><thead><tr><th>ID</th><th>Curso</th><th>Módulo</th><th>Orden</th><th>Acciones</th></tr></thead><tbody><?php foreach ($modulos as $m): ?><tr><td><?php echo (int)$m["id"]; ?></td><td><?php echo h($m["curso"]); ?></td><td class="fuerte"><?php echo h($m["titulo"]); ?></td><td><?php echo (int)$m["orden"]; ?></td><td class="acciones"><a class="boton boton--secundario boton--chico" href="?editar=<?php echo (int)$m["id"]; ?>">Editar</a><form method="POST" style="display:inline"><input type="hidden" name="csrf_token" value="<?php echo h(csrf_token()); ?>"><input type="hidden" name="accion" value="eliminar"><input type="hidden" name="id" value="<?php echo (int)$m["id"]; ?>"><button class="boton boton--secundario boton--chico" type="submit" onclick="return confirm('¿Eliminar este módulo?')">Eliminar</button></form></td></tr><?php endforeach; ?></tbody></table></div></section></div>
<?php layout_fin(); ?>
