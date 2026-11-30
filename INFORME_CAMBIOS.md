# Informe de cambios

## Archivos modificados

- `config/conexion.php`: manejo de errores de conexión sin mostrar detalles internos y uso de consultas preparadas nativas, conservando los parámetros de conexión recibidos.
- `includes/sesion.php`: configuración de sesión, protección CSRF centralizada, validación del estado y rol actual de la cuenta en cada acceso protegido y funciones de autorización por curso.
- `includes/layout.php`: cálculo dinámico de la ruta base y cierre de sesión mediante POST con token CSRF.
- `includes/academico.php`: validación de requisitos académicos, actualización automática de matrículas y comprobación de elegibilidad para certificados.
- `categorias/index.php`: corrección de eliminación y controles de activación/desactivación.
- `cursos/index.php`: edición, eliminación protegida, control de categoría activa y validación transaccional del instructor responsable al publicar.
- `cursos/modulos.php` y `cursos/lecciones.php`: validación de propiedad del curso en las operaciones de lectura y escritura para instructores.
- `cursos/catalogo.php`: exclusión de cursos cuya categoría está inactiva.
- `instructores/index.php`: sincronización de rol y perfil, validación de cuenta y rol de instructor, asignación transaccional y protección del responsable.
- `usuarios/index.php`: sincronización de roles y perfiles, conservación de perfiles históricos y protección del último administrador y de instructores asignados.
- `participantes/index.php`: validación del perfil, sincronización de rol, control de estado y protección de cuentas con otros permisos.
- `evaluaciones/index.php` y `evaluaciones/preguntas.php`: autorización por curso y protección de preguntas con respuestas históricas.
- `evaluaciones/resolver.php`: validación de preguntas obligatorias, opciones pertenecientes a la pregunta, intentos y respuestas múltiples; integración de revisión manual.
- `evaluaciones/revisar.php`: revisión manual transaccional de respuestas cortas y cálculo de la calificación final.
- `progreso/index.php`: cálculo de progreso desde el servidor sin aceptar porcentajes o estados enviados por el participante.
- `matriculas/index.php`: validación de participantes, cursos publicados, categoría activa, precio aplicado, duplicidad y requisitos académicos antes de completar.
- `pagos/index.php`: prevención de pagos pendientes duplicados y aprobación controlada.
- `reembolsos/index.php`: transiciones válidas, control de importes y operaciones transaccionales.
- `certificados/index.php`: verificación integral de requisitos, emisión única y revocación con motivo.
- `auth/login.php`, `auth/logout.php` y `auth/registro.php`: CSRF, regeneración de sesión, cierre por POST y validación de registro.
- `auth/recuperar.php` y `auth/restablecer.php`: recuperación local sin SMTP, hash del token, vencimiento, invalidación y uso único.
- `reportes/index.php`: seis reportes SQL con tablas detalladas.
- `configurar_admin.php`: inicialización de cuentas de demostración limitada a localhost y a hashes pendientes.

## Archivos agregados

- `includes/academico.php`
- `evaluaciones/revisar.php`
- `config/.htaccess`
- `includes/.htaccess`
- `README_INSTALACION.md`
- `README_PRUEBAS.md`
- `MATRIZ_CUMPLIMIENTO.md`
- `INFORME_CAMBIOS.md`

## Archivo retirado

- `probar_conexion.php`: eliminado de la entrega pública.

## Archivos visuales conservados

Se conservaron las hojas de estilo, scripts, imágenes, fuentes, favicon, estructura de navegación y componentes visuales del proyecto recibido. No se realizó un rediseño.

## Base de datos

No se agregó ningún script de modificación estructural. No se modificaron tablas, columnas, ENUM, claves, índices, restricciones ni registros del SQL suministrado. La instalación no requiere volver a importar el SQL.

## Verificación realizada

Los 33 archivos PHP pasaron `php -l`. No se pudo ejecutar integración contra MySQL/AppServ porque el entorno de revisión no dispone del controlador `pdo_mysql` ni tiene acceso a la instancia local. Los casos funcionales pendientes se describen en `README_PRUEBAS.md`.
