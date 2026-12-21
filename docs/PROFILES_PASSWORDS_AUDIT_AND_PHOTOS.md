# Perfiles, accesos, auditoría y fotografías

## Proveedores y cobros

- `GET /api/proveedores/{id}` abre la ficha para administradores y superadministradores.
- Permite editar contacto, RUC, especialidad y cuenta: banco, titular, documento, número, tipo y moneda.
- `datos_bancarios` se almacena cifrado con la clave de Laravel. Preservar y respaldar `APP_KEY`; perderla impide recuperar estos datos y los correos encolados.
- Las relaciones de incidencias y usuarios y el listado de proveedores NO serializan información bancaria. Solo la ficha administrativa la devuelve expresamente.
- La migración conserva el número de cuenta heredado dentro del campo cifrado y retira su copia en texto plano. Las cuentas antiguas deben completarse con los demás datos.
- Guardar estos datos NO configura AdamsPay y NO ejecuta transferencias. AdamsPay recibe pagos para el comercio asociado a sus credenciales. Un pago recibido por el comercio no equivale a una transferencia liquidada al proveedor.
- La demo no mueve fondos. Cobros reales, conciliación y liquidación a proveedores requieren homologación y configuración comercial; no se simulan como funcionalidades terminadas.
- Referencias: https://adamspay.com/comercios/ y https://wiki.adamspay.com/devzone:adm:adm-ui

## Contraseñas y correo

- El formulario permite contraseña manual o generación segura de 18 caracteres mediante Web Crypto. Puede copiarse/mostrarse antes de guardar y no se persiste en almacenamiento del navegador.
- En altas o restablecimientos puede marcarse cambio obligatorio al ingresar y envío del acceso al correo del perfil. Por defecto el formulario marca ambas opciones; editar datos sin cambiar contraseña NO envía acceso.
- El servidor solo almacena el hash de la contraseña. El correo pendiente conserva su contenido cifrado, nunca en auditoría ni respuestas JSON. Después de un envío o fallo definitivo se retira el contenido sensible. Un restablecimiento posterior, cambio de correo o desactivación cancela correos obsoletos aún pendientes.
- SendGrid se utiliza si está habilitado y configurado; de lo contrario rige el transporte SMTP configurado (Mailpit en Docker). “Encolado” no significa entregado al destinatario. Envío real requiere credenciales y remitente verificado.
- El primer ingreso queda restringido tanto en API como interfaz: solo consultar la sesión, cambiar contraseña y salir. `POST /api/auth/cambiar-password` requiere contraseña actual y nueva confirmada y distinta; revoca todas las sesiones y entrega un nuevo token.
- Todos los perfiles disponen de “Cambiar contraseña”. La administración no puede cambiarse a sí misma ni administrar superadministradores desde Usuarios.
- Tratar las contraseñas iniciales como temporales y preferir siempre el cambio obligatorio. No reutilizar una contraseña de otro servicio.

## Invitaciones

- `PATCH /api/invitaciones/{id}/revocar` invalida y conserva el registro visible.
- `DELETE /api/invitaciones/{id}` elimina del listado mediante borrado lógico. Invalida el código, cancela envíos pendientes y conserva la auditoría, el alta y sus relaciones.
- Se pueden archivar invitaciones utilizadas sin borrar al usuario creado. No hay borrado físico desde la interfaz.

## Auditoría

- Menú debajo de Informes, solo administración. `GET /api/auditoria` paginado y filtrable por entidad y fechas (`desde`, `hasta`, YYYY-MM-DD).
- Muestra inicio/cierre de sesión, rechazos de credenciales, altas/cambios de usuarios, restablecimientos, invitaciones, incidencias, adjuntos, pagos, proveedores y comunidades.
- El administrador ve únicamente eventos del edificio registrados en `comunidad_id`; el superadministrador ve todo. La pertenencia del evento se conserva aunque luego cambie el usuario.
- Los registros antiguos se vinculan cuando hay información fiable del edificio; si no, quedan solo para el superadministrador. No se reconstruyen eventos que nunca fueron registrados.
- Respuesta mediante lista explícita de campos seguros: responsable, fecha, acción, referencia y cambios operativos. No expone snapshots originales, IP, user-agent, contraseñas, códigos, claves ni cuentas bancarias.
- No existe una acción para editar o eliminar auditoría desde la interfaz. Esto no sustituye controles de retención y protección de una base de producción.

## Fotografías

- Se pueden seleccionar fotos al crear incidencias y se muestran vistas previas antes de guardar.
- El detalle muestra las fotos reales, permite ampliarlas y muestra “Sin foto” si no hay imágenes. Los PDF siguen como documentos descargables, no como fotos.
- `POST /api/incidencias/{id}/fotos` permite adjuntar fotografías a incidencias existentes (autor, administración o proveedor asignado; no cerradas).
- JPG/PNG/WebP, hasta 2 MB por archivo y máximo 5 adjuntos totales por incidencia, incluyendo documentos previos.
- Descarga autenticada y validación del alcance de la incidencia. No hay URL pública del almacenamiento; las vistas previas usan blobs temporales liberados al desmontar.
- Al fallar la transacción/auditoría se revierten metadatos y se retiran objetos subidos.

## Verificación

Las pruebas utilizan SQLite en memoria o exclusivamente `gestion_incidencias_test` para MySQL. No ejecutar `migrate:fresh` ni pruebas con RefreshDatabase sobre la base de la demo.
