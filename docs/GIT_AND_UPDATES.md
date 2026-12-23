# Cómo guardar y actualizar el sistema

## Dos repositorios independientes

- Backend: `C:\TESIS\tesis_backend` (Laravel, API, Docker y documentación).
- Frontend: `C:\TESIS\tesis_frontend` (React, estilos y formularios).

Un **commit** es un punto de guardado local del código. **Push** lo envía al remoto
`origin`. Si modificás ambos proyectos, hacé un commit y un push en cada uno.
Git no respalda automáticamente la base de datos, fotografías, comprobantes, tokens
ignorados ni la configuración del panel de Cloudflare/AdamsPay.

## Antes de editar

Abrí PowerShell en el repositorio que vas a modificar:

```powershell
Set-Location C:\TESIS\tesis_frontend
git status
git branch --show-current
```

La rama de trabajo actual es `main`. Si hay cambios pendientes, revisalos primero;
no borres ni restaures archivos para hacer desaparecer el aviso. Si trabajás desde
otro equipo y el árbol está limpio, obtené primero los cambios publicados:

```powershell
git pull --ff-only origin main
```

Si el pull indica conflicto o divergencia, detenete y revisalo. No uses `--force`,
`reset --hard` ni elimines trabajo para continuar.

## Editar, probar y hacer commit

1. Editá los archivos en Visual Studio Code y guardalos.
2. Revisá qué cambió:

```powershell
git status
git diff
```

3. Probá lo que modificaste. En frontend:

```powershell
npm test
npm run lint
npm run build
```

En backend, con Docker encendido, las pruebas se ejecutan en SQLite aislada:

```powershell
Set-Location C:\TESIS\tesis_backend
docker compose -f docker-compose.yml -f docker-compose.demo.yml exec -T api php artisan test
```

4. Prepará solo los archivos que querés incluir. Ejemplo para un formulario:

```powershell
git add -- src/pages/UsersPage.jsx
```

Reemplazá la ruta por los archivos realmente modificados. Si revisaste todo y querés
incluir todos los cambios del repositorio, podés usar `git add .` sin `-f`.

5. Revisá la selección y creá el commit:

```powershell
git diff --cached --stat
git diff --cached
git commit -m "feat: describir el cambio realizado"
git status
```

No incluyas tokens, claves, respaldos SQL, `.env.sendgrid.local`, `.env.adamspay.local`,
`.cloudflare-tunnel-token` ni `cloudflare-tunnel-token.txt`. Están ignorados; nunca uses
`git add -f` para agregarlos. No compartas un diff que contenga credenciales.

6. Publicá el commit:

```powershell
git push origin main
git status
```

Si Git dice `nothing to commit`, no hay cambios nuevos preparados. Si el push falla
porque hay cambios remotos, no fuerces el envío: revisá el estado y la divergencia.
Si hay un error de credenciales de GitHub, resolvé el inicio de sesión; no pegues tokens
en el chat ni en comandos que queden registrados.

## Comandos de push para ambos proyectos

```powershell
git -C C:\TESIS\tesis_backend push origin main
git -C C:\TESIS\tesis_frontend push origin main
```

## Ver un cambio en localhost y en la web pública

Guardar un archivo, hacer commit y hacer push son acciones distintas a desplegar.

- **React en localhost:5173:** con Docker encendido, guardar un archivo debe actualizar
  la interfaz. Se habilitó polling para los montajes de Windows. Si tenés una pestaña
  vieja, recargala con Ctrl+F5 (no lo hagas si aún necesitás copiar un código recién
  generado o conservar un formulario sin guardar).
- **React en www.incidentclicpy.info:** se sirve una compilación dentro de Nginx, no
  Vite. Hay que reconstruir y actualizar el gateway después de modificar el frontend.
  Ejecutá lo siguiente desde backend:

```powershell
Set-Location C:\TESIS\tesis_backend
$demoComposeArgs = @('-f','docker-compose.yml','-f','docker-compose.demo.yml','-f','docker-compose.tunnel.yml','--profile','tunnel')
docker compose @demoComposeArgs build demo-gateway
docker compose @demoComposeArgs up -d --no-deps demo-gateway
docker compose @demoComposeArgs ps
```

- **PHP:** el código está montado desde la carpeta backend. Si cambiaste código usado
  por procesos en segundo plano, reiniciá `worker` y `scheduler` con el mismo perfil.
  Si cambiaste configuración de Laravel, limpiá su caché y reiniciá esos procesos:

```powershell
docker compose @demoComposeArgs exec -T api php artisan config:clear
docker compose @demoComposeArgs restart worker scheduler
```

- **Dependencias o Dockerfiles:** pueden requerir instalar dependencias o reconstruir
  servicios y volúmenes de dependencias. Revisá ese caso antes de actualizar; un
  commit/push por sí solo no instala paquetes en los contenedores.
- **Migraciones de base de datos:** hacé un respaldo previo y revisá qué migraciones
  faltan. Solo si el cambio lo requiere, aplicá las migraciones revisadas con
  `docker compose @demoComposeArgs exec -T api php artisan migrate --force`.
  Nunca uses `migrate:fresh` ni seed para una actualización normal de la demo.

El perfil público fija URLs HTTPS, desactiva depuración y evita seeds al arrancar.
No lo reemplaces por un `docker compose up` de la configuración base sin revisar:
esa configuración se diseñó originalmente para la instalación local.
No uses `docker compose down -v`, no borres volúmenes y no regeneres `APP_KEY`:
perderías datos o el acceso al contenido cifrado.

Finalmente, comprobá la página, un login, la API y las pantallas que cambiaste. Un
build correcto no demuestra por sí solo que todo el flujo del usuario funcione.
