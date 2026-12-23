# Informes anuales, eliminación recuperable y preparación de WhatsApp

## Implementado

- Informes: `mes=todos&anio=2026` incluye todos los meses de ese año, respetando America/Asuncion, el edificio autorizado, los filtros y la paginación. Sin `mes`, se conserva el mes actual. Vista y PDF usan el mismo período.
- Usuarios: `DELETE /api/usuarios/{id}` elimina lógicamente, deshabilita, revoca sesiones y recuperación de contraseña y registra auditoría. No borra incidencias, pagos ni autoría histórica.
- `GET /api/usuarios?eliminados=1` permite consultar eliminados y `PATCH /api/usuarios/{id}/restaurar` los recupera, todavía deshabilitados. El correo permanece reservado para evitar identidades duplicadas. La activación es una acción separada.
- Un administrador solo puede eliminar/restaurar vecinos de su edificio activo. Superadministración puede gestionar otros perfiles, pero nadie puede eliminar su propia cuenta ni un superadministrador. No se permite eliminar al último administrador activo de un edificio activo.
- No se eliminaron cuentas reales de la demo durante la verificación. Las pruebas de eliminación y restauración se ejecutan en bases aisladas.

## WhatsApp: integración de prueba implementada

La cuenta utiliza **Try out WhatsApp de la consola nueva**, no el Sandbox clásico. Se implementó el transporte de prueba con plantilla predefinida. El ejemplo de configuración se entrega desactivado; la activación del entorno local depende exclusivamente de `.env.twilio.local`, excluido de Git. Las pruebas automatizadas usan HTTP simulado y no envían mensajes reales. Ver [TWILIO_TRIAL.md](TWILIO_TRIAL.md) para las pruebas reales autorizadas y la activación limitada al usuario de prueba.

Datos necesarios:

1. Account SID y Auth Token del proyecto propietario de Try out WhatsApp. Guardarlos en `.env.twilio.local`, excluido de Git; nunca en el frontend, en capturas o en commits. Hay un ejemplo vacío `.env.twilio.local.example`.
2. Número remitente y `ContentSid` HX... de la plantilla predefinida mostrados en el ejemplo API de la sesión de prueba.
3. Número de prueba verificado con prefijo internacional y vinculación del dispositivo completada.
4. Confirmar cuenta trial vigente/saldo disponible y que el número puede recibir los mensajes de prueba.
5. Consentimiento del destinatario: tener un teléfono cargado en la ficha no equivale a aceptar notificaciones. Debe existir aceptación y forma de desactivarlas; un cambio de número exige nueva validación/aceptación.

El archivo privado se carga desde Docker en api, worker y scheduler. **Guardar el archivo no actualiza el entorno de contenedores existentes**: recrearlos con los overlays públicos y `RUN_MIGRATIONS=false`, según la guía. No modificar APP_KEY, SendGrid ni la base de datos.

### Eventos implementados

- Al crear: ahora se avisa también al reportante, además de los administradores, sin duplicar si el autor es administrador.
- Al cambiar el estado realmente: avisar al reportante, con estado anterior y nuevo.
- Al asignar o cambiar proveedor: avisar al reportante indicando el proveedor. Evitar envíos duplicados por solicitudes repetidas o transacciones fallidas.
- Por correo/SendGrid: incluir nombre, título, estado/proveedor y enlace `https://www.incidentclicpy.info/incidencias/{id}` sin tokens ni credenciales. El frontend conserva el destino al detalle después del login y del cambio obligatorio de contraseña; se mantienen los permisos del detalle.
- Procesar después del commit mediante cola, registrar identificador/estado de envío sin exponer teléfonos completos o secretos en logs, controlar reintentos y no bloquear la incidencia si Twilio falla.
- WhatsApp solo envía la misma plantilla predefinida, no detalles ni enlaces. Eventos opcionales limitados al ID de usuario y teléfono de prueba autorizados; consentimiento explícito por configuración. No hay envíos masivos ni endpoint público para enviar. Los estados se consultan por CLI; no hay webhooks públicos ni URLs que configurar en esta etapa.

### Restricciones del nuevo trial

- Solo destinatarios verificados y vinculados en la consola. La aplicación restringe aún más a un único número configurado.
- Solo `From`, `To` y `ContentSid` en el envío. No se manda `Body`, `ContentVariables` ni enlaces propios. No se aplica aquí el permiso de texto libre del Sandbox clásico durante 24 horas.
- Para avisos propios por WhatsApp: cuenta ampliada, remitente registrado y plantillas aprobadas cuando corresponda. SendGrid mantiene los avisos completos en esta prueba.
- Confirmar cuotas, vigencia y sesión activa del trial antes de probar. La aplicación limita a 10 intentos por número cada 24 horas.

Referencias oficiales revisadas:

- https://www.twilio.com/docs/whatsapp/sandbox
- https://www.twilio.com/docs/usage/trials/try-out-whatsapp
- https://www.twilio.com/docs/whatsapp/tutorial/send-whatsapp-notification-messages-templates

## Verificación

Verificación previa al commit: 152 pruebas backend, 1304 aserciones en SQLite en memoria. Frontend: 18 pruebas, lint y compilación correctos. Se probó una copia exacta de los archivos preparados para Git, sin credenciales locales; las integraciones externas permanecieron deshabilitadas o simuladas durante la suite. Las pruebas reales autorizadas anteriores y la posterior activación de eventos se documentan por separado en TWILIO_TRIAL.md.
