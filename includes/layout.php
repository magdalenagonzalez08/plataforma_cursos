<?php

if (!defined("BASE_URL")) {
    $raizProyecto = realpath(__DIR__ . "/..");
    $raizServidor = realpath($_SERVER["DOCUMENT_ROOT"] ?? "");
    $rutaBase = "";
    if ($raizProyecto && $raizServidor) {
        $rutaBase = str_replace("\\", "/", substr($raizProyecto, strlen($raizServidor)));
    }
    define("BASE_URL", $rutaBase === "" ? "" : "/" . trim($rutaBase, "/"));
}

if (session_status() === PHP_SESSION_NONE && isset($_COOKIE[session_name()])) {
    require_once __DIR__ . "/sesion.php";
}

require_once __DIR__ . "/mapa_tecnico.php";

if (!function_exists("h")) {
    function h($valor)
    {
        return htmlspecialchars((string)$valor);
    }
}

function ruta($destino = "")
{
    return BASE_URL . "/" . ltrim($destino, "/");
}

function rol_actual()
{
    return isset($_SESSION["usuario_id"]) ? ($_SESSION["rol"] ?? "") : "";
}

function es_administrador()
{
    return rol_actual() === "administrador";
}

function icono($nombre, $clase = "icono")
{
    static $trazos = [
        "panel" => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/>',
        "categorias" => '<path d="M3 3h9.5l8.1 8.1a2 2 0 0 1 0 2.8l-6.7 6.7a2 2 0 0 1-2.8 0L3 12.5V3z"/><circle cx="7.5" cy="7.5" r="1.2"/>',
        "cursos" => '<path d="M12 6.5C10.5 5 8 4.5 4 4.5v13c4 0 6.5.5 8 2 1.5-1.5 4-2 8-2v-13c-4 0-6.5.5-8 2z"/><path d="M12 6.5v13"/>',
        "modulos" => '<path d="M12 3l9 5-9 5-9-5 9-5z"/><path d="M3 12.5l9 5 9-5"/><path d="M3 17l9 5 9-5"/>',
        "lecciones" => '<circle cx="12" cy="12" r="9"/><path d="M10 8.5l5.5 3.5-5.5 3.5z"/>',
        "instructores" => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4.4 3.6-7 8-7s8 2.6 8 7"/>',
        "evaluaciones" => '<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4h6v3H9z"/><path d="M9 14l2 2 4-4.5"/>',
        "preguntas" => '<circle cx="12" cy="12" r="9"/><path d="M9.5 9.5a2.5 2.5 0 1 1 3.6 2.2c-.7.4-1.1 1-1.1 1.8"/><path d="M12 17h.01"/>',
        "matriculas" => '<rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="11" r="2"/><path d="M6 16c.5-1.5 1.7-2 3-2s2.5.5 3 2"/><path d="M15 10h3M15 13.5h3"/>',
        "pagos" => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 10h18"/><path d="M7 15h3"/>',
        "progreso" => '<path d="M3 17l6-6 4 4 8-8"/><path d="M15 7h6v6"/>',
        "certificados" => '<circle cx="12" cy="9" r="5.5"/><path d="M8.5 13.5L7 21l5-2.5 5 2.5-1.5-7.5"/>',
        "reportes" => '<path d="M5 20V11M11 20V4M17 20v-6"/><path d="M3 20h18"/>',
        "catalogo" => '<circle cx="12" cy="12" r="9"/><path d="M15.5 8.5l-2 5-5 2 2-5z"/>',
        "salir" => '<path d="M10 4H5a1 1 0 0 0-1 1v14a1 1 0 0 0 1 1h5"/><path d="M15 8l4 4-4 4M19 12H9"/>',
        "sol" => '<circle cx="12" cy="12" r="4"/><path d="M12 2.5v2M12 19.5v2M2.5 12h2M19.5 12h2M5.2 5.2l1.4 1.4M17.4 17.4l1.4 1.4M5.2 18.8l1.4-1.4M17.4 6.6l1.4-1.4"/>',
        "luna" => '<path d="M20 14.5A8 8 0 0 1 9.5 4a8 8 0 1 0 10.5 10.5z"/>',
        "menu" => '<path d="M4 7h16M4 12h16M4 17h16"/>',
        "cerrar" => '<path d="M6 6l12 12M18 6L6 18"/>',
        "chevron" => '<path d="M6 9l6 6 6-6"/>',
        "codigo" => '<path d="M9 4C7 4 6 5 6 7v2c0 1.5-1 2.5-2.5 3C5 12.5 6 13.5 6 15v2c0 2 1 3 3 3"/><path d="M15 4c2 0 3 1 3 3v2c0 1.5 1 2.5 2.5 3-1.5.5-2.5 1.5-2.5 3v2c0 2-1 3-3 3"/>',
        "compactar" => '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M9 4v16"/>',
        "alerta" => '<circle cx="12" cy="12" r="9"/><path d="M12 8v5M12 16h.01"/>',
        "exito" => '<circle cx="12" cy="12" r="9"/><path d="M8 12.5l2.7 2.7L16 9.5"/>',
        "arriba" => '<path d="M12 19V5M6 11l6-6 6 6"/>',
    ];

    $contenido = $trazos[$nombre] ?? "";

    return '<svg class="' . h($clase) . '" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $contenido . '</svg>';
}

function inicial_nombre($nombre)
{
    $nombre = trim((string)$nombre);

    if ($nombre === "" || !preg_match('/^./u', $nombre, $coincidencia)) {
        return "U";
    }

    return function_exists("mb_strtoupper")
        ? mb_strtoupper($coincidencia[0])
        : strtoupper($coincidencia[0]);
}

function signo_marca()
{
    return '<svg class="marca__signo" viewBox="0 0 32 32" width="30" height="30" aria-hidden="true" focusable="false"><circle cx="16" cy="16" r="9.5" fill="none" stroke="var(--acento)" stroke-width="3.6" stroke-linecap="round" stroke-dasharray="44 60" transform="rotate(-70 16 16)"/><circle cx="16" cy="16" r="2.6" fill="var(--texto)"/></svg>';
}

function etiqueta_valor($valor)
{
    static $etiquetas = [
        "preinscripcion" => "Preinscripción",
        "activa" => "Activa",
        "completada" => "Completada",
        "reprobada" => "Reprobada",
        "retirada" => "Retirada",
        "cancelada" => "Cancelada",
        "pendiente" => "Pendiente",
        "aprobado" => "Aprobado",
        "rechazado" => "Rechazado",
        "anulado" => "Anulado",
        "reembolsado_parcial" => "Reembolso parcial",
        "reembolsado" => "Reembolsado",
        "borrador" => "Borrador",
        "publicado" => "Publicado",
        "archivado" => "Archivado",
        "no_iniciada" => "No iniciada",
        "en_progreso" => "En progreso",
        "diagnostica" => "Diagnóstica",
        "practica" => "Práctica",
        "final" => "Final",
        "video" => "Video",
        "documento" => "Documento",
        "enlace" => "Enlace",
        "texto" => "Texto",
        "seleccion_unica" => "Selección única",
        "seleccion_multiple" => "Selección múltiple",
        "verdadero_falso" => "Verdadero o falso",
        "respuesta_corta" => "Respuesta corta",
        "efectivo" => "Efectivo",
        "transferencia" => "Transferencia",
        "tarjeta" => "Tarjeta",
        "pasarela_pago" => "Pasarela de pago",
        "otro" => "Otro",
        "administrador" => "Administrador",
        "participante" => "Participante",
        "instructor" => "Instructor",
    ];

    $valor = (string)$valor;

    if (isset($etiquetas[$valor])) {
        return $etiquetas[$valor];
    }

    $legible = str_replace("_", " ", $valor);

    return ucfirst($legible);
}

function insignia($valor, $tono = null, $texto = null)
{
    static $tonos = [
        "activa" => "info",
        "completada" => "ok",
        "publicado" => "ok",
        "aprobado" => "ok",
        "en_progreso" => "info",
        "preinscripcion" => "aviso",
        "pendiente" => "aviso",
        "rechazado" => "error",
        "reprobada" => "error",
        "cancelada" => "error",
        "reembolsado" => "info",
        "reembolsado_parcial" => "info",
    ];

    $tono = $tono ?? ($tonos[(string)$valor] ?? "neutro");
    $texto = $texto ?? etiqueta_valor($valor);

    return '<span class="insignia insignia--' . h($tono) . '">' . h($texto) . '</span>';
}

function fecha_corta($valor)
{
    if ($valor === null || $valor === "") {
        return "";
    }

    $marca = strtotime((string)$valor);

    return $marca === false ? (string)$valor : date("d/m/Y H:i", $marca);
}

function alertas($mensaje, $error)
{
    if ($mensaje) {
        ?>
        <div class="alerta alerta--ok" role="status">
            <?php echo icono("exito", "icono alerta__icono"); ?>
            <p class="alerta__texto"><?php echo h($mensaje); ?></p>
            <button type="button" class="alerta__cerrar" data-cerrar-alerta aria-label="Cerrar mensaje"><?php echo icono("cerrar"); ?></button>
        </div>
        <?php
    }

    if ($error) {
        ?>
        <div class="alerta alerta--error" role="alert">
            <?php echo icono("alerta", "icono alerta__icono"); ?>
            <p class="alerta__texto"><?php echo h($error); ?></p>
            <button type="button" class="alerta__cerrar" data-cerrar-alerta aria-label="Cerrar mensaje"><?php echo icono("cerrar"); ?></button>
        </div>
        <?php
    }
}

function estado_vacio($titulo, $texto, $accion = "")
{
    ?>
    <div class="vacio">
        <p class="vacio__titulo"><?php echo h($titulo); ?></p>
        <p class="vacio__texto"><?php echo h($texto); ?></p>
        <?php if ($accion !== "") { echo $accion; } ?>
    </div>
    <?php
}

function nota_tecnica($clave)
{
    static $contador = 0;

    $notas = mapa_notas();

    if (!isset($notas[$clave])) {
        return;
    }

    $nota = $notas[$clave];
    $contador++;
    $id = "nota-" . $contador;
    $detalle = es_administrador();
    ?>
    <span class="nota" data-nota>
        <button type="button" class="nota__boton" aria-expanded="false" aria-controls="<?php echo $id; ?>">
            <span class="nota__marca" aria-hidden="true"></span>Cómo funciona
        </button>
        <div class="nota__panel" id="<?php echo $id; ?>" role="note" hidden>
            <p class="nota__titulo"><?php echo h($nota["titulo"]); ?></p>
            <p class="nota__texto"><?php echo h($nota["texto"]); ?></p>
            <?php if ($detalle): ?>
                <dl class="nota__datos">
                    <dt>Tablas</dt>
                    <dd><?php echo h($nota["tablas"]); ?></dd>
                    <dt>Archivo</dt>
                    <dd><code><?php echo h($nota["archivo"]); ?></code></dd>
                </dl>
            <?php endif; ?>
        </div>
    </span>
    <?php
}

function nav_catalogo()
{
    return [
        "panel" => ["Panel", "index.php", "panel"],
        "usuarios" => ["Usuarios", "usuarios/index.php", "usuarios"],
        "participantes" => ["Participantes", "participantes/index.php", "participantes"],
        "categorias" => ["Categorías", "categorias/index.php", "categorias"],
        "cursos" => ["Cursos", "cursos/index.php", "cursos"],
        "modulos" => ["Módulos", "cursos/modulos.php", "modulos"],
        "lecciones" => ["Lecciones", "cursos/lecciones.php", "lecciones"],
        "instructores" => ["Instructores", "instructores/index.php", "instructores"],
        "evaluaciones" => ["Evaluaciones", "evaluaciones/index.php", "evaluaciones"],
        "preguntas" => ["Preguntas", "evaluaciones/preguntas.php", "preguntas"],
        "pagos" => ["Pagos", "pagos/index.php", "pagos"],
        "certificados" => ["Certificados", "certificados/index.php", "certificados"],
        "reportes" => ["Reportes", "reportes/index.php", "reportes"],
        "reembolsos" => ["Reembolsos", "reembolsos/index.php", "pagos"],
        "mis_cursos" => ["Mis cursos", "instructores/mis_cursos.php", "cursos"],
        "matriculas" => ["Matrículas", "matriculas/index.php", "matriculas"],
        "progreso" => ["Mi progreso", "progreso/index.php", "progreso"],
        "catalogo" => ["Catálogo público", "cursos/catalogo.php", "catalogo"],
    ];
}

function nav_grupos($rol)
{
    switch ($rol) {
        case "administrador":
            $grupos = [
                ["", ["panel"]],
                ["Catálogo", ["categorias", "cursos", "modulos", "lecciones"]],
                ["Personas", ["usuarios", "participantes", "instructores"]],
                ["Evaluación", ["evaluaciones", "preguntas"]],
                ["Gestión", ["pagos", "reembolsos", "certificados", "reportes"]],
            ];
            break;
        case "instructor":
            $grupos = [
                ["", ["panel"]],
                ["Docencia", ["mis_cursos", "modulos", "lecciones"]],
            ];
            break;
        case "participante":
            $grupos = [
                ["", ["panel"]],
                ["Aprendizaje", ["matriculas", "progreso"]],
                ["Gestión", ["pagos", "certificados"]],
            ];
            break;
        default:
            $grupos = [["", ["panel"]]];
    }

    $grupos[] = ["Explorar", ["catalogo"]];

    return $grupos;
}

function accesos_por_rol($rol)
{
    $descripciones = [
        "usuarios" => "Gestiona cuentas, estados y roles.",
        "participantes" => "Administra perfiles e historial de participantes.",
        "categorias" => "Agrupa los cursos por área.",
        "cursos" => "Crea cursos y define precio y estado.",
        "modulos" => "Divide cada curso en secciones.",
        "lecciones" => "Añade videos, documentos, enlaces o texto.",
        "instructores" => "Asigna instructores y define al responsable.",
        "evaluaciones" => "Configura nota mínima e intentos.",
        "preguntas" => "Redacta preguntas y sus opciones.",
        "pagos" => $rol === "administrador" ? "Pagos registrados y su estado." : "Registra y consulta tus pagos.",
        "certificados" => $rol === "administrador" ? "Emite y consulta certificados." : "Tus certificados emitidos.",
        "reportes" => "Totales de matrículas y pagos.",
        "reembolsos" => "Gestiona solicitudes y reembolsos.",
        "mis_cursos" => "Los cursos que tienes asignados.",
        "matriculas" => "Inscríbete y revisa tu historial.",
        "progreso" => "Registra el avance de cada lección.",
        "catalogo" => "Lo que ven los visitantes.",
    ];

    $catalogo = nav_catalogo();
    $resultado = [];

    foreach (nav_grupos($rol) as $grupo) {
        $items = [];

        foreach ($grupo[1] as $clave) {
            if ($clave === "panel") {
                continue;
            }

            $items[] = [
                "texto" => $catalogo[$clave][0],
                "ruta" => $catalogo[$clave][1],
                "icono" => $catalogo[$clave][2],
                "descripcion" => $descripciones[$clave] ?? "",
            ];
        }

        if (count($items) > 0) {
            $resultado[] = ["titulo" => $grupo[0], "items" => $items];
        }
    }

    return $resultado;
}

function layout_cabeza($op, $clase_cuerpo)
{
    $titulo = $op["titulo"] ?? "Plataforma de Cursos";
    $descripcion = $op["descripcion"] ?? ($op["resumen"] ?? "Cursos grabados con matrícula, evaluaciones y certificados.");
    $titulo_completo = $titulo . " · Plataforma de Cursos";
    ?>
<!DOCTYPE html>
<html lang="es" data-tema="oscuro" data-nav="completo" data-notas="on">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="color-scheme" content="dark light">
    <meta name="theme-color" content="#0b1626">
    <title><?php echo h($titulo_completo); ?></title>
    <meta name="description" content="<?php echo h($descripcion); ?>">
    <meta property="og:site_name" content="Plataforma de Cursos">
    <meta property="og:type" content="website">
    <meta property="og:title" content="<?php echo h($titulo_completo); ?>">
    <meta property="og:description" content="<?php echo h($descripcion); ?>">
    <link rel="icon" type="image/svg+xml" href="<?php echo ruta("assets/img/favicon.svg"); ?>">
    <link rel="preload" href="<?php echo ruta("assets/fonts/figtree-latin-wght-normal.woff2"); ?>" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="<?php echo ruta("assets/fonts/bricolage-grotesque-latin-wght-normal.woff2"); ?>" as="font" type="font/woff2" crossorigin>
    <script>
        (function () {
            var d = document.documentElement;
            try {
                var t = localStorage.getItem("pc-tema");
                d.dataset.tema = t === "claro" ? "claro" : "oscuro";
                d.dataset.nav = localStorage.getItem("pc-nav") === "compacto" ? "compacto" : "completo";
                d.dataset.notas = localStorage.getItem("pc-notas") === "off" ? "off" : "on";
            } catch (e) {}
        })();
    </script>
    <link rel="stylesheet" href="<?php echo ruta("assets/css/app.css"); ?>">
    <script src="<?php echo ruta("assets/js/app.js"); ?>" defer></script>
</head>
<body class="<?php echo h($clase_cuerpo); ?>">
<a class="saltar" href="#contenido">Saltar al contenido</a>
    <?php
}

function layout_controles($incluye_menu)
{
    ?>
    <button type="button" class="interruptor" role="switch" aria-checked="true" data-alternar-notas title="Mostrar u ocultar las notas técnicas">
        <span class="interruptor__pista" aria-hidden="true"><span class="interruptor__bola"></span></span>
        <span class="interruptor__texto">Notas técnicas</span>
    </button>
    <button type="button" class="boton-icono" data-alternar-tema aria-label="Cambiar a modo claro">
        <?php echo icono("sol", "icono icono--sol"); ?>
        <?php echo icono("luna", "icono icono--luna"); ?>
    </button>
    <?php
    if ($incluye_menu && isset($_SESSION["usuario_id"])) {
        $nombre = $_SESSION["nombre"] ?? "Usuario";
        $inicial = inicial_nombre($nombre);
        ?>
        <div class="menu" data-menu>
            <button type="button" class="menu__boton" aria-haspopup="true" aria-expanded="false" data-menu-boton>
                <span class="avatar" aria-hidden="true"><?php echo h($inicial); ?></span>
                <span class="menu__nombre"><?php echo h($nombre); ?></span>
                <?php echo icono("chevron", "icono icono--chico"); ?>
            </button>
            <div class="menu__panel" role="menu" data-menu-panel hidden>
                <div class="menu__cabecera">
                    <p class="menu__titulo"><?php echo h($nombre); ?></p>
                    <p class="menu__subtitulo"><?php echo h(etiqueta_valor(rol_actual())); ?></p>
                </div>
                <a class="menu__item" role="menuitem" href="<?php echo ruta("index.php"); ?>"><?php echo icono("panel"); ?>Panel</a>
                <?php if (es_administrador()): ?>
                    <button type="button" class="menu__item" role="menuitem" data-abrir-modal="mapa-tecnico"><?php echo icono("codigo"); ?>Mapa técnico</button>
                <?php endif; ?>
                <form method="POST" action="<?php echo ruta("auth/logout.php"); ?>"><input type="hidden" name="csrf_token" value="<?php echo h(csrf_token()); ?>"><button class="menu__item" type="submit"><?php echo icono("salir"); ?>Cerrar sesión</button></form>
            </div>
        </div>
        <?php
    }
}

function layout_pie()
{
    $rol = rol_actual();
    $catalogo = nav_catalogo();
    $enlaces = [];

    $seleccion = [
        "administrador" => ["panel", "usuarios", "participantes", "cursos", "pagos", "reembolsos", "certificados", "reportes", "catalogo"],
        "instructor" => ["panel", "mis_cursos", "modulos", "lecciones", "catalogo"],
        "participante" => ["panel", "matriculas", "progreso", "pagos", "certificados", "catalogo"],
    ];

    if (isset($seleccion[$rol])) {
        foreach ($seleccion[$rol] as $clave) {
            $enlaces[] = [$catalogo[$clave][0], $catalogo[$clave][1]];
        }
    } else {
        $enlaces = [
            ["Catálogo de cursos", "cursos/catalogo.php"],
            ["Iniciar sesión", "auth/login.php"],
            ["Crear cuenta", "auth/registro.php"],
        ];
    }
    ?>
    <footer class="pie">
        <div class="pie__rejilla">
            <div class="pie__marca">
                <a class="marca" href="<?php echo ruta("index.php"); ?>"><?php echo signo_marca(); ?><span class="marca__nombre">Plataforma de Cursos</span></a>
                <p class="pie__texto">Cursos grabados con matrícula, pagos, evaluaciones, seguimiento del avance y certificados.</p>
            </div>
            <nav class="pie__columna" aria-label="Enlaces del pie">
                <p class="pie__titulo">Ir a</p>
                <ul class="pie__lista">
                    <?php foreach ($enlaces as $enlace): ?>
                        <li><a href="<?php echo ruta($enlace[1]); ?>"><?php echo h($enlace[0]); ?></a></li>
                    <?php endforeach; ?>
                </ul>
            </nav>
            <div class="pie__columna">
                <p class="pie__titulo">Tecnología</p>
                <ul class="pie__lista">
                    <li>PHP con sesiones</li>
                    <li>MySQL a través de PDO</li>
                    <li>CSS y JavaScript propios</li>
                </ul>
                <?php if (es_administrador()): ?>
                    <button type="button" class="boton boton--secundario boton--chico" data-abrir-modal="mapa-tecnico"><?php echo icono("codigo"); ?>Mapa técnico</button>
                <?php endif; ?>
            </div>
        </div>
        <div class="pie__base">
            <p>© <?php echo date("Y"); ?> Plataforma de Cursos</p>
            <a class="pie__arriba" href="#contenido"><?php echo icono("arriba", "icono icono--chico"); ?>Volver arriba</a>
        </div>
    </footer>
    <?php
}

function layout_mapa_tecnico()
{
    if (!es_administrador()) {
        return;
    }
    ?>
    <dialog class="lateral" id="mapa-tecnico" aria-labelledby="mapa-tecnico-titulo">
        <div class="lateral__cabecera">
            <div>
                <h2 class="lateral__titulo" id="mapa-tecnico-titulo">Mapa técnico</h2>
                <p class="lateral__resumen">Dónde está implementada cada funcionalidad.</p>
            </div>
            <button type="button" class="boton-icono" data-cerrar-modal aria-label="Cerrar mapa técnico"><?php echo icono("cerrar"); ?></button>
        </div>
        <div class="lateral__busqueda">
            <label class="solo-lectores" for="mapa-buscar">Buscar en el mapa técnico</label>
            <input type="search" id="mapa-buscar" placeholder="Buscar por nombre, archivo o tecnología" data-buscar-mapa autocomplete="off">
        </div>
        <div class="lateral__cuerpo">
            <?php foreach (mapa_secciones() as $seccion): ?>
                <section class="mapa__grupo" data-mapa-grupo>
                    <h3 class="mapa__titulo"><?php echo h($seccion["grupo"]); ?></h3>
                    <?php foreach ($seccion["items"] as $item): ?>
                        <article class="mapa__item" data-mapa-item>
                            <h4><?php echo h($item["nombre"]); ?></h4>
                            <dl>
                                <dt>Tecnología</dt>
                                <dd><?php echo h($item["tecnologia"]); ?></dd>
                                <dt>Archivo</dt>
                                <dd><code><?php echo h($item["archivo"]); ?></code></dd>
                                <dt>Función</dt>
                                <dd><?php echo h($item["funcion"]); ?></dd>
                            </dl>
                        </article>
                    <?php endforeach; ?>
                </section>
            <?php endforeach; ?>
            <p class="vacio__texto" data-mapa-vacio hidden>Ninguna funcionalidad coincide con la búsqueda.</p>
        </div>
    </dialog>
    <?php
}

function layout_inicio($op = [])
{
    $usuario = isset($_SESSION["usuario_id"]);
    $rol = rol_actual();
    $activo = $op["activo"] ?? "";
    $publico = !empty($op["publico"]) && !$usuario;
    $catalogo = nav_catalogo();
    $GLOBALS["layout_publico"] = $publico;

    layout_cabeza($op, $publico ? "es-publico" : "es-app");

    if ($publico) {
        ?>
<div class="publico">
    <header class="barra-superior barra-superior--publica">
        <a class="marca" href="<?php echo ruta("cursos/catalogo.php"); ?>"><?php echo signo_marca(); ?><span class="marca__nombre">Plataforma de Cursos</span></a>
        <div class="barra-superior__acciones">
            <?php layout_controles(false); ?>
            <a class="boton boton--fantasma boton--chico" href="<?php echo ruta("auth/login.php"); ?>">Iniciar sesión</a>
            <a class="boton boton--primario boton--chico" href="<?php echo ruta("auth/registro.php"); ?>">Crear cuenta</a>
        </div>
    </header>
    <main class="contenido contenido--ancho" id="contenido" tabindex="-1">
        <?php
    } else {
        $migas = $op["migas"] ?? null;

        if ($migas === null) {
            $migas = [["Panel", "index.php"]];

            if ($activo !== "" && $activo !== "panel" && isset($catalogo[$activo])) {
                foreach (nav_grupos($rol) as $grupo) {
                    if (in_array($activo, $grupo[1], true) && $grupo[0] !== "") {
                        $migas[] = [$grupo[0], null];
                    }
                }
                $migas[] = [$catalogo[$activo][0], null];
            } elseif ($activo === "panel") {
                $migas = [["Panel", null]];
            }
        }
        ?>
<div class="shell">
    <aside class="barra-lateral" id="barra-lateral" aria-label="Menú principal">
        <div class="barra-lateral__cabeza">
            <a class="marca" href="<?php echo ruta("index.php"); ?>"><?php echo signo_marca(); ?><span class="marca__nombre">Plataforma de Cursos</span></a>
        </div>
        <nav class="nav">
            <?php foreach (nav_grupos($rol) as $grupo): ?>
                <div class="nav__grupo">
                    <?php if ($grupo[0] !== ""): ?>
                        <p class="nav__titulo"><?php echo h($grupo[0]); ?></p>
                    <?php endif; ?>
                    <ul>
                        <?php foreach ($grupo[1] as $clave): $item = $catalogo[$clave]; ?>
                            <li>
                                <a class="nav__enlace" href="<?php echo ruta($item[1]); ?>" data-etiqueta="<?php echo h($item[0]); ?>"<?php echo $clave === $activo ? ' aria-current="page"' : ""; ?>>
                                    <?php echo icono($item[2]); ?>
                                    <span class="nav__texto"><?php echo h($item[0]); ?></span>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endforeach; ?>
        </nav>
        <button type="button" class="nav__compactar" data-alternar-nav aria-label="Contraer menú" aria-pressed="false">
            <?php echo icono("compactar"); ?>
            <span class="nav__texto">Contraer menú</span>
        </button>
    </aside>
    <div class="velo" data-cerrar-menu hidden></div>

    <div class="columna">
        <header class="barra-superior">
            <button type="button" class="boton-icono barra-superior__menu" data-abrir-menu aria-controls="barra-lateral" aria-expanded="false" aria-label="Abrir menú"><?php echo icono("menu"); ?></button>
            <nav class="migas" aria-label="Ruta de navegación">
                <ol>
                    <?php foreach ($migas as $i => $miga): $ultima = $i === count($migas) - 1; ?>
                        <li<?php echo $ultima ? ' aria-current="page"' : ""; ?>>
                            <?php if (!$ultima && $miga[1] !== null): ?>
                                <a href="<?php echo ruta($miga[1]); ?>"><?php echo h($miga[0]); ?></a>
                            <?php else: ?>
                                <span><?php echo h($miga[0]); ?></span>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ol>
            </nav>
            <div class="barra-superior__acciones">
                <?php layout_controles(true); ?>
            </div>
        </header>
        <main class="contenido" id="contenido" tabindex="-1">
        <?php
    }

    if (empty($op["sin_encabezado"])) {
        ?>
            <div class="pagina__cabecera">
                <div class="pagina__titulos">
                    <h1 class="pagina__titulo"><?php echo h($op["titulo"] ?? ""); ?></h1>
                    <?php if (!empty($op["resumen"])): ?>
                        <p class="pagina__resumen"><?php echo h($op["resumen"]); ?></p>
                    <?php endif; ?>
                    <?php if (!empty($op["nota"])) { nota_tecnica($op["nota"]); } ?>
                </div>
                <?php if (!empty($op["acciones"])): ?>
                    <div class="pagina__acciones"><?php echo $op["acciones"]; ?></div>
                <?php endif; ?>
            </div>
        <?php
    }
}

function layout_fin()
{
    $publico = !empty($GLOBALS["layout_publico"]);
    ?>
        </main>
        <?php layout_pie(); ?>
    <?php if ($publico): ?>
</div>
    <?php else: ?>
    </div>
</div>
    <?php endif; ?>
    <?php layout_mapa_tecnico(); ?>
</body>
</html>
    <?php
}

function layout_auth_inicio($op = [])
{
    layout_cabeza($op, "es-auth");
    $ancho = ($op["ancho"] ?? "angosto") === "ancho" ? " auth__tarjeta--ancha" : "";
    ?>
<div class="auth">
    <div class="auth__marca">
        <a class="marca" href="<?php echo ruta("cursos/catalogo.php"); ?>"><?php echo signo_marca(); ?><span class="marca__nombre">Plataforma de Cursos</span></a>
        <div class="auth__mensaje">
            <p class="auth__lema">Aprende a tu propio ritmo con cursos grabados.</p>
            <p class="auth__apoyo">Matricúlate, avanza lección a lección, resuelve evaluaciones y obtén tu certificado.</p>
            <a class="auth__enlace" href="<?php echo ruta("cursos/catalogo.php"); ?>">Explorar el catálogo</a>
        </div>
        <svg class="auth__anillo" viewBox="0 0 400 400" aria-hidden="true" focusable="false">
            <circle cx="200" cy="200" r="190" fill="none" stroke="var(--linea)" stroke-width="1.5"/>
            <circle cx="200" cy="200" r="150" fill="none" stroke="var(--linea-fuerte)" stroke-width="1.5" stroke-dasharray="2 9"/>
            <circle class="auth__arco" cx="200" cy="200" r="110" fill="none" stroke="var(--acento)" stroke-width="10" stroke-linecap="round" stroke-dasharray="520 692" transform="rotate(-70 200 200)"/>
            <circle cx="200" cy="200" r="13" fill="var(--texto)"/>
        </svg>
    </div>
    <div class="auth__panel">
        <div class="auth__controles"><?php layout_controles(false); ?></div>
        <main class="auth__tarjeta<?php echo $ancho; ?>" id="contenido" tabindex="-1">
    <?php
}

function layout_auth_fin()
{
    ?>
        </main>
    </div>
</div>
</body>
</html>
    <?php
}

function pagina_error($codigo, $titulo, $texto)
{
    http_response_code($codigo);

    $usuario = isset($_SESSION["usuario_id"]);

    layout_inicio([
        "titulo" => $titulo,
        "publico" => true,
        "migas" => [["Panel", "index.php"], [$titulo, null]],
        "sin_encabezado" => true,
    ]);
    ?>
    <section class="estado-pagina">
        <h1 class="estado-pagina__titulo"><?php echo h($titulo); ?></h1>
        <p class="estado-pagina__texto"><?php echo h($texto); ?></p>
        <a class="boton boton--primario" href="<?php echo ruta($usuario ? "index.php" : "auth/login.php"); ?>"><?php echo $usuario ? "Volver al panel" : "Iniciar sesión"; ?></a>
    </section>
    <?php
    layout_fin();
}
