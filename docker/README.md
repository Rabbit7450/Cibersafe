# Infra local con Docker

Este `docker-compose.yml` levanta un MySQL 8 y Redis para usar en desarrollo o pruebas locales.

Servicios creados:
- `db` (MySQL 8.0) en el puerto `3306` con credenciales por defecto (ver abajo).
- `redis` en el puerto `6379`.

Variables por defecto (modifica en `.env` si prefieres):
- DB_HOST=127.0.0.1
- DB_PORT=3306
- DB_DATABASE=ciber
- DB_USERNAME=ciber
- DB_PASSWORD=ciberpass
- REDIS_HOST=127.0.0.1
- REDIS_PORT=6379

Cómo arrancar:

```bash
docker compose up -d
```

Esperar a que MySQL inicialice (unos segundos) y luego ejecutar migraciones:

```bash
# desde la raíz del proyecto
cp .env.example .env
# editar .env con las variables DB_* y REDIS_* arriba si es necesario
composer install
php artisan key:generate
php artisan migrate --force
```

Probar que la app responde (servidor embebido):

```bash
php artisan serve --host=0.0.0.0 --port=8000
```

Notas:
- Para pruebas de mTLS deberás colocar un terminador TLS (nginx/traefik) delante y configurarlo.
- En CI recomendamos usar servicios gestionados para DB/Redis o containers efímeros.
