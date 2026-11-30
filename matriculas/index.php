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
    $accion = $_POST["accion"] ?? "matricular";
    try {
        if ($accion === "matricular") {
            $cursoId = (int)($_POST["curso_id"] ?? 0);
            $participanteId = $esAdmin ? (int)($_POST["participante_id"] ?? 0) : $usuarioId;
            if ($cursoId <= 0 || $participanteId <= 0) throw new Exception("Selecciona un curso y un participante válidos.");
            $conexion->beginTransaction();
            $q = $conexion->prepare("SELECT p.usuario_id FROM participantes p INNER JOIN usuarios u ON u.id = p.usuario_id INNER JOIN usuario_rol ur ON ur.usuario_id = u.id INNER JOIN roles r ON r.id = ur.rol_id WHERE p.usuario_id = ? AND u.estado = 'activo' AND r.nombre = 'participante' FOR UPDATE");
            $q->execute([$participanteId]);
            if (!$q->fetchColumn()) throw new Exception("El participante no existe, no tiene perfil válido o su cuenta está inactiva.");
            $q = $conexion->prepare("SELECT c.id, c.precio, c.moneda FROM cursos c INNER JOIN categorias ca ON ca.id = c.categoria_id WHERE c.id = ? AND c.estado = 'publicado' AND ca.activa = 1");
            $q->execute([$cursoId]);
            $curso = $q->fetch();
            if (!$curso) throw new Exception("El curso no está publicado o su categoría está inactiva.");
            $estado = (float)$curso["precio"] === 0.0 ? "activa" : "preinscripcion";
            $q = $conexion->prepare("INSERT INTO matriculas (participante_id, curso_id, estado, precio_aplicado, moneda, fecha_activacion) VALUES (?, ?, ?, ?, ?, IF(? = 'activa', NOW(), NULL))");
            $q->execute([$participanteId, $curso["id"], $estado, $curso["precio"], $curso["moneda"], $estado]);
            $conexion->commit();
            $mensaje = $estado === "activa" ? "Matrícula gratuita realizada correctamente." : "Preinscripción realizada. Debes completar y obtener la aprobación del pago para activar la matrícula.";
        } elseif ($accion === "estado" && $esAdmin) {
            $matriculaId = (int)($_POST["id"] ?? 0);
            $nuevoEstado = $_POST["estado"] ?? "";
            if ($matriculaId <= 0 || !in_array($nuevoEstado, ["preinscripcion", "activa", "reprobada", "retirada", "cancelada", "completada"], true)) throw new Exception("Estado de matrícula inválido.");
            $conexion->beginTransaction();
            $q = $conexion->prepare("SELECT id, estado, precio_aplicado FROM matriculas WHERE id = ? FOR UPDATE");
            $q->execute([$matriculaId]);
            $matricula = $q->fetch();
            if (!$matricula) throw new Exception("La matrícula no existe.");
            if ($nuevoEstado === "completada") {
                if (!requisitos_academicos_cumplidos($conexion, $matriculaId)) throw new Exception("No puedes completar manualmente esta matrícula: faltan lecciones obligatorias o evaluaciones finales aprobadas.");
                $q = $conexion->prepare("UPDATE matriculas SET estado = 'completada', fecha_finalizacion = COALESCE(fecha_finalizacion, NOW()), actualizado_en = NOW() WHERE id = ? AND estado = 'activa'");
                $q->execute([$matriculaId]);
                if ($q->rowCount() !== 1) throw new Exception("Solo una matrícula activa puede pasar a completada.");
            } elseif ($nuevoEstado === "activa") {
                if ((float)$matricula["precio_aplicado"] > 0) {
                    $q = $conexion->prepare("SELECT COALESCE(SUM(monto), 0) FROM pagos WHERE matricula_id = ? AND estado IN ('aprobado', 'reembolsado_parcial')");
                    $q->execute([$matriculaId]);
                    if ((float)$q->fetchColumn() + 0.00001 < (float)$matricula["precio_aplicado"]) throw new Exception("No puedes activar una matrícula de pago sin un pago aprobado por el importe correspondiente.");
                }
                $q = $conexion->prepare("UPDATE matriculas SET estado = 'activa', fecha_activacion = COALESCE(fecha_activacion, NOW()), fecha_finalizacion = NULL, actualizado_en = NOW() WHERE id = ? AND estado IN ('preinscripcion', 'retirada', 'cancelada', 'reprobada')");
                $q->execute([$matriculaId]);
                if ($q->rowCount() !== 1) throw new Exception("No se pudo activar la matrícula desde su estado actual.");
            } else {
                $q = $conexion->prepare("UPDATE matriculas SET estado = ?, fecha_finalizacion = NULL, actualizado_en = NOW() WHERE id = ? AND estado <> 'completada'");
                $q->execute([$nuevoEstado, $matriculaId]);
                if ($q->rowCount() !== 1) throw new Exception("No se puede cambiar el estado de una matrícula completada.");
            }
            $conexion->commit();
            $mensaje = "Estado de matrícula actualizado.";
        } else {
            throw new Exception("Operación no válida.");
        }
    } catch (PDOException $e) {
        if ($conexion->inTransaction()) $conexion->rollBack();
        error_log("Matrículas: " . $e->getMessage());
        $error = $e->getCode() === "23000" ? "Ya existe una matrícula vigente para ese participante y curso, o la operación incumple una restricción." : "No se pudo completar la operación.";
    } catch (Exception $e) {
        if ($conexion->inTransaction()) $conexion->rollBack();
        $error = $e->getMessage();
    }
}

if ($esAdmin) {
    $cursos = $conexion->query("SELECT c.id, c.titulo, c.precio, c.moneda FROM cursos c INNER JOIN categorias ca ON ca.id = c.categoria_id WHERE c.estado = 'publicado' AND ca.activa = 1 ORDER BY c.titulo")->fetchAll();
    $participantes = $conexion->query("SELECT p.usuario_id, u.nombres, u.apellidos FROM participantes p INNER JOIN usuarios u ON u.id = p.usuario_id INNER JOIN usuario_rol ur ON ur.usuario_id = u.id INNER JOIN roles r ON r.id = ur.rol_id WHERE u.estado = 'activo' AND r.nombre = 'participante' ORDER BY u.nombres")->fetchAll();
    $matriculas = $conexion->query("SELECT m.*, u.nombres, u.apellidos, c.titulo AS curso FROM matriculas m INNER JOIN usuarios u ON u.id = m.participante_id INNER JOIN cursos c ON c.id = m.curso_id ORDER BY m.fecha_matricula DESC")->fetchAll();
} else {
    $cursos = $conexion->query("SELECT c.id, c.titulo, c.descripcion, c.precio, c.moneda FROM cursos c INNER JOIN categorias ca ON ca.id = c.categoria_id WHERE c.estado = 'publicado' AND ca.activa = 1 ORDER BY c.titulo")->fetchAll();
    $q = $conexion->prepare("SELECT m.id, c.titulo, m.fecha_matricula, m.estado, m.precio_aplicado, m.moneda FROM matriculas m INNER JOIN cursos c ON c.id = m.curso_id WHERE m.participante_id = ? ORDER BY m.fecha_matricula DESC");
    $q->execute([$usuarioId]);
    $matriculas = $q->fetchAll();
}
require_once __DIR__ . "/../includes/layout.php";
layout_inicio(["titulo" => "Matrículas", "resumen" => $esAdmin ? "Administra las matrículas y sus estados con controles académicos." : "Inscríbete en cursos publicados y revisa tu historial.", "activo" => "matriculas", "nota" => "matriculas"]);
alertas($mensaje, $error);
?>
<?php if ($esAdmin): ?><div class="dos-columnas"><section class="panel"><h2 class="panel__titulo">Crear matrícula</h2><form method="POST" class="formulario"><input type="hidden" name="csrf_token" value="<?php echo h(csrf_token()); ?>"><input type="hidden" name="accion" value="matricular"><div class="campo"><label>Participante</label><select name="participante_id" required><?php foreach ($participantes as $p): ?><option value="<?php echo (int)$p["usuario_id"]; ?>"><?php echo h($p["nombres"] . " " . $p["apellidos"]); ?></option><?php endforeach; ?></select></div><div class="campo"><label>Curso</label><select name="curso_id" required><?php foreach ($cursos as $c): ?><option value="<?php echo (int)$c["id"]; ?>"><?php echo h($c["titulo"] . " | " . $c["moneda"] . " " . $c["precio"]); ?></option><?php endforeach; ?></select></div><div class="formulario__acciones"><button class="boton boton--primario" type="submit">Crear matrícula</button></div></form></section></div><?php endif; ?>
<section class="seccion"><div class="seccion__cabecera"><h2 class="seccion__titulo"><?php echo $esAdmin ? "Matrículas registradas" : "Cursos disponibles"; ?></h2><span class="contador"><?php echo count($esAdmin ? $matriculas : $cursos); ?> en total</span></div><?php if (!$esAdmin): ?><div class="cursos-lista"><?php foreach ($cursos as $c): ?><article class="curso-fila"><div><h3 class="curso-fila__titulo"><?php echo h($c["titulo"]); ?></h3><p class="curso-fila__texto"><?php echo h($c["descripcion"] ?? ""); ?></p></div><div class="curso-fila__lado"><p class="precio"><?php echo (float)$c["precio"] === 0.0 ? "Gratis" : h($c["moneda"] . " " . $c["precio"]); ?></p><form method="POST"><input type="hidden" name="csrf_token" value="<?php echo h(csrf_token()); ?>"><input type="hidden" name="accion" value="matricular"><input type="hidden" name="curso_id" value="<?php echo (int)$c["id"]; ?>"><button class="boton boton--primario boton--chico" type="submit">Matricularme</button></form></div></article><?php endforeach; ?></div><?php else: ?><div class="tabla-wrap"><table class="tabla"><thead><tr><th>ID</th><th>Participante</th><th>Curso</th><th>Fecha</th><th>Estado</th><th>Precio</th><th>Acción</th></tr></thead><tbody><?php foreach ($matriculas as $m): ?><tr><td><?php echo (int)$m["id"]; ?></td><td><?php echo h($m["nombres"] . " " . $m["apellidos"]); ?></td><td class="fuerte"><?php echo h($m["curso"]); ?></td><td><?php echo h(fecha_corta($m["fecha_matricula"])); ?></td><td><?php echo h(etiqueta_valor($m["estado"])); ?></td><td><?php echo h($m["moneda"] . " " . $m["precio_aplicado"]); ?></td><td><?php if (!in_array($m["estado"], ["completada"], true)): ?><form method="POST"><input type="hidden" name="csrf_token" value="<?php echo h(csrf_token()); ?>"><input type="hidden" name="accion" value="estado"><input type="hidden" name="id" value="<?php echo (int)$m["id"]; ?>"><select name="estado"><option value="preinscripcion">Preinscripción</option><option value="activa">Activa</option><option value="reprobada">Reprobada</option><option value="retirada">Retirada</option><option value="cancelada">Cancelada</option><option value="completada">Completada (validar requisitos)</option></select><button class="boton boton--secundario boton--chico" type="submit">Actualizar</button></form><?php else: ?><span class="secundario">Requisitos académicos cumplidos</span><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
<?php if (!$esAdmin): ?><section class="seccion" style="margin-top:var(--e-7)"><div class="seccion__cabecera"><h2 class="seccion__titulo">Mi historial</h2><span class="contador"><?php echo count($matriculas); ?> en total</span></div><div class="tabla-wrap"><table class="tabla"><thead><tr><th>ID</th><th>Curso</th><th>Fecha</th><th>Estado</th><th>Precio</th></tr></thead><tbody><?php foreach ($matriculas as $m): ?><tr><td><?php echo (int)$m["id"]; ?></td><td class="fuerte"><?php echo h($m["titulo"]); ?></td><td><?php echo h(fecha_corta($m["fecha_matricula"])); ?></td><td><?php echo h(etiqueta_valor($m["estado"])); ?></td><td><?php echo h($m["moneda"] . " " . $m["precio_aplicado"]); ?></td></tr><?php endforeach; ?></tbody></table></div></section><?php endif; ?>
<?php layout_fin(); ?>
