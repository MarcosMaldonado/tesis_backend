# Planes fijos y suscripción mensual por comunidad

## Referencia confirmada por el responsable

| Plan | Unidades | Precio fijo USD/mes por comunidad |
|---|---|---|
| Básico | Hasta 20 | 15 |
| Profesional | 21–50; capacidad máxima 50 | 30 |
| Empresarial | 51+; sin máximo indicado | 50 |

Los precios no dependen del alquiler/expensas y no se convierten a PYG. El importe por unidad mostrado en la imagen de referencia es ilustrativo: no se multiplica por residentes ni se inventa un máximo de 100 para Empresarial. Todos los módulos actuales permanecen disponibles; la diferenciación implementada es la capacidad de unidades, no funciones adicionales no definidas.

Los tres planes son catálogo fijo de solo lectura; se reemplaza el CRUD provisional de planes. La migración agrega el catálogo sin modificar ni asignar contratos a las comunidades existentes. El plan anterior de demo, su precio y suscripciones quedan preservados fuera del catálogo comercial.

## Pantallas y permisos

- Superadministrador: **Planes SaaS**, catálogo con cantidad de comunidades vigentes, listado paginado por plan/estado, responsable que seleccionó el plan y su correo, comunidad, fechas, capacidad e historial. Puede seleccionar cualquier comunidad autorizada desde el selector y administrar su suscripción/unidades.
- Administrador: **Mi suscripción**, únicamente para su comunidad. Consulta plan, tarifa, vigencia, responsable, unidades y porcentaje; selecciona/cambia plan, renueva o cancela con confirmación explícita.
- El contador global de comunidades con suscripción vigente es exclusivo del superadministrador. El administrador normal no lo ve ni lo recibe en GET `/api/planes`; conserva precios y capacidad para elegir su propio plan.
- Comunidades muestra una columna **Plan mensual SaaS** con nombre, importe/moneda, estado y enlace al plan del edificio. Distingue el estado del edificio del estado de su suscripción; sin selección muestra ese estado explícito, nunca el precio legacy como tarifa comercial.
- Vecino/proveedor: sin acceso a las pantallas ni endpoints SaaS/unidades. No se exponen contratantes de otros edificios al administrador.
- Suspender/reactivar: solo superadministrador. Una comunidad deshabilitada no admite modificaciones SaaS.

## Registro local, no pasarela de cobro

Esta entrega registra operaciones administrativas de la demo. No solicita tarjetas, no llama a SendGrid para anuncios de contratación, no genera cargos SaaS en Presupuestos, no procesa dinero ni confirma pagos bancarios. La selección necesita confirmación antes de grabar. Una integración comercial de facturación/cobro, impuestos, mora, reembolsos y renovaciones automáticas requiere otro circuito.

Ampliación preparada: renovación mensual con AdamsPay de Pruebas, inicialmente desactivada. Al activarla se bloquea la renovación local directa y se exige orden/confirmación canónica del proveedor. Ver `ADAMSPAY_SAAS_SANDBOX.md`; no equivale a una integración de producción ni a tarjetas guardadas.

- Seleccionar plan: un mes calendario desde hoy en America/Asuncion, sin desbordar fin de mes (31/01 → 28/02).
- El vencimiento es exclusivo: el día indicado a las 00:00 de Asunción deja de estar vigente. Se calcula en cada consulta/alta; no depende de que el scheduler ejecute una tarea.
- Cambiar plan: inmediato, conserva el vencimiento y registra la nueva tarifa fija; no calcula prorrateos ni cargos diferenciales. Se rechaza una reducción si las unidades activas exceden la capacidad del nuevo plan.
- Renovar: agrega un mes al vencimiento futuro; si ya venció, desde hoy. No reinicia el período ni pierde días pagados/registrados. Una cancelación requiere nueva selección; una suspensión necesita intervención del superadministrador.
- Cancelar: bloquea nuevas altas inmediatamente, sin borrar historia ni calcular reembolsos.
- Una suspensión puede reactivarse solo dentro del período aún vigente; no se regalan días ni se renueva con ese botón.
- Precio, moneda, contratante inicial y movimientos quedan almacenados. Un cambio/renovación conserva el contratante original; el autor de cada movimiento se consulta en el historial.
- UUID de solicitud, versión y bloqueo de comunidad evitan duplicados por reintentos y sobrescritura desde pantallas desactualizadas. Los cambios se revierten si falla el historial o la auditoría.

## Unidades y capacidad efectiva

La misma pantalla administra un catálogo de departamentos/unidades: alta, listado paginado y desactivación/reactivación sin borrar registros. No se deduce el número de unidades del número de usuarios ni se generan departamentos ficticios.

Uso = unidades activas registradas / capacidad del plan. Básico y Profesional muestran registradas, disponibles y porcentajes utilizado/libre. Empresarial muestra el conteo y “sin tope definido”, sin un porcentaje falso. Es necesario registrar todas las unidades reales, incluso desocupadas. Inactiva significa retirada del catálogo operativo, no departamento vacante.

La API comprueba capacidad al crear/reactivar unidades y antes de cambiar a un plan menor. Todas estas operaciones bloquean la misma comunidad que las operaciones de suscripción para serializar los controles. Códigos duplicados se normalizan (espacios/mayúsculas) y se rechazan.

Las etiquetas de departamento existentes en usuarios/invitaciones no cambian ni se convierten automáticamente en unidades; el vínculo estructurado unidad-residentes y los cambios de residencia siguen pendientes. No existe un límite comercial de usuarios en la referencia: el campo legacy limite_usuarios se conserva por compatibilidad y no se presenta como una cuota aprobada ni se aplica a estos planes.

## Vencimiento y continuidad

Con una suscripción SaaS gestionada vencida, suspendida o cancelada, la API bloquea nuevas unidades, incidencias, invitaciones y altas de usuarios (incluido consumir una invitación anterior). Mantiene consulta, atención de incidencias existentes, comprobantes, historial y la gestión de renovación. No borra datos ni revoca el acceso necesario para renovar.

Las comunidades de demo sin selección SaaS explícita conservan su funcionamiento anterior. La instalación de la migración no activa cobros, no crea vencimientos arbitrarios y no bloquea comunidades existentes.

## Endpoints

- GET `/api/planes`: tres planes fijos; administrador/superadministrador.
- GET `/api/suscripciones`: listado global paginado y filtros; solo superadministrador.
- GET/POST `/api/comunidades/{id}/suscripcion`: consulta/operación autorizada.
- GET `/api/comunidades/{id}/suscripcion/historial`: historial paginado con autor.
- GET/POST `/api/comunidades/{id}/unidades` y PATCH `/api/comunidades/{id}/unidades/{unidad}`.

El POST de suscripción exige acción, versión actual (null al primer alta), UUID de solicitud y confirmación. No admite seleccionar el plan legacy como tarifa comercial. Las nuevas entidades se muestran también en Auditoría.

## Validación y despliegue

Regresión completa: 86 pruebas y 613 aserciones tanto en SQLite como en MySQL aislado; lint/build frontend sin errores. Cobertura específica de precios, permisos/aislamiento, contratante, porcentaje, límites, reducción de plan, reactivación, duplicados, fechas fin de mes, vencimiento, renovación, cancelación/suspensión, resumen mensual en Comunidades, contador global exclusivo del superadministrador y rollback ante fallo de auditoría. Verificación visual del catálogo, detalle de comunidad y confirmación sin completar contrataciones durante aquella revisión. No ejecutar migrate:fresh contra la demo.

La migración aplicada a la demo es aditiva; se comprobaron preservados los planes previos, suscripciones y pagos. No se asignaron planes automáticamente durante el despliegue.

Posteriormente, por petición expresa del responsable, se asignó **Básico USD 15/mes** al **Edificio Arasy** en la demo local mediante el mismo controlador de suscripciones, con movimiento y auditoría. Vigencia registrada: 22/12/2026 hasta 22/01/2027 (vencimiento exclusivo). No se procesaron cobros ni se enviaron correos; el registro legacy se conserva. El catálogo permanece en cero unidades reales registradas, con capacidad disponible de 20: no se generaron departamentos ficticios para simular uso.
