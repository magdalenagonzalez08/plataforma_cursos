<?php
require_once "../config/conexion.php";
require_once "../includes/sesion.php";
verificarRol(["administrador", "instructor"]);

$mensaje = "";
$error = "";
$editar = null;
$esAdmin = ($_SESSION["rol"] ?? "") === "administrador";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    verificar_csrf();
    $accion = $_POST["accion"] ?? "crear";
    $id = (int)($_POST["id"] ?? 0);
    $moduloId = (int)($_POST["modulo_id"] ?? 0);
    try {
        if ($accion === "eliminar") {
            $cursoAnterior = curso_de_leccion($conexion, $id);
            if (!$cursoAnterior) throw new Exception("La lección no existe.");
            exigir_permiso_curso($conexion, $cursoAnterior);
            $q = $conexion->prepare("DELETE FROM lecciones WHERE id = ? AND curso_id = ?");
            $q->execute([$id, $cursoAnterior]);
            $mensaje = "Lección eliminada correctamente.";
        } else {
            $titulo = trim($_POST["titulo"] ?? "");
            $descripcion = trim($_POST["descripcion"] ?? "");
            $tipo = $_POST["tipo"] ?? "";
            $url = trim($_POST["url_contenido"] ?? "");
            $texto = trim($_POST["contenido_texto"] ?? "");
            $duracion = (int)($_POST["duracion_segundos"] ?? 0);
            $orden = (int)($_POST["orden"] ?? 1);
            $obligatoria = isset($_POST["obligatoria"]) ? 1 : 0;
            if ($moduloId <= 0 || $titulo === "" || !in_array($tipo, ["video", "documento", "enlace", "texto"], true) || $duracion < 0 || $orden < 1) throw new Exception("Verifica los datos de la lección.");
            $cursoId = curso_de_modulo($conexion, $moduloId);
            if (!$cursoId) throw new Exception("Módulo inválido.");
            exigir_permiso_curso($conexion, $cursoId);
            if (in_array($tipo, ["video", "documento", "enlace"], true) && !filter_var($url, FILTER_VALIDATE_URL)) throw new Exception("El tipo seleccionado requiere una URL válida.");
            if ($tipo === "texto" && $texto === "") throw new Exception("Las lecciones de tipo texto deben incluir contenido.");
            if ($accion === "editar") {
                $cursoAnterior = curso_de_leccion($conexion, $id);
                if (!$cursoAnterior) throw new Exception("La lección no existe.");
                exigir_permiso_curso($conexion, $cursoAnterior);
                $q = $conexion->prepare("UPDATE lecciones SET modulo_id = ?, curso_id = ?, titulo = ?, descripcion = ?, tipo = ?, url_contenido = ?, contenido_texto = ?, duracion_segundos = ?, orden = ?, obligatoria = ?, actualizado_en = NOW() WHERE id = ?");
                $q->execute([$moduloId, $cursoId, $titulo, $descripcion, $tipo, $url !== "" ? $url : null, $texto !== "" ? $texto : null, $duracion ?: null, $orden, $obligatoria, $id]);
                $mensaje = "Lección actualizada correctamente.";
            } elseif ($accion === "crear") {
                $q = $conexion->prepare("INSERT INTO lecciones (modulo_id, curso_id, titulo, descripcion, tipo, url_contenido, contenido_texto, duracion_segundos, orden, obligatoria) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $q->execute([$moduloId, $cursoId, $titulo, $descripcion, $tipo, $url !== "" ? $url : null, $texto !== "" ? $texto : null, $duracion ?: null, $orden, $obligatoria]);
                $mensaje = "Lección registrada correctamente.";
            } else {
                throw new Exception("Operación no válida.");
            }
        }
    } catch (PDOException $e) {
        error_log("Lecciones: " . $e->getMessage());
        $error = $e->getCode() === "23000" ? "No se puede guardar: el orden está ocupado o hay registros relacionados." : "No se pudo completar la operación.";
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

if (isset($_GET["editar"])) {
    $q = $conexion->prepare("SELECT * FROM lecciones WHERE id = ?");
    $q->execute([(int)$_GET["editar"]]);
    $editar = $q->fetch();
    if ($editar) exigir_permiso_curso($conexion, (int)$editar["curso_id"]);
}

if ($esAdmin) {
    $modulos = $conexion->query("SELECT m.id, m.titulo, c.titulo AS curso, m.curso_id FROM modulos m INNER JOIN cursos c ON c.id = m.curso_id ORDER BY c.titulo, m.orden")->fetchAll();
    $lecciones = $conexion->query("SELECT l.*, m.titulo AS modulo, c.titulo AS curso FROM lecciones l INNER JOIN modulos m ON m.id = l.modulo_id INNER JOIN cursos c ON c.id = l.curso_id ORDER BY c.titulo, m.orden, l.orden")->fetchAll();
} else {
    $q = $conexion->prepare("SELECT m.id, m.titulo, c.titulo AS curso, m.curso_id FROM modulos m INNER JOIN cursos c ON c.id = m.curso_id INNER JOIN curso_instructor ci ON ci.curso_id = c.id WHERE ci.instructor_id = ? ORDER BY c.titulo, m.orden");
    $q->execute([(int)$_SESSION["usuario_id"]]);
    $modulos = $q->fetchAll();
    $q = $conexion->prepare("SELECT l.*, m.titulo AS modulo, c.titulo AS curso FROM lecciones l INNER JOIN modulos m ON m.id = l.modulo_id INNER JOIN cursos c ON c.id = l.curso_id INNER JOIN curso_instructor ci ON ci.curso_id = c.id WHERE ci.instructor_id = ? ORDER BY c.titulo, m.orden, l.orden");
    $q->execute([(int)$_SESSION["usuario_id"]]);
    $lecciones = $q->fetchAll();
}
require_once __DIR__ . "/../includes/layout.php";
layout_inicio(["titulo" => "Lecciones", "resumen" => "Administra el contenido de cada módulo.", "activo" => "lecciones", "nota" => "lecciones"]);
alertas($mensaje, $error);
?>
<div class="dos-columnas dos-columnas--ancho"><section class="panel"><h2 class="panel__titulo"><?php echo $editar ? "Editar lección" : "Registrar lección"; ?></h2><form method="POST" class="formulario"><input type="hidden" name="csrf_token" value="<?php echo h(csrf_token()); ?>"><input type="hidden" name="accion" value="<?php echo $editar ? "editar" : "crear"; ?>"><input type="hidden" name="id" value="<?php echo (int)($editar["id"] ?? 0); ?>"><div class="campo"><label>Módulo</label><select name="modulo_id" required><option value="">Seleccionar módulo</option><?php foreach ($modulos as $m): ?><option value="<?php echo (int)$m["id"]; ?>" <?php echo ((int)($editar["modulo_id"] ?? 0) === (int)$m["id"]) ? "selected" : ""; ?>><?php echo h($m["curso"] . " - " . $m["titulo"]); ?></option><?php endforeach; ?></select></div><div class="campo"><label>Título</label><input name="titulo" required value="<?php echo h($editar["titulo"] ?? ""); ?>"></div><div class="campo"><label>Descripción</label><textarea name="descripcion"><?php echo h($editar["descripcion"] ?? ""); ?></textarea></div><div class="campo"><label>Tipo</label><select name="tipo"><option value="video" <?php echo ($editar["tipo"] ?? "") === "video" ? "selected" : ""; ?>>Video</option><option value="documento" <?php echo ($editar["tipo"] ?? "") === "documento" ? "selected" : ""; ?>>Documento</option><option value="enlace" <?php echo ($editar["tipo"] ?? "") === "enlace" ? "selected" : ""; ?>>Enlace</option><option value="texto" <?php echo ($editar["tipo"] ?? "") === "texto" ? "selected" : ""; ?>>Texto</option></select></div><div class="campo"><label>URL</label><input type="url" name="url_contenido" value="<?php echo h($editar["url_contenido"] ?? ""); ?>"></div><div class="campo"><label>Contenido textual</label><textarea name="contenido_texto"><?php echo h($editar["contenido_texto"] ?? ""); ?></textarea></div><div class="formulario__fila"><div class="campo"><label>Duración, segundos</label><input type="number" name="duracion_segundos" min="0" value="<?php echo h($editar["duracion_segundos"] ?? 0); ?>"></div><div class="campo"><label>Orden</label><input type="number" name="orden" min="1" value="<?php echo h($editar["orden"] ?? 1); ?>"></div></div><label class="casilla"><input type="checkbox" name="obligatoria" <?php echo (($editar["obligatoria"] ?? 1) ? "checked" : ""); ?>>Lección obligatoria</label><div class="formulario__acciones"><button class="boton boton--primario" type="submit">Guardar</button><?php if ($editar): ?><a class="boton boton--secundario" href="<?php echo ruta("cursos/lecciones.php"); ?>">Cancelar</a><?php endif; ?></div></form></section><section class="seccion"><div class="seccion__cabecera"><h2 class="seccion__titulo">Lecciones registradas</h2><span class="contador"><?php echo count($lecciones); ?> en total</span></div><div class="tabla-wrap"><table class="tabla"><thead><tr><th>ID</th><th>Curso / módulo</th><th>Lección</th><th>Tipo</th><th>Orden</th><th>Acciones</th></tr></thead><tbody><?php foreach ($lecciones as $l): ?><tr><td><?php echo (int)$l["id"]; ?></td><td><?php echo h($l["curso"] . " / " . $l["modulo"]); ?></td><td class="fuerte"><?php echo h($l["titulo"]); ?></td><td><?php echo h($l["tipo"]); ?></td><td><?php echo (int)$l["orden"]; ?></td><td class="acciones"><a class="boton boton--secundario boton--chico" href="?editar=<?php echo (int)$l["id"]; ?>">Editar</a><form method="POST" style="display:inline"><input type="hidden" name="csrf_token" value="<?php echo h(csrf_token()); ?>"><input type="hidden" name="accion" value="eliminar"><input type="hidden" name="id" value="<?php echo (int)$l["id"]; ?>"><button class="boton boton--secundario boton--chico" type="submit" onclick="return confirm('¿Eliminar esta lección?')">Eliminar</button></form></td></tr><?php endforeach; ?></tbody></table></div></section></div>
<?php layout_fin(); ?>
