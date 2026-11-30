<?php
require_once "config/conexion.php";
require_once "includes/sesion.php";

verificarSesion();

$nombre = $_SESSION["nombre"] ?? "Usuario";
$rol = $_SESSION["rol"] ?? "sin rol";
?>

<?php
require_once __DIR__ . "/includes/layout.php";

$frases = [
    "administrador" => "Gestiona el catálogo, las personas y la operación de la plataforma.",
    "instructor" => "Organiza el contenido de los cursos que tienes asignados.",
    "participante" => "Retoma tus cursos, registra tu avance y consulta tus certificados.",
];

layout_inicio([
    "titulo" => "Panel principal",
    "activo" => "panel",
    "sin_encabezado" => true,
]);
?>
<section class="portada">
    <div class="portada__saludo">
        <p class="portada__rol"><span class="nota__marca" aria-hidden="true"></span><?php echo h(etiqueta_valor($rol)); ?></p>
        <h1 class="portada__titulo">Hola, <?php echo h($nombre); ?></h1>
        <p class="portada__texto"><?php echo h($frases[$rol] ?? "Has iniciado sesión correctamente."); ?></p>
        <?php nota_tecnica("acceso"); ?>
    </div>

    <div class="indice">
        <?php foreach (accesos_por_rol($rol) as $grupo): ?>
            <section>
                <h2 class="indice__titulo"><?php echo h($grupo["titulo"]); ?></h2>
                <div class="indice__lista">
                    <?php foreach ($grupo["items"] as $item): ?>
                        <a class="indice__enlace" href="<?php echo ruta($item["ruta"]); ?>">
                            <?php echo icono($item["icono"]); ?>
                            <span>
                                <span class="indice__nombre"><?php echo h($item["texto"]); ?></span><br>
                                <span class="indice__descripcion"><?php echo h($item["descripcion"]); ?></span>
                            </span>
                        </a>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endforeach; ?>
    </div>
</section>
<?php layout_fin(); ?>
