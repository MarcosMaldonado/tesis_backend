# Gestión de Incidencias — Backend e infraestructura

API REST en Laravel 12 para la gestión de incidencias de comunidades residenciales. Incluye Sanctum, roles, auditoría, proveedores, adjuntos S3, reportes PDF, pagos AdamsPay y una infraestructura Docker reproducible.

## Ejecutar la demo completa

El repositorio `tesis_frontend` debe estar ubicado junto a este repositorio.

```powershell
git clone https://github.com/MarcosMaldonado/tesis_backend.git
git clone https://github.com/MarcosMaldonado/tesis_frontend.git
cd tesis_backend
docker compose up -d --build
docker compose ps
```

- Aplicación: http://localhost:5173
- API: http://localhost:8000/api
- Mailpit: http://localhost:8025
- MinIO: http://localhost:9001

Usuarios demo (contraseña `Demo2026!`):

- `super@gestionincidencias.test`
- `admin@gestionincidencias.test`
- `vecino@gestionincidencias.test`
- `proveedor@gestionincidencias.test`

## Validación

```powershell
docker compose exec api php artisan test
docker compose exec frontend npm run build
docker compose exec frontend npm run lint
docker compose logs -f api worker frontend
```

AdamsPay usa modo simulado de forma predeterminada. Las integraciones reales requieren completar las variables vacías de `.env.docker` y establecer `ADAMSPAY_MOCK=false`.

Consulta la documentación general situada en el directorio padre cuando trabajes desde el workspace completo.
