<?php
require_once "../config/conexion.php";
require_once "../includes/sesion.php";
require_once "../includes/academico.php";
verificarRol(["administrador", "participante"]);

$usuarioId = (int)$_SESSION["usuario_id"];
$esAdmin = ($_SESSION["rol"] ?? "") === "administrador";
$mensaje = "";
$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    verificar_csrf();
    if (!$esAdmin) {
        http_response_code(403);
        exit("No tienes permiso para administrar certificados.");
    }
    try {
        if (isset($_POST["revocar_id"])) {
            $certificadoId = (int)$_POST["revocar_id"];
            $motivo = trim($_POST["motivo_revocacion"] ?? "");
            if ($certificadoId <= 0 || $motivo === "") throw new Exception("Indica un motivo para revocar el certificado.");
            $conexion->beginTransaction();
            $q = $conexion->prepare("SELECT id FROM certificados WHERE id = ? AND revocado = 0 FOR UPDATE");
            $q->execute([$certificadoId]);
            if (!$q->fetchColumn()) throw new Exception("El certificado no está disponible para revocación.");
            $q = $conexion->prepare("UPDATE certificados SET revocado = 1, fecha_revocacion = NOW(), motivo_revocacion = ? WHERE id = ? AND revocado = 0");
            $q->execute([$motivo, $certificadoId]);
            $conexion->commit();
            $mensaje = "Certificado revocado correctamente. Su código seguirá disponible para verificación.";
        } else {
            $matriculaId = (int)($_POST["matricula_id"] ?? 0);
            if ($matriculaId <= 0) throw new Exception("Selecciona una matrícula válida.");
            $conexion->beginTransaction();
            if (!matricula_cumple_requisitos_certificado($conexion, $matriculaId, true)) throw new Exception("La matrícula no cumple todas las lecciones obligatorias y las evaluaciones finales aprobadas.");
            $q = $conexion->prepare("SELECT id FROM certificados WHERE matricula_id = ?");
            $q->execute([$matriculaId]);
            if ($q->fetchColumn()) throw new Exception("Esta matrícula ya tiene un certificado emitido.");
            $codigo = "CERT-" . strtoupper(bin2hex(random_bytes(8)));
            $q = $conexion->prepare("INSERT INTO certificados (matricula_id, codigo) VALUES (?, ?)");
            $q->execute([$matriculaId, $codigo]);
            $conexion->commit();
            $mensaje = "Certificado emitido correctamente. Código: " . $codigo;
        }
    } catch (PDOException $e) {
        if ($conexion->inTransaction()) $conexion->rollBack();
        error_log("Certificados: " . $e->getMessage());
        $error = $e->getCode() === "23000" ? "Ya existe un certificado para esa matrícula o el código está duplicado." : "No se pudo completar la operación.";
    } catch (Exception $e) {
        if ($conexion->inTransaction()) $conexion->rollBack();
        $error = $e->getMessage();
    }
}

$elegibles = [];
if ($esAdmin) {
    $elegibles = $conexion->query(
        "SELECT m.id, u.nombres, u.apellidos, c.titulo AS curso
         FROM matriculas m
         INNER JOIN participantes p ON p.usuario_id = m.participante_id
         INNER JOIN usuarios u ON u.id = p.usuario_id
         INNER JOIN cursos c ON c.id = m.curso_id
         WHERE m.estado = 'completada'
           AND NOT EXISTS (
               SELECT 1 FROM lecciones l
               LEFT JOIN progreso_leccion pl ON pl.leccion_id = l.id AND pl.matricula_id = m.id
               WHERE l.curso_id = m.curso_id AND l.activa = 1 AND l.obligatoria = 1
                 AND (pl.id IS NULL OR pl.estado <> 'completada' OR pl.porcentaje_avance < 100 OR pl.completada_en IS NULL)
           )
           AND EXISTS (SELECT 1 FROM evaluaciones ef WHERE ef.curso_id = m.curso_id AND ef.tipo = 'final' AND ef.activa = 1)
           AND NOT EXISTS (
               SELECT 1 FROM evaluaciones ef
               WHERE ef.curso_id = m.curso_id AND ef.tipo = 'final' AND ef.activa = 1
                 AND NOT EXISTS (
                     SELECT 1 FROM intentos_evaluacion ie
                     WHERE ie.evaluacion_id = ef.id AND ie.matricula_id = m.id
                       AND ie.estado = 'finalizado' AND ie.aprobado = 1
                 )
           )
           AND NOT EXISTS (SELECT 1 FROM certificados ce WHERE ce.matricula_id = m.id)
         ORDER BY u.nombres, c.titulo"
    )->fetchAll();
}

$sql = "SELECT ce.id, ce.codigo, ce.fecha_emision, ce.revocado,
               u.nombres, u.apellidos, c.titulo AS curso
        FROM certificados ce
        INNER JOIN matriculas m ON m.id = ce.matricula_id
        INNER JOIN participantes p ON p.usuario_id = m.participante_id
        INNER JOIN usuarios u ON u.id = p.usuario_id
        INNER JOIN cursos c ON c.id = m.curso_id";
if (!$esAdmin) $sql .= " WHERE m.participante_id = ?";
$sql .= " ORDER BY ce.fecha_emision DESC";
$q = $conexion->prepare($sql);
$q->execute($esAdmin ? [] : [$usuarioId]);
$certificados = $q->fetchAll();

require_once __DIR__ . "/../includes/layout.php";
layout_inicio(["titulo" => "Certificados", "resumen" => $esAdmin ? "Emite certificados a quienes cumplieron todos los requisitos y consulta los ya emitidos." : "Consulta los certificados que se te han emitido.", "activo" => "certificados", "nota" => "certificados"]);
alertas($mensaje, $error);
?>
<div class="<?php echo $esAdmin ? "dos-columnas" : ""; ?>">
<?php if ($esAdmin): ?><section class="panel" aria-labelledby="titulo-form"><h2 class="panel__titulo" id="titulo-form">Emitir certificado</h2><?php if (!$elegibles): ?><?php estado_vacio("Nadie es elegible por ahora", "Se mostrarán las matrículas que tengan todas las lecciones obligatorias completadas y todas las evaluaciones finales aprobadas."); ?><?php else: ?><form method="POST" class="formulario"><input type="hidden" name="csrf_token" value="<?php echo h(csrf_token()); ?>"><div class="campo"><label for="matricula_id">Participante y curso</label><select id="matricula_id" name="matricula_id" required><option value="">Seleccionar matrícula elegible</option><?php foreach ($elegibles as $m): ?><option value="<?php echo (int)$m["id"]; ?>"><?php echo h($m["nombres"] . " " . $m["apellidos"] . " · " . $m["curso"]); ?></option><?php endforeach; ?></select></div><div class="formulario__acciones"><button type="submit" class="boton boton--primario">Emitir certificado</button></div></form><?php endif; ?></section><?php endif; ?>
<section class="seccion" aria-labelledby="titulo-lista"><div class="seccion__cabecera"><h2 class="seccion__titulo" id="titulo-lista"><?php echo $esAdmin ? "Certificados emitidos" : "Mis certificados"; ?></h2><span class="contador"><?php echo count($certificados); ?> en total</span></div><div class="tabla-wrap"><table class="tabla"><caption class="solo-lectores">Certificados emitidos</caption><thead><tr><th>Participante</th><th>Curso</th><th>Código</th><th>Fecha de emisión</th><th>Estado</th><th>Acción</th></tr></thead><tbody><?php foreach ($certificados as $c): ?><tr><td class="fuerte"><?php echo h($c["nombres"] . " " . $c["apellidos"]); ?></td><td class="secundario"><?php echo h($c["curso"]); ?></td><td><code><?php echo h($c["codigo"]); ?></code></td><td class="secundario"><?php echo h(fecha_corta($c["fecha_emision"])); ?></td><td><?php echo $c["revocado"] ? insignia("", "error", "Revocado") : insignia("", "ok", "Vigente"); ?></td><td class="acciones"><a class="boton boton--secundario boton--chico" target="_blank" rel="noopener" href="<?php echo ruta("certificados/imprimir.php?id=" . (int)$c["id"]); ?>">Ver / imprimir</a><?php if ($esAdmin && !$c["revocado"]): ?><form method="POST" style="display:inline"><input type="hidden" name="csrf_token" value="<?php echo h(csrf_token()); ?>"><input type="hidden" name="revocar_id" value="<?php echo (int)$c["id"]; ?>"><input type="text" name="motivo_revocacion" placeholder="Motivo obligatorio" maxlength="500" required style="max-width:180px"><button class="boton boton--secundario boton--chico" type="submit" onclick="return confirm('¿Revocar este certificado?')">Revocar</button></form><?php endif; ?></td></tr><?php endforeach; ?></tbody></table><?php if (!$certificados) estado_vacio("Aún no hay certificados", $esAdmin ? "Los certificados emitidos aparecerán aquí." : "Se emiten al completar los requisitos académicos."); ?></div></section></div>
<?php layout_fin(); ?>
