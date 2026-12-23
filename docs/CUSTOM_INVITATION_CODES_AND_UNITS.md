# Códigos personalizados y vinculación a unidades

## Códigos de invitación

- En Usuarios > Invitar vecino hay dos opciones explícitas: Código aleatorio y
  Código personalizado. Aleatorio crea 40 caracteres; Personalizado exige escribir
  el valor deseado, por ejemplo `BienvenidoArasy26`, sin sustituirlo por uno aleatorio.
- Personalizados: 12–64 caracteres ASCII, solo letras, números y guiones, incluyendo
  al menos una letra y un número. Se recortan espacios exteriores; se distingue el uso
  de mayúsculas y minúsculas para mantener compatibilidad con los códigos anteriores.
- `POST /api/invitaciones` acepta `codigo_personalizado` junto con las opciones de
  entrega existentes (`codigo`, `enlace`, `correo`). No cambia el comportamiento de
  envío: la opción de código no envía correo.
- Puede indicarse `tipo_codigo=aleatorio|personalizado`. El segundo exige el campo;
  el primero no admite texto personalizado. La interfaz no envía borradores de texto
  al volver a Aleatorio. Se mantiene compatibilidad con clientes sin `tipo_codigo`.
- Vigencia de 1 a 30 días, 7 por defecto. Validar o abrir el enlace NO consume la
  invitación: el consumo es atómico con el registro exitoso del vecino.
- Solo se guarda `codigo_hash`; no se agrega texto plano a la base ni auditoría.
  La respuesta de creación permite copiar el código/enlace una vez. El fragmento
  `#codigo=` sigue evitando incorporarlo a los logs de URL del servidor.
- No se reutilizan códigos anteriores, ni siquiera usados, vencidos, revocados o
  archivados. Se comprueba `withTrashed` y se conserva el índice único de la base
  para impedir duplicados simultáneos entre edificios.
- No se habilita acceso sin contraseña. La invitación solo permite crear una cuenta
  de vecino, con el edificio, unidad y correo restringido definidos por administración.

## Unidades registradas

- Usuarios (alta/edición) e invitaciones muestran un selector del catálogo del edificio.
  Se recorren todas las páginas; no se limita la selección a las primeras 20 unidades.
  Cambiar de edificio descarta la selección anterior. Hay estado de carga/error y reintento.
- El servidor recibe `unidad_id`, comprueba edificio y estado y obtiene el departamento
  del `codigo` de esa unidad, sin confiar en la etiqueta enviada por el navegador.
- Una misma unidad admite varios residentes; no se crean ni duplican unidades al
  vincular usuarios, ni se consume capacidad por cada residente.
- Migración aditiva `2026_12_26_000000_link_users_and_invitations_to_units` agrega
  claves foráneas opcionales a `usuarios` e `invitaciones`. No realiza backfill ni
  inventa vínculos a partir de los textos antiguos. La etiqueta `departamento` se
  conserva para compatibilidad con pantallas e informes anteriores.
- Un vecino existente se vincula desde Editar usuario. Los registros anteriores sin
  vínculo muestran una opción para conservar su texto; también puede retirarse la
  vinculación explícitamente. No se reasignó automáticamente a ningún usuario vivo.
- Un vínculo existente a una unidad inactiva puede conservarse al editar otros datos,
  pero esa unidad no se ofrece para nuevas asignaciones. Una invitación pendiente
  vinculada a una unidad desactivada no puede crear una cuenta mientras esté inactiva.
- El registro público rechaza `unidad_id` aportado por el solicitante: toma el vínculo
  de la invitación y lo vuelve a validar dentro de la transacción.
- El administrador solo opera en su edificio; el superadministrador elige edificio.
  Mover un usuario a otro edificio retira el vínculo anterior si no se eligió otra
  unidad válida. No permite conservar una unidad de otro edificio.

## Aplicación y verificaciones

- Respaldo previo a la migración:
  `C:\TESIS\backups\unit-links-20261222\database-before-unit-links.sql`.
- Migración aplicada sin seeds ni recrear usuarios/pagos. Se mantienen 6 usuarios,
  6 unidades activas de Arasy y 0 pagos/órdenes después de la limpieza autorizada anterior.
- Interfaz publicada en `https://www.incidentclicpy.info`; revisados el selector de
  edición de Carlos Vecino y el de una invitación nueva con las 6 unidades reales.
  Se probó seleccionar 3B sin guardar usuario ni generar una invitación real.
- Regresión SQLite: 128 pruebas / 1114 aserciones. Casos específicos en MySQL aislado:
  15 pruebas / 208 aserciones. Frontend: 12 pruebas, lint y build correctos.
- No se enviaron correos reales ni se crearon cuentas, invitaciones o cobros para
  probar estos cambios. Las pruebas de consumo y alta se ejecutan en bases aisladas.

## Corrección de la interfaz local

Se observó en localhost el formulario anterior sin código personalizado ni selector
de unidades, mientras la versión compilada pública ya tenía esos campos. Se actualizó
el volumen de dependencias local con el lockfile actual y se recreó solo `frontend`.
Para los archivos editados desde Windows se activa `CHOKIDAR_USEPOLLING=true` y
`server.watch.usePolling` con intervalo de 300 ms, evitando depender de eventos
que no llegan al montaje Docker/WSL2. No se cambia el modo compilado público.
Referencia: https://vite.dev/config/server-options#server-watch
