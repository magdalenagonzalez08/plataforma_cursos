<?php
require_once "../config/conexion.php";
require_once "../includes/sesion.php";
require_once "../includes/academico.php";
verificarRol(["administrador", "instructor"]);

$esAdmin = ($_SESSION["rol"] ?? "") === "administrador";
$mensaje = "";
$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    verificar_csrf();
    $respuestaId = (int)($_POST["respuesta_id"] ?? 0);
    $intentoId = (int)($_POST["intento_id"] ?? 0);
    $puntaje = $_POST["puntaje_obtenido"] ?? "";
    $correcta = isset($_POST["es_correcta"]) ? 1 : 0;
    try {
        if ($respuestaId <= 0 || $intentoId <= 0 || !is_numeric($puntaje)) throw new Exception("Datos de revisión inválidos.");
        $conexion->beginTransaction();
        $q = $conexion->prepare("SELECT id FROM intentos_evaluacion WHERE id = ? FOR UPDATE");
        $q->execute([$intentoId]);
        if (!$q->fetchColumn()) throw new Exception("El intento de evaluación no existe.");
        $q = $conexion->prepare(
            "SELECT r.id, r.intento_id, r.pregunta_id, p.puntaje, p.curso_id,
                    i.matricula_id, i.evaluacion_id, e.calificacion_minima, e.tipo AS tipo_evaluacion
             FROM respuestas_intento r
             INNER JOIN preguntas p ON p.id = r.pregunta_id
             INNER JOIN intentos_evaluacion i ON i.id = r.intento_id
             INNER JOIN evaluaciones e ON e.id = i.evaluacion_id
             WHERE r.id = ? AND i.id = ? AND p.tipo = 'respuesta_corta'
             FOR UPDATE"
        );
        $q->execute([$respuestaId, $intentoId]);
        $fila = $q->fetch();
        if (!$fila) throw new Exception("La respuesta ya fue revisada o no corresponde a una pregunta corta.");
        exigir_permiso_curso($conexion, (int)$fila["curso_id"]);
        $q = $conexion->prepare("SELECT id FROM matriculas WHERE id = ? FOR UPDATE");
        $q->execute([(int)$fila["matricula_id"]]);
        if (!$q->fetchColumn()) throw new Exception("La matrícula del intento no existe.");
        if ((float)$puntaje < 0 || (float)$puntaje > (float)$fila["puntaje"]) throw new Exception("El puntaje debe estar entre cero y el máximo de la pregunta.");
        $q = $conexion->prepare("UPDATE respuestas_intento SET es_correcta = ?, puntaje_obtenido = ? WHERE id = ? AND intento_id = ? AND es_correcta IS NULL");
        $q->execute([$correcta, $puntaje, $respuestaId, $intentoId]);
        if ($q->rowCount() !== 1) throw new Exception("La respuesta ya no está pendiente de revisión.");

        $q = $conexion->prepare(
            "SELECT COUNT(*)
             FROM respuestas_intento r
             INNER JOIN preguntas p ON p.id = r.pregunta_id
             WHERE r.intento_id = ? AND p.tipo = 'respuesta_corta' AND r.es_correcta IS NULL"
        );
        $q->execute([$intentoId]);
        $pendientes = (int)$q->fetchColumn();
        if ($pendientes === 0) {
            $q = $conexion->prepare("SELECT COALESCE(SUM(p.puntaje), 0) FROM preguntas p INNER JOIN intentos_evaluacion i ON i.evaluacion_id = p.evaluacion_id WHERE i.id = ?");
            $q->execute([$intentoId]);
            $total = (float)$q->fetchColumn();
            $q = $conexion->prepare("SELECT COALESCE(SUM(r.puntaje_obtenido), 0) FROM respuestas_intento r WHERE r.intento_id = ?");
            $q->execute([$intentoId]);
            $obtenido = (float)$q->fetchColumn();
            $calificacion = $total > 0 ? round(($obtenido / $total) * 100, 2) : 0;
            $aprobado = $calificacion >= (float)$fila["calificacion_minima"] ? 1 : 0;
            $q = $conexion->prepare("UPDATE intentos_evaluacion SET finalizado_en = NOW(), calificacion = ?, aprobado = ?, estado = 'finalizado' WHERE id = ? AND estado = 'en_progreso'");
            $q->execute([$calificacion, $aprobado, $intentoId]);
            if ($q->rowCount() === 1 && $fila["tipo_evaluacion"] === "final") {
                actualizar_matricula_si_corresponde($conexion, (int)$fila["matricula_id"]);
            }
            $mensaje = "Respuesta revisada. Evaluación cerrada con " . number_format($calificacion, 2) . " %.";
        } else {
            $mensaje = "Respuesta revisada. Quedan " . $pendientes . " respuestas cortas pendientes en este intento.";
        }
        $conexion->commit();
    } catch (PDOException $e) {
        if ($conexion->inTransaction()) $conexion->rollBack();
        error_log("Revisión de evaluación: " . $e->getMessage());
        $error = "No se pudo guardar la revisión.";
    } catch (Exception $e) {
        if ($conexion->inTransaction()) $conexion->rollBack();
        $error = $e->getMessage();
    }
}

$sql = "SELECT r.id AS respuesta_id, r.intento_id, r.respuesta_texto,
               p.enunciado, p.puntaje AS puntaje_maximo, e.titulo AS evaluacion,
               c.titulo AS curso, u.nombres, u.apellidos, i.numero_intento
        FROM respuestas_intento r
        INNER JOIN preguntas p ON p.id = r.pregunta_id
        INNER JOIN intentos_evaluacion i ON i.id = r.intento_id
        INNER JOIN evaluaciones e ON e.id = i.evaluacion_id
        INNER JOIN matriculas m ON m.id = i.matricula_id
        INNER JOIN usuarios u ON u.id = m.participante_id
        INNER JOIN cursos c ON c.id = p.curso_id
        WHERE p.tipo = 'respuesta_corta' AND r.es_correcta IS NULL AND i.estado = 'en_progreso'";
$params = [];
if (!$esAdmin) {
    $sql .= " AND EXISTS (SELECT 1 FROM curso_instructor ci WHERE ci.curso_id = p.curso_id AND ci.instructor_id = ?)";
    $params[] = (int)$_SESSION["usuario_id"];
}
$sql .= " ORDER BY i.iniciado_en, r.id";
$q = $conexion->prepare($sql);
$q->execute($params);
$respuestas = $q->fetchAll();
require_once __DIR__ . "/../includes/layout.php";
layout_inicio(["titulo" => "Revisión de respuestas", "resumen" => "Califica las respuestas cortas de los intentos pendientes.", "activo" => "evaluaciones", "acciones" => '<a class="boton boton--secundario" href="' . ruta("evaluaciones/index.php") . '">Volver a evaluaciones</a>']);
alertas($mensaje, $error);
?>
<section class="seccion"><div class="seccion__cabecera"><h2 class="seccion__titulo">Respuestas pendientes</h2><span class="contador"><?php echo count($respuestas); ?> en total</span></div><?php if (!$respuestas): ?><?php estado_vacio("No hay respuestas pendientes", "Las respuestas cortas por revisar aparecerán aquí."); ?><?php else: ?><div class="tabla-wrap"><table class="tabla"><thead><tr><th>Participante / curso</th><th>Evaluación</th><th>Pregunta y respuesta</th><th>Calificación</th></tr></thead><tbody><?php foreach ($respuestas as $r): ?><tr><td><?php echo h($r["nombres"] . " " . $r["apellidos"]); ?><br><span class="secundario"><?php echo h($r["curso"]); ?></span></td><td><?php echo h($r["evaluacion"]); ?><br><span class="secundario">Intento <?php echo (int)$r["numero_intento"]; ?></span></td><td><strong><?php echo h($r["enunciado"]); ?></strong><p><?php echo nl2br(h($r["respuesta_texto"] ?? "Sin respuesta")); ?></p></td><td><form method="POST" class="formulario"><input type="hidden" name="csrf_token" value="<?php echo h(csrf_token()); ?>"><input type="hidden" name="respuesta_id" value="<?php echo (int)$r["respuesta_id"]; ?>"><input type="hidden" name="intento_id" value="<?php echo (int)$r["intento_id"]; ?>"><div class="campo"><label>Puntaje (máximo <?php echo h($r["puntaje_maximo"]); ?>)</label><input type="number" name="puntaje_obtenido" min="0" max="<?php echo h($r["puntaje_maximo"]); ?>" step="0.01" value="0" required></div><label class="casilla"><input type="checkbox" name="es_correcta">Marcar como correcta</label><button class="boton boton--primario boton--chico" type="submit">Guardar revisión</button></form></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
<?php layout_fin(); ?>
