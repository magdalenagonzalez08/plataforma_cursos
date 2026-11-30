<?php
require_once "../config/conexion.php";
require_once "../includes/sesion.php";
require_once "../includes/academico.php";
verificarRol(["participante"]);

$usuarioId = (int)$_SESSION["usuario_id"];
$mensaje = "";
$error = "";
$evaluacionId = (int)($_GET["id"] ?? $_POST["evaluacion_id"] ?? 0);

$q = $conexion->prepare(
    "SELECT e.*, m.id AS matricula_id, c.titulo AS curso
     FROM evaluaciones e
     INNER JOIN cursos c ON c.id = e.curso_id
     INNER JOIN matriculas m ON m.curso_id = e.curso_id
     WHERE e.id = ? AND e.activa = 1
       AND m.participante_id = ? AND m.estado = 'activa'
     LIMIT 1"
);
$q->execute([$evaluacionId, $usuarioId]);
$evaluacion = $q->fetch();

if (!$evaluacion) {
    require_once __DIR__ . "/../includes/layout.php";
    pagina_error(404, "Evaluación no disponible", "Evaluación no disponible o no tienes una matrícula activa.");
    exit;
}

$q = $conexion->prepare("SELECT * FROM preguntas WHERE evaluacion_id = ? AND curso_id = ? ORDER BY orden");
$q->execute([$evaluacionId, $evaluacion["curso_id"]]);
$preguntas = $q->fetchAll();

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["enviar_evaluacion"])) {
    verificar_csrf();
    try {
        if (!$preguntas) throw new Exception("La evaluación no contiene preguntas.");
        $respuestas = $_POST["respuestas"] ?? [];
        if (!is_array($respuestas)) throw new Exception("El formato de las respuestas no es válido.");
        $conexion->beginTransaction();

        $q = $conexion->prepare("SELECT id, estado FROM matriculas WHERE id = ? AND curso_id = ? AND participante_id = ? FOR UPDATE");
        $q->execute([(int)$evaluacion["matricula_id"], (int)$evaluacion["curso_id"], $usuarioId]);
        $matricula = $q->fetch();
        if (!$matricula || $matricula["estado"] !== "activa") throw new Exception("No se encontró una matrícula activa válida para esta evaluación.");

        $q = $conexion->prepare("SELECT COUNT(*) FROM intentos_evaluacion WHERE matricula_id = ? AND evaluacion_id = ? AND estado <> 'anulado'");
        $q->execute([(int)$evaluacion["matricula_id"], $evaluacionId]);
        $numeroIntento = (int)$q->fetchColumn() + 1;
        if ($numeroIntento > (int)$evaluacion["intentos_maximos"]) throw new Exception("Has alcanzado el máximo de intentos.");

        $q = $conexion->prepare("INSERT INTO intentos_evaluacion (matricula_id, curso_id, evaluacion_id, numero_intento, estado) VALUES (?, ?, ?, ?, 'en_progreso')");
        $q->execute([(int)$evaluacion["matricula_id"], (int)$evaluacion["curso_id"], $evaluacionId, $numeroIntento]);
        $intentoId = (int)$conexion->lastInsertId();
        $puntajeTotal = 0.0;
        $puntajeObtenido = 0.0;
        $hayRevisionManual = false;

        foreach ($preguntas as $pregunta) {
            $preguntaId = (int)$pregunta["id"];
            $tipo = $pregunta["tipo"];
            $puntaje = (float)$pregunta["puntaje"];
            $puntajeTotal += $puntaje;
            $respuesta = $respuestas[$preguntaId] ?? null;
            $correcta = 0;
            $obtenido = 0.0;
            $texto = null;
            $opcionesSeleccionadas = [];

            if ($tipo === "respuesta_corta") {
                $texto = is_string($respuesta) ? trim($respuesta) : "";
                if ((int)$pregunta["obligatoria"] === 1 && $texto === "") throw new Exception("Debes responder todas las preguntas obligatorias.");
                if ($texto !== "") {
                    $correcta = null;
                    $hayRevisionManual = true;
                } else {
                    $correcta = 0;
                }
            } else {
                if ($tipo === "seleccion_multiple") {
                    if ($respuesta === null) $opcionesSeleccionadas = [];
                    elseif (is_array($respuesta)) $opcionesSeleccionadas = $respuesta;
                    else throw new Exception("Una respuesta de selección múltiple no tiene el formato esperado.");
                } else {
                    if ($respuesta === null || $respuesta === "") $opcionesSeleccionadas = [];
                    elseif (is_scalar($respuesta)) $opcionesSeleccionadas = [$respuesta];
                    else throw new Exception("Una respuesta de selección única no tiene el formato esperado.");
                }
                if ((int)$pregunta["obligatoria"] === 1 && count($opcionesSeleccionadas) === 0) throw new Exception("Debes responder todas las preguntas obligatorias.");
                $idsSolicitados = [];
                foreach ($opcionesSeleccionadas as $valor) {
                    if (!is_scalar($valor) || !ctype_digit((string)$valor) || (int)$valor <= 0) throw new Exception("Se detectó una opción de respuesta no válida.");
                    $idsSolicitados[] = (int)$valor;
                }
                if (count($idsSolicitados) !== count(array_unique($idsSolicitados))) throw new Exception("No se permiten opciones repetidas.");
                if ($idsSolicitados) {
                    $placeholders = implode(",", array_fill(0, count($idsSolicitados), "?"));
                    $q = $conexion->prepare("SELECT id FROM opciones_pregunta WHERE pregunta_id = ? AND id IN ($placeholders)");
                    $q->execute(array_merge([$preguntaId], $idsSolicitados));
                    $idsValidos = array_map("intval", $q->fetchAll(PDO::FETCH_COLUMN));
                    if (count($idsValidos) !== count($idsSolicitados)) throw new Exception("Una de las opciones seleccionadas no pertenece a esta pregunta.");
                }
                $q = $conexion->prepare("SELECT id FROM opciones_pregunta WHERE pregunta_id = ? AND es_correcta = 1 ORDER BY id");
                $q->execute([$preguntaId]);
                $idsCorrectos = array_map("intval", $q->fetchAll(PDO::FETCH_COLUMN));
                sort($idsCorrectos);
                $idsComparar = $idsSolicitados;
                sort($idsComparar);
                $correcta = $idsCorrectos && $idsCorrectos === $idsComparar ? 1 : 0;
                $obtenido = $correcta ? $puntaje : 0.0;
            }

            $puntajeObtenido += $obtenido;
            $q = $conexion->prepare("INSERT INTO respuestas_intento (intento_id, pregunta_id, respuesta_texto, es_correcta, puntaje_obtenido) VALUES (?, ?, ?, ?, ?)");
            $q->execute([$intentoId, $preguntaId, $texto, $correcta, $obtenido]);
            $respuestaId = (int)$conexion->lastInsertId();
            foreach ($opcionesSeleccionadas as $opcionId) {
                $q = $conexion->prepare("INSERT INTO respuesta_opcion (respuesta_id, opcion_id) VALUES (?, ?)");
                $q->execute([$respuestaId, (int)$opcionId]);
            }
        }

        if (!$hayRevisionManual) {
            $calificacion = $puntajeTotal > 0 ? round(($puntajeObtenido / $puntajeTotal) * 100, 2) : 0;
            $aprobado = $calificacion >= (float)$evaluacion["calificacion_minima"] ? 1 : 0;
            $q = $conexion->prepare("UPDATE intentos_evaluacion SET finalizado_en = NOW(), calificacion = ?, aprobado = ?, estado = 'finalizado' WHERE id = ?");
            $q->execute([$calificacion, $aprobado, $intentoId]);
            if ($evaluacion["tipo"] === "final" && $aprobado) actualizar_matricula_si_corresponde($conexion, (int)$evaluacion["matricula_id"]);
            $mensaje = "Evaluación finalizada. Calificación: " . number_format($calificacion, 2) . " %. Resultado: " . ($aprobado ? "Aprobado" : "No aprobado");
        } else {
            $mensaje = "Tu evaluación fue enviada y quedó pendiente de revisión de las respuestas cortas por el instructor.";
        }
        $conexion->commit();
    } catch (PDOException $e) {
        if ($conexion->inTransaction()) $conexion->rollBack();
        error_log("Resolución de evaluación: " . $e->getMessage());
        $error = $e->getCode() === "23000" ? "No se pudo registrar el intento. Verifica que no hayas enviado respuestas duplicadas." : "No se pudo guardar la evaluación.";
    } catch (Exception $e) {
        if ($conexion->inTransaction()) $conexion->rollBack();
        $error = $e->getMessage();
    }
}

foreach ($preguntas as &$pregunta) {
    $q = $conexion->prepare("SELECT id, texto FROM opciones_pregunta WHERE pregunta_id = ? ORDER BY orden");
    $q->execute([$pregunta["id"]]);
    $pregunta["opciones"] = $q->fetchAll();
}
unset($pregunta);

require_once __DIR__ . "/../includes/layout.php";
layout_inicio(["titulo" => $evaluacion["titulo"], "resumen" => $evaluacion["curso"] . " · Calificación mínima: " . $evaluacion["calificacion_minima"] . " %", "activo" => "", "migas" => [["Panel", "index.php"], ["Evaluación", null]], "nota" => "resolver"]);
?>
<?php if ($mensaje): ?><div class="resultado resultado--ok" role="status"><p class="resultado__texto"><?php echo h($mensaje); ?></p><a class="boton boton--primario" href="<?php echo ruta("index.php"); ?>">Volver al panel</a></div><?php endif; ?>
<?php alertas("", $error); ?>
<?php if (!$mensaje): ?>
    <?php if (!$preguntas): ?><div class="tabla-wrap"><?php estado_vacio("Esta evaluación aún no tiene preguntas", "Vuelve más tarde, cuando se hayan registrado."); ?></div><?php else: ?>
    <form method="POST"><input type="hidden" name="csrf_token" value="<?php echo h(csrf_token()); ?>"><input type="hidden" name="evaluacion_id" value="<?php echo $evaluacionId; ?>">
        <?php foreach ($preguntas as $pregunta): ?><fieldset class="pregunta"><legend><?php echo h($pregunta["enunciado"]); ?> <span class="pregunta__puntos"><?php echo h($pregunta["puntaje"]); ?> puntos</span></legend><div class="pregunta__opciones">
            <?php if ($pregunta["tipo"] === "respuesta_corta"): ?><textarea name="respuestas[<?php echo (int)$pregunta["id"]; ?>]" aria-label="Tu respuesta" <?php echo $pregunta["obligatoria"] ? "required" : ""; ?>></textarea>
            <?php else: foreach ($pregunta["opciones"] as $opcion): $esMultiple = $pregunta["tipo"] === "seleccion_multiple"; ?><label class="opcion"><input type="<?php echo $esMultiple ? "checkbox" : "radio"; ?>" name="respuestas[<?php echo (int)$pregunta["id"]; ?>]<?php echo $esMultiple ? "[]" : ""; ?>" value="<?php echo (int)$opcion["id"]; ?>" <?php echo (!$esMultiple && $pregunta["obligatoria"]) ? "required" : ""; ?>><span><?php echo h($opcion["texto"]); ?></span></label><?php endforeach; endif; ?>
        </div></fieldset><?php endforeach; ?>
        <div class="envio"><p class="envio__texto"><?php echo count($preguntas); ?> <?php echo count($preguntas) === 1 ? "pregunta" : "preguntas"; ?> · Máximo de intentos: <?php echo h($evaluacion["intentos_maximos"]); ?></p><button type="submit" name="enviar_evaluacion" class="boton boton--primario">Finalizar evaluación</button></div>
    </form><?php endif; ?>
<?php endif; ?>
<?php layout_fin(); ?>
