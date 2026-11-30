<?php
require_once "../config/conexion.php";
require_once "../includes/sesion.php";
verificarRol(["administrador"]);

$reporteParticipantes = $conexion->query(
    "SELECT p.identificacion, u.id AS participante_id, u.nombres, u.apellidos, u.correo,
            c.titulo AS curso, m.fecha_matricula, m.estado, m.precio_aplicado, m.moneda
     FROM matriculas m
     INNER JOIN participantes p ON p.usuario_id = m.participante_id
     INNER JOIN usuarios u ON u.id = p.usuario_id
     INNER JOIN cursos c ON c.id = m.curso_id
     ORDER BY u.apellidos, u.nombres, m.fecha_matricula DESC"
)->fetchAll();

$reporteCursos = $conexion->query(
    "SELECT c.id, c.titulo, ca.nombre AS categoria, c.estado,
            COUNT(m.id) AS total_matriculas,
            SUM(CASE WHEN m.estado = 'activa' THEN 1 ELSE 0 END) AS activas,
            SUM(CASE WHEN m.estado = 'completada' THEN 1 ELSE 0 END) AS completadas
     FROM cursos c
     INNER JOIN categorias ca ON ca.id = c.categoria_id
     LEFT JOIN matriculas m ON m.curso_id = c.id
     GROUP BY c.id, c.titulo, ca.nombre, c.estado
     ORDER BY total_matriculas DESC, c.titulo"
)->fetchAll();

$reporteAprobados = $conexion->query(
    "SELECT u.nombres, u.apellidos, c.titulo AS curso,
            MAX(i.calificacion) AS mejor_calificacion,
            ce.codigo AS certificado, ce.fecha_emision, ce.revocado
     FROM intentos_evaluacion i
     INNER JOIN evaluaciones e ON e.id = i.evaluacion_id AND e.tipo = 'final'
     INNER JOIN matriculas m ON m.id = i.matricula_id
     INNER JOIN usuarios u ON u.id = m.participante_id
     INNER JOIN cursos c ON c.id = m.curso_id
     LEFT JOIN certificados ce ON ce.matricula_id = m.id
     WHERE i.estado = 'finalizado'
       AND i.aprobado = 1
       AND m.estado = 'completada'
       AND NOT EXISTS (
           SELECT 1
           FROM lecciones l
           LEFT JOIN progreso_leccion pl ON pl.leccion_id = l.id AND pl.matricula_id = m.id
           WHERE l.curso_id = m.curso_id
             AND l.activa = 1
             AND l.obligatoria = 1
             AND (pl.id IS NULL OR pl.estado <> 'completada' OR pl.porcentaje_avance < 100 OR pl.completada_en IS NULL)
       )
       AND EXISTS (
           SELECT 1 FROM evaluaciones ef
           WHERE ef.curso_id = m.curso_id AND ef.tipo = 'final' AND ef.activa = 1
       )
       AND NOT EXISTS (
           SELECT 1
           FROM evaluaciones ef
           WHERE ef.curso_id = m.curso_id AND ef.tipo = 'final' AND ef.activa = 1
             AND NOT EXISTS (
                 SELECT 1 FROM intentos_evaluacion ie
                 WHERE ie.evaluacion_id = ef.id
                   AND ie.matricula_id = m.id
                   AND ie.estado = 'finalizado'
                   AND ie.aprobado = 1
             )
       )
     GROUP BY m.id, u.nombres, u.apellidos, c.titulo, ce.codigo, ce.fecha_emision, ce.revocado
     ORDER BY u.apellidos, u.nombres, c.titulo"
)->fetchAll();

$reporteHistorial = $conexion->query(
    "SELECT u.id AS participante_id, u.nombres, u.apellidos, u.correo,
            c.titulo AS curso, m.fecha_matricula, m.fecha_activacion,
            m.fecha_finalizacion, m.estado, m.precio_aplicado, m.moneda
     FROM matriculas m
     INNER JOIN usuarios u ON u.id = m.participante_id
     INNER JOIN cursos c ON c.id = m.curso_id
     ORDER BY u.apellidos, u.nombres, m.fecha_matricula DESC"
)->fetchAll();

$reportePagos = $conexion->query(
    "SELECT p.id, u.nombres, u.apellidos, c.titulo AS curso,
            p.monto, p.moneda, p.metodo, p.estado, p.fecha_registro, p.fecha_pago
     FROM pagos p
     INNER JOIN matriculas m ON m.id = p.matricula_id
     INNER JOIN usuarios u ON u.id = m.participante_id
     INNER JOIN cursos c ON c.id = m.curso_id
     ORDER BY p.fecha_registro DESC"
)->fetchAll();

$reporteCategorias = $conexion->query(
    "SELECT ca.id, ca.nombre, ca.activa,
            COUNT(DISTINCT c.id) AS total_cursos,
            COUNT(m.id) AS total_matriculas,
            SUM(CASE WHEN m.estado = 'activa' THEN 1 ELSE 0 END) AS activas,
            SUM(CASE WHEN m.estado = 'completada' THEN 1 ELSE 0 END) AS completadas
     FROM categorias ca
     LEFT JOIN cursos c ON c.categoria_id = ca.id
     LEFT JOIN matriculas m ON m.curso_id = c.id
     GROUP BY ca.id, ca.nombre, ca.activa
     ORDER BY ca.nombre"
)->fetchAll();

$totales = [
    "participantes" => (int)$conexion->query("SELECT COUNT(*) FROM participantes")->fetchColumn(),
    "cursos" => (int)$conexion->query("SELECT COUNT(*) FROM cursos")->fetchColumn(),
    "matriculas" => (int)$conexion->query("SELECT COUNT(*) FROM matriculas")->fetchColumn(),
    "certificados" => (int)$conexion->query("SELECT COUNT(*) FROM certificados")->fetchColumn()
];

require_once __DIR__ . "/../includes/layout.php";
layout_inicio(["titulo" => "Reportes", "resumen" => "Seis reportes detallados generados directamente desde MySQL.", "activo" => "reportes", "nota" => "reportes"]);
?>
<div class="estadisticas"><div class="estadistica"><span class="estadistica__valor"><?php echo $totales["participantes"]; ?></span><span class="estadistica__nombre">Participantes registrados</span></div><div class="estadistica"><span class="estadistica__valor"><?php echo $totales["cursos"]; ?></span><span class="estadistica__nombre">Cursos registrados</span></div><div class="estadistica"><span class="estadistica__valor"><?php echo $totales["matriculas"]; ?></span><span class="estadistica__nombre">Matrículas registradas</span></div><div class="estadistica"><span class="estadistica__valor"><?php echo $totales["certificados"]; ?></span><span class="estadistica__nombre">Certificados emitidos</span></div></div>
<section class="seccion"><div class="seccion__cabecera"><h2 class="seccion__titulo">1. Participantes matriculados</h2><span class="contador"><?php echo count($reporteParticipantes); ?> registros</span></div><div class="tabla-wrap"><table class="tabla"><thead><tr><th>Identificación</th><th>Participante</th><th>Correo</th><th>Curso</th><th>Fecha</th><th>Estado</th><th>Precio</th></tr></thead><tbody><?php foreach ($reporteParticipantes as $r): ?><tr><td><?php echo h($r["identificacion"]); ?></td><td><?php echo h($r["nombres"] . " " . $r["apellidos"]); ?></td><td><?php echo h($r["correo"]); ?></td><td><?php echo h($r["curso"]); ?></td><td><?php echo h(fecha_corta($r["fecha_matricula"])); ?></td><td><?php echo h(etiqueta_valor($r["estado"])); ?></td><td><?php echo h($r["moneda"] . " " . $r["precio_aplicado"]); ?></td></tr><?php endforeach; ?></tbody></table><?php if (!$reporteParticipantes) estado_vacio("Sin matrículas", "No hay participantes matriculados."); ?></div></section>
<section class="seccion"><div class="seccion__cabecera"><h2 class="seccion__titulo">2. Cursos y cantidad de matrículas</h2><span class="contador"><?php echo count($reporteCursos); ?> cursos</span></div><div class="tabla-wrap"><table class="tabla"><thead><tr><th>ID</th><th>Curso</th><th>Categoría</th><th>Estado</th><th>Matrículas</th><th>Activas</th><th>Completadas</th></tr></thead><tbody><?php foreach ($reporteCursos as $r): ?><tr><td><?php echo (int)$r["id"]; ?></td><td><?php echo h($r["titulo"]); ?></td><td><?php echo h($r["categoria"]); ?></td><td><?php echo h(etiqueta_valor($r["estado"])); ?></td><td><?php echo (int)$r["total_matriculas"]; ?></td><td><?php echo (int)$r["activas"]; ?></td><td><?php echo (int)$r["completadas"]; ?></td></tr><?php endforeach; ?></tbody></table><?php if (!$reporteCursos) estado_vacio("Sin cursos", "No hay cursos registrados."); ?></div></section>
<section class="seccion"><div class="seccion__cabecera"><h2 class="seccion__titulo">3. Participantes aprobados y certificados emitidos</h2><span class="contador"><?php echo count($reporteAprobados); ?> aprobaciones</span></div><div class="tabla-wrap"><table class="tabla"><thead><tr><th>Participante</th><th>Curso</th><th>Mejor calificación final</th><th>Certificado</th><th>Fecha emisión</th><th>Estado</th></tr></thead><tbody><?php foreach ($reporteAprobados as $r): ?><tr><td><?php echo h($r["nombres"] . " " . $r["apellidos"]); ?></td><td><?php echo h($r["curso"]); ?></td><td><?php echo h($r["mejor_calificacion"]); ?> %</td><td><?php echo h($r["certificado"] ?? "Pendiente de emisión"); ?></td><td><?php echo $r["fecha_emision"] ? h(fecha_corta($r["fecha_emision"])) : "-"; ?></td><td><?php echo !$r["certificado"] ? "Sin certificado" : ((int)$r["revocado"] ? "Revocado" : "Vigente"); ?></td></tr><?php endforeach; ?></tbody></table><?php if (!$reporteAprobados) estado_vacio("Sin aprobaciones finales", "Los participantes con evaluaciones finales aprobadas aparecerán aquí."); ?></div></section>
<section class="seccion"><div class="seccion__cabecera"><h2 class="seccion__titulo">4. Historial de matrículas por participante</h2><span class="contador"><?php echo count($reporteHistorial); ?> registros</span></div><div class="tabla-wrap"><table class="tabla"><thead><tr><th>ID participante</th><th>Participante</th><th>Correo</th><th>Curso</th><th>Matrícula</th><th>Activación</th><th>Finalización</th><th>Estado</th><th>Precio</th></tr></thead><tbody><?php foreach ($reporteHistorial as $r): ?><tr><td><?php echo (int)$r["participante_id"]; ?></td><td><?php echo h($r["nombres"] . " " . $r["apellidos"]); ?></td><td><?php echo h($r["correo"]); ?></td><td><?php echo h($r["curso"]); ?></td><td><?php echo h(fecha_corta($r["fecha_matricula"])); ?></td><td><?php echo $r["fecha_activacion"] ? h(fecha_corta($r["fecha_activacion"])) : "-"; ?></td><td><?php echo $r["fecha_finalizacion"] ? h(fecha_corta($r["fecha_finalizacion"])) : "-"; ?></td><td><?php echo h(etiqueta_valor($r["estado"])); ?></td><td><?php echo h($r["moneda"] . " " . $r["precio_aplicado"]); ?></td></tr><?php endforeach; ?></tbody></table><?php if (!$reporteHistorial) estado_vacio("Sin historial", "No hay matrículas registradas."); ?></div></section>
<section class="seccion"><div class="seccion__cabecera"><h2 class="seccion__titulo">5. Pagos pendientes y realizados</h2><span class="contador"><?php echo count($reportePagos); ?> pagos</span></div><div class="tabla-wrap"><table class="tabla"><thead><tr><th>ID</th><th>Participante</th><th>Curso</th><th>Monto</th><th>Método</th><th>Estado</th><th>Registro</th><th>Pago</th></tr></thead><tbody><?php $sumaPagos = 0.0; foreach ($reportePagos as $r): if (in_array($r["estado"], ["aprobado", "reembolsado_parcial", "reembolsado"], true)) $sumaPagos += (float)$r["monto"]; ?><tr><td><?php echo (int)$r["id"]; ?></td><td><?php echo h($r["nombres"] . " " . $r["apellidos"]); ?></td><td><?php echo h($r["curso"]); ?></td><td><?php echo h($r["moneda"] . " " . $r["monto"]); ?></td><td><?php echo h(etiqueta_valor($r["metodo"])); ?></td><td><?php echo h(etiqueta_valor($r["estado"])); ?></td><td><?php echo h(fecha_corta($r["fecha_registro"])); ?></td><td><?php echo $r["fecha_pago"] ? h(fecha_corta($r["fecha_pago"])) : "-"; ?></td></tr><?php endforeach; ?></tbody><tfoot><tr><th colspan="3">Total en pagos aprobados / reembolsados</th><th colspan="5"><?php echo number_format($sumaPagos, 2); ?></th></tr></tfoot></table><?php if (!$reportePagos) estado_vacio("Sin pagos", "No hay pagos registrados."); ?></div></section>
<section class="seccion"><div class="seccion__cabecera"><h2 class="seccion__titulo">6. Estadísticas de cursos y matrículas por categoría</h2><span class="contador"><?php echo count($reporteCategorias); ?> categorías</span></div><div class="tabla-wrap"><table class="tabla"><thead><tr><th>Categoría</th><th>Estado</th><th>Cursos</th><th>Matrículas</th><th>Activas</th><th>Completadas</th></tr></thead><tbody><?php foreach ($reporteCategorias as $r): ?><tr><td><?php echo h($r["nombre"]); ?></td><td><?php echo (int)$r["activa"] ? "Activa" : "Inactiva"; ?></td><td><?php echo (int)$r["total_cursos"]; ?></td><td><?php echo (int)$r["total_matriculas"]; ?></td><td><?php echo (int)$r["activas"]; ?></td><td><?php echo (int)$r["completadas"]; ?></td></tr><?php endforeach; ?></tbody></table><?php if (!$reporteCategorias) estado_vacio("Sin categorías", "No hay categorías registradas."); ?></div></section>
<?php layout_fin(); ?>
