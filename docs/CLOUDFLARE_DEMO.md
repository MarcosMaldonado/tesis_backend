# Demo externa: www.incidentclicpy.info

## Estado y alcance

Hostname definitivo elegido por el propietario: `www.incidentclicpy.info`.
Se conserva el nombre técnico `incidentclicpy-demo` del túnel y los archivos
`docker-compose.demo.yml`: describen el entorno, no el hostname público.

Perfil optativo preparado, no publicado automáticamente. No modifica DNS,
credenciales Cloudflare, contraseñas de usuarios, APP_KEY ni volúmenes de datos.
La pantalla pública no anuncia los perfiles de prueba, no muestra su contraseña
y no precarga credenciales. Ocultar ese bloque NO cambia las contraseñas conocidas
ni protege el acceso de esas cuentas: revisar cuentas/datos antes de publicar.

La web compilada y `/api` comparten `https://www.incidentclicpy.info`.
No se expone Vite ni se envía el código fuente del frontend en desarrollo.
El único destino del túnel debe ser `http://demo-gateway:8080` (HTTP interno,
HTTPS público). No usar `localhost:5173`, MySQL, Redis, Mailpit ni MinIO como rutas.
El conector está en una red dedicada y solo alcanza el gateway; no la base de datos.

## Datos que debe preparar el propietario en Cloudflare

1. Zona `incidentclicpy.info` activa en su cuenta, con sus DNS administrados allí.
2. Túnel administrado remotamente, tipo Cloudflared, nombre `incidentclicpy-demo`.
3. Token de ejecución de ESE túnel. No se necesita contraseña, Global API Key,
   ni un API token con permisos generales de la cuenta. Copiar solo el token
   (no el comando Docker completo) a este archivo local de una línea:
   `C:\TESIS\tesis_backend\.cloudflare-tunnel-token`.
   Está excluido de Git; no pegarlo en el chat, capturas ni documentación.
4. Ruta de aplicación publicada: subdominio `www`, dominio `incidentclicpy.info`,
   servicio HTTP `demo-gateway:8080`. Un único hostname, sin filtro de path.
   No sobrescribir registros existentes de correo, DKIM, SPF ni MX.
5. El propietario eligió acceso público con el login propio de la aplicación,
   no Cloudflare Access. No imponer desafíos de navegador al webhook de AdamsPay.
   Mantener la caché deshabilitada para `/api/*`, registro y recuperación.

El token conecta el contenedor a Cloudflare. La ruta/DNS se administra en el panel;
el token por sí solo no crea el hostname. Si ya existe un registro `www`, resolver
el conflicto sin eliminar otro servicio sin autorización. No publicar hasta revisar
cuentas con contraseñas demo y cualquier información personal real de esta base.

## Preparación y validación local (sin túnel)

Desde `C:\TESIS\tesis_backend`:

```powershell
docker compose -f docker-compose.yml -f docker-compose.demo.yml build demo-gateway
docker compose -f docker-compose.yml -f docker-compose.demo.yml up -d --no-deps demo-gateway
```

Solo iniciar el gateway NO cambia los contenedores API/worker/scheduler existentes.
Escucha únicamente en `127.0.0.1:8088`. Requiere `Host: www.incidentclicpy.info`;
los hosts desconocidos no se aceptan. Su `/healthz` solo comprueba Nginx;
verificar además `/api/auth/me` (401 sin sesión) y los flujos de la aplicación.

La red `172.30.207.0/29` debe estar libre. El conector usa `.2` y el gateway `.3`.
Si se cambia, actualizar también `set_real_ip_from` del frontend. Solo esa IP
del conector puede proporcionar `CF-Connecting-IP`; no se confía globalmente en
X-Forwarded-For. Nginx entrega HTTPS/host canónico a PHP sin confiar en proxies `*`.

## Activación (requiere token, ruta y revisión de cuentas)

1. Conservar un respaldo de base de datos y archivos. No usar `down -v`,
   `migrate:fresh`, nuevos seeds ni cambiar APP_KEY.
2. Verificar que el token local no está vacío ni versionado. No ejecutar
   `docker compose config` sin `--quiet`: puede imprimir otros secretos existentes.
3. Aplicar las URLs públicas y desactivar depuración en API/worker/scheduler:

```powershell
docker compose -f docker-compose.yml -f docker-compose.demo.yml up -d api worker scheduler demo-gateway
docker compose -f docker-compose.yml -f docker-compose.demo.yml exec -T api php artisan config:clear
docker compose -f docker-compose.yml -f docker-compose.demo.yml restart worker scheduler demo-gateway nginx
```

El overlay fija `RUN_MIGRATIONS=false` para no ejecutar el seed del arranque normal
al recrear la API. Las credenciales de correo/pagos y los datos existentes se mantienen.
El reinicio del gateway actualiza la resolución interna del contenedor PHP recreado.
Se reinicia también Nginx local para conservar el acceso a la API por el puerto 8000.
Revisar correos pendientes: los ya encolados conservan el enlace que tenían.

4. Validar el perfil y, solo después, iniciar el conector:

```powershell
docker compose -f docker-compose.yml -f docker-compose.demo.yml -f docker-compose.tunnel.yml --profile tunnel config --quiet
docker compose -f docker-compose.yml -f docker-compose.demo.yml -f docker-compose.tunnel.yml --profile tunnel up -d cloudflared
```

Usar un token file evita guardarlo en el comando o en las variables del contenedor.
No compartir logs brutos ni inspecciones completas de contenedores.

5. Probar desde datos móviles: HTTPS, login, registro con código/enlace, recuperación,
   verificación de correo, fotos/comprobantes autorizados y aislamiento por comunidad.
   Los correos nuevos usarán el hostname público. Los antiguos con localhost no se
   reescriben: generar una invitación o solicitar un enlace nuevo según corresponda.
6. En AdamsPay PRUEBAS configurar retorno
   `https://www.incidentclicpy.info/suscripcion/retorno` y webhook
   `https://www.incidentclicpy.info/api/webhooks/adamspay/saas-pruebas`.
   Un retorno no confirma el cobro. Conservar validación del servidor y modo sandbox.
7. Mantener PC, Docker, worker, scheduler, Internet y túnel encendidos. No abrir puertos
   del router. Los puertos locales ya publicados por Docker NO se publican por el túnel;
   revisar aparte el firewall/LAN y reducirlos a loopback antes de un uso prolongado.

## Detener publicación

```powershell
docker compose -f docker-compose.yml -f docker-compose.demo.yml -f docker-compose.tunnel.yml --profile tunnel stop cloudflared
```

Esto corta el acceso externo sin borrar datos. No volver a ejecutar la configuración
base de la API sin revisar `RUN_MIGRATIONS`: su entrypoint original ejecuta seed.
Para volver a enlaces locales, ajustar explícitamente URLs/CORS conservando
`RUN_MIGRATIONS=false`, recrear servicios y limpiar su configuración.

## Referencias

- https://developers.cloudflare.com/cloudflare-one/networks/connectors/cloudflare-tunnel/get-started/create-remote-tunnel/
- https://developers.cloudflare.com/tunnel/reference/run-parameters/

## Activación local realizada: 22/12/2026

- Respaldo previo de la base de datos en `C:\TESIS\backups\cloudflare-20261222\database.sql`.
- El archivo entregado como `cloudflare-tunnel-token.txt` fue renombrado a
  `.cloudflare-tunnel-token`; ambos nombres están excluidos de Git y Docker build.
- API, worker y scheduler usan las URLs públicas, `APP_DEBUG=false` y
  `RUN_MIGRATIONS=false`. No se ejecutaron seeds ni migraciones.
- Conteos antes/después iguales: 6 usuarios, 5 incidencias, 4 invitaciones visibles,
  3 órdenes SaaS. No se crearon cobros, cuentas ni correos de prueba.
- Gateway local saludable. Registro, recuperación, verificación y retorno devuelven
  200; `/api/auth/me` sin credenciales devuelve 401.
- Conector Cloudflare iniciado, con 4 conexiones registradas y sin errores al comprobarlo.
- La ruta pública se completó posteriormente por el propietario: `www.incidentclicpy.info`
  resuelve en DNS y `/healthz` responde 200 por HTTPS a través de Cloudflare.

## Verificación pública y limpieza de pruebas

- Login público verificado en navegador y API. Las cuatro cuentas de demostración
  siguen activas; no se modificaron sus contraseñas (no se reproducen aquí).
- Comprobadas por HTTPS las respuestas de 10 endpoints por cada uno de los 4 roles:
  administración, vecino, proveedor y superadministración. Vecino no accede a
  presupuestos ni gestión de usuarios/comunidades/planes/auditoría; proveedor no
  accede a mensualidades ni administración. Se cerraron las sesiones API de prueba.
- Resumen e incidencias, reportante/fecha y estado Sin foto, listado y ficha de
  proveedor comprobados en navegador. Informes JSON/PDF, notificaciones, invitaciones,
  unidades y suscripción responden correctamente por HTTPS. Sin sesión, API protegida
  devuelve 401; `/.env` devuelve 403. Esto no sustituye una auditoría de seguridad.
- Regresión aislada: 113 pruebas, 906 aserciones, sin envíos reales ni nuevas órdenes.
- No se probó una nueva entrega real de correo desde el dominio ni otro cobro en
  AdamsPay; el propietario está actualizando su configuración de retorno/webhook.
- El propietario confirmó borrar los 7 registros locales de prueba identificados:
  3 órdenes SaaS, 3 presupuestos de seed y 1 alquiler pendiente. Se eliminaron en una
  transacción con auditoría, verificando ausencia de comprobantes y sin afectar datos
  del panel de AdamsPay. No es una operación general de limpieza para producción.
- Respaldo previo: `C:\TESIS\backups\payment-cleanup-20261222\database-before-cleanup.sql`.
  Quedaron 0 pagos y 0 órdenes SaaS locales; se conservaron 5 incidencias, 3 movimientos
  de suscripción, el plan y su vencimiento del 22/03/2027, además de auditoría histórica.
  La limpieza añade un evento de auditoría de sistema con los IDs eliminados.
