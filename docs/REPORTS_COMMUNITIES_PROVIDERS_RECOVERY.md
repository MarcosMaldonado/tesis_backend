# Informes, comunidades, proveedores y recuperación de cuentas

## Informes

- `GET /api/reportes/resumen`: resumen y detalle paginado, solo administrador (su edificio) o superadministrador (todos o uno autorizado).
- `GET /api/reportes/mensual`: PDF A4 horizontal con los mismos filtros, responsable del reporte, proveedor e indicadores. Descarga registrada en auditoría y limitada a 10 solicitudes/minuto y 2000 incidencias por PDF.
- Filtros: `mes`, `anio`, `comunidad_id`, `estado`, `prioridad`; paginación de la vista previa con `page`.
- El período utiliza America/Asuncion y se convierte a límites UTC para filtrar el mes correcto. Se incluyen incidencias **creadas en el mes**, con su **estado actual**, no una reconstrucción de estados históricos al último día del mes.
- Promedio: horas creación–resolución de las incidencias filtradas que tengan fecha de resolución. Sin resoluciones se informa “Sin datos”, no cero.
- Pagos: importes confirmados/pendientes asociados a esas incidencias y autorizados para el solicitante. No se presentan como caja mensual, extracto bancario ni liquidación del proveedor.
- Los informes sin movimientos se pueden descargar. No se expone el correo del reportante en el documento.

## Comunidades

- Listado con búsqueda en servidor, estado, paginación y ficha con datos, cantidades y administradores vinculados.
- Superadministrador: alta, edición y activar/desactivar. Administrador: consultar/editar su edificio, sin cambiar habilitación ni acceder a otros.
- Desactivar revoca sesiones y bloquea operaciones comunitarias/invitaciones mientras está inactivo; no elimina usuarios, reportes ni historia. Reactivar no habilita cuentas desactivadas individualmente.
- El contacto `email_admin` no crea una identidad de acceso. Las cuentas administradoras se crean y vinculan desde Usuarios por el superadministrador.
- Sigue vigente un edificio por cuenta y un departamento como etiqueta; no se implementó multicomunidad ni catálogo de unidades en esta entrega.

## Proveedores

- Listado con búsqueda por nombre/RUC/especialidad, paginación y filtros activos/inactivos/todos. Alta comercial desde interfaz; cuenta bancaria opcional cargada en la ficha existente.
- Catálogo global de proveedores para la administración, conservando el alcance previo. Crear un proveedor no crea automáticamente un usuario con acceso; el superadministrador lo vincula desde Usuarios.
- Desactivar es borrado lógico, no destrucción. Se impide si tiene incidencias distintas de resuelto/cerrado: primero reasignar o resolver esos trabajos.
- Se revocan sesiones de usuarios vinculados y se excluye de nuevas asignaciones. La asignación vuelve a comprobar/bloquear el proveedor dentro de la transacción.
- Se permite consultar la ficha inactiva y reactivarla. Las relaciones históricas de incidencias conservan el nombre del proveedor dado de baja. Sus cuentas bancarias siguen excluidas de listas y relaciones.
- El RUC sigue reservado al desactivar: reactivar el registro, no duplicarlo con el mismo documento.

## Recuperación de contraseña

- En Login: “Olvidé mi contraseña”. `POST /api/auth/forgot-password` recibe email y siempre devuelve el mismo mensaje para cuentas existentes, desconocidas, deshabilitadas o sin vínculo válido.
- Rate limit por IP y espera por email; el broker de contraseñas de Laravel guarda el token como hash, vence en 60 minutos y permite un solo uso.
- El correo usa el servicio transaccional ya integrado con SendGrid/Mailpit y despacho después del commit. El token viaja al frontend en el fragmento de `/restablecer-contrasena#...`, no en la URL enviada al servidor web ni como parámetro de redirección aportado por el cliente.
- `POST /api/auth/reset-password` recibe email, token y contraseña nueva confirmada (8–128 caracteres y distinta de la anterior). Bloquea la cuenta durante la transacción y consume el token de forma atómica con contraseña, revocación y auditoría.
- El restablecimiento no inicia sesión automáticamente. Revoca sesiones, retira la obligación de contraseña inicial y confirma el correo porque el enlace prueba acceso a ese buzón. Envía además una notificación del cambio, sin contraseña.
- Restablecer administrativamente, cambiar la contraseña propia, cambiar email o deshabilitar la cuenta invalida enlaces previos. El worker cancela correos de recuperación obsoletos antes de enviarlos y retira su contenido sensible después del envío/fallo definitivo.
- La recuperación no reactiva cuentas ni comunidades ni concede roles. Cuentas vinculadas a proveedores inactivos tampoco recuperan acceso por esta vía.
- Tarea diaria `auth:clear-resets` retira tokens vencidos.

## Verificación de correo

- Nueva columna `usuarios.email_verified_at`, inicialmente nula: no se marcan los usuarios antiguos como verificados sin evidencia.
- Registro público por invitación encola una confirmación. Usuarios existentes/creados por administración pueden usar el aviso “Verificar correo” y solicitar el mensaje desde su sesión.
- `POST /api/auth/verification-notification`: autenticado, con límites por IP/cuenta. No envía si ya está verificado.
- Enlace de confirmación firmado con mecanismos de Laravel y vigencia de 60 minutos; ruta pública `POST /api/auth/verificar-correo/{id}/{hash}`. No hay efecto al abrir el enlace: el usuario pulsa Confirmar.
- La firma y vencimiento llegan al servidor en el cuerpo POST y se verifican reconstruyendo la solicitud firmada relativa; no se aceptan modificaciones ni un email distinto del vigente. No requiere exponer la firma en los logs de URL.
- Confirmación idempotente; se audita una vez. Cambiar el correo desde Usuarios retira la verificación previa.
- Los enlaces quedan en memoria de la pantalla y se retira el fragmento visible de la barra al abrir recuperación/verificación. No se guardan en localStorage ni auditoría.
- El aviso no bloquea globalmente las cuentas sin verificar en esta etapa: la demo y los edificios pueden seguir operando mientras se prepara dominio/SendGrid. El cambio obligatorio de contraseña temporal sí mantiene su bloqueo previo.
- Click/open tracking de SendGrid deshabilitado en el adaptador transaccional para no registrar estos enlaces sensibles en seguimiento comercial.

## Correo y despliegue

La demo sigue con Mailpit en http://localhost:8025. Envío a buzones de Internet requiere `SENDGRID_ENABLED=true`, API key privada y remitente verificado; actualizar `FRONTEND_URL` con el dominio público y recargar API, worker y scheduler. Nunca versionar credenciales reales. No se implementó el Event Webhook de entrega/rebotes en esta entrega ni se activaron pagos reales o Supabase.

Migración aditiva: `2026_12_22_000000_add_account_recovery`. No utilizar migrate:fresh en la demo. Conservar APP_KEY para correos y datos bancarios cifrados.

Pruebas en bases aisladas: informes/permisos/mes horario/PDF, comunidades/estado/tokens, proveedores/baja/reactivación/historia, recuperación/expiración/consumo/revocación, verificación/alteración/expiración, transacciones fallidas y adaptador SendGrid simulado. La recepción real en Internet y una evaluación de carga siguen pendientes.

Referencias de mecanismos establecidos: [Laravel Password Broker](https://laravel.com/docs/12.x/passwords), [URLs firmadas](https://laravel.com/docs/12.x/urls#signed-urls), [identidad SendGrid](https://www.twilio.com/docs/sendgrid/for-developers/sending-email/sender-identity).
