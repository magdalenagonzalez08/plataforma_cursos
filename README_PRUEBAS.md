# Guía de pruebas de la Plataforma de Cursos

## Cuentas locales

Las cuentas previstas para la base de datos entregada son:

| Correo | Rol | Contraseña |
|---|---|---|
| `admin@plataforma.local` | Administrador | La definida en `configurar_admin.php` |
| `participante@plataforma.local` | Participante | La definida en `configurar_admin.php` |
| `instructor@plataforma.local` | Instructor | La definida en `configurar_admin.php` |

Las contraseñas se configuran desde localhost cuando `password_hash` conserva `PENDIENTE_HASH_PHP`. No se incluye una contraseña común ni se reemplazan hashes existentes.

## Rutas principales

| Función | Ruta |
|---|---|
| Inicio de sesión | `auth/login.php` |
| Registro de participante | `auth/registro.php` |
| Recuperar contraseña | `auth/recuperar.php` |
| Inicializar cuentas de demostración | `configurar_admin.php` |
| Categorías | `categorias/index.php` |
| Cursos | `cursos/index.php` |
| Catálogo | `cursos/catalogo.php` |
| Módulos | `cursos/modulos.php` |
| Lecciones | `cursos/lecciones.php` |
| Instructores y asignaciones | `instructores/index.php` |
| Evaluaciones | `evaluaciones/index.php` |
| Preguntas | `evaluaciones/preguntas.php` |
| Resolver evaluación | `evaluaciones/resolver.php?id=ID` |
| Revisar respuestas cortas | `evaluaciones/revisar.php` |
| Matrículas | `matriculas/index.php` |
| Pagos | `pagos/index.php` |
| Reembolsos | `reembolsos/index.php` |
| Progreso | `progreso/index.php` |
| Certificados | `certificados/index.php` |
| Verificar certificado | `certificados/verificar.php` |
| Reportes | `reportes/index.php` |
| Usuarios y roles | `usuarios/index.php` |
| Participantes | `participantes/index.php` |

## Casos de prueba para ejecutar en AppServ

Los siguientes procedimientos describen las comprobaciones funcionales que deben ejecutarse contra la base de datos local. El resultado de integración se marca como **Pendiente de ejecución en AppServ** porque este entorno de revisión no dispone del controlador `pdo_mysql` ni de acceso al MySQL de tu equipo.

| ID | Procedimiento | Resultado esperado | Estado de integración |
|---|---|---|---|
| T01 | Inicia sesión con las tres cuentas de laboratorio. | Cada cuenta accede con su rol correspondiente. | Pendiente de ejecución en AppServ |
| T02 | Como administrador, registra y edita un participante. | El perfil se guarda y los datos se muestran actualizados. | Pendiente de ejecución en AppServ |
| T03 | Intenta registrar una identificación que ya existe. | La operación se rechaza y conserva el registro anterior. | Pendiente de ejecución en AppServ |
| T04 | Crea, edita y elimina una categoría sin cursos asociados. | Las tres operaciones se completan; eliminar no exige enviar el nombre. | Pendiente de ejecución en AppServ |
| T05 | Desactiva y vuelve a activar una categoría. | El estado cambia y se conserva el registro. | Pendiente de ejecución en AppServ |
| T06 | Crea un curso en borrador, edítalo y elimínalo sin dependencias. | Los botones ejecutan las operaciones correspondientes. | Pendiente de ejecución en AppServ |
| T07 | Intenta publicar un curso sin responsable. | La publicación se rechaza con una indicación para asignarlo. | Pendiente de ejecución en AppServ |
| T08 | Asigna un instructor activo como responsable y publica el curso. | La asignación queda registrada y la publicación se permite. | Pendiente de ejecución en AppServ |
| T09 | Intenta desasignar al responsable único de un curso publicado. | La operación se rechaza hasta asignar otro responsable activo. | Pendiente de ejecución en AppServ |
| T10 | Como instructor, abre módulos y lecciones de un curso asignado. | Puede consultar y administrar esos recursos. | Pendiente de ejecución en AppServ |
| T11 | Como instructor, altera el ID para editar o eliminar un recurso de un curso ajeno. | El servidor rechaza la operación con acceso prohibido. | Pendiente de ejecución en AppServ |
| T12 | Registra, edita y elimina módulos y lecciones sin dependencias. | Las operaciones se completan; las referencias existentes se protegen. | Pendiente de ejecución en AppServ |
| T13 | Cambia un usuario de participante a instructor y viceversa. | El perfil requerido se crea y el perfil histórico anterior se conserva. | Pendiente de ejecución en AppServ |
| T14 | Intenta desactivar o cambiar el rol del último administrador activo. | El sistema impide dejar la plataforma sin administrador activo. | Pendiente de ejecución en AppServ |
| T15 | Matricula un participante en un curso gratuito publicado. | La matrícula se activa sin solicitar pago y guarda el precio vigente. | Pendiente de ejecución en AppServ |
| T16 | Matricula un participante en un curso de pago publicado. | Se crea una preinscripción con el precio vigente, sin activar el acceso. | Pendiente de ejecución en AppServ |
| T17 | Intenta repetir una matrícula vigente. | La restricción existente impide duplicarla y la aplicación informa el motivo. | Pendiente de ejecución en AppServ |
| T18 | Registra dos pagos pendientes para una misma preinscripción. | El segundo registro se rechaza. | Pendiente de ejecución en AppServ |
| T19 | Aprueba y rechaza pagos desde la cuenta administradora. | Solo se procesan pagos pendientes; la aprobación válida activa la matrícula. | Pendiente de ejecución en AppServ |
| T20 | Solicita, aprueba y procesa un reembolso; prueba también rechazar una solicitud. | Solo se permiten las transiciones válidas y el total no supera el pago original. | Pendiente de ejecución en AppServ |
| T21 | Resuelve preguntas de selección única, múltiple y verdadero/falso. | Se validan las opciones pertenecientes a cada pregunta y se calcula el puntaje objetivo. | Pendiente de ejecución en AppServ |
| T22 | Envía una respuesta corta y revisa el intento como instructor asignado. | El intento queda pendiente; al revisar todas las respuestas se calcula la nota y se cierra. | Pendiente de ejecución en AppServ |
| T23 | Supera el límite de intentos de una evaluación. | El siguiente intento se rechaza. | Pendiente de ejecución en AppServ |
| T24 | Registra actividad de una lección y repite la operación antes y después del tiempo requerido. | El avance se calcula en el servidor; no se aceptan porcentajes ni estados enviados por el navegador. | Pendiente de ejecución en AppServ |
| T25 | Intenta completar una matrícula y emitir un certificado sin cumplir todos los requisitos. | Se rechaza la finalización y la emisión. | Pendiente de ejecución en AppServ |
| T26 | Completa todas las lecciones obligatorias y aprueba la evaluación final. | La matrícula se completa automáticamente y puede emitirse un certificado único. | Pendiente de ejecución en AppServ |
| T27 | Verifica un certificado vigente y luego uno revocado. | Ambos códigos se pueden consultar; el revocado indica su estado y motivo. | Pendiente de ejecución en AppServ |
| T28 | Abre el módulo de reportes como administrador. | Aparecen las seis tablas con información obtenida mediante consultas SQL. | Pendiente de ejecución en AppServ |
| T29 | Envía un formulario POST sin token CSRF válido. | La solicitud se rechaza con código HTTP 419. | Pendiente de ejecución en AppServ |
| T30 | Intenta acceder a `configurar_admin.php` y a un diagnóstico desde otro equipo. | El configurador responde como no disponible y no existe el archivo público de diagnóstico. | Pendiente de ejecución en AppServ |
| T31 | Solicita recuperación de contraseña desde localhost. | Se muestra un enlace de un solo uso, con vencimiento de 30 minutos, sin depender de SMTP. | Pendiente de ejecución en AppServ |
| T32 | Intenta enviar una solicitud de progreso con `porcentaje_avance=100` o `estado=completada`. | Esos valores no se utilizan; el servidor calcula el tiempo y la condición de finalización. | Pendiente de ejecución en AppServ |
| T33 | Mantén abierta una sesión y cambia el rol o desactiva la cuenta desde otra sesión administradora. | El siguiente acceso protegido consulta el estado y rol actuales; revoca el acceso o aplica el nuevo rol sin conservar permisos anteriores. | Pendiente de ejecución en AppServ |

## Comprobaciones estáticas efectuadas en esta entrega

- Se ejecutó `php -l` sobre los 33 archivos PHP incluidos: todos pasaron la comprobación de sintaxis.
- Se revisó que los formularios POST del proyecto incluyan el token CSRF.
- Se revisó el orden de captura de `PDOException` antes de `Exception` en los controladores que usan ambas excepciones.
- Se confirmó que el proyecto no contiene instrucciones PHP para crear, alterar, truncar o eliminar tablas o bases de datos.
- Se retiró `probar_conexion.php`.

## Límite de verificación

No se pudo ejecutar una prueba de integración contra MySQL: el entorno de revisión no tiene instalado `pdo_mysql`, y no hay conexión con el servicio MySQL de AppServ en tu equipo. Por tanto, los casos T01 a T32 no se presentan como superados. Deben ejecutarse en la instalación local para confirmar consultas, restricciones, datos y comportamiento en navegador.
