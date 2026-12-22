# Presupuestos, registro manual y alquiler/expensas

## Alcance

El menú Pagos pasa a **Presupuestos**. El botón **Registrar pago** abre un registro manual con imagen privada del comprobante, no un checkout ni una transferencia. Se incorpora **Alquiler y expensas** para administración y **Mis mensualidades** para vecinos.

Son tres conceptos distintos: presupuesto de una incidencia, alquiler/expensas del vecino y suscripción SaaS de la plataforma. Los dos primeros se implementan aquí. No se usa una tarifa SaaS como alquiler ni se inventan importes de contratos: el administrador ingresa el importe autorizado de cada cargo.

## Presupuestos

- La administración crea concepto, incidencia autorizada e importe en PYG.
- Casilla **El pago será realizado por el vecino**. Si se marca, debe seleccionarse un vecino activo del mismo edificio; si no, la administración es responsable del registro.
- El responsable puede cambiarse únicamente mientras el presupuesto esté pendiente y no exista ningún comprobante. No se traslada una evidencia entre pagadores después de presentada.
- Vecinos no crean deudas ni se asignan cargos ajenos desde los nuevos endpoints.
- Por decisión posterior del responsable, el vecino **no ve Presupuestos**, ni siquiera los asignados a su cuenta. No se expone el listado, detalle, comprobantes, importe presupuestado de incidencias, checkout demo ni registro/confirmación de esos pagos. Se conserva el responsable y todo el historial; no se convierten presupuestos en alquileres ni se borran cargos. El vecino solo consulta y presenta comprobantes de sus propios alquileres/expensas desde Mis mensualidades. Administración y proveedor conservan su alcance anterior.
- GET `/api/presupuestos`, POST `/api/presupuestos`, PATCH `/api/presupuestos/{pago}/responsable`.

## Alquiler y expensas

- GET/POST `/api/mensualidades`. Creación solo por administrador/superadministrador.
- Cada cargo identifica edificio, vecino responsable, tipo `alquiler`/`expensa`, período YYYY-MM, concepto, monto y vencimiento opcional. El departamento se conserva como etiqueta del momento del alta, no como contrato de arrendamiento.
- Filtros por tipo, período, estado y edificio autorizado; resumen de pendientes, pagados, comprobantes por verificar y cantidad de pagos verificados.
- Una clave única edificio/vecino/tipo/período impide duplicar el mismo cargo mensual. El alta bloquea la comunidad y comprueba nuevamente la pertenencia del vecino.
- No genera automáticamente cargos, mora, intereses, contratos ni pagos recurrentes. Cada alta requiere decisión explícita de la administración.
- El vecino solo ve sus cargos y registra el comprobante de los que le corresponden. Otros residentes no ven imágenes, cargos ni datos personales ajenos.

## Registrar pago

- POST `/api/pagos/{pago}/registrar`: fecha declarada, método, referencia/observación e imagen obligatoria JPG/PNG/WebP, máximo 2 MB.
- Solo importe completo del cargo; no se implementan pagos parciales ni un comprobante para agrupar varias deudas.
- La presentación NO cambia el estado financiero a pagado. Se muestra **Por verificar** hasta revisión administrativa.
- Solo un comprobante pendiente por cargo; los rechazados se conservan y puede presentarse otro (hasta 10 evidencias por cargo).
- UUID de solicitud y comparación de metadatos/contenido evitan duplicar una presentación por reintento. No se sustituye una imagen ya presentada.
- Descarga autenticada GET `/api/comprobantes/{id}/imagen`, autorizada por edificio/titular, sin URL pública del almacenamiento. La ruta interna y el hash de archivo no se serializan.
- Si falla el alta o la auditoría se revierten los metadatos y se retira el objeto subido.

## Verificación administrativa

- PATCH `/api/comprobantes/{id}/revisar`, decisión `verificar` o `rechazar`.
- Antes de confirmar, la persona administradora debe contrastar la recepción del importe completo: una imagen no es una validación bancaria automática.
- **Marcar pago verificado** confirma recibo/cargo en una transacción con bloqueo, auditoría, revisor y fecha. La fecha declarada del pago se conserva separada de la fecha/hora real de verificación.
- El rechazo requiere motivo, mantiene el cargo pendiente y permite nueva presentación. No destruye la evidencia.
- Una revisión confirmada no puede sobreescribirse por otra decisión. Repetir la misma confirmación no duplica importes ni cambia la primera fecha de verificación.
- La interfaz final muestra **Pago verificado** y el responsable/instante de revisión. El botón de confirmación deja de estar disponible para impedir dobles verificaciones.
- Se registra auditoría de cargo, presentación, asignación de pagador, rechazo y verificación; solo la administración autorizada verifica. El vecino no puede autoverificarse.

## Compatibilidad e historial

- Los pagos preexistentes se conservan como `presupuesto`, origen `pasarela`; no se marcan verificados por migración. Los asociados a una cuenta vecina mantienen su condición de pago del vecino.
- Esa atribución histórica identifica al pagador, pero ya no concede visibilidad al vecino. El alcance central excluye presupuestos de sus listados, totales del tablero, detalles, imágenes y confirmaciones. La creación legacy de pagos de incidencias es solo administrativa.
- Un pago histórico ya pagado puede revisarse mediante PATCH `/api/pagos/{pago}/verificar-historico`, solo administración y con motivo obligatorio. No cambia la fecha ni el monto originales.
- Los nuevos cargos son origen `manual`, con identificador interno MANUAL, sin llamada a AdamsPay ni enlace de cobro. No pueden confirmarse con el botón demo o eventos de pasarela.
- Las rutas de prueba y la creación legacy de deudas siguen separadas para compatibilidad con las pruebas existentes; no son el nuevo flujo de registro manual. AdamsPay real continúa pendiente de homologación.
- `/pagos` redirige al nuevo menú. Los informes mensuales de incidencias siguen mostrando solo pagos vinculados a las incidencias filtradas; no se mezclan automáticamente con caja de alquiler/expensas.
- La migración es aditiva; en SQLite se reponen los triggers del importe al reconstruir la tabla por sus claves foráneas. No ejecutar migrate:fresh contra la demo.

## Pruebas y pendientes separados

Pruebas en bases aisladas: selección de responsable, membresía, duplicados mensuales, imágenes privadas, rechazo/nueva presentación, verificación idempotente, validación de archivos y fechas, rollback de evidencia/auditoría, bloqueo del bypass demo y preservación de pagos históricos.

Planes SaaS son un concepto separado. El responsable ya confirmó Básico USD 15/hasta 20 unidades, Profesional USD 30/hasta 50 y Empresarial USD 50/51+ sin máximo definido. Las pantallas y el ciclo administrativo local están documentados en SAAS_PLANS_AND_SUBSCRIPTIONS.md; sus tarifas no modifican alquileres, expensas ni presupuestos.
