# AWS S3, adjuntos de 5 MB e inicio móvil

## Cambios implementados

- Inicio muestra actividad reciente como tarjetas a 700 px o menos; escritorio conserva la tabla. Estadísticas y grillas usan columnas de ancho mínimo cero.
- Fotografías y documentos de incidencias: hasta 5 archivos de 5 MiB (5 × 1024 × 1024 bytes) cada uno. Comprobantes: una imagen de hasta 5 MiB. Formatos originales: JPG, PNG y WebP; también PDF para el alta de incidencias.
- PHP: `upload_max_filesize=5M`, `post_max_size=28M`, máximo 5 archivos. Nginx local y gateway público: 28M por petición, suficiente para cinco adjuntos completos y metadatos.
- Una selección rechazada bloquea el alta hasta elegir archivos válidos o pulsar explícitamente Descartar selección y continuar sin adjuntos. Se conserva la selección válida anterior y no se pierde por cancelar el selector.
- El frontend manda `cantidad_archivos`; el backend verifica que coincida con los recibidos antes de crear la incidencia. No se devuelve éxito con archivos faltantes.
- Se registra `disco` en cada archivo y comprobante. La migración marca los existentes con el almacenamiento activo en ese momento; no copia ni borra objetos. Al habilitar AWS, los antiguos siguen en su disco original, y las descargas conservan autenticación y permisos.

## Datos confirmados por el titular

- Bucket privado: `incidentclicpy` (`arn:aws:s3:::incidentclicpy`).
- Región: `us-east-2`, Ohio.
- Cifrado: SSE-S3 (`AES256`); no se necesita una clave KMS.

## Archivo privado de configuración

Completar `C:\TESIS\tesis_backend\.env.aws-s3.local`:

```dotenv
AWS_S3_ENABLED=false
AWS_S3_BUCKET=incidentclicpy
AWS_S3_REGION=us-east-2
AWS_S3_ACCESS_KEY_ID=
AWS_S3_SECRET_ACCESS_KEY=
AWS_S3_SESSION_TOKEN=
AWS_S3_KMS_KEY_ARN=
```

Usar **Access Key ID y Secret Access Key** de una identidad IAM dedicada, sin permisos de administrador ni credenciales root. El titular ya cargó ambas credenciales en el archivo privado. Si se utilizan credenciales temporales STS, también hace falta Session Token y renovar antes de su vencimiento. Para SSE-S3 dejar KMS Key ARN vacío. No pegar claves en el chat ni incluirlas en capturas o commits.

El archivo está excluido de Git y del build Docker; se carga solo en api, worker y scheduler. AWS_S3_ENABLED queda **false** hasta comprobar acceso. No cambiar el disco legado `s3` ni sus variables AWS existentes: corresponden a MinIO. El disco nuevo `aws_s3` utiliza exclusivamente variables `AWS_S3_*`, endpoints AWS estándar y cifrado SSE-S3.

## Permisos y privacidad del bucket

Usar `aws-s3-incidentclicpy-iam-policy.json` como política de referencia, asociada a la identidad dedicada y solo a este bucket. Restringe las operaciones a `incidencias/*` y `comprobantes/*`. DeleteObject se necesita para limpiar una carga si falla la transacción; no habilita borrado del bucket. La concesión de PutObjectAcl está limitada a `bucket-owner-full-control`, usada por el adaptador instalado; no permite public-read ni otras ACL.

Mantener **Block Public Access** habilitado, Object Ownership en **Bucket owner enforced** y SSE-S3. El SDK envía bucket-owner-full-control, aceptado con ACL deshabilitadas, sin abrir acceso público. El navegador no accede directamente a AWS ni recibe claves: descarga las imágenes mediante la API autenticada. No hace falta habilitar CORS público del bucket para este flujo.

## Procedimiento de activación

1. Cargar las credenciales en el archivo privado, sin cambiar Enabled.
2. Avisar para cargar el env_file y hacer una prueba acotada de escritura, lectura y limpieza bajo los prefijos autorizados. No activar AWS si la verificación falla.
3. Solo después de comprobar acceso y política, activar `AWS_S3_ENABLED=true` y recrear api/worker/scheduler con **docker-compose.yml + docker-compose.demo.yml + docker-compose.tunnel.yml**, `--profile tunnel`. El overlay público debe mantener `RUN_MIGRATIONS=false` para no ejecutar seeders.
4. Nuevas cargas irán a AWS. Los archivos previos permanecerán donde estaban; una migración física de objetos requeriría una operación separada, con validación de integridad y aprobación del titular.

No ejecutar migrate:fresh, db:seed, eliminar volúmenes ni regenerar APP_KEY. Los enlaces públicos siguen en https://www.incidentclicpy.info. La incidencia #14 quedó sin archivos en su creación anterior: no se puede recuperar una foto que no llegó al servidor; se deberá adjuntar de nuevo desde su detalle.

## Primera prueba con credenciales: bloqueo inicial por permisos (resuelto)

Las credenciales cargadas se probaron en un contenedor efímero con RUN_MIGRATIONS=false, sin recrear servicios ni modificar datos de la aplicación. AWS devolvió AccessDenied al intentar listar el prefijo de prueba y escribir un objeto temporal bajo incidencias/_conexion/. El diagnóstico de listado confirma que ninguna política de identidad autoriza s3:ListBucket para este bucket. También falló la escritura sin ACL, por lo que no se trata únicamente de la opción de ACL del adaptador.

En esa primera prueba las escrituras fueron rechazadas: no se guardó ningún objeto ni se adjuntó una foto a una incidencia. AWS_S3_ENABLED se mantuvo false para conservar el servicio con MinIO hasta resolver los permisos.

El titular confirmó que asoció la política limitada docs/aws-s3-incidentclicpy-iam-policy.json a la identidad IAM que corresponde a las claves cargadas. No conceder AdministratorAccess ni hacer público el bucket.

## Estado actual: AWS S3 activo y verificado

- La segunda prueba pasó listado del prefijo autorizado, escritura, lectura, cifrado AES256 y eliminación del objeto temporal.
- AWS_S3_ENABLED=true en el archivo privado. API, worker y scheduler recreados con los tres overlays y RUN_MIGRATIONS=false; los tres cargan aws_s3 como disco predeterminado. Se recargó Nginx local y público para resolver la nueva IP del contenedor API.
- Se adjuntó mediante POST público autenticado una imagen PNG de verificación a la incidencia #14. Archivo #2: prueba-conexion-aws-s3.png, 5834 bytes, 960 × 540, disco aws_s3. La imagen se identifica explícitamente como prueba, no como fotografía real del portón.
- La lectura desde S3 y la descarga HTTP autenticada del autor devolvieron exactamente el contenido enviado. Se confirmó cifrado SSE-S3. La descarga API sin sesión devolvió 401 y el acceso directo anónimo al objeto S3 devolvió 403.
- La interfaz pública mostró la miniatura y permitió ampliar la imagen. Evidencia local: C:\TESIS\output\previews\aws-s3-incidencia-14.jpg.
- La incidencia conserva su estado pendiente. Adjuntar fotos no dispara avisos de cambio de estado. No se crearon nuevas incidencias ni se modificaron permisos IAM desde la aplicación.
- Los tokens temporales de verificación fueron eliminados y la sesión demo del navegador se cerró. No se cambiaron contraseñas ni se revocaron sesiones del autor.
- El archivo previo #1 permanece disponible en el disco legado s3 (MinIO). No se trasladaron ni eliminaron archivos anteriores.

## Referencias oficiales

- https://docs.aws.amazon.com/AmazonS3/latest/userguide/access-control-block-public-access.html
- https://docs.aws.amazon.com/AmazonS3/latest/userguide/security-best-practices.html
- https://docs.aws.amazon.com/AmazonS3/latest/API/API_PutObject.html
