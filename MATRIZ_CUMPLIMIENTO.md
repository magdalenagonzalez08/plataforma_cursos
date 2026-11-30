# Matriz de cumplimiento y verificación

| Requisito | Implementación en el código | Revisión estática | Prueba real en AppServ |
|---|---|---|---|
| Protección del configurador y archivos de diagnóstico | Configurador limitado a localhost; diagnóstico público retirado; directorios internos protegidos. | Revisado | Pendiente |
| Permisos por curso para instructores | Validación de asignación en servidor en módulos, lecciones, evaluaciones y preguntas. | Revisado | Pendiente |
| Eliminación y activación de categorías | Validación por acción; eliminación no depende del nombre; botones de estado. | Revisado | Pendiente |
| Edición y eliminación de cursos | Acciones visibles; edición de datos y estado; eliminación sujeta a relaciones. | Revisado | Pendiente |
| Instructor responsable para publicar | Categoría activa y responsable con perfil, rol y cuenta activa. | Revisado | Pendiente |
| Protección del responsable | Cambio de responsable transaccional; bloqueo de desasignación y de cambios de rol/estado incompatibles. | Revisado | Pendiente |
| Preguntas múltiples y respuestas cortas | Validación de pertenencia de opciones, selección múltiple y revisión manual de puntajes. | Revisado | Pendiente |
| Finalización automática de matrículas | Evaluación de lecciones obligatorias y finales aprobadas al cambiar progreso o cerrar evaluación. | Revisado | Pendiente |
| Certificados | Comprobación de matrícula completada, lecciones obligatorias, evaluación final aprobada y certificado único. | Revisado | Pendiente |
| Pagos pendientes duplicados | Bloqueo de matrícula y revisión de pagos pendientes o aprobados antes de insertar. | Revisado | Pendiente |
| Reembolsos | Transiciones solicitada/aprobada/rechazada/procesada, límites por pago y transacciones con bloqueos. | Revisado | Pendiente |
| Sincronización de roles y perfiles | Creación de perfil faltante en transacción, conservación de perfiles históricos y actualización del rol vigente en cada acceso protegido. | Revisado | Pendiente |
| Protección CSRF | Verificación central para solicitudes POST y token en formularios. | Revisado | Pendiente |
| Orden de bloques catch | `PDOException` se captura antes de `Exception` en los controladores revisados. | Revisado | Pendiente |
| Seis reportes del laboratorio | Seis consultas SQL con tablas de participantes, cursos, aprobaciones/certificados, historial, pagos y categorías. | Revisado | Pendiente |
| Recuperación de contraseña local | Token aleatorio, hash almacenado, expiración, invalidación y enlace local sin SMTP. | Revisado | Pendiente |
| Protección del progreso | El servidor calcula el avance con marcas de tiempo; el POST no acepta porcentajes o estados arbitrarios. | Revisado | Pendiente |
| Integridad de MySQL | No se incorporan instrucciones de modificación estructural; se conserva la configuración de conexión recibida. | Revisado | No se ejecutó contra la instancia local |

## Interpretación del estado

“Revisado” significa que la lógica y los archivos fueron inspeccionados y que la sintaxis PHP fue comprobada. “Pendiente” significa que el comportamiento debe probarse contra la base de datos real en AppServ. No se marca ninguna prueba de integración como aprobada porque este entorno no cuenta con el controlador PDO para MySQL ni acceso a tu servidor local.
