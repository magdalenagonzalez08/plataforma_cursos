<?php
require_once "../config/conexion.php";
require_once "../includes/sesion.php";

verificarRol(["administrador", "instructor"]);
$esAdmin = ($_SESSION["rol"] ?? "") === "administrador";

$mensaje = "";
$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    verificar_csrf();
    $accion = $_POST["accion"] ?? "crear";
    $preguntaId = (int)($_POST["id"] ?? 0);
    $evaluacionId = (int)($_POST["evaluacion_id"] ?? 0);
    try {
        if ($accion === "eliminar") {
            $q = $conexion->prepare("SELECT curso_id, evaluacion_id FROM preguntas WHERE id = ?");
            $q->execute([$preguntaId]);
            $existente = $q->fetch();
            if (!$existente) throw new Exception("La pregunta no existe.");
            exigir_permiso_curso($conexion, (int)$existente["curso_id"]);
            $q = $conexion->prepare("SELECT COUNT(*) FROM respuestas_intento WHERE pregunta_id = ?");
            $q->execute([$preguntaId]);
            if ((int)$q->fetchColumn() > 0) throw new Exception("No puedes eliminar una pregunta que ya tiene respuestas registradas.");
            $conexion->beginTransaction();
            $conexion->prepare("DELETE FROM opciones_pregunta WHERE pregunta_id = ?")->execute([$preguntaId]);
            $conexion->prepare("DELETE FROM preguntas WHERE id = ?")->execute([$preguntaId]);
            $conexion->commit();
            $mensaje = "Pregunta eliminada correctamente.";
        } else {
            $enunciado = trim($_POST["enunciado"] ?? "");
            $tipo = $_POST["tipo"] ?? "";
            $puntaje = (float)($_POST["puntaje"] ?? 1);
            $orden = (int)($_POST["orden"] ?? 1);
            $obligatoria = isset($_POST["obligatoria"]) ? 1 : 0;
            $tipos = ["seleccion_unica", "seleccion_multiple", "verdadero_falso", "respuesta_corta"];
            if ($evaluacionId <= 0 || $enunciado === "" || !in_array($tipo, $tipos, true) || $puntaje <= 0 || $orden < 1) throw new Exception("Completa correctamente los datos de la pregunta.");
            $q = $conexion->prepare("SELECT curso_id FROM evaluaciones WHERE id = ?");
            $q->execute([$evaluacionId]);
            $cursoId = (int)$q->fetchColumn();
            if (!$cursoId) throw new Exception("La evaluación seleccionada no existe.");
            exigir_permiso_curso($conexion, $cursoId);
            $opciones = $_POST["opciones"] ?? [];
            $correctas = array_map("strval", $_POST["correctas"] ?? []);
            $validas = [];
            foreach ($opciones as $indice => $textoOpcion) {
                $textoOpcion = trim((string)$textoOpcion);
                if ($textoOpcion !== "") $validas[$indice] = $textoOpcion;
            }
            if ($tipo !== "respuesta_corta") {
                if (count($validas) < 2) throw new Exception("Registra al menos dos opciones.");
                if (count($correctas) < 1) throw new Exception("Debes marcar al menos una respuesta correcta.");
                foreach ($correctas as $indice) if (!isset($validas[$indice])) throw new Exception("Selecciona una respuesta correcta válida.");
                if ($tipo !== "seleccion_multiple" && count($correctas) !== 1) throw new Exception("Este tipo de pregunta requiere una sola respuesta correcta.");
            }
            if ($accion === "editar") {
                $q = $conexion->prepare("SELECT curso_id FROM preguntas WHERE id = ?");
                $q->execute([$preguntaId]);
                $cursoAnterior = (int)$q->fetchColumn();
                if (!$cursoAnterior) throw new Exception("La pregunta no existe.");
                exigir_permiso_curso($conexion, $cursoAnterior);
                $q = $conexion->prepare("SELECT COUNT(*) FROM respuestas_intento WHERE pregunta_id = ?");
                $q->execute([$preguntaId]);
                if ((int)$q->fetchColumn() > 0) throw new Exception("No puedes modificar una pregunta que ya tiene respuestas registradas.");
            } elseif ($accion !== "crear") {
                throw new Exception("Operación no válida.");
            }
            $conexion->beginTransaction();
            if ($accion === "editar") {
                $conexion->prepare("UPDATE preguntas SET evaluacion_id = ?, curso_id = ?, enunciado = ?, tipo = ?, puntaje = ?, orden = ?, obligatoria = ? WHERE id = ?")->execute([$evaluacionId, $cursoId, $enunciado, $tipo, $puntaje, $orden, $obligatoria, $preguntaId]);
                $conexion->prepare("DELETE FROM opciones_pregunta WHERE pregunta_id = ?")->execute([$preguntaId]);
            } else {
                $q = $conexion->prepare("INSERT INTO preguntas (evaluacion_id, curso_id, enunciado, tipo, puntaje, orden, obligatoria) VALUES (?, ?, ?, ?, ?, ?, ?)");
                $q->execute([$evaluacionId, $cursoId, $enunciado, $tipo, $puntaje, $orden, $obligatoria]);
                $preguntaId = (int)$conexion->lastInsertId();
            }
            if ($tipo !== "respuesta_corta") {
                $ins = $conexion->prepare("INSERT INTO opciones_pregunta (pregunta_id, texto, es_correcta, orden) VALUES (?, ?, ?, ?)");
                $ordenOpcion = 1;
                foreach ($validas as $indice => $textoOpcion) {
                    $ins->execute([$preguntaId, $textoOpcion, in_array((string)$indice, $correctas, true) ? 1 : 0, $ordenOpcion++]);
                }
            }
            $conexion->commit();
            $mensaje = $accion === "editar" ? "Pregunta actualizada correctamente." : "Pregunta registrada correctamente.";
        }
    } catch (PDOException $e) {
        if ($conexion->inTransaction()) $conexion->rollBack();
        error_log("Preguntas: " . $e->getMessage());
        $error = $e->getCode() === "23000" ? "No se pudo guardar: el orden está ocupado o existen respuestas relacionadas." : "No se pudo completar la operación.";
    } catch (Exception $e) {
        if ($conexion->inTransaction()) $conexion->rollBack();
        $error = $e->getMessage();
    }
}
$editar=null;$editarOpciones=[];
if (isset($_GET["editar"])) {
    $q = $conexion->prepare("SELECT * FROM preguntas WHERE id = ?");
    $q->execute([(int)$_GET["editar"]]);
    $editar = $q->fetch();
    if ($editar) {
        exigir_permiso_curso($conexion, (int)$editar["curso_id"]);
        $q = $conexion->prepare("SELECT * FROM opciones_pregunta WHERE pregunta_id = ? ORDER BY orden");
        $q->execute([$editar["id"]]);
        $editarOpciones = $q->fetchAll();
    }
}

if ($esAdmin) {
    $evaluaciones = $conexion->query("SELECT e.id, e.titulo, e.curso_id, c.titulo AS curso FROM evaluaciones e INNER JOIN cursos c ON c.id = e.curso_id ORDER BY c.titulo, e.titulo")->fetchAll();
    $preguntas = $conexion->query("SELECT p.id, p.enunciado, p.tipo, p.puntaje, p.orden, p.curso_id, e.titulo AS evaluacion FROM preguntas p INNER JOIN evaluaciones e ON e.id = p.evaluacion_id ORDER BY e.id, p.orden")->fetchAll();
} else {
    $q = $conexion->prepare("SELECT e.id, e.titulo, e.curso_id, c.titulo AS curso FROM evaluaciones e INNER JOIN cursos c ON c.id = e.curso_id INNER JOIN curso_instructor ci ON ci.curso_id = c.id WHERE ci.instructor_id = ? ORDER BY c.titulo, e.titulo");
    $q->execute([(int)$_SESSION["usuario_id"]]);
    $evaluaciones = $q->fetchAll();
    $q = $conexion->prepare("SELECT p.id, p.enunciado, p.tipo, p.puntaje, p.orden, p.curso_id, e.titulo AS evaluacion FROM preguntas p INNER JOIN evaluaciones e ON e.id = p.evaluacion_id INNER JOIN curso_instructor ci ON ci.curso_id = p.curso_id WHERE ci.instructor_id = ? ORDER BY e.id, p.orden");
    $q->execute([(int)$_SESSION["usuario_id"]]);
    $preguntas = $q->fetchAll();
}
?>

<?php
require_once __DIR__ . "/../includes/layout.php";

layout_inicio([
    "titulo" => "Preguntas",
    "resumen" => "Redacta las preguntas de cada evaluación y marca las respuestas correctas.",
    "activo" => "preguntas",
    "nota" => "preguntas",
    "acciones" => '<a class="boton boton--secundario" href="' . ruta("evaluaciones/index.php") . '">Ver evaluaciones</a>',
]);
?>
<?php alertas($mensaje, $error); ?>

<div class="dos-columnas dos-columnas--ancho">
    <section class="panel" aria-labelledby="titulo-form">
        <h2 class="panel__titulo" id="titulo-form"><?php echo $editar ? "Editar pregunta" : "Crear pregunta"; ?></h2>
        <form method="POST" class="formulario"><input type="hidden" name="csrf_token" value="<?php echo h(csrf_token()); ?>"><input type="hidden" name="accion" value="<?php echo $editar ? "editar" : "crear"; ?>"><input type="hidden" name="id" value="<?php echo (int)($editar["id"] ?? 0); ?>">
            <div class="campo">
                <label for="evaluacion_id">Evaluación</label>
                <select id="evaluacion_id" name="evaluacion_id" required>
                    <option value="">Seleccionar evaluación</option>
                    <?php foreach ($evaluaciones as $e): ?>
                        <option value="<?php echo $e["id"]; ?>" <?php echo ((int)($editar["evaluacion_id"] ?? 0)===(int)$e["id"])?"selected":""; ?>><?php echo h($e["curso"] . " - " . $e["titulo"]); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="campo">
                <label for="enunciado">Enunciado</label>
                <textarea id="enunciado" name="enunciado" required><?php echo h($editar["enunciado"] ?? ""); ?></textarea>
            </div>
            <div class="campo">
                <label for="tipo">Tipo de pregunta</label>
                <select id="tipo" name="tipo" required data-tipo-pregunta>
                    <option value="seleccion_unica" <?php echo (($editar["tipo"] ?? "seleccion_unica")==="seleccion_unica")?"selected":""; ?>>Selección única</option>
                    <option value="seleccion_multiple" <?php echo (($editar["tipo"] ?? "seleccion_unica")==="seleccion_multiple")?"selected":""; ?>>Selección múltiple</option>
                    <option value="verdadero_falso" <?php echo (($editar["tipo"] ?? "seleccion_unica")==="verdadero_falso")?"selected":""; ?>>Verdadero o falso</option>
                    <option value="respuesta_corta" <?php echo (($editar["tipo"] ?? "seleccion_unica")==="respuesta_corta")?"selected":""; ?>>Respuesta corta</option>
                </select>
            </div>
            <div class="formulario__fila">
                <div class="campo">
                    <label for="puntaje">Puntaje</label>
                    <input type="number" id="puntaje" name="puntaje" min="0.01" step="0.01" value="<?php echo h($editar["puntaje"] ?? 1); ?>" required>
                </div>
                <div class="campo">
                    <label for="orden">Orden</label>
                    <input type="number" id="orden" name="orden" min="1" value="<?php echo h($editar["orden"] ?? 1); ?>" required>
                </div>
            </div>

            <div class="grupo-campos" data-opciones-pregunta>
                <h3 class="grupo-campos__titulo">Opciones de respuesta</h3>
                <p class="campo__ayuda">Escribe las opciones y marca las correctas.</p>
                <?php for ($i = 1; $i <= 4; $i++): $op = $editarOpciones[$i-1] ?? null; ?>
                    <div class="opcion-editor">
                        <input type="text" name="opciones[<?php echo $i; ?>]" placeholder="Opción <?php echo $i; ?>" aria-label="Opción <?php echo $i; ?>" value="<?php echo h($op["texto"] ?? ""); ?>">
                        <label class="casilla"><input type="checkbox" name="correctas[]" value="<?php echo $i; ?>" <?php echo !empty($op["es_correcta"])?"checked":""; ?>>Correcta</label>
                    </div>
                <?php endfor; ?>
            </div>

            <label class="casilla"><input type="checkbox" name="obligatoria" <?php echo (($editar["obligatoria"] ?? 1)?"checked":""); ?>>Pregunta obligatoria</label>
            <div class="formulario__acciones">
                <button type="submit" class="boton boton--primario"><?php echo $editar ? "Guardar cambios" : "Guardar pregunta"; ?></button>
            </div><?php if($editar): ?><a class="boton boton--secundario" href="<?php echo ruta("evaluaciones/preguntas.php"); ?>">Cancelar</a><?php endif; ?>
        </form>
    </section>

    <section class="seccion" aria-labelledby="titulo-lista">
        <div class="seccion__cabecera">
            <h2 class="seccion__titulo" id="titulo-lista">Preguntas registradas</h2>
            <span class="contador"><?php echo count($preguntas); ?> en total</span>
        </div>
        <div class="tabla-wrap">
            <table class="tabla">
                <caption class="solo-lectores">Preguntas registradas</caption>
                <thead>
                    <tr><th class="id">ID</th><th>Evaluación</th><th>Enunciado</th><th>Tipo</th><th class="num">Puntaje</th><th class="num">Orden</th><th>Acciones</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($preguntas as $p): ?>
                    <tr>
                        <td class="id"><?php echo h($p["id"]); ?></td>
                        <td class="secundario"><?php echo h($p["evaluacion"]); ?></td>
                        <td class="fuerte"><?php echo h($p["enunciado"]); ?></td>
                        <td><?php echo insignia($p["tipo"]); ?></td>
                        <td class="num"><?php echo h($p["puntaje"]); ?></td>
                        <td class="num"><?php echo h($p["orden"]); ?></td><td class="acciones"><a class="boton boton--secundario boton--chico" href="?editar=<?php echo (int)$p["id"]; ?>">Editar</a><form method="POST" style="display:inline"><input type="hidden" name="csrf_token" value="<?php echo h(csrf_token()); ?>"><input type="hidden" name="accion" value="eliminar"><input type="hidden" name="id" value="<?php echo (int)$p["id"]; ?>"><button class="boton boton--secundario boton--chico" onclick="return confirm('¿Eliminar esta pregunta?')">Eliminar</button></form></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php if (count($preguntas) === 0) { estado_vacio("Aún no hay preguntas", "Elige una evaluación y redacta la primera pregunta."); } ?>
        </div>
    </section>
</div>
<?php layout_fin(); ?>
