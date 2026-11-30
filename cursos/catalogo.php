<?php
require_once "../config/conexion.php";

$sql = "SELECT c.id, c.titulo, c.descripcion,
               c.precio, c.moneda, ca.nombre AS categoria
        FROM cursos c
        INNER JOIN categorias ca ON ca.id = c.categoria_id
        WHERE c.estado = 'publicado' AND ca.activa = 1
        ORDER BY c.id DESC";

$cursos = $conexion->query($sql)->fetchAll();
?>

<?php
require_once __DIR__ . "/../includes/layout.php";

$categoriasCatalogo = array_values(array_unique(array_column($cursos, "categoria")));

layout_inicio([
    "titulo" => "Catálogo de cursos",
    "descripcion" => "Aprende a tu propio ritmo con nuestros cursos grabados.",
    "activo" => "catalogo",
    "publico" => true,
    "sin_encabezado" => true,
]);
?>
<section class="titulo-catalogo">
    <h1>Explora nuestros cursos</h1>
    <p>Aprende a tu propio ritmo con nuestros cursos grabados.</p>
    <?php nota_tecnica("catalogo"); ?>
</section>

<?php if (count($cursos) === 0): ?>
    <div class="tabla-wrap">
        <?php estado_vacio("Actualmente no hay cursos disponibles", "Vuelve pronto: los nuevos cursos aparecerán aquí en cuanto se publiquen."); ?>
    </div>
<?php else: ?>
    <?php if (count($categoriasCatalogo) > 1): ?>
        <div class="filtros" data-filtros role="group" aria-label="Filtrar por categoría">
            <button type="button" class="filtro" data-filtro="" aria-pressed="true">Todos</button>
            <?php foreach ($categoriasCatalogo as $categoriaNombre): ?>
                <button type="button" class="filtro" data-filtro="<?php echo h($categoriaNombre); ?>" aria-pressed="false"><?php echo h($categoriaNombre); ?></button>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <p class="contador" data-filtro-contador aria-live="polite"><?php echo count($cursos); ?> <?php echo count($cursos) === 1 ? "curso" : "cursos"; ?></p>

    <div class="cursos-lista">
        <?php foreach ($cursos as $curso): ?>
            <article class="curso-fila" data-categoria="<?php echo h($curso["categoria"]); ?>">
                <div>
                    <p class="curso-fila__categoria"><?php echo h($curso["categoria"]); ?></p>
                    <h2 class="curso-fila__titulo"><?php echo h($curso["titulo"]); ?></h2>
                    <p class="curso-fila__texto"><?php echo h($curso["descripcion"] ?? ""); ?></p>
                </div>
                <div class="curso-fila__lado">
                    <?php if ((float)$curso["precio"] == 0): ?>
                        <p class="precio">Gratis</p>
                    <?php else: ?>
                        <p class="precio"><span class="precio__moneda"><?php echo h($curso["moneda"]); ?></span><?php echo h($curso["precio"]); ?></p>
                    <?php endif; ?>
                    <a class="boton boton--secundario boton--chico" href="<?php echo ruta("matriculas/index.php"); ?>">Matricularme</a>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<?php layout_fin(); ?>
