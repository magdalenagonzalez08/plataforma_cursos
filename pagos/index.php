<?php
require_once "../config/conexion.php";
require_once "../includes/sesion.php";
verificarRol(["administrador", "participante"]);

$usuarioId = (int)$_SESSION["usuario_id"];
$esAdmin = ($_SESSION["rol"] ?? "") === "administrador";
$mensaje = "";
$error = "";
$metodos = ["efectivo", "transferencia", "tarjeta", "pasarela_pago", "otro"];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    verificar_csrf();
    try {
        if (isset($_POST["registrar_pago"])) {
            if ($esAdmin) throw new Exception("La cuenta administradora no registra pagos de participantes.");
            $matriculaId = (int)($_POST["matricula_id"] ?? 0);
            $metodo = $_POST["metodo"] ?? "";
            $referencia = trim($_POST["referencia"] ?? "");
            if (!in_array($metodo, $metodos, true)) throw new Exception("Selecciona un método de pago válido.");
            $conexion->beginTransaction();
            $q = $conexion->prepare("SELECT id, precio_aplicado, moneda FROM matriculas WHERE id = ? AND participante_id = ? AND estado = 'preinscripcion' FOR UPDATE");
            $q->execute([$matriculaId, $usuarioId]);
            $matricula = $q->fetch();
            if (!$matricula || (float)$matricula["precio_aplicado"] <= 0) throw new Exception("La matrícula no está disponible para pago.");
            $q = $conexion->prepare("SELECT COUNT(*) FROM pagos WHERE matricula_id = ? AND estado IN ('pendiente', 'aprobado', 'reembolsado_parcial')");
            $q->execute([$matriculaId]);
            if ((int)$q->fetchColumn() > 0) throw new Exception("Ya existe un pago pendiente o válido para esta matrícula.");
            $q = $conexion->prepare("INSERT INTO pagos (matricula_id, monto, moneda, metodo, referencia, estado) VALUES (?, ?, ?, ?, ?, 'pendiente')");
            $q->execute([$matriculaId, $matricula["precio_aplicado"], $matricula["moneda"], $metodo, $referencia !== "" ? $referencia : null]);
            $conexion->commit();
            $mensaje = "Pago registrado como pendiente de verificación.";
        } elseif (isset($_POST["aprobar_pago"]) || isset($_POST["rechazar_pago"])) {
            if (!$esAdmin) throw new Exception("No tienes permiso para aprobar o rechazar pagos.");
            $pagoId = (int)($_POST["aprobar_pago"] ?? $_POST["rechazar_pago"]);
            $nuevoEstado = isset($_POST["aprobar_pago"]) ? "aprobado" : "rechazado";
            if ($pagoId <= 0) throw new Exception("Pago inválido.");
            $conexion->beginTransaction();
            $q = $conexion->prepare("SELECT p.id, p.matricula_id, p.monto, p.estado, m.precio_aplicado, m.estado AS estado_matricula FROM pagos p INNER JOIN matriculas m ON m.id = p.matricula_id WHERE p.id = ? FOR UPDATE");
            $q->execute([$pagoId]);
            $pago = $q->fetch();
            if (!$pago || $pago["estado"] !== "pendiente") throw new Exception("El pago ya no está pendiente de revisión.");
            if ($nuevoEstado === "aprobado") {
                if ($pago["estado_matricula"] !== "preinscripcion" || (float)$pago["monto"] !== (float)$pago["precio_aplicado"]) throw new Exception("El importe no coincide con el precio aplicado o la matrícula ya no está pendiente.");
                $q = $conexion->prepare("SELECT COUNT(*) FROM pagos WHERE matricula_id = ? AND id <> ? AND estado IN ('aprobado', 'reembolsado_parcial')");
                $q->execute([$pago["matricula_id"], $pagoId]);
                if ((int)$q->fetchColumn() > 0) throw new Exception("La matrícula ya tiene un pago aprobado.");
                $q = $conexion->prepare("UPDATE pagos SET estado = 'aprobado', fecha_pago = NOW() WHERE id = ? AND estado = 'pendiente'");
                $q->execute([$pagoId]);
                $q = $conexion->prepare("UPDATE matriculas SET estado = 'activa', fecha_activacion = COALESCE(fecha_activacion, NOW()), actualizado_en = NOW() WHERE id = ? AND estado = 'preinscripcion'");
                $q->execute([$pago["matricula_id"]]);
                if ($q->rowCount() !== 1) throw new Exception("No se pudo activar la matrícula.");
                $mensaje = "Pago aprobado y matrícula activada.";
            } else {
                $q = $conexion->prepare("UPDATE pagos SET estado = 'rechazado', fecha_pago = NULL WHERE id = ? AND estado = 'pendiente'");
                $q->execute([$pagoId]);
                $mensaje = "Pago rechazado correctamente. El participante puede registrar un nuevo pago.";
            }
            $conexion->commit();
        } else {
            throw new Exception("Operación no válida.");
        }
    } catch (PDOException $e) {
        if ($conexion->inTransaction()) $conexion->rollBack();
        error_log("Pagos: " . $e->getMessage());
        $error = $e->getCode() === "23000" ? "El pago ya existe o incumple una restricción." : "No se pudo completar la operación.";
    } catch (Exception $e) {
        if ($conexion->inTransaction()) $conexion->rollBack();
        $error = $e->getMessage();
    }
}

$q = $conexion->prepare("SELECT m.id, c.titulo, m.precio_aplicado, m.moneda FROM matriculas m INNER JOIN cursos c ON c.id = m.curso_id WHERE m.participante_id = ? AND m.estado = 'preinscripcion' AND m.precio_aplicado > 0 AND NOT EXISTS (SELECT 1 FROM pagos p WHERE p.matricula_id = m.id AND p.estado IN ('pendiente', 'aprobado', 'reembolsado_parcial')) ORDER BY m.fecha_matricula DESC");
$q->execute([$usuarioId]);
$pendientes = $q->fetchAll();
$sql = "SELECT p.id, p.matricula_id, p.monto, p.moneda, p.metodo, p.estado, p.fecha_registro, c.titulo FROM pagos p INNER JOIN matriculas m ON m.id = p.matricula_id INNER JOIN cursos c ON c.id = m.curso_id";
if (!$esAdmin) $sql .= " WHERE m.participante_id = ?";
$sql .= " ORDER BY p.fecha_registro DESC";
$q = $conexion->prepare($sql);
$q->execute($esAdmin ? [] : [$usuarioId]);
$pagos = $q->fetchAll();
require_once __DIR__ . "/../includes/layout.php";
layout_inicio(["titulo" => "Pagos", "resumen" => $esAdmin ? "Pagos registrados por los participantes y su estado." : "Registra el pago de tus preinscripciones y consulta su estado.", "activo" => "pagos", "nota" => "pagos"]);
alertas($mensaje, $error);
?>
<div class="<?php echo !$esAdmin ? "dos-columnas" : ""; ?>"><?php if (!$esAdmin): ?><section class="panel" aria-labelledby="titulo-form"><h2 class="panel__titulo" id="titulo-form">Registrar pago</h2><?php if (!$pendientes): ?><?php estado_vacio("Sin pagos pendientes", "Tus matrículas pendientes de pago aparecerán aquí cuando no exista otra solicitud abierta."); ?><?php else: ?><form method="POST" class="formulario"><input type="hidden" name="csrf_token" value="<?php echo h(csrf_token()); ?>"><div class="campo"><label for="matricula_id">Matrícula</label><select id="matricula_id" name="matricula_id" required><option value="">Seleccionar matrícula</option><?php foreach ($pendientes as $m): ?><option value="<?php echo (int)$m["id"]; ?>"><?php echo h($m["titulo"] . " (" . $m["moneda"] . " " . $m["precio_aplicado"] . ")"); ?></option><?php endforeach; ?></select></div><div class="campo"><label for="metodo">Método de pago</label><select id="metodo" name="metodo" required><?php foreach ($metodos as $metodo): ?><option value="<?php echo h($metodo); ?>"><?php echo h(etiqueta_valor($metodo)); ?></option><?php endforeach; ?></select></div><div class="campo"><label for="referencia">Referencia</label><input type="text" id="referencia" name="referencia" maxlength="150"></div><div class="formulario__acciones"><button type="submit" name="registrar_pago" class="boton boton--primario">Registrar pago</button></div></form><?php endif; ?></section><?php endif; ?>
<section class="seccion" aria-labelledby="titulo-lista"><div class="seccion__cabecera"><h2 class="seccion__titulo" id="titulo-lista"><?php echo $esAdmin ? "Pagos registrados" : "Mi historial de pagos"; ?></h2><span class="contador"><?php echo count($pagos); ?> en total</span></div><?php if ($esAdmin) { nota_tecnica("pagos_aprobacion"); echo "<br><br>"; } ?><div class="tabla-wrap"><table class="tabla"><caption class="solo-lectores">Historial de pagos</caption><thead><tr><th class="id">ID</th><th>Curso</th><th class="num">Monto</th><th>Método</th><th>Estado</th><th>Fecha</th><?php if ($esAdmin): ?><th class="acciones">Acción</th><?php endif; ?></tr></thead><tbody><?php foreach ($pagos as $p): ?><tr><td class="id"><?php echo (int)$p["id"]; ?></td><td class="fuerte"><?php echo h($p["titulo"]); ?></td><td class="num"><?php echo h($p["moneda"] . " " . $p["monto"]); ?></td><td class="secundario"><?php echo h(etiqueta_valor($p["metodo"])); ?></td><td><?php echo insignia($p["estado"]); ?></td><td class="secundario"><?php echo h(fecha_corta($p["fecha_registro"])); ?></td><?php if ($esAdmin): ?><td class="acciones"><?php if ($p["estado"] === "pendiente"): ?><form method="POST" style="display:inline"><input type="hidden" name="csrf_token" value="<?php echo h(csrf_token()); ?>"><button type="submit" name="aprobar_pago" value="<?php echo (int)$p["id"]; ?>" class="boton boton--secundario boton--chico">Aprobar</button></form><form method="POST" style="display:inline"><input type="hidden" name="csrf_token" value="<?php echo h(csrf_token()); ?>"><button type="submit" name="rechazar_pago" value="<?php echo (int)$p["id"]; ?>" class="boton boton--secundario boton--chico">Rechazar</button></form><?php else: ?><span class="secundario">-</span><?php endif; ?></td><?php endif; ?></tr><?php endforeach; ?></tbody></table><?php if (!$pagos) estado_vacio("Aún no hay pagos", $esAdmin ? "Los pagos que registren los participantes aparecerán aquí." : "Cuando registres un pago lo verás aquí con su estado."); ?></div></section></div>
<?php layout_fin(); ?>
