Infra local (MySQL + Redis)

Este repositorio incluye un `docker-compose.yml` mínimo para levantar servicios necesarios en desarrollo y pruebas de integración.

Arrancar infra (Linux/macOS):

```bash
docker compose up -d
```

En Windows PowerShell:

```powershell
docker compose up -d
```

Variables de entorno importantes (ejemplo `.env`):

- `DB_CONNECTION=mysql`
- `DB_HOST=127.0.0.1`
- `DB_PORT=3306`
- `DB_DATABASE=laravel`
- `DB_USERNAME=laravel`
- `DB_PASSWORD=laravel`
- `CACHE_DRIVER=redis`
- `REDIS_HOST=127.0.0.1`
- `REDIS_PASSWORD=null`
- `REDIS_PORT=6379`

Uso en CI: levantar servicios antes de ejecutar tests e inyectar las mismas variables de entorno en el pipeline.
