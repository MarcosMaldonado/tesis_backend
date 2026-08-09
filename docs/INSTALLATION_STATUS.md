# Estado verificado de la demo

Verificado el 9 de agosto de 2026:

- WSL 2.7.11 y Docker Desktop 4.85.0 operativos.
- Docker Engine/CLI 29.6.2 y Compose operativos.
- Laravel 12.65, Sanctum 4.3, DOMPDF 3.1, SDK de SendGrid 8.1 y Twilio 8.11 instalados.
- React 19.2, Vite 8.2, Axios 1.19, React Router 7.18 y Tailwind 4.3 instalados en el repositorio hermano.
- MySQL 8.4, Redis 7, MinIO, Mailpit, Nginx, PHP-FPM, worker y scheduler activos en Docker.
- Migraciones MySQL aplicadas y datos demo cargados: 4 usuarios y 1 plan SaaS.
- PHPUnit: 3 pruebas y 5 aserciones aprobadas dentro de Docker.
- Build del frontend: 1.858 módulos transformados; lint sin advertencias.
- HTTP: frontend, health check, login, dashboard, incidencias, PDF y planes verificados.
- Seguridad: un vecino recibe `403` al intentar acceder a planes del superadministrador.
- Las pruebas usan SQLite en memoria y no alteran MySQL.

Pendiente de credenciales externas: AdamsPay real, Amazon S3, SendGrid y Twilio. La demo utiliza AdamsPay simulado, MinIO y Mailpit.
