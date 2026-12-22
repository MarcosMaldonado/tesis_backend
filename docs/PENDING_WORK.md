# Pendientes operativos — continuar local

Actualizado tras el push de backend `87797f8` y frontend `b68152b`. Esta es la lista resumida distribuible con el repositorio; el workspace conserva el inventario detallado y el seguimiento de los 28 RF en `output/revision_pendientes_sistema/Pendientes_actualizados.md`.

## Estado confirmado

Acceso por rol/edificio, invitaciones, altas directas, contraseñas temporales, recuperación/verificación de correo, fotos privadas, gestión de comunidades/proveedores, informes PDF, auditoría y registro manual de comprobantes están implementados. SendGrid está activo y la prueba real fue recibida. Esto no equivale a entrega/rebote certificado para cada mensaje ni a una publicación online.

En alquiler/expensas el vecino es siempre el pagador. El retiro visual de la casilla redundante es un ajuste local pendiente de un commit independiente del módulo SaaS. Presupuestos mantiene la elección de responsable. La API exige vecino habilitado del edificio para los cargos mensuales.

Privacidad solicitada posteriormente: el perfil vecino no incluye Presupuestos y tampoco puede acceder por URL/API, aunque sea el pagador asignado. Detalles, comprobantes, pagos legacy/demo, monto presupuestado en incidencias y totales del tablero respetan esa restricción. Mis mensualidades conserva únicamente sus alquileres/expensas y comprobantes; no se borraron presupuestos ni se alteraron sus responsables.

Regresión posterior a esta restricción: 109 pruebas y 864 aserciones en SQLite/MySQL aislado, 3 pruebas frontend del retorno, lint y build correctos. Las pruebas del vecino cubren presupuestos asignados, imágenes, confirmación demo, montos en incidencias y exclusión del tablero; el circuito de comprobantes de sus mensualidades sigue probado. No se ejecutan proveedores reales durante la regresión.

## Orden de trabajo recomendado en local

1. **Cotización y aprobación previa del gasto.** Propuesta del proveedor, aprobación/rechazo con responsable y motivo, versionado de cambios de monto y condiciones para emitir una orden. Verificar un comprobante no equivale a autorizar previamente el gasto.
2. **Tablero e indicadores.** Filtros de período/edificio, prioridad, tiempos y estados sin datos. Separar importes de reparación, alquiler/expensas y SaaS. Los informes actuales son de incidencias, no un libro de caja mensual completo.
3. **Aplicado: planes y suscripciones locales.** Referencia ya confirmada: Básico USD 15/hasta 20 unidades, Profesional USD 30/hasta 50, Empresarial USD 50/51+ sin máximo definido. Pantallas de superadministrador y administrador, comunidad/contratante, selección/cambio, vencimiento, renovación manual, cancelación/suspensión, historial y límites efectivos de unidades están implementados. Queda facturación/cobro comercial, renovación automática y política de prueba/mora; no confundir registro local con dinero recibido. Ver SAAS_PLANS_AND_SUBSCRIPTIONS.md.
4. **Completar unidades y residencia.** Catálogo de unidades, estado y capacidad ya implementado desde la suscripción. Falta vincular estructuralmente usuarios/invitaciones y cambios de residencia; los departamentos existentes siguen siendo texto. Varios edificios por administrador requiere confirmar ese alcance antes de implementarlo.
5. **Flujos configurables.** Estados y transiciones por comunidad, permisos, requisitos y versión aplicable a incidencias existentes. Hoy existe un flujo común fijo.
6. **Correo y notificaciones.** Event Webhook autenticado/idempotente, entrega/rebotes/diferimientos/descartes, consulta de errores y reintentos seguros, preferencias y avisos financieros. El webhook real necesita HTTPS accesible. Probar invitación/recuperación/verificación desde otro dispositivo cuando exista URL pública.
7. **Respaldo y operación.** Copia y restauración comprobada de SQL, fotos y configuración privada/APP_KEY, monitoreo/alertas, retención, privacidad y recuperación tras fallos.
8. **Validación y continuidad técnica.** Pruebas de interfaz completas por rol/edificio, móvil, teclado/contraste, concurrencia/carga, errores y estados vacíos; actualizar manuales y aceptación de piloto. Terminar separación de App.jsx, errores uniformes y entregas reproducibles.

## Ampliaciones que requieren reglas o alcance explícitos

- Mensualidades recurrentes, contratos, mora/intereses, pagos parciales, anulación/reversión y conciliación bancaria. Hoy los cargos se crean expresamente y el pago completo se verifica manualmente; los filtros cancelado/expirado no implementan esas operaciones.
- Autogestión completa del perfil y permisos granulares si se mantienen en alcance; no hay un editor de permisos.
- Confirmar visibilidad comunitaria de incidencias/datos personales y si el catálogo de proveedores seguirá siendo global.

## Seguridad pendiente antes de cualquier acceso externo

- Revocar y sustituir la clave SendGrid publicada en conversación; no consta completado. La nueva clave se carga en el entorno privado, no en Git ni en React.
- Revisar autenticación DNS del remitente (SPF/DKIM/DMARC) sin alterar los registros que ya funcionan.
- Sustituir credenciales demo, desactivar depuración de Laravel y usar una copia con datos ficticios/controlados para la demostración.
- Servir el frontend compilado; no exponer Vite dev ni los puertos de MySQL, Redis, MinIO, Mailpit o Docker a Internet.
- Ajustar URL pública, CORS, proxies confiables, HTTPS y enlaces; decidir participantes autorizados y política de acceso.

## En pausa: no contratado ni publicado

- **Supabase/PostgreSQL:** agregar driver PHP, revisar migraciones/consultas/restricciones y permisos, ensayar datos/archivos/secuencias en una base separada y ejecutar regresión/restauración. No se migró MySQL ni se cambió Sanctum.
- **Alojamiento externo:** Vercel/Supabase disponibles; Railway no contratado. No es requisito para seguir trabajando local.
- **Demo desde casa:** evaluar Cloudflare Tunnel antes de abrir puertos. Permite conexión saliente sin IP pública, pero sigue publicando una aplicación y exige preparación de seguridad. La PC, Docker e Internet deben permanecer activos. No se creó túnel ni se cambió DNS/router/firewall.
- **AdamsPay real:** homologación, credenciales de pruebas, autenticidad/idempotencia de eventos y conciliación, comercio receptor y liquidación al proveedor. Continúa bloqueado; guardar datos bancarios o un comprobante no transfiere fondos.

### Prueba integral: AdamsPay de pruebas para renovación SaaS

El 22/12/2026 se completó la prueba autorizada de Básico Arasy: una deuda PYG 97.500, Simulador, transacción 4408093008616 **Cobrada** observada en el panel administrativo de AdamsPay. Retorno local real configurado y verificado con `doc_id`; consulta autenticada del servidor confirmó `paid/success`. Arasy pasó de 22/01/2027 a 22/02/2027, versión 2; repetir la conciliación dejó un solo movimiento y auditoría. El intento USD se conserva cerrado tras verificar deuda inexistente. Se corrigieron `x-if-exists:false` rechazado por staging, parámetro de retorno e importes exactos de seis decimales. El rechazo de encabezado no prueba falta de soporte USD; se mantiene PYG por decisión del responsable, a 6500 PYG/USD. Faltan webhook HTTPS público y validación de identidad/ambiente para automatizar; producción, tarjetas guardadas, renovación automática y demás servicios no están habilitados. Claves en archivo privado; rotarlas por exposición anterior. Regresión: 107 pruebas/818 aserciones SQLite y MySQL aislado secuencial, 3 pruebas frontend de retorno, lint/build correctos. Ver `ADAMSPAY_SAAS_SANDBOX.md` para alcance y evidencia.

Hostinger registra `incidentclicpy.info`; Cloudflare administra DNS. Un registro A puede apuntar a una IP pública enrutable, pero no configura el router ni HTTPS y puede requerir DNS dinámico. Toda publicación o apertura de puertos se decide y autoriza por separado.

Referencias: [Cloudflare Tunnel](https://developers.cloudflare.com/tunnel/), [DNS dinámico](https://developers.cloudflare.com/dns/manage-dns-records/how-to/managing-dynamic-ip-addresses/).
