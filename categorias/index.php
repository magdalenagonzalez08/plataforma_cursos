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
            if ($id <= 0) throw new Exception("Categoría inválida.");
            $q = $conexion->prepare("DELETE FROM categorias WHERE id = ?");
            $q->execute([$id]);
            if ($q->rowCount() !== 1) throw new Exception("La categoría no existe.");
            $mensaje = "Categoría eliminada correctamente.";
        } elseif ($accion === "estado") {
            if ($id <= 0) throw new Exception("Categoría inválida.");
            $estado = (int)($_POST["activa"] ?? -1);
            if (!in_array($estado, [0, 1], true)) throw new Exception("Estado inválido.");
            $q = $conexion->prepare("UPDATE categorias SET activa = ? WHERE id = ?");
            $q->execute([$estado, $id]);
            $mensaje = $estado ? "Categoría activada." : "Categoría desactivada.";
        } else {
            $nombre = trim($_POST["nombre"] ?? "");
            $descripcion = trim($_POST["descripcion"] ?? "");
            if ($nombre === "") throw new Exception("El nombre de la categoría es obligatorio.");
            if ($accion === "editar") {
                if ($id <= 0) throw new Exception("Categoría inválida.");
                $q = $conexion->prepare("UPDATE categorias SET nombre = ?, descripcion = ? WHERE id = ?");
                $q->execute([$nombre, $descripcion, $id]);
                $mensaje = "Categoría actualizada correctamente.";
            } elseif ($accion === "crear") {
                $q = $conexion->prepare("INSERT INTO categorias (nombre, descripcion) VALUES (?, ?)");
                $q->execute([$nombre, $descripcion]);
                $mensaje = "Categoría registrada correctamente.";
            } else {
                throw new Exception("Operación no válida.");
            }
        }
    } catch (PDOException $e) {
        error_log("Categorías: " . $e->getMessage());
        $error = $e->getCode() === "23000"
            ? "El nombre ya está registrado o existen cursos relacionados con esta categoría."
            : "No se pudo completar la operación.";
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

$editar = null;
if (isset($_GET["editar"])) {
    $q = $conexion->prepare("SELECT id, nombre, descripcion, activa FROM categorias WHERE id = ?");
    $q->execute([(int)$_GET["editar"]]);
    $editar = $q->fetch();
}

$categorias = $conexion->query("SELECT id, nombre, descripcion, activa FROM categorias ORDER BY nombre")->fetchAll();
require_once __DIR__ . "/../includes/layout.php";
layout_inicio(["titulo" => "Categorías", "resumen" => "Agrupa los cursos por área para que sea fácil encontrarlos.", "activo" => "categorias", "nota" => "categorias"]);
alertas($mensaje, $error);
?>
<div class="dos-columnas">
    <section class="panel" aria-labelledby="titulo-form">
        <h2 class="panel__titulo" id="titulo-form"><?php echo $editar ? "Editar categoría" : "Registrar categoría"; ?></h2>
        <form method="POST" class="formulario">
            <input type="hidden" name="csrf_token" value="<?php echo h(csrf_token()); ?>">
            <input type="hidden" name="accion" value="<?php echo $editar ? "editar" : "crear"; ?>">
            <input type="hidden" name="id" value="<?php echo (int)($editar["id"] ?? 0); ?>">
            <div class="campo"><label for="nombre">Nombre</label><input type="text" id="nombre" name="nombre" required value="<?php echo h($editar["nombre"] ?? ""); ?>"></div>
            <div class="campo"><label for="descripcion">Descripción</label><textarea id="descripcion" name="descripcion"><?php echo h($editar["descripcion"] ?? ""); ?></textarea></div>
            <div class="formulario__acciones"><button type="submit" class="boton boton--primario"><?php echo $editar ? "Guardar cambios" : "Guardar categoría"; ?></button><?php if ($editar): ?><a class="boton boton--secundario" href="<?php echo ruta("categorias/index.php"); ?>">Cancelar</a><?php endif; ?></div>
        </form>
    </section>
    <section class="seccion" aria-labelledby="titulo-lista">
        <div class="seccion__cabecera"><h2 class="seccion__titulo" id="titulo-lista">Categorías registradas</h2><span class="contador"><?php echo count($categorias); ?> en total</span></div>
        <div class="tabla-wrap"><table class="tabla"><caption class="solo-lectores">Categorías registradas</caption><thead><tr><th class="id">ID</th><th>Nombre</th><th>Descripción</th><th>Estado</th><th>Acciones</th></tr></thead><tbody>
        <?php foreach ($categorias as $categoria): ?>
            <tr><td class="id"><?php echo (int)$categoria["id"]; ?></td><td class="fuerte"><?php echo h($categoria["nombre"]); ?></td><td class="secundario"><?php echo h($categoria["descripcion"] ?? ""); ?></td><td><?php echo $categoria["activa"] ? "Activa" : "Inactiva"; ?></td><td class="acciones"><a class="boton boton--secundario boton--chico" href="?editar=<?php echo (int)$categoria["id"]; ?>">Editar</a><form method="POST" style="display:inline"><input type="hidden" name="csrf_token" value="<?php echo h(csrf_token()); ?>"><input type="hidden" name="accion" value="estado"><input type="hidden" name="id" value="<?php echo (int)$categoria["id"]; ?>"><input type="hidden" name="activa" value="<?php echo $categoria["activa"] ? 0 : 1; ?>"><button class="boton boton--secundario boton--chico" type="submit"><?php echo $categoria["activa"] ? "Desactivar" : "Activar"; ?></button></form><form method="POST" style="display:inline"><input type="hidden" name="csrf_token" value="<?php echo h(csrf_token()); ?>"><input type="hidden" name="accion" value="eliminar"><input type="hidden" name="id" value="<?php echo (int)$categoria["id"]; ?>"><button class="boton boton--secundario boton--chico" type="submit" onclick="return confirm('¿Eliminar esta categoría?')">Eliminar</button></form></td></tr>
        <?php endforeach; ?>
        </tbody></table><?php if (!$categorias) estado_vacio("Aún no hay categorías", "Registra la primera para poder clasificar los cursos."); ?></div>
    </section>
</div>
<?php layout_fin(); ?>
