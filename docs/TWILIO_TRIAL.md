# Twilio Try out WhatsApp: prueba controlada

## Alcance

Se integra la **consola nueva Try out WhatsApp**, no el Sandbox clásico. Solo se envía una plantilla predefinida al número verificado configurado. No se incluye texto libre, datos de incidencias, ContentVariables ni enlaces propios. Los avisos completos con enlace siguen por SendGrid y notificaciones internas.

El ejemplo de configuración se entrega desactivado. La activación real se controla exclusivamente desde el archivo privado y se describe más abajo. Las pruebas automatizadas usan credenciales ficticias, HTTP simulado y una base de datos en memoria; no envían WhatsApp reales.

### Prueba real autorizada

Después de cargar las credenciales, se realizó una única prueba manual con la plantilla proporcionada por el titular. Twilio aceptó el envío con HTTP 201 y confirmó `read`. Se vinculó al registro local #1 sin reenviarlo, tras verificar cuenta, remitente, destinatario y la hora de creación. El entorno devolvió un identificador `MM`, ya soportado junto con `SM`. Se mantuvieron desactivados los eventos automáticos; las credenciales solo se cargaron en procesos temporales de prueba. Un Auth Token pegado en el chat debe rotarse en Twilio y reemplazarse en el archivo privado; no se registra en esta guía.

### Activación posterior para la cuenta nueva

Por solicitud del titular, se activaron los eventos automáticos de prueba únicamente para el usuario 15, vecino activo de la comunidad 3, identificado por coincidencia exacta con el teléfono de prueba y correo verificado. La selección y las banderas de activación se guardan solo en `.env.twilio.local`, excluido de Git. API, worker y scheduler cargaron la configuración; SendGrid sigue habilitado para los avisos completos. Esta activación no crea incidencias ni reenvía mensajes anteriores. En la prueba posterior realizada por el usuario al crear la incidencia #14, se verificó el envío automático local #2 con estado `delivered` confirmado por Twilio. SendGrid aceptó el aviso completo de correo; la aceptación del proveedor no prueba por sí sola su recepción en la bandeja de entrada.

## Dónde cargar los secretos

Editar `C:\TESIS\tesis_backend\.env.twilio.local` (ya creado y excluido de Git). Nunca pegar el token en el chat, frontend, documentación ni capturas.

```dotenv
TWILIO_WHATSAPP_ENABLED=false
TWILIO_ACCOUNT_SID=AC...
TWILIO_AUTH_TOKEN=...
TWILIO_WHATSAPP_FROM=whatsapp:+...
TWILIO_WHATSAPP_TEST_TO=+...
TWILIO_WHATSAPP_CONTENT_SID=HX...
TWILIO_WHATSAPP_TEST_CONSENT=false
TWILIO_WHATSAPP_EVENTS_ENABLED=false
TWILIO_WHATSAPP_TEST_USER_ID=
```

- Account SID: identificador AC... del proyecto de Twilio.
- Auth Token: secreto de ese mismo proyecto.
- From: remitente WhatsApp que muestra la sesión de prueba, que puede variar por producto/destinatario.
- To: tu número verificado en formato internacional; sin cero nacional. La vinculación del dispositivo debe estar completada en Twilio.
- ContentSid: HX... de la plantilla **predefinida** seleccionada; copiarlo del ejemplo de solicitud API mostrado después de enviar una prueba desde la consola. No adivinarlo ni usar el Account SID aquí.
- Consent: cambiar a `true` solo con autorización del titular de ese número de prueba.
- Enabled: poner `true` cuando todo esté cargado y se vaya a autorizar la prueba.
- Events: dejar `false` hasta comprobar manualmente la recepción.

Los archivos privados `.env.*` están excluidos de las imágenes Docker. Solo se cargan en api/worker/scheduler; no se pasan al frontend. Editar un env_file no cambia el entorno de contenedores existentes: requiere recrearlos.

## Recargar configuración sin reinicializar la demo

Desde PowerShell, en `C:\TESIS\tesis_backend`:

```powershell
$dockerExe = 'C:\Users\Marcos\AppData\Local\Programs\DockerDesktop\resources\bin\docker.exe'
& $dockerExe compose -f docker-compose.yml -f docker-compose.demo.yml -f docker-compose.tunnel.yml --profile tunnel up -d --no-deps api worker scheduler
& $dockerExe compose -f docker-compose.yml -f docker-compose.demo.yml -f docker-compose.tunnel.yml --profile tunnel exec -T api php artisan config:clear
& $dockerExe compose -f docker-compose.yml -f docker-compose.demo.yml -f docker-compose.tunnel.yml --profile tunnel exec -T api php artisan twilio:trial-check
```

Usar **los tres archivos compose**. El overlay público establece `RUN_MIGRATIONS=false`: no arrancar api solo con el compose base porque su entrypoint también ejecuta el seeder. No ejecutar `migrate:fresh`, no cambiar APP_KEY ni volúmenes. La migración nueva solo crea `envios_whatsapp_prueba`.

`twilio:trial-check` no hace llamadas externas ni imprime secretos o teléfonos. Mostrará `habilitado`, `listo`, las variables faltantes y si se habilitaron eventos.

## Enviar una prueba real de forma explícita

```powershell
& $dockerExe compose -f docker-compose.yml -f docker-compose.demo.yml -f docker-compose.tunnel.yml --profile tunnel exec -T api php artisan twilio:trial-send --send
& $dockerExe compose -f docker-compose.yml -f docker-compose.demo.yml -f docker-compose.tunnel.yml --profile tunnel exec -T api php artisan twilio:trial-status
# Reemplazar 1 por el ID de envío que se haya mostrado:
& $dockerExe compose -f docker-compose.yml -f docker-compose.demo.yml -f docker-compose.tunnel.yml --profile tunnel exec -T api php artisan twilio:trial-status 1 --refresh
```

- `--send` autoriza un WhatsApp real y consume la cuota del trial. Sin esa opción no se envía ni se encola nada.
- El worker procesa la cola. `queued` o `sent` no significan entregado: confirmar `delivered` o `read`, la recepción en tu teléfono y los Logs de Twilio.
- `--refresh` consulta el mensaje, nunca lo reenvía. No requiere webhook público ni URL de retorno.
- Los identificadores de mensaje válidos de Twilio pueden empezar con `SM` o `MM`; ambos se registran y consultan sin reenviar.
- `indeterminado` significa que no se pudo confirmar si Twilio aceptó el POST. **No se reintenta automáticamente**, para evitar duplicados. Revisar los Logs de Twilio antes de autorizar otra prueba.
- Límite de seguridad: 10 intentos por destino durante 24 horas. Cada comando `--send` crea una prueba nueva; repetirlo no es una consulta de estado.

## Eventos de incidencias, opcionales

Después de verificar la primera prueba, se puede habilitar `TWILIO_WHATSAPP_EVENTS_ENABLED=true` y cargar `TWILIO_WHATSAPP_TEST_USER_ID` con el ID de la cuenta autorizada. Esa cuenta debe estar activa, en el edificio de la incidencia y tener el teléfono igual al To configurado. Una cuenta eliminada, cambiada de número o deshabilitada deja de ser elegible, incluso antes de procesar un envío pendiente.

Los eventos creación, cambio de estado y asignación de proveedor encolan **la misma plantilla de demostración**, una vez por entrada de historial. No representan una notificación WhatsApp personalizada. No redirigir a este número los eventos de otros vecinos. Para desactivar, poner Enabled o Events en `false` y recargar los contenedores.

## Correo completo

El reportante ahora recibe confirmación de creación; también se mantienen los avisos de cambio de estado y proveedor asignado. Incluyen saludo, título, estado/proveedor y enlace al detalle. Si falta sesión, el frontend conserva el ID de incidencia al pasar por login/cambio obligatorio de contraseña y el backend vuelve a comprobar permisos. Los fallos de WhatsApp no impiden encolar estos correos. Antes de enviar, se cancela el correo de incidente si el destinatario fue eliminado o perdió acceso.

## Seguridad y pruebas

- Credenciales y teléfono fuera de logs y respuestas públicas; destino cifrado en la tabla de envíos.
- Sin endpoint HTTP público para enviar o consultar mensajes y sin destinos arbitrarios desde formularios.
- POST sin redirecciones, a `https://api.twilio.com`, con tiempos de espera y sin reintentos ambiguos.
- Clave de evento única, envío después del commit y reclamación atómica para no ejecutar dos veces el mismo job.
- TestCase deshabilita y vacía credenciales reales de Twilio/SendGrid para toda la suite. Las pruebas no usan la base de la demo.

Referencias oficiales:

- https://www.twilio.com/docs/usage/trials/try-out-whatsapp
- https://www.twilio.com/docs/messaging/api/message-resource
