# Instalación local en AppServ

## Requisitos

- AppServ con Apache y MySQL activos.
- PHP 8.0 o superior, con `PDO` y `pdo_mysql` habilitados.
- La base de datos existente `plataforma_cursos`.
- El usuario y la contraseña de conexión que ya funcionan en tu instalación.

## Instalación

1. Descomprime la carpeta `plataforma_cursos` dentro de `C:\AppServ\www\`.
2. Comprueba que el archivo `index.php` quede en `C:\AppServ\www\plataforma_cursos\index.php`.
3. Inicia Apache y MySQL desde AppServ.
4. Conserva la base de datos `plataforma_cursos` que ya utilizas. **No importes nuevamente el archivo SQL y no ejecutes scripts de creación o modificación de tablas.**
5. Abre `http://localhost/plataforma_cursos/`.

La ruta base se calcula según la ubicación de la carpeta dentro de `DocumentRoot`; por ello, el nombre de carpeta puede variar. La dirección anterior corresponde a la ubicación recomendada.

## Inicialización de las cuentas de demostración

En la base de datos entregada, las cuentas de laboratorio pueden conservar el valor `PENDIENTE_HASH_PHP`. Cuando esto ocurra, abre desde el mismo equipo:

`http://localhost/plataforma_cursos/configurar_admin.php`

Define una contraseña de al menos ocho caracteres para cada cuenta pendiente. El procedimiento utiliza `password_hash()`, solo admite solicitudes desde localhost y únicamente actualiza cuentas que todavía tengan el valor pendiente. No reemplaza contraseñas que ya estén inicializadas. Cuando no queden cuentas pendientes, el formulario deja de estar disponible.

Cuentas previstas en el SQL proporcionado:

| Correo | Rol |
|---|---|
| `admin@plataforma.local` | Administrador |
| `participante@plataforma.local` | Participante |
| `instructor@plataforma.local` | Instructor |

Las contraseñas no vienen predeterminadas en esta entrega: se establecen durante el procedimiento local de inicialización.

## Recuperación de contraseña sin SMTP

En una instalación local, abre la opción de recuperación de contraseña desde el inicio de sesión. Introduce el correo de la cuenta. Si está registrado y activo, la aplicación mostrará en esa misma pantalla un enlace temporal para restablecer la contraseña. El enlace vence a los 30 minutos y solo puede utilizarse una vez. No se envía un correo ni se requiere configurar SMTP para esta demostración.

El enlace local se muestra únicamente cuando la solicitud procede de localhost. Fuera de ese entorno, no se expone el enlace de prueba.

## Archivos protegidos

- `probar_conexion.php` fue retirado del proyecto.
- El acceso HTTP directo a `config/` e `includes/` está restringido mediante `.htaccess`.
- `configurar_admin.php` solo responde a solicitudes locales y deja de ofrecer inicialización cuando ya no hay contraseñas pendientes.

## Conservación de la base de datos

Esta versión trabaja con las tablas y columnas existentes. No requiere volver a importar el SQL ni cambiar tablas, columnas, tipos, ENUM, índices, claves o restricciones. La configuración de conexión conserva los valores de la versión recibida.
