<?php
require_once "../config/conexion.php";
require_once "../includes/sesion.php";
verificarRol(["administrador"]);

$mensaje = "";
$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    verificar_csrf();
    $accion = $_POST["accion"] ?? "";
    try {
        if ($accion === "crear") {
            $pagoId = (int)($_POST["pago_id"] ?? 0);
            $monto = $_POST["monto"] ?? "";
            $motivo = trim($_POST["motivo"] ?? "");
            if ($pagoId <= 0 || !is_string($monto) || !preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D', $monto) || (float)$monto <= 0 || strlen($motivo) > 500) throw new Exception("Indica un pago, un importe válido y un motivo de máximo 500 caracteres.");
            $conexion->beginTransaction();
            $q = $conexion->prepare("SELECT id, monto, moneda, estado FROM pagos WHERE id = ? FOR UPDATE");
            $q->execute([$pagoId]);
            $pago = $q->fetch();
            if (!$pago || !in_array($pago["estado"], ["aprobado", "reembolsado_parcial"], true)) throw new Exception("Solo se pueden solicitar reembolsos de pagos aprobados o parcialmente reembolsados.");
            $q = $conexion->prepare("SELECT COALESCE(SUM(monto), 0) FROM reembolsos WHERE pago_id = ? AND estado IN ('solicitado', 'aprobado', 'procesado')");
            $q->execute([$pagoId]);
            $reservado = (float)$q->fetchColumn();
            $disponible = (float)$pago["monto"] - $reservado;
            if ((float)$monto > $disponible + 0.00001) throw new Exception("El importe supera el saldo disponible considerando solicitudes pendientes y aprobadas.");
            $q = $conexion->prepare("INSERT INTO reembolsos (pago_id, monto, moneda, estado, motivo) VALUES (?, ?, ?, 'solicitado', ?)");
            $q->execute([$pagoId, $monto, $pago["moneda"], $motivo !== "" ? $motivo : null]);
            $conexion->commit();
            $mensaje = "Solicitud de reembolso registrada.";
        } elseif ($accion === "estado") {
            $reembolsoId = (int)($_POST["id"] ?? 0);
            $nuevoEstado = $_POST["estado"] ?? "";
            if ($reembolsoId <= 0 || !in_array($nuevoEstado, ["aprobado", "rechazado", "procesado"], true)) throw new Exception("Estado de reembolso inválido.");
            $conexion->beginTransaction();
            $q = $conexion->prepare("SELECT pago_id FROM reembolsos WHERE id = ?");
            $q->execute([$reembolsoId]);
            $pagoId = (int)$q->fetchColumn();
            if ($pagoId <= 0) throw new Exception("El reembolso no existe.");
            $q = $conexion->prepare("SELECT id, monto AS monto_pago, estado AS estado_pago FROM pagos WHERE id = ? FOR UPDATE");
            $q->execute([$pagoId]);
            $pago = $q->fetch();
            if (!$pago) throw new Exception("El pago original no existe.");
            $q = $conexion->prepare("SELECT id, pago_id, monto, estado FROM reembolsos WHERE id = ? AND pago_id = ? FOR UPDATE");
            $q->execute([$reembolsoId, $pagoId]);
            $reembolso = $q->fetch();
            if (!$reembolso) throw new Exception("El reembolso no existe.");
            $reembolso["monto_pago"] = $pago["monto_pago"];
            $reembolso["estado_pago"] = $pago["estado_pago"];

            $transiciones = [
                "solicitado" => ["aprobado", "rechazado"],
                "aprobado" => ["procesado"],
                "rechazado" => [],
                "procesado" => []
            ];
            if (!in_array($nuevoEstado, $transiciones[$reembolso["estado"]] ?? [], true)) throw new Exception("Transición no permitida. Solo se puede aprobar o rechazar una solicitud, y procesar un reembolso previamente aprobado.");

            if ($nuevoEstado === "aprobado") {
                $q = $conexion->prepare("SELECT COALESCE(SUM(monto), 0) FROM reembolsos WHERE pago_id = ? AND estado IN ('aprobado', 'procesado') AND id <> ?");
                $q->execute([$reembolso["pago_id"], $reembolsoId]);
                if ((float)$q->fetchColumn() + (float)$reembolso["monto"] > (float)$reembolso["monto_pago"] + 0.00001) throw new Exception("El importe aprobado supera el pago original.");
                $q = $conexion->prepare("UPDATE reembolsos SET estado = 'aprobado', fecha_aprobacion = NOW() WHERE id = ? AND estado = 'solicitado'");
                $q->execute([$reembolsoId]);
                if ($q->rowCount() !== 1) throw new Exception("No se pudo aprobar la solicitud de reembolso.");
            } elseif ($nuevoEstado === "rechazado") {
                $q = $conexion->prepare("UPDATE reembolsos SET estado = 'rechazado' WHERE id = ? AND estado = 'solicitado'");
                $q->execute([$reembolsoId]);
                if ($q->rowCount() !== 1) throw new Exception("No se pudo rechazar la solicitud de reembolso.");
            } else {
                $q = $conexion->prepare("SELECT COALESCE(SUM(monto), 0) FROM reembolsos WHERE pago_id = ? AND estado = 'procesado'");
                $q->execute([$reembolso["pago_id"]]);
                $procesado = (float)$q->fetchColumn() + (float)$reembolso["monto"];
                if ($procesado > (float)$reembolso["monto_pago"] + 0.00001) throw new Exception("La suma de los reembolsos procesados supera el pago original.");
                $q = $conexion->prepare("UPDATE reembolsos SET estado = 'procesado', fecha_procesamiento = NOW() WHERE id = ? AND estado = 'aprobado'");
                $q->execute([$reembolsoId]);
                if ($q->rowCount() !== 1) throw new Exception("No se pudo procesar el reembolso aprobado.");
                $estadoPago = $procesado + 0.00001 >= (float)$reembolso["monto_pago"] ? "reembolsado" : "reembolsado_parcial";
                $q = $conexion->prepare("UPDATE pagos SET estado = ? WHERE id = ? AND estado IN ('aprobado', 'reembolsado_parcial')");
                $q->execute([$estadoPago, $reembolso["pago_id"]]);
                if ($q->rowCount() > 1) throw new Exception("No se pudo actualizar el estado del pago.");
            }
            $conexion->commit();
            $mensaje = "Estado del reembolso actualizado a " . $nuevoEstado . ".";
        } else {
            throw new Exception("Operación no válida.");
        }
    } catch (PDOException $e) {
        if ($conexion->inTransaction()) $conexion->rollBack();
        error_log("Reembolsos: " . $e->getMessage());
        $error = $e->getCode() === "23000" ? "La operación incumple una restricción o referencia duplicada." : "No se pudo completar la operación.";
    } catch (Exception $e) {
        if ($conexion->inTransaction()) $conexion->rollBack();
        $error = $e->getMessage();
    }
}

$pagos = $conexion->query("SELECT p.id, p.monto, p.moneda, p.estado, c.titulo AS curso, u.nombres, u.apellidos, COALESCE((SELECT SUM(r.monto) FROM reembolsos r WHERE r.pago_id = p.id AND r.estado IN ('solicitado', 'aprobado', 'procesado')), 0) AS reservado FROM pagos p INNER JOIN matriculas m ON m.id = p.matricula_id INNER JOIN cursos c ON c.id = m.curso_id INNER JOIN usuarios u ON u.id = m.participante_id WHERE p.estado IN ('aprobado', 'reembolsado_parcial') ORDER BY p.id DESC")->fetchAll();
$reembolsos = $conexion->query("SELECT r.*, p.monto AS pago_monto, u.nombres, u.apellidos, c.titulo AS curso FROM reembolsos r INNER JOIN pagos p ON p.id = r.pago_id INNER JOIN matriculas m ON m.id = p.matricula_id INNER JOIN usuarios u ON u.id = m.participante_id INNER JOIN cursos c ON c.id = m.curso_id ORDER BY r.fecha_solicitud DESC")->fetchAll();
require_once __DIR__ . "/../includes/layout.php";
layout_inicio(["titulo" => "Reembolsos", "resumen" => "Gestiona solicitudes con transiciones controladas y límites sobre el pago original.", "activo" => "pagos", "nota" => "pagos"]);
alertas($mensaje, $error);
?>
<div class="dos-columnas"><section class="panel"><h2 class="panel__titulo">Registrar reembolso</h2><form method="POST" class="formulario"><input type="hidden" name="csrf_token" value="<?php echo h(csrf_token()); ?>"><input type="hidden" name="accion" value="crear"><div class="campo"><label>Pago aprobado</label><select name="pago_id" required><option value="">Seleccionar pago</option><?php foreach ($pagos as $p): $saldo = (float)$p["monto"] - (float)$p["reservado"]; if ($saldo <= 0) continue; ?><option value="<?php echo (int)$p["id"]; ?>">#<?php echo (int)$p["id"]; ?> · <?php echo h($p["nombres"] . " " . $p["apellidos"]); ?> · <?php echo h($p["curso"]); ?> · Disponible <?php echo h($p["moneda"] . " " . number_format($saldo, 2)); ?></option><?php endforeach; ?></select></div><div class="campo"><label>Monto</label><input type="number" name="monto" min="0.01" step="0.01" required></div><div class="campo"><label>Motivo</label><textarea name="motivo" maxlength="500"></textarea></div><button class="boton boton--primario" type="submit">Registrar solicitud</button></form></section><section class="seccion"><div class="seccion__cabecera"><h2 class="seccion__titulo">Reembolsos registrados</h2><span class="contador"><?php echo count($reembolsos); ?> en total</span></div><div class="tabla-wrap"><table class="tabla"><thead><tr><th>ID</th><th>Pago</th><th>Participante</th><th>Curso</th><th>Monto</th><th>Estado</th><th>Acción</th></tr></thead><tbody><?php foreach ($reembolsos as $r): ?><tr><td><?php echo (int)$r["id"]; ?></td><td>#<?php echo (int)$r["pago_id"]; ?></td><td><?php echo h($r["nombres"] . " " . $r["apellidos"]); ?></td><td><?php echo h($r["curso"]); ?></td><td><?php echo h($r["moneda"] . " " . $r["monto"]); ?></td><td><?php echo h(etiqueta_valor($r["estado"])); ?></td><td><?php if ($r["estado"] === "solicitado" || $r["estado"] === "aprobado"): ?><form method="POST"><input type="hidden" name="csrf_token" value="<?php echo h(csrf_token()); ?>"><input type="hidden" name="accion" value="estado"><input type="hidden" name="id" value="<?php echo (int)$r["id"]; ?>"><select name="estado"><?php if ($r["estado"] === "solicitado"): ?><option value="aprobado">Aprobar</option><option value="rechazado">Rechazar</option><?php else: ?><option value="procesado">Procesar</option><?php endif; ?></select><button class="boton boton--secundario boton--chico" type="submit">Actualizar</button></form><?php else: ?><span class="secundario">Sin acciones</span><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div></section></div>
<?php layout_fin(); ?>
