<?php
require_once "../config/conexion.php";
require_once "../includes/sesion.php";
require_once "../includes/academico.php";
verificarRol(["participante"]);

$usuarioId = (int)$_SESSION["usuario_id"];
$mensaje = "";
$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    verificar_csrf();
    $matriculaId = (int)($_POST["matricula_id"] ?? 0);
    $cursoId = (int)($_POST["curso_id"] ?? 0);
    $leccionId = (int)($_POST["leccion_id"] ?? 0);
    try {
        $conexion->beginTransaction();
        $q = $conexion->prepare("SELECT m.id, m.curso_id FROM matriculas m WHERE m.id = ? AND m.curso_id = ? AND m.participante_id = ? AND m.estado = 'activa' FOR UPDATE");
        $q->execute([$matriculaId, $cursoId, $usuarioId]);
        if (!$q->fetch()) throw new Exception("No tienes una matrícula activa para esta lección.");

        $q = $conexion->prepare("SELECT id, duracion_segundos FROM lecciones WHERE id = ? AND curso_id = ? AND activa = 1");
        $q->execute([$leccionId, $cursoId]);
        $leccion = $q->fetch();
        if (!$leccion) throw new Exception("La lección no está disponible para esta matrícula.");

        $q = $conexion->prepare(
            "INSERT INTO progreso_leccion
                (matricula_id, curso_id, leccion_id, estado, porcentaje_avance,
                 segundo_reproduccion, primera_visualizacion, ultima_visualizacion)
             VALUES (?, ?, ?, 'en_progreso', 0, 0, NOW(), NOW())
             ON DUPLICATE KEY UPDATE primera_visualizacion = COALESCE(primera_visualizacion, NOW()), ultima_visualizacion = NOW()"
        );
        $q->execute([$matriculaId, $cursoId, $leccionId]);

        $q = $conexion->prepare("SELECT TIMESTAMPDIFF(SECOND, primera_visualizacion, NOW()) AS segundos FROM progreso_leccion WHERE matricula_id = ? AND leccion_id = ? FOR UPDATE");
        $q->execute([$matriculaId, $leccionId]);
        $elapsed = max(0, (int)$q->fetchColumn());
        $duracion = (int)$leccion["duracion_segundos"] > 0 ? (int)$leccion["duracion_segundos"] : 120;
        $completada = $elapsed >= $duracion;
        $porcentaje = $completada ? 100 : min(99.99, round(($elapsed / $duracion) * 100, 2));
        $estado = $completada ? "completada" : "en_progreso";
        $segundo = min($elapsed, (int)$leccion["duracion_segundos"] > 0 ? (int)$leccion["duracion_segundos"] : $elapsed);

        $q = $conexion->prepare("UPDATE progreso_leccion SET estado = ?, porcentaje_avance = ?, segundo_reproduccion = ?, ultima_visualizacion = NOW(), completada_en = IF(? = 'completada', COALESCE(completada_en, NOW()), NULL) WHERE matricula_id = ? AND leccion_id = ?");
        $q->execute([$estado, $porcentaje, $segundo, $estado, $matriculaId, $leccionId]);
        if ($completada) actualizar_matricula_si_corresponde($conexion, $matriculaId);
        $conexion->commit();
        $mensaje = $completada
            ? "Tiempo mínimo de actividad cumplido. La lección quedó completada."
            : "Actividad registrada. Avance calculado por el servidor: " . number_format($porcentaje, 2) . " %. Vuelve a registrar actividad cuando se cumpla el tiempo requerido.";
    } catch (PDOException $e) {
        if ($conexion->inTransaction()) $conexion->rollBack();
        error_log("Progreso: " . $e->getMessage());
        $error = "No se pudo guardar el progreso.";
    } catch (Exception $e) {
        if ($conexion->inTransaction()) $conexion->rollBack();
        $error = $e->getMessage();
    }
}

$sql = "SELECT m.id AS matricula_id, c.id AS curso_id, c.titulo AS curso,
               l.id AS leccion_id, l.titulo AS leccion, l.tipo,
               l.duracion_segundos, l.orden, l.obligatoria,
               COALESCE(p.estado, 'no_iniciada') AS estado,
               COALESCE(p.porcentaje_avance, 0) AS porcentaje_avance,
               COALESCE(p.segundo_reproduccion, 0) AS segundo_reproduccion,
               p.primera_visualizacion
        FROM matriculas m
        INNER JOIN cursos c ON c.id = m.curso_id
        INNER JOIN lecciones l ON l.curso_id = c.id
        LEFT JOIN progreso_leccion p ON p.matricula_id = m.id AND p.leccion_id = l.id
        WHERE m.participante_id = ? AND m.estado = 'activa' AND l.activa = 1
        ORDER BY c.titulo, l.orden";
$q = $conexion->prepare($sql);
$q->execute([$usuarioId]);
$lecciones = $q->fetchAll();
require_once __DIR__ . "/../includes/layout.php";
layout_inicio(["titulo" => "Mi progreso", "resumen" => "El avance se calcula con el tiempo de actividad registrado en el servidor.", "activo" => "progreso", "nota" => "progreso"]);
alertas($mensaje, $error);
?>
<?php if (!$lecciones): ?><div class="tabla-wrap"><?php estado_vacio("No tienes lecciones disponibles", "Aquí verás las lecciones de los cursos con matrícula activa.", '<a class="boton boton--secundario boton--chico" href="' . ruta("matriculas/index.php") . '">Ir a matrículas</a>'); ?></div><?php else: ?>
<?php $cursoActual = null; foreach ($lecciones as $l): ?>
<?php if ($l["curso_id"] !== $cursoActual): ?><?php if ($cursoActual !== null): ?></section><?php endif; ?><?php $cursoActual = $l["curso_id"]; ?><section class="curso-bloque" aria-label="<?php echo h($l["curso"]); ?>"><h2 class="grupo-curso"><?php echo h($l["curso"]); ?></h2><?php endif; ?>
<?php $porcentaje = max(0, min(100, (float)$l["porcentaje_avance"])); $tiempoMinimo = (int)$l["duracion_segundos"] > 0 ? (int)$l["duracion_segundos"] : 120; ?>
<div class="leccion"><div class="leccion__resumen"><span class="leccion__orden"><?php echo (int)$l["orden"]; ?></span><div><p class="leccion__titulo"><?php echo h($l["leccion"]); ?></p><p class="leccion__meta"><?php echo h(etiqueta_valor($l["tipo"])); ?><?php if ((int)$l["duracion_segundos"] > 0): ?><span><?php echo (int)ceil($l["duracion_segundos"] / 60); ?> min</span><?php else: ?><span>Tiempo mínimo de lectura: 2 min</span><?php endif; ?><?php echo (int)$l["obligatoria"] ? " · Obligatoria" : " · Opcional"; ?></p></div><div class="avance" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo round($porcentaje); ?>" aria-label="Avance de la lección"><span class="avance__pista"><span class="avance__valor" style="width: <?php echo round($porcentaje, 2); ?>%"></span></span><span><?php echo number_format($porcentaje, 2); ?>%</span></div><?php echo insignia($l["estado"]); ?></div>
<?php if ($l["estado"] !== "completada"): ?><form method="POST" class="formulario" style="margin-top:var(--e-3)"><input type="hidden" name="csrf_token" value="<?php echo h(csrf_token()); ?>"><input type="hidden" name="matricula_id" value="<?php echo (int)$l["matricula_id"]; ?>"><input type="hidden" name="curso_id" value="<?php echo (int)$l["curso_id"]; ?>"><input type="hidden" name="leccion_id" value="<?php echo (int)$l["leccion_id"]; ?>"><p class="campo__ayuda">El sistema calcula el avance según el tiempo transcurrido desde el primer registro. No es posible marcar manualmente una lección como completada.</p><button type="submit" class="boton boton--primario boton--chico">Registrar actividad</button></form><?php endif; ?></div>
<?php endforeach; ?></section><?php endif; ?>
<?php layout_fin(); ?>
