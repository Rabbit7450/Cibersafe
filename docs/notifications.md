Notificaciones (mail / Slack)
================================

Configuración mínima (.env):

- `MAIL_MAILER` (recomendado: `log` para pruebas locales)
- `MAIL_HOST` / `MAIL_PORT` (si usa SMTP real)
- `NOTIFICATIONS_SLACK_ENABLED` (true/false)
- `NOTIFICATIONS_SLACK_WEBHOOK` (url del webhook de Slack)

Comando para enviar notificación de prueba:

```bash
php artisan security:notify-test
# o para enviar a un email específico
php artisan security:notify-test --email=analyst@example.com
```

La notificación crea una entrada en `notifications` (tabla de Laravel) y, si el usuario tiene `email` y `MAIL_MAILER` está configurado, enviará correo. Si `NOTIFICATIONS_SLACK_ENABLED=true` y `NOTIFICATIONS_SLACK_WEBHOOK` definido, se intentará enviar a Slack.
