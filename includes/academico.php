<?php

function requisitos_academicos_cumplidos(PDO $conexion, $matriculaId, $bloquear = false)
{
    $sql = "SELECT m.id, m.curso_id, m.estado
            FROM matriculas m
            WHERE m.id = ?" . ($bloquear ? " FOR UPDATE" : "");
    $consulta = $conexion->prepare($sql);
    $consulta->execute([(int)$matriculaId]);
    $matricula = $consulta->fetch();

    if (!$matricula) {
        return false;
    }

    $consulta = $conexion->prepare(
        "SELECT COUNT(*)
         FROM lecciones l
         WHERE l.curso_id = ?
           AND l.activa = 1
           AND l.obligatoria = 1"
    );
    $consulta->execute([(int)$matricula['curso_id']]);
    $obligatorias = (int)$consulta->fetchColumn();

    $consulta = $conexion->prepare(
        "SELECT COUNT(*)
         FROM lecciones l
         LEFT JOIN progreso_leccion p
           ON p.leccion_id = l.id AND p.matricula_id = ?
         WHERE l.curso_id = ?
           AND l.activa = 1
           AND l.obligatoria = 1
           AND (p.id IS NULL OR p.estado <> 'completada' OR p.porcentaje_avance < 100 OR p.completada_en IS NULL)"
    );
    $consulta->execute([(int)$matriculaId, (int)$matricula['curso_id']]);
    $pendientes = (int)$consulta->fetchColumn();

    $consulta = $conexion->prepare(
        "SELECT COUNT(*)
         FROM evaluaciones e
         WHERE e.curso_id = ? AND e.tipo = 'final' AND e.activa = 1"
    );
    $consulta->execute([(int)$matricula['curso_id']]);
    $evaluacionesFinales = (int)$consulta->fetchColumn();

    $consulta = $conexion->prepare(
        "SELECT COUNT(*)
         FROM evaluaciones e
         WHERE e.curso_id = ?
           AND e.tipo = 'final'
           AND e.activa = 1
           AND NOT EXISTS (
               SELECT 1
               FROM intentos_evaluacion i
               WHERE i.evaluacion_id = e.id
                 AND i.matricula_id = ?
                 AND i.estado = 'finalizado'
                 AND i.aprobado = 1
           )"
    );
    $consulta->execute([(int)$matricula['curso_id'], (int)$matriculaId]);
    $finalesNoAprobadas = (int)$consulta->fetchColumn();

    return $obligatorias >= 0
        && $pendientes === 0
        && $evaluacionesFinales > 0
        && $finalesNoAprobadas === 0;
}

function actualizar_matricula_si_corresponde(PDO $conexion, $matriculaId)
{
    $bloqueo = $conexion->prepare("SELECT id FROM matriculas WHERE id = ? FOR UPDATE");
    $bloqueo->execute([(int)$matriculaId]);
    if (!$bloqueo->fetchColumn() || !requisitos_academicos_cumplidos($conexion, $matriculaId)) {
        return false;
    }

    $consulta = $conexion->prepare(
        "UPDATE matriculas
         SET estado = 'completada',
             fecha_finalizacion = COALESCE(fecha_finalizacion, NOW()),
             actualizado_en = NOW()
         WHERE id = ? AND estado = 'activa'"
    );
    $consulta->execute([(int)$matriculaId]);

    return $consulta->rowCount() === 1;
}

function matricula_cumple_requisitos_certificado(PDO $conexion, $matriculaId, $bloquear = false)
{
    $consulta = $conexion->prepare(
        "SELECT id, estado FROM matriculas WHERE id = ?" . ($bloquear ? " FOR UPDATE" : "")
    );
    $consulta->execute([(int)$matriculaId]);
    $matricula = $consulta->fetch();

    return $matricula
        && $matricula['estado'] === 'completada'
        && requisitos_academicos_cumplidos($conexion, $matriculaId, false);
}
