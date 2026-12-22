# IncidentClicPy — Backend e infraestructura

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

AdamsPay usa modo simulado de forma predeterminada. Los cobros reales permanecen bloqueados hasta validar el contrato del proveedor; cambiar solamente `ADAMSPAY_MOCK` no habilita cobros reales.

## Vecinos, invitaciones y correo

Ingresá como administrador y abrí **Usuarios**. Podés generar una invitación de un solo uso con edificio/departamento, enviarla por correo o copiar su enlace/código, y dar de alta un vecino directamente. Las invitaciones vencen inicialmente en 7 días y pueden revocarse. El superadministrador también puede dar de alta administradores y cuentas de proveedores.

Por defecto los mensajes se envían a Mailpit (`http://localhost:8025`). Docker permite activar SendGrid mediante el archivo opcional `.env.sendgrid.local`, excluido de Git y de las imágenes: requiere una API key privada, un remitente verificado y `SENDGRID_ENABLED=true`. La instalación local ya tiene SendGrid activo y su prueba externa fue recibida; ese secreto no se distribuye con el repositorio. Consultá [reglas y configuración completas](docs/ACCESS_INVITATIONS_AND_SENDGRID.md).

La batería habitual usa SQLite en memoria. Para probar en MySQL se admite exclusivamente una base separada llamada `gestion_incidencias_test`, mediante `QA_DB_CONNECTION=mysql` y `QA_DB_DATABASE=gestion_incidencias_test`; nunca usar la base demo para RefreshDatabase.

Consulta la documentación general situada en el directorio padre cuando trabajes desde el workspace completo.

## Perfiles, seguridad y evidencia

La ficha de proveedor permite editar contacto y cuenta bancaria cifrada (referencia para transferencias, no destino automático de AdamsPay). Usuarios permite generar contraseñas, enviar acceso y exigir el cambio al primer ingreso. Las invitaciones se pueden revocar o eliminar del listado conservando su auditoría.

**Auditoría**, debajo de Informes, muestra eventos importantes filtrados por edificio, tipo y fecha. El detalle de una incidencia muestra sus fotos, permite ampliarlas/agregarlas y presenta “Sin foto” cuando no hay imágenes. Consultá [funcionamiento y límites](docs/PROFILES_PASSWORDS_AUDIT_AND_PHOTOS.md).

## Módulos operativos y recuperación

Informes ofrece filtros, vista previa paginada, indicadores y PDF. Comunidades permite consultar/editar el edificio y al superadministrador crear/habilitar/deshabilitar edificios. Proveedores incluye altas, búsqueda, paginación, baja lógica y reactivación con preservación del historial.

Login incluye **Olvidé mi contraseña**. La recuperación usa enlace de un solo uso de 60 minutos, revoca sesiones y no inicia sesión automáticamente. También se puede confirmar el correo desde el aviso de la cuenta. El destino de los mensajes depende del modo Mailpit/SendGrid; las cuentas sin correo verificado no quedan bloqueadas globalmente en la demo. Los enlaces todavía requieren configurar `FRONTEND_URL` con una dirección pública para utilizarlos fuera de este equipo. Consultá [reglas y configuración de estos módulos](docs/REPORTS_COMMUNITIES_PROVIDERS_RECOVERY.md).

## Presupuestos y mensualidades

El menú **Presupuestos** reemplaza Pagos: **Registrar pago** adjunta una imagen privada del comprobante y deja la operación por verificar. La administración puede asignar el pago a un vecino y revisar/confirmar o rechazar el comprobante. **Alquiler y expensas** registra cargos por vecino, tipo y mes sin duplicarlos; el vecino dispone de **Mis mensualidades**. Los importes se ingresan expresamente y no se generan cobros ni transferencias automáticas. Consultá [alcance y controles](docs/MANUAL_BUDGETS_RENT_AND_EXPENSES.md).

## Próximos pasos

Se continúa local por decisión del responsable. La [lista actualizada de pendientes](docs/PENDING_WORK.md) distingue desarrollo funcional, ampliaciones por definir y publicación/integraciones externas en pausa. Alquiler y expensas siempre exige vecino responsable desde la API.

## Planes y suscripción SaaS

**Planes SaaS** del superadministrador y **Mi suscripción** del administrador gestionan los tres planes fijos: Básico USD 15/hasta 20 unidades, Profesional USD 30/hasta 50 y Empresarial USD 50/51+ sin máximo definido. Incluyen comunidades suscriptas, contratante, cambios, vencimientos, renovación manual e historial. El catálogo de unidades permite consultar capacidad utilizada/disponible; la API controla límites y nuevas altas con suscripción vencida. La demo no mueve dinero real ni renueva automáticamente. Los precios se conservan en USD y muestran referencia en PYG cuando hay una tasa configurada. Consultá [reglas, permisos y compatibilidad](docs/SAAS_PLANS_AND_SUBSCRIPTIONS.md).

El listado **Comunidades** también muestra el plan mensual, importe/moneda y estado de cada suscripción. Arasy recibió Básico USD 15/mes por petición expresa del responsable para la demo, sin cobro; no es una asignación automática para futuros edificios ni instalaciones.

## AdamsPay de pruebas para renovar SaaS

Renovación Básico de Arasy validada de extremo a extremo con AdamsPay Simulador: PYG 97.500, referencia acordada de 6500 PYG/USD, transacción 4408093008616 Cobrada observada en su panel. Retorno real `doc_id`, consulta privada de estado y renovación idempotente verificados; nuevo vencimiento 22/02/2027. Ejemplo desactivado; configuración privada local solo de Pruebas. No es el mock local ni habilita producción. Callbacks automáticos requieren URL pública y validación de identidad técnica; el circuito probado utiliza consulta manual después de retornar. Ver [evidencia, datos faltantes y controles](docs/ADAMSPAY_SAAS_SANDBOX.md). Las claves no se guardan en Git ni en React.
