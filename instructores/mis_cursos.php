<?php
require_once "../config/conexion.php";
require_once "../includes/sesion.php";

verificarRol(["instructor"]);

$usuario_id = $_SESSION["usuario_id"];

$sql = "SELECT c.id, c.titulo, c.descripcion,
               c.precio, c.estado, ci.es_responsable
        FROM curso_instructor ci
        INNER JOIN cursos c ON c.id = ci.curso_id
        WHERE ci.instructor_id = ?
        ORDER BY c.titulo";

$consulta = $conexion->prepare($sql);
$consulta->execute([$usuario_id]);

$cursos = $consulta->fetchAll();
?>

<?php
require_once __DIR__ . "/../includes/layout.php";

layout_inicio([
    "titulo" => "Mis cursos",
    "resumen" => "Los cursos que tienes asignados y tu función en cada uno.",
    "activo" => "mis_cursos",
    "nota" => "mis_cursos",
]);
?>
<?php if (count($cursos) === 0): ?>
    <div class="tabla-wrap">
        <?php estado_vacio("No tienes cursos asignados", "Cuando un administrador te asigne un curso, aparecerá aquí."); ?>
    </div>
<?php else: ?>
    <div class="cursos-lista">
        <?php foreach ($cursos as $curso): ?>
            <article class="curso-fila">
                <div>
                    <p class="curso-fila__categoria"><?php echo $curso["es_responsable"] ? "Instructor responsable" : "Instructor colaborador"; ?></p>
                    <h2 class="curso-fila__titulo"><?php echo h($curso["titulo"]); ?></h2>
                    <p class="curso-fila__texto"><?php echo h($curso["descripcion"] ?? ""); ?></p>
                </div>
                <div class="curso-fila__lado">
                    <?php echo insignia($curso["estado"]); ?>
                    <a class="boton boton--secundario boton--chico" href="<?php echo ruta("cursos/modulos.php"); ?>">Gestionar módulos</a>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<?php layout_fin(); ?>
