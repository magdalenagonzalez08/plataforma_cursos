<?php
require_once "../config/conexion.php";
require_once "../includes/sesion.php";
verificarRol(["administrador"]);

$mensaje = "";
$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    verificar_csrf();
    $accion = $_POST["accion"] ?? "crear";
    $id = (int)($_POST["id"] ?? 0);
    try {
        if ($accion === "eliminar") {
            if ($id <= 0) throw new Exception("Curso inválido.");
            $conexion->beginTransaction();
            $q = $conexion->prepare("SELECT id FROM cursos WHERE id = ? FOR UPDATE");
            $q->execute([$id]);
            if (!$q->fetchColumn()) throw new Exception("El curso no existe.");
            $q = $conexion->prepare("DELETE FROM cursos WHERE id = ?");
            $q->execute([$id]);
            if ($q->rowCount() !== 1) throw new Exception("El curso no pudo eliminarse.");
            $conexion->commit();
            $mensaje = "Curso eliminado correctamente.";
        } else {
            $categoriaId = (int)($_POST["categoria_id"] ?? 0);
            $titulo = trim($_POST["titulo"] ?? "");
            $descripcion = trim($_POST["descripcion"] ?? "");
            $precio = $_POST["precio"] ?? "";
            $estado = $_POST["estado"] ?? "borrador";
            if ($categoriaId <= 0 || $titulo === "" || !is_numeric($precio) || (float)$precio < 0 || !in_array($estado, ["borrador", "publicado", "archivado"], true)) {
                throw new Exception("Verifica los datos ingresados.");
            }
            $conexion->beginTransaction();
            $q = $conexion->prepare("SELECT activa FROM categorias WHERE id = ? FOR UPDATE");
            $q->execute([$categoriaId]);
            $categoriaActiva = $q->fetchColumn();
            if ($categoriaActiva === false) throw new Exception("La categoría seleccionada no existe.");
            if ($accion === "editar") {
                if ($id <= 0) throw new Exception("Curso inválido.");
                $bloqueoCurso = $conexion->prepare("SELECT id FROM cursos WHERE id = ? FOR UPDATE");
                $bloqueoCurso->execute([$id]);
                if (!$bloqueoCurso->fetchColumn()) throw new Exception("El curso no existe.");
            }
            if ($estado === "publicado") {
                if ((int)$categoriaActiva !== 1) throw new Exception("No se puede publicar un curso en una categoría inactiva.");
                $responsable = $conexion->prepare(
                    "SELECT ci.instructor_id
                     FROM curso_instructor ci
                     INNER JOIN instructores i ON i.usuario_id = ci.instructor_id
                     INNER JOIN usuarios u ON u.id = i.usuario_id
                     INNER JOIN usuario_rol ur ON ur.usuario_id = u.id
                     INNER JOIN roles r ON r.id = ur.rol_id AND r.nombre = 'instructor'
                     WHERE ci.curso_id = ? AND ci.es_responsable = 1 AND u.estado = 'activo'
                     LIMIT 1"
                );
                $responsable->execute([$id]);
                if ($accion === "editar" && !$responsable->fetchColumn()) throw new Exception("Asigna primero un instructor responsable con cuenta activa antes de publicar.");
                if ($accion === "crear") throw new Exception("Registra el curso como borrador, asígnale un instructor responsable y después publícalo.");
            }
            if ($accion === "editar") {
                if ($id <= 0) throw new Exception("Curso inválido.");
                $q = $conexion->prepare("UPDATE cursos SET categoria_id = ?, titulo = ?, descripcion = ?, precio = ?, estado = ?, actualizado_en = NOW(), archivado_en = IF(? = 'archivado', COALESCE(archivado_en, NOW()), NULL) WHERE id = ?");
                $q->execute([$categoriaId, $titulo, $descripcion, $precio, $estado, $estado, $id]);
                $conexion->commit();
                $mensaje = "Curso actualizado correctamente.";
            } elseif ($accion === "crear") {
                $q = $conexion->prepare("INSERT INTO cursos (categoria_id, titulo, descripcion, precio, moneda, estado) VALUES (?, ?, ?, ?, 'USD', ?)");
                $q->execute([$categoriaId, $titulo, $descripcion, $precio, $estado]);
                $conexion->commit();
                $mensaje = "Curso registrado correctamente.";
            } else {
                throw new Exception("Operación no válida.");
            }
        }
    } catch (PDOException $e) {
        if ($conexion->inTransaction()) $conexion->rollBack();
        error_log("Cursos: " . $e->getMessage());
        $error = $e->getCode() === "23000" ? "El curso tiene módulos, matrículas, evaluaciones u otros registros relacionados y no puede eliminarse." : "No fue posible completar la operación.";
    } catch (Exception $e) {
        if ($conexion->inTransaction()) $conexion->rollBack();
        $error = $e->getMessage();
    }
}

$editar = null;
if (isset($_GET["editar"])) {
    $q = $conexion->prepare("SELECT id, categoria_id, titulo, descripcion, precio, estado FROM cursos WHERE id = ?");
    $q->execute([(int)$_GET["editar"]]);
    $editar = $q->fetch();
}
$categorias = $conexion->query("SELECT id, nombre, activa FROM categorias ORDER BY nombre")->fetchAll();
$cursos = $conexion->query(
    "SELECT c.id, c.titulo, c.precio, c.moneda, c.estado, ca.nombre AS categoria,
            (SELECT COUNT(*) FROM curso_instructor ci INNER JOIN usuarios u ON u.id = ci.instructor_id INNER JOIN usuario_rol ur ON ur.usuario_id = u.id INNER JOIN roles r ON r.id = ur.rol_id AND r.nombre = 'instructor' WHERE ci.curso_id = c.id AND ci.es_responsable = 1 AND u.estado = 'activo') AS responsables
     FROM cursos c INNER JOIN categorias ca ON ca.id = c.categoria_id ORDER BY c.id DESC"
)->fetchAll();
require_once __DIR__ . "/../includes/layout.php";
layout_inicio(["titulo" => "Cursos", "resumen" => "Crea cursos y controla cuáles se publican en el catálogo.", "activo" => "cursos", "nota" => "cursos"]);
alertas($mensaje, $error);
?>
<div class="dos-columnas">
    <section class="panel" aria-labelledby="titulo-form">
        <h2 class="panel__titulo" id="titulo-form"><?php echo $editar ? "Editar curso" : "Registrar nuevo curso"; ?></h2>
        <?php if (!$categorias): ?><div class="alerta alerta--aviso"><p class="alerta__texto">Necesitas al menos una categoría activa. <a href="<?php echo ruta("categorias/index.php"); ?>">Crear categoría</a></p></div><?php endif; ?>
        <form method="POST" class="formulario">
            <input type="hidden" name="csrf_token" value="<?php echo h(csrf_token()); ?>"><input type="hidden" name="accion" value="<?php echo $editar ? "editar" : "crear"; ?>"><input type="hidden" name="id" value="<?php echo (int)($editar["id"] ?? 0); ?>">
            <div class="campo"><label for="titulo">Título del curso</label><input type="text" id="titulo" name="titulo" required value="<?php echo h($editar["titulo"] ?? ""); ?>"></div>
            <div class="campo"><label for="descripcion">Descripción</label><textarea id="descripcion" name="descripcion"><?php echo h($editar["descripcion"] ?? ""); ?></textarea></div>
            <div class="campo"><label for="categoria_id">Categoría</label><select id="categoria_id" name="categoria_id" required><option value="">Seleccionar categoría</option><?php foreach ($categorias as $categoria): ?><option value="<?php echo (int)$categoria["id"]; ?>" <?php echo ((int)($editar["categoria_id"] ?? 0) === (int)$categoria["id"]) ? "selected" : ""; ?> <?php echo !$categoria["activa"] && (int)($editar["categoria_id"] ?? 0) !== (int)$categoria["id"] ? "disabled" : ""; ?>><?php echo h($categoria["nombre"] . (!$categoria["activa"] ? " (inactiva)" : "")); ?></option><?php endforeach; ?></select></div>
            <div class="formulario__fila"><div class="campo"><label for="precio">Precio (USD)</label><input type="number" id="precio" name="precio" min="0" step="0.01" required value="<?php echo h($editar["precio"] ?? "0.00"); ?>"></div><div class="campo"><label for="estado">Estado</label><select id="estado" name="estado"><option value="borrador" <?php echo (($editar["estado"] ?? "borrador") === "borrador") ? "selected" : ""; ?>>Borrador</option><option value="publicado" <?php echo (($editar["estado"] ?? "") === "publicado") ? "selected" : ""; ?>>Publicado</option><option value="archivado" <?php echo (($editar["estado"] ?? "") === "archivado") ? "selected" : ""; ?>>Archivado</option></select></div></div>
            <div class="formulario__acciones"><button type="submit" class="boton boton--primario"><?php echo $editar ? "Guardar cambios" : "Guardar curso"; ?></button><?php if ($editar): ?><a class="boton boton--secundario" href="<?php echo ruta("cursos/index.php"); ?>">Cancelar</a><?php endif; ?></div>
        </form>
    </section>
    <section class="seccion" aria-labelledby="titulo-lista">
        <div class="seccion__cabecera"><h2 class="seccion__titulo" id="titulo-lista">Cursos registrados</h2><span class="contador"><?php echo count($cursos); ?> en total</span></div>
        <div class="tabla-wrap"><table class="tabla"><caption class="solo-lectores">Cursos registrados</caption><thead><tr><th class="id">ID</th><th>Curso</th><th>Categoría</th><th class="num">Precio</th><th>Estado</th><th>Acciones</th></tr></thead><tbody>
        <?php foreach ($cursos as $curso): ?><tr><td class="id"><?php echo (int)$curso["id"]; ?></td><td class="fuerte"><?php echo h($curso["titulo"]); ?></td><td class="secundario"><?php echo h($curso["categoria"]); ?></td><td class="num"><?php echo h($curso["moneda"] . " " . $curso["precio"]); ?></td><td><?php echo insignia($curso["estado"]); ?><?php if ($curso["estado"] === "publicado" && (int)$curso["responsables"] === 0): ?><span class="secundario">Sin responsable activo</span><?php endif; ?></td><td class="acciones"><a class="boton boton--secundario boton--chico" href="?editar=<?php echo (int)$curso["id"]; ?>">Editar</a><form method="POST" style="display:inline"><input type="hidden" name="csrf_token" value="<?php echo h(csrf_token()); ?>"><input type="hidden" name="accion" value="eliminar"><input type="hidden" name="id" value="<?php echo (int)$curso["id"]; ?>"><button type="submit" class="boton boton--secundario boton--chico" onclick="return confirm('¿Eliminar este curso?')">Eliminar</button></form></td></tr><?php endforeach; ?>
        </tbody></table><?php if (!$cursos) estado_vacio("Aún no hay cursos", "Completa el formulario para registrar el primero."); ?></div>
    </section>
</div>
<?php layout_fin(); ?>
