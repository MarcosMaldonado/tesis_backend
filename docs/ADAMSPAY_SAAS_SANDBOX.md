# Renovación SaaS con AdamsPay de pruebas

## Estado de esta entrega

Renovación mensual SaaS validada de extremo a extremo para Básico en AdamsPay de Pruebas, separada de Presupuestos y Alquiler/expensas. El responsable acordó USD 1 = Gs. 6.500: la configuración privada local habilita exclusivamente Pruebas en PYG. El catálogo conserva USD 15/30/50 y muestra referencias Gs. 97.500/195.000/325.000, calculadas en servidor con la misma regla usada para checkout. Es una referencia acordada, no una cotización bancaria actualizada. La configuración de ejemplo sigue desactivada y sin tasa inventada. Producción continúa bloqueada. Las credenciales suministradas se guardan en `.env.adamspay.local`, ignorado por Git y excluido de imágenes Docker; no copiarlas en documentación, React ni capturas.

## Prueba completa autorizada: 22/12/2026

- Comunidad Arasy, plan Básico USD 15, cobro simulado PYG 97.500 con tasa acordada 6500.
- Intento USD `b6411562-f53a-40e3-8b2c-1710aa0f1cc1` cerrado localmente tras GET canónico 404; se conservó, sin borrarlo ni cambiar su importe.
- Orden PYG única `5bddb99d-262b-4471-9784-dd33ec60c9bf`: se recuperó con el mismo documento después de corregir el encabezado inválido; no se generó otra orden para reintentar.
- Checkout alojado en staging mostró explícitamente Pruebas, Gs. 97.500 y Simulador. Se seleccionó **Simular pago exitoso**. Transacción `4408093008616`, 22/12/2026 a las 14:15:40 de Asunción.
- Se observó en el panel administrativo de AdamsPay, **Pruebas → Transacciones**, una sola fila: transacción `4408093008616`, UUID PYG, método Simulador, estado **Cobrada**, PYG 97.500. Ruta observada: `https://admin.adamspay.com/merchants/1660/test/tx`.
- Retorno automático funcionó a `http://localhost:5173/suscripcion/retorno` con `intent=pay-debt`, `merchant=incidencli720`, `app=website`, `type=debt`, **`doc_id`**. El retorno no acreditó el pago por sí solo.
- Botón de consulta autenticada leyó `payStatus.status=paid`, `objStatus.status=success`, `amount.value=97500.000000` y `amount.paid=97500.000000` desde el servidor de AdamsPay. Renovación aplicada el 22/12/2026 a las 14:18:33 de Asunción.
- Arasy conserva Básico y pasó de 22/01/2027 a **22/02/2027**, versión 2. Repetir la conciliación mantuvo esa fecha, un solo movimiento `renovar_adams_pruebas` y una sola auditoría de renovación.
- No se movió dinero real, no se habilitó producción, no se creó un webhook público y no se enviaron claves al frontend ni a Git. El flujo validado usa consulta manual autenticada tras el retorno. No constituye homologación comercial ni validación de todos los planes/servicios.

### Diferencias reales corregidas durante la prueba

1. Staging rechazó `x-if-exists:false` con HTTP 400 `bad_param.meta.if-exists`, aunque la especificación OpenAPI muestra ese valor. Se omite la directiva opcional, sin solicitar actualizaciones de deudas existentes; se conservan GET previo, UUID, bloqueo e idempotencia. El rechazo anterior en USD **no demuestra** que USD no esté admitido: el error observado era del encabezado. No se volvió a probar USD ni se cambió la elección PYG.
2. El retorno real usa `doc_id`, no `doc`. Se admiten ambas variantes; identificadores conflictivos o no UUID se rechazan. Los parámetros de pago nunca confirman una orden.
3. Importes reales llegan con seis decimales. Se comparan exactamente con BCMath a escala 6, sin tolerancia ni truncado: una diferencia de 0.000001 sigue rechazándose. Regresión específica cubre valor y monto pagado.

Regresión final: **107 pruebas / 818 aserciones** en SQLite y MySQL aislado ejecutados secuencialmente; **3 pruebas frontend** de retorno, lint y build correctos. Las pruebas automáticas aíslan las credenciales reales y no crean deudas externas.

Se realizó una consulta HTTPS de solo lectura a un identificador inexistente de deuda. Respuesta esperada: HTTP 404, `meta.code=not_found.debt`. No se crearon deudas en AdamsPay ni órdenes de demo; Arasy conservó Básico y su vencimiento 22/01/2027. Esta prueba no confirma todavía monedas aceptadas, callback ni una transacción completa. Se recomienda rotar las credenciales expuestas en la captura, incluso siendo de pruebas, y reemplazarlas en el archivo privado.

## Datos que falta confirmar

1. **Confirmado por el responsable:** solo el servicio **Simulador** está habilitado. Los servicios de tarjetas están apagados; no se implementa registro ni selección de tarjetas guardadas con esta cuenta.
2. **Validado:** PYG con referencia explícita de 6500 PYG/USD. Intento USD conservado y cerrado sin deuda externa; una orden PYG fue pagada por Simulador. No se certifica soporte o rechazo de USD a partir del error de encabezado.
3. Identificador del comercio tal como aparece en las notificaciones y nombre técnico del ambiente para fijar `MERCHANT_ID` y `ENVIRONMENT`. No confundir el número de la ruta del panel administrativo con el identificador del webhook.
4. Para automatizar: URL HTTPS pública hacia el callback local, mediante túnel autorizado u otro despliegue. No se configuró un túnel ni se modificaron DNS/router/firewall. La consulta manual autenticada permite conciliar desde la PC sin recibir callbacks públicos.
5. **Validado:** el responsable configuró `http://localhost:5173/suscripcion/retorno` y se comprobó el retorno automático real del simulador con `doc_id`. Para usuarios externos debe ser la URL pública real; no usar localhost para ellos. Si no hay retorno automático, volver manualmente a Mi suscripción y consultar la orden.

## Configuración privada

El compose del backend y el del workspace cargan opcionalmente `.env.adamspay.local` para API, worker y scheduler. Se incluyen los nombres vacíos en `.env.example`:

- `ADAMSPAY_SANDBOX_ENABLED=false` en ejemplo; `true` únicamente en el archivo privado local para Simulador y PYG.
- `ADAMSPAY_SANDBOX_API_KEY`, `ADAMSPAY_SANDBOX_APP_SECRET`: privados.
- `ADAMSPAY_SANDBOX_APP_ID=website`.
- `ADAMSPAY_SANDBOX_MERCHANT_ID`: pendiente de confirmar.
- `ADAMSPAY_SANDBOX_ENVIRONMENT=test`: valor inicial que debe contrastarse con el ambiente técnico del comercio.
- `ADAMSPAY_SANDBOX_CURRENCY=PYG` en la configuración privada, por elección del responsable; validado con Simulador.
- `ADAMSPAY_SANDBOX_USD_PYG_RATE=6500` en la configuración privada. Positivo con hasta cuatro decimales; se redondea al guaraní entero más cercano y se muestra antes de confirmar. Las referencias del catálogo, comunidad y suscripción no requieren API key ni pasarela habilitada. La orden conserva una copia de la tasa utilizada; no se recalcula al modificar la referencia.

Recrear API/worker/scheduler al cambiar env_file, no solo restart. Reiniciar Nginx si cambia la dirección interna de la API. No compartir la salida completa de `docker compose config` o inspecciones de entorno.

Diagnóstico sin revelar claves:

```powershell
docker compose exec -T api php artisan adams:sandbox-check
docker compose exec -T api php artisan adams:sandbox-check --api
```

La segunda variante consulta exclusivamente una deuda inexistente; no crea una deuda ni realiza un pago.

## Flujo y controles

1. El administrador confirma el importe mostrado de renovación de su comunidad. Solo administrador/superadministrador autorizado; nunca un vecino o proveedor.
2. El servidor calcula la cotización desde la suscripción, compara el importe/moneda confirmados y guarda una orden de prueba, UUID de solicitud, versión y datos de tarifa. Nunca acepta un monto libre del cliente.
3. Usa exclusivamente `https://staging.adamspay.com/api/v1`, con cabecera `apikey`, cuerpo `debt` y `validPeriod`. No sigue redirecciones con credenciales ni permite configurar otro host. El precio y vencimiento de la suscripción aún no cambian.
4. La deuda se identifica con el UUID de la orden. Antes de repetir un POST se consulta ese mismo documento: un timeout no debe generar un segundo cobro. Se mantiene una sola orden abierta por suscripción. Las condiciones de una orden pendiente no se recalculan silenciosamente.
5. La página ofrece un enlace al checkout HTTPS del host de pruebas validado. El usuario elige el método allí; el sistema no captura PAN/CVV ni promete tarjetas guardadas. Tokenización requiere soporte confirmado del proveedor.
6. La página de retorno solo identifica la orden autenticada. Ni `paid=true` ni los parámetros enviados por el navegador confirman un pago.
7. Webhook validado o botón **Consultar y confirmar estado**: el servidor vuelve a leer la deuda canónica con su API key y comprueba documento, moneda, monto y estado pagado. No confía únicamente en el cuerpo de la notificación.
8. Con bloqueos, versión e idempotencia se extiende un mes calendario desde el vencimiento futuro o desde hoy si venció, una sola vez. Se guardan orden, fecha de pago/renovación, autor original de la solicitud, movimiento y auditoría en una transacción.

Si cambió el plan/versión o la comunidad está deshabilitada al confirmar un pago, la orden queda **En revisión**, sin modificar períodos. Si se revierte el pago después de renovar, se marca para revisión; no se quita tiempo ni se emite un reembolso automáticamente. Un fallo de auditoría revierte los cambios locales y permite conciliar de nuevo.

Una orden de creación incierta permanece registrada y se recupera con el mismo documento. No se liberan órdenes pendientes solo por un error de red. Si AdamsPay rechaza moneda/servicio, primero debe resolverse/conciliarse la orden; no cambiar su importe ni generar otra a ciegas. No se implementa cancelación remota ni reembolso desde esta pantalla.

**Revisar y descartar intento no creado** solo admite una orden `creando`, sin URL ni pago, después de un GET canónico 404. Creación remota y descarte se serializan con el mismo bloqueo de caché de 90 segundos; no se mantiene una transacción SQL abierta durante HTTP. Error de red, deuda existente o auditoría fallida no liberan la orden. La confirmación explícita cierra el intento local como cancelado, libera el bloqueo comercial y conserva UUID, monto, moneda, historial y auditoría. No es una cancelación remota ni un borrado. La siguiente orden requiere otra confirmación y conserva su propia tasa y precio.

Cuando `SANDBOX_ENABLED=true`, el endpoint anterior no permite renovar localmente sin pasarela. Selección/cambio de plan, suspensión y cancelación siguen siendo operaciones administrativas locales; este alcance integra únicamente **renovación mensual**, no facturación de todos los cambios de plan ni suscripción inicial por checkout.

## Endpoints

- GET `/api/comunidades/{id}/suscripcion`: estado de preparación sin secretos y cotización cuando está configurada.
- GET `/api/comunidades/{id}/suscripcion/cobros`: historial paginado de órdenes propias.
- POST `/api/comunidades/{id}/suscripcion/checkout`: confirmación, versión, UUID, monto/moneda confirmados. No admite monto/moneda libres.
- GET `/api/saas/cobros/{uuid}`: consulta local autenticada; nunca confirma pagos por GET.
- POST `/api/saas/cobros/{uuid}/consultar`: consulta servidor a servidor y conciliación, limitada por frecuencia.
- POST `/api/saas/cobros/{uuid}/descartar-no-creada`: confirmación explícita para reconciliar únicamente un intento sin deuda externa, con permisos por comunidad y auditoría.
- POST `/api/webhooks/adamspay/saas-pruebas`: notificaciones de pruebas. Configurar esta ruta en la aplicación AdamsPay cuando tenga URL pública.
- Frontend `/suscripcion/retorno`: página de retorno, no prueba de cobro.

El webhook verifica el mecanismo oficial de la aplicación, identidad/ambiente/comercio, eventos duplicados y consulta canónica de la deuda. Eventos ajenos a estas órdenes se ignoran sin tocar otros pagos. El endpoint legado de mock no confirma órdenes SaaS ni cargos manuales.

## Verificación y límites

Las pruebas automáticas usan HTTP simulado, claves ficticias y bases aisladas. `tests/TestCase.php` y `phpunit.xml` fuerzan desactivación, claves y tasa vacías para que la configuración privada de Docker no produzca llamadas externas ni referencias accidentales durante la regresión. Regresión: 107 pruebas y 818 aserciones en SQLite y MySQL aislado, ejecutados secuencialmente porque comparten el almacenamiento ficticio de archivos; 3 pruebas frontend, lint y build sin errores. La prueba externa autorizada de Básico PYG se describe al inicio. Siguen pendientes la automatización por webhook y la homologación comercial; no inferir soporte de otros servicios a partir de este caso.

Verificación visual inicial con el administrador de Arasy: apareció USD 15 y el botón de renovación de Pruebas; el diálogo se cerró sin enviar. Posteriormente el responsable realizó el intento USD rechazado que ahora se conserva. La consulta de conciliación no encontró deuda externa. El cambio de referencia no modifica la suscripción ni confirma pagos. No se modificó el panel externo ni se configuró allí el retorno o el webhook.

Comprobación visual histórica, anterior a la prueba completa: marca IncidentClicPy, los tres planes con USD y su referencia PYG, tasa 6500 y cotización de renovación Gs. 97.500 para Arasy; se cerró entonces el diálogo sin enviar. Esa revisión no creó órdenes. La prueba posterior sí concilió el intento USD, creó la orden PYG y completó el pago del Simulador, tal como se detalla al inicio; ambas fases no deben confundirse.

Referencias oficiales: [API](https://wiki.adamspay.com/devzone:api), [apikey](https://wiki.adamspay.com/devzone:concepts:apikey), [webhook](https://wiki.adamspay.com/devzone:concepts:webhook), [retorno](https://wiki.adamspay.com/devzone:concepts:return-url), [OpenAPI de pruebas](https://staging.adamspay.com/api/v1/sys/files/openapi.yaml).
