<?php

function mapa_notas()
{
    return [
        "acceso" => [
            "titulo" => "Inicio de sesión",
            "texto" => "El correo se busca entre los usuarios activos y la contraseña se compara con un hash guardado, nunca con el texto original. Al entrar, PHP genera un identificador de sesión nuevo y conserva tu id, tu nombre y tu rol.",
            "tablas" => "usuarios, usuario_rol, roles",
            "archivo" => "auth/login.php · includes/sesion.php",
        ],
        "registro" => [
            "titulo" => "Registro de participantes",
            "texto" => "El alta crea tres registros en una sola transacción: la cuenta, el perfil de participante y el rol. Si un paso falla, no se guarda ninguno.",
            "tablas" => "usuarios, participantes, usuario_rol",
            "archivo" => "auth/registro.php",
        ],
        "catalogo" => [
            "titulo" => "Catálogo público",
            "texto" => "Muestra solo los cursos con estado publicado, unidos a su categoría. No necesita iniciar sesión.",
            "tablas" => "cursos, categorias",
            "archivo" => "cursos/catalogo.php",
        ],
        "categorias" => [
            "titulo" => "Categorías",
            "texto" => "Agrupan los cursos por área. El nombre es único y la base de datos rechaza los duplicados.",
            "tablas" => "categorias",
            "archivo" => "categorias/index.php",
        ],
        "cursos" => [
            "titulo" => "Cursos",
            "texto" => "Cada curso pertenece a una categoría y tiene un estado: borrador, publicado o archivado. Solo los publicados aparecen en el catálogo y admiten matrícula.",
            "tablas" => "cursos, categorias",
            "archivo" => "cursos/index.php",
        ],
        "modulos" => [
            "titulo" => "Módulos",
            "texto" => "Dividen un curso en secciones. El campo orden define la secuencia en la que se presentan.",
            "tablas" => "modulos, cursos",
            "archivo" => "cursos/modulos.php",
        ],
        "lecciones" => [
            "titulo" => "Lecciones",
            "texto" => "Cada lección cuelga de un módulo y toma su curso de él al guardarse, así lección, módulo y curso no pueden quedar desalineados. El tipo puede ser video, documento, enlace o texto.",
            "tablas" => "lecciones, modulos",
            "archivo" => "cursos/lecciones.php",
        ],
        "instructores" => [
            "titulo" => "Asignación de instructores",
            "texto" => "La relación entre cursos e instructores se guarda aparte. Un curso admite varios instructores, pero solo uno como responsable: la base de datos lo garantiza con un índice único.",
            "tablas" => "curso_instructor, instructores, usuarios, cursos",
            "archivo" => "instructores/index.php",
        ],
        "mis_cursos" => [
            "titulo" => "Mis cursos",
            "texto" => "Lista los cursos que tienes asignados y si participas como responsable o como colaborador.",
            "tablas" => "curso_instructor, cursos",
            "archivo" => "instructores/mis_cursos.php",
        ],
        "matriculas" => [
            "titulo" => "Cómo se relaciona el participante con el curso",
            "texto" => "La matrícula une a un participante con un curso. Si el curso es gratuito se activa al instante; si tiene precio queda en preinscripción hasta que se apruebe el pago. El precio se copia a la matrícula, así que un cambio posterior en el curso no altera lo ya contratado. La base de datos impide tener dos matrículas vigentes del mismo curso.",
            "tablas" => "matriculas, cursos",
            "archivo" => "matriculas/index.php",
        ],
        "pagos" => [
            "titulo" => "Registro y seguimiento de pagos",
            "texto" => "El participante indica el método y una referencia; el pago queda pendiente de verificación. Los métodos disponibles se leen del propio campo de la base de datos, de modo que siempre coinciden con los permitidos.",
            "tablas" => "pagos, matriculas",
            "archivo" => "pagos/index.php",
        ],
        "pagos_aprobacion" => [
            "titulo" => "Aprobación de pagos",
            "texto" => "Al aprobar, una transacción bloquea el pago, lo marca como aprobado y activa la matrícula. Si algún paso falla, se revierte todo y nada queda a medias.",
            "tablas" => "pagos, matriculas",
            "archivo" => "pagos/index.php",
        ],
        "evaluaciones" => [
            "titulo" => "Evaluaciones",
            "texto" => "Una evaluación pertenece a un curso y define la nota mínima y los intentos máximos. Puede ser diagnóstica, práctica o final; la final es la que se exige para emitir el certificado.",
            "tablas" => "evaluaciones, cursos",
            "archivo" => "evaluaciones/index.php",
        ],
        "preguntas" => [
            "titulo" => "Banco de preguntas",
            "texto" => "La pregunta y sus opciones se guardan juntas en una transacción. Las de respuesta corta no tienen opciones y las de selección única exigen exactamente una correcta.",
            "tablas" => "preguntas, opciones_pregunta",
            "archivo" => "evaluaciones/preguntas.php",
        ],
        "resolver" => [
            "titulo" => "Cómo se guardan intentos y resultados",
            "texto" => "Cada envío crea un intento numerado. Las respuestas se guardan una por pregunta, junto con las opciones elegidas, y la nota es el puntaje obtenido sobre el total. La matrícula se bloquea durante el envío para respetar el máximo de intentos. Las respuestas cortas se guardan sin puntaje automático.",
            "tablas" => "intentos_evaluacion, respuestas_intento, respuesta_opcion",
            "archivo" => "evaluaciones/resolver.php",
        ],
        "progreso" => [
            "titulo" => "Seguimiento del avance",
            "texto" => "Cada lección tiene una única fila de progreso por matrícula. Guardar de nuevo la actualiza en lugar de duplicarla. Al marcarla como completada el avance pasa a 100 % y se registra la fecha.",
            "tablas" => "progreso_leccion, lecciones, matriculas",
            "archivo" => "progreso/index.php",
        ],
        "certificados" => [
            "titulo" => "Condiciones para emitir un certificado",
            "texto" => "Se emite solo si la matrícula está completada, existe un intento aprobado de la evaluación final y la matrícula aún no tiene certificado. El código se genera al azar y es único.",
            "tablas" => "certificados, matriculas, evaluaciones, intentos_evaluacion",
            "archivo" => "certificados/index.php",
        ],
        "reportes" => [
            "titulo" => "Origen de los reportes",
            "texto" => "Los totales salen de consultas de agregación sobre la base de datos en cada carga de la página. No hay cifras de ejemplo.",
            "tablas" => "participantes, cursos, matriculas, certificados, pagos",
            "archivo" => "reportes/index.php",
        ],
    ];
}

function mapa_secciones()
{
    return [
        [
            "grupo" => "Acceso y datos",
            "items" => [
                [
                    "nombre" => "Sistema de autenticación",
                    "tecnologia" => "PHP y sesiones",
                    "archivo" => "includes/sesion.php · auth/login.php · auth/logout.php",
                    "funcion" => "Control de acceso y roles.",
                ],
                [
                    "nombre" => "Conexión a base de datos",
                    "tecnologia" => "PHP PDO y MySQL",
                    "archivo" => "config/conexion.php",
                    "funcion" => "Comunicación con la base de datos mediante sentencias preparadas.",
                ],
                [
                    "nombre" => "Registro de participantes",
                    "tecnologia" => "PHP, PDO y transacciones",
                    "archivo" => "auth/registro.php",
                    "funcion" => "Alta de cuenta, perfil y rol en una sola operación.",
                ],
            ],
        ],
        [
            "grupo" => "Contenido",
            "items" => [
                [
                    "nombre" => "Catálogo público",
                    "tecnologia" => "PHP y PDO",
                    "archivo" => "cursos/catalogo.php",
                    "funcion" => "Listado de cursos publicados.",
                ],
                [
                    "nombre" => "Categorías y cursos",
                    "tecnologia" => "PHP y PDO",
                    "archivo" => "categorias/index.php · cursos/index.php",
                    "funcion" => "Alta y consulta de categorías y cursos.",
                ],
                [
                    "nombre" => "Módulos y lecciones",
                    "tecnologia" => "PHP y PDO",
                    "archivo" => "cursos/modulos.php · cursos/lecciones.php",
                    "funcion" => "Estructura ordenada del contenido de cada curso.",
                ],
                [
                    "nombre" => "Instructores",
                    "tecnologia" => "PHP y PDO",
                    "archivo" => "instructores/index.php · instructores/mis_cursos.php",
                    "funcion" => "Asignación de instructores y vista de sus cursos.",
                ],
            ],
        ],
        [
            "grupo" => "Participación",
            "items" => [
                [
                    "nombre" => "Matrículas",
                    "tecnologia" => "PHP y PDO",
                    "archivo" => "matriculas/index.php",
                    "funcion" => "Inscripción a cursos publicados e historial del participante.",
                ],
                [
                    "nombre" => "Pagos",
                    "tecnologia" => "PHP, PDO y transacciones",
                    "archivo" => "pagos/index.php",
                    "funcion" => "Registro de pagos y aprobación que activa la matrícula.",
                ],
                [
                    "nombre" => "Progreso",
                    "tecnologia" => "PHP y PDO",
                    "archivo" => "progreso/index.php",
                    "funcion" => "Avance por lección de cada matrícula activa.",
                ],
            ],
        ],
        [
            "grupo" => "Evaluación y reconocimiento",
            "items" => [
                [
                    "nombre" => "Evaluaciones y preguntas",
                    "tecnologia" => "PHP, PDO y transacciones",
                    "archivo" => "evaluaciones/index.php · evaluaciones/preguntas.php",
                    "funcion" => "Definición de evaluaciones y banco de preguntas.",
                ],
                [
                    "nombre" => "Resolución de evaluaciones",
                    "tecnologia" => "PHP, PDO y transacciones",
                    "archivo" => "evaluaciones/resolver.php",
                    "funcion" => "Registro y calificación de intentos.",
                ],
                [
                    "nombre" => "Certificados",
                    "tecnologia" => "PHP, PDO y transacciones",
                    "archivo" => "certificados/index.php",
                    "funcion" => "Emisión y consulta de certificados.",
                ],
                [
                    "nombre" => "Reportes",
                    "tecnologia" => "PHP y consultas de agregación",
                    "archivo" => "reportes/index.php",
                    "funcion" => "Totales de participantes, cursos, matrículas y pagos.",
                ],
            ],
        ],
        [
            "grupo" => "Interfaz",
            "items" => [
                [
                    "nombre" => "Estructura compartida",
                    "tecnologia" => "PHP",
                    "archivo" => "includes/layout.php",
                    "funcion" => "Menú lateral, encabezado, pie y componentes comunes de todas las páginas.",
                ],
                [
                    "nombre" => "Sistema de diseño",
                    "tecnologia" => "CSS con variables",
                    "archivo" => "assets/css/app.css",
                    "funcion" => "Colores, tipografía, espaciados, sombras y componentes. Modo claro y oscuro.",
                ],
                [
                    "nombre" => "Comportamiento de la interfaz",
                    "tecnologia" => "JavaScript sin dependencias",
                    "archivo" => "assets/js/app.js",
                    "funcion" => "Tema, menú, notas técnicas, ventanas modales y filtros.",
                ],
                [
                    "nombre" => "Notas y mapa técnico",
                    "tecnologia" => "PHP",
                    "archivo" => "includes/mapa_tecnico.php",
                    "funcion" => "Textos de las explicaciones que ves en cada módulo.",
                ],
            ],
        ],
    ];
}
