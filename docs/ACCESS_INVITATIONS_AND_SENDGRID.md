# Acceso, invitaciones e integridad

## Reglas de esta entrega

- Administrador: consulta su edificio y crea/edita/deshabilita vecinos de ese edificio. No concede perfiles administrativos ni mueve cuentas a otra comunidad.
- Superadministrador: administra comunidades y puede crear administradores, vecinos y cuentas vinculadas a proveedores. Las cuentas superadministradoras no se modifican mediante este módulo.
- Vecino: se registra con una invitación de un solo uso; su rol, edificio y departamento se obtienen exclusivamente de la invitación.
- Proveedor: solo consulta/modifica incidencias que tenga asignadas; no puede cerrar trabajos ni acceder sin un proveedor activo.
- Comunidades deshabilitadas: se bloquean las operaciones comunitarias. Deshabilitar una cuenta o cambiar sus permisos revoca sus tokens; además cada petición vuelve a comprobar la habilitación.
- Tokens nuevos: vigencia inicial de 12 horas, configurable con AUTH_TOKEN_HOURS. El frontend consulta /auth/me al iniciar y abandona la sesión tras HTTP 401.

## Invitación y alta directa

En Usuarios e invitaciones, el administrador puede elegir:

1. Invitar vecino: indicar departamento/unidad y, opcionalmente, un correo. Se genera un código y un enlace /registro#codigo=... que se muestran una sola vez.
2. Alta directa: crear nombre, correo, departamento, teléfono y contraseña inicial confirmada.

Con correo destinatario, solo esa dirección puede consumir la invitación. Sin correo, el administrador entrega personalmente el código o enlace. Se conservan solamente el hash del código y los metadatos; el contenido del correo se cifra con APP_KEY. No registrar códigos en auditoría ni URLs de servidor.

La vigencia inicial es de 7 días (INVITATION_DAYS); puede seleccionarse de 1 a 30 días por invitación. El administrador puede revocarla antes de su uso. Una invitación usada, vencida, revocada o emitida por un responsable que perdió su autorización no permite registrar cuentas.

La unidad se guarda como etiqueta de departamento dentro de la comunidad, por ejemplo 3B. Puede haber varios residentes en la misma unidad. Un catálogo de unidades habitables y administradores multicomunidad requieren una etapa de modelado adicional.

## Atención y cierre

Flujo inicial aplicado en el servidor:

pendiente -> asignado (mediante asignación de proveedor) -> en_proceso -> resuelto -> cerrado.

También se permite en_proceso -> requiere_repuesto -> en_proceso. Administrador y superadministrador pueden devolver una resolución a en_proceso, indicando el motivo. El proveedor asignado puede comunicar avances y resolver; el cierre y la reapertura de una resolución quedan en manos de la administración.

Resolver, cerrar y devolver una resolución a atención exigen observación. El cliente envía estado_anterior; si el reporte cambió simultáneamente, el servidor responde 409. Las actualizaciones bloquean la fila y guardan incidencia, historial, notificaciones, auditoría y registros de correo en una transacción. La cola se despacha después del commit. La personalización de este flujo por comunidad permanece en el backlog.

## Evidencias

Hasta 5 archivos de 2 MB cada uno, en formatos JPG, JPEG, PNG, WebP o PDF. El límite total queda dentro de los 12 MB de Nginx. Las descargas pasan por autorización de la API; no se publica el bucket. Ante un fallo durante el alta, se revierten los metadatos y se eliminan los objetos subidos por esa solicitud.

## SendGrid

Las invitaciones y los avisos por alta/asignación/estado usan registros envios_correo y trabajos SendEmail. Cada trabajo recibe solo el ID del registro. El contenido se cifra en base; los fallos registran el ID y no el cuerpo de la petición. El worker reintenta 3 veces y evita ejecutar simultáneamente el mismo envío. Un trabajo ya completado no vuelve a enviarse. Ante caída de la cola, emails:dispatch-pending recupera los pendientes con el scheduler.

Configuración base: SENDGRID_ENABLED=false. Sin configuración privada se utiliza el SMTP de Mailpit definido en .env.docker; los mensajes pueden inspeccionarse en http://localhost:8025. Las direcciones .test de la demo no reciben correo de Internet.

Docker carga opcionalmente `.env.sendgrid.local` después de `.env.docker` para API, worker y scheduler (también al iniciar desde el compose del workspace). Este archivo se excluye de Git y del contexto de construcción Docker. No imprimir `docker compose config` sin `--quiet`, ni inspeccionar/exportar variables de contenedores para compartirlas: pueden contener secretos. Las pruebas fuerzan SendGrid desactivado y clave vacía; los casos específicos del adaptador usan una clave ficticia y HTTP simulado.

Para enviar por SendGrid:

1. Crear una API key con permiso Mail Send y configurarla en el entorno privado como SENDGRID_API_KEY.
2. Configurar MAIL_FROM_ADDRESS con un remitente verificado y MAIL_FROM_NAME con Gestión de Incidencias.
3. Usar SENDGRID_ENABLED=true y FRONTEND_URL con la URL pública real.
4. Recrear API, worker y scheduler con `docker compose up -d --no-deps api worker scheduler` después de cambiar el archivo privado (un simple restart no recarga env_file). Reiniciar Nginx si cambió la dirección interna de la API.
5. Probar con destinatarios reales autorizados. Para producción, autenticar el dominio con los registros DNS indicados por SendGrid.

No guardar una clave real en .env.docker versionado ni en Git. En producción usar un archivo privado de entorno o un gestor de secretos. Se incluye la variable vacía para documentar su nombre.

Estado enviado significa que el SMTP o SendGrid aceptó el mensaje; no demuestra recepción en bandeja. El Event Webhook de entrega/rebotes no se configura todavía. La entrega externa real requiere API key y remitente verificado. WhatsApp/SMS son canales separados.

### Comprobación real del 21/12/2026 UTC

Se activó SendGrid mediante el archivo privado con remitente `noreply@incidentclicpy.info` y nombre `NO REPLY INCIDENT CLIC PY`. Con la cola previa vacía, se envió una única prueba a un destinatario autorizado usando EmailService y el worker normal. El proveedor aceptó el mensaje en un intento (respuesta 202 de Mail Send) y el destinatario confirmó su recepción. No se enviaron claves ni enlaces de acceso en ese mensaje. Esta confirmación manual no sustituye un Event Webhook: todavía no se registra automáticamente entrega o rebote. La clave compartida en conversación debe revocarse y sustituirse en el archivo privado; nunca documentarla aquí.

FRONTEND_URL continúa en localhost: el dominio del remitente no publica automáticamente React/Laravel. Los enlaces de invitación y recuperación solo servirán fuera de este equipo después de configurar la URL pública HTTPS y el despliegue.

## Integridad y pagos

Se incorporan restricciones para estados del catálogo inicial, importes, cuotas y coherencia de fecha de resolución/suscripción. La migración comprueba primero los datos existentes y se detiene si encuentra incompatibilidades; no corrige ni elimina datos silenciosamente. SQLite usa triggers equivalentes para la batería de pruebas y MySQL usa CHECK.

Los pagos respetan alcance y titularidad, la confirmación demo comprueba permisos y conserva la primera fecha de pago ante repeticiones. El callback no omite la firma ni siquiera en demostración. El cobro y callback reales permanecen bloqueados hasta homologar el contrato de AdamsPay; no basta con desactivar ADAMSPAY_MOCK. El estado financiero distingue pendiente, pagado, cancelado y expirado.

## Migración y comprobación

```powershell
docker compose exec -T api php artisan migrate --force
docker compose exec -T api php artisan test
docker compose exec -T frontend npm run lint
docker compose exec -T frontend npm run build
```

Las pruebas normales utilizan SQLite en memoria. También se ejecutó la batería en una base MySQL separada, `gestion_incidencias_test`, con las variables QA_DB_CONNECTION=mysql y QA_DB_DATABASE=gestion_incidencias_test. TestCase rechaza cualquier otro nombre en ese modo; la base de demostración no se usa para RefreshDatabase. La migración Supabase no se ejecuta en esta entrega. El dashboard ya tiene una rama SQL PostgreSQL, sin declarar validada una migración completa.

La comprobación visual creó dos cuentas ficticias claramente rotuladas QA y una invitación en la demo. Se comprobó recepción de la invitación en Mailpit, registro desde el enlace y alta directa. Al terminar se deshabilitaron esas dos cuentas de prueba y se revocaron sus sesiones, conservando su evidencia. No se eliminaron incidencias ni usuarios existentes.

## Continuidad del backlog

La primera etapa de permisos/integridad, invitaciones y administración de cuentas está implementada; también hay seguimiento, evidencias, búsqueda, notificaciones, auditoría, fotos y contraseñas temporales. La última entrega completa Informes/PDF, interfaz de Comunidades, gestión comercial de Proveedores y recuperación/verificación de correo (ver REPORTS_COMMUNITIES_PROVIDERS_RECOVERY.md). Continúan pendientes flujos personalizables, planes/suscripciones, presupuestos/aprobación y pagos reales, validación externa de SendGrid, PostgreSQL/Supabase y despliegue online. La lista operativa actualizada está en output/revision_pendientes_sistema/Pendientes_actualizados.md del workspace; el inventario inicial se conserva como evaluación histórica.
