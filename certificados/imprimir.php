<?php
require_once "../config/conexion.php";
require_once "../includes/sesion.php";
require_once "../includes/layout.php";

verificarRol(["administrador", "participante"]);

$usuario_id = (int)$_SESSION["usuario_id"];
$esAdmin = ($_SESSION["rol"] ?? "") === "administrador";
$certificado_id = (int)($_GET["id"] ?? 0);

if ($certificado_id <= 0) {
    pagina_error(404, "Certificado no encontrado", "No se indicó un certificado válido.");
    exit;
}

$sql = "SELECT ce.id, ce.codigo, ce.fecha_emision, ce.revocado,
               ce.fecha_revocacion, ce.motivo_revocacion,
               u.id AS participante_id, u.nombres, u.apellidos,
               u.correo, c.titulo AS curso, c.descripcion AS curso_descripcion
        FROM certificados ce
        INNER JOIN matriculas m ON m.id = ce.matricula_id
        INNER JOIN participantes p ON p.usuario_id = m.participante_id
        INNER JOIN usuarios u ON u.id = p.usuario_id
        INNER JOIN cursos c ON c.id = m.curso_id
        WHERE ce.id = ?";

$consulta = $conexion->prepare($sql);
$consulta->execute([$certificado_id]);
$certificado = $consulta->fetch();

if (!$certificado || (!$esAdmin && (int)$certificado["participante_id"] !== $usuario_id)) {
    pagina_error(404, "Certificado no encontrado", "No tienes acceso a este certificado.");
    exit;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Certificado <?php echo h($certificado["codigo"]); ?> · Plataforma de Cursos</title>
    <link rel="stylesheet" href="<?php echo ruta("assets/css/app.css"); ?>">
    <style>
        .certificado-pagina {
            min-height: 100vh;
            padding: 2rem;
            display: grid;
            place-items: center;
            background: var(--fondo);
        }
        .certificado-documento {
            width: min(100%, 980px);
            min-height: 680px;
            padding: 4rem 5rem;
            border: 1px solid var(--linea-fuerte);
            border-radius: 24px;
            background: var(--capa-1);
            box-shadow: 0 20px 70px rgba(0, 0, 0, .25);
            text-align: center;
            position: relative;
        }
        .certificado-documento__marca {
            color: var(--acento);
            font-weight: 700;
            letter-spacing: .08em;
            text-transform: uppercase;
            font-size: .8rem;
        }
        .certificado-documento__titulo {
            margin: 2rem 0 .75rem;
            font-family: "Bricolage Grotesque", sans-serif;
            font-size: clamp(2.2rem, 6vw, 4.5rem);
            line-height: 1;
        }
        .certificado-documento__texto {
            color: var(--texto-2);
            font-size: 1.05rem;
            line-height: 1.7;
        }
        .certificado-documento__nombre {
            margin: 1.5rem 0 .75rem;
            font-family: "Bricolage Grotesque", sans-serif;
            font-size: clamp(1.8rem, 4vw, 3rem);
        }
        .certificado-documento__curso {
            margin: 1rem auto;
            max-width: 760px;
            font-size: clamp(1.35rem, 3vw, 2rem);
            font-weight: 650;
        }
        .certificado-datos {
            display: flex;
            justify-content: center;
            gap: 3rem;
            margin-top: 3rem;
            padding-top: 1.25rem;
            border-top: 1px solid var(--linea);
            color: var(--texto-2);
        }
        .certificado-dato strong {
            display: block;
            color: var(--texto);
            margin-top: .25rem;
        }
        .certificado-estado {
            margin: 1.5rem 0 0;
        }
        .certificado-acciones {
            margin-top: 2rem;
            display: flex;
            justify-content: center;
            gap: .75rem;
            flex-wrap: wrap;
        }
        .certificado-revocado {
            border-color: rgba(255, 90, 90, .55);
        }
        @media print {
            @page {
                size: landscape;
                margin: 0;
            }
            html, body {
                background: #fff !important;
                color: #111 !important;
            }
            .certificado-pagina {
                min-height: auto;
                padding: 0;
                background: #fff !important;
            }
            .certificado-documento {
                width: 100%;
                min-height: 100vh;
                padding: 3rem 4rem;
                border: 10px double #222;
                border-radius: 0;
                box-shadow: none;
                background: #fff !important;
                color: #111 !important;
            }
            .certificado-documento__marca,
            .certificado-documento__titulo,
            .certificado-documento__nombre,
            .certificado-documento__curso,
            .certificado-dato strong {
                color: #111 !important;
            }
            .certificado-documento__texto,
            .certificado-datos {
                color: #333 !important;
            }
            .certificado-acciones {
                display: none !important;
            }
        }
    </style>
</head>
<body>
<main class="certificado-pagina">
    <section class="certificado-documento<?php echo $certificado["revocado"] ? " certificado-revocado" : ""; ?>" aria-label="Certificado académico">
        <p class="certificado-documento__marca">Plataforma de Cursos</p>
        <h1 class="certificado-documento__titulo">Certificado de finalización</h1>

        <?php if ($certificado["revocado"]): ?>
            <p class="certificado-estado"><?php echo insignia("", "error", "Certificado revocado"); ?></p>
        <?php else: ?>
            <p class="certificado-documento__texto">Se certifica que</p>
            <h2 class="certificado-documento__nombre"><?php echo h($certificado["nombres"] . " " . $certificado["apellidos"]); ?></h2>
            <p class="certificado-documento__texto">ha completado satisfactoriamente el curso</p>
            <p class="certificado-documento__curso"><?php echo h($certificado["curso"]); ?></p>
            <p class="certificado-documento__texto"><?php echo h($certificado["curso_descripcion"] ?? ""); ?></p>

            <div class="certificado-datos">
                <div class="certificado-dato">
                    <span>Fecha de emisión</span>
                    <strong><?php echo h(fecha_corta($certificado["fecha_emision"])); ?></strong>
                </div>
                <div class="certificado-dato">
                    <span>Código de verificación</span>
                    <strong><?php echo h($certificado["codigo"]); ?></strong>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($certificado["revocado"] && $certificado["motivo_revocacion"]): ?>
            <p class="certificado-documento__texto">Motivo: <?php echo h($certificado["motivo_revocacion"]); ?></p>
        <?php endif; ?>

        <div class="certificado-acciones">
            <button type="button" class="boton boton--primario" onclick="window.print()">Imprimir certificado / Guardar como PDF</button>
            <a class="boton boton--secundario" href="<?php echo ruta("certificados/index.php"); ?>">Volver a certificados</a>
        </div>
    </section>
</main>
</body>
</html>
