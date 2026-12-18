# Operación, endurecimiento y respaldos (SIGER / HelpDesk 2.0)

## 1. Endurecimiento de la bitácora en MySQL (RF-020)

La aplicación ya impide modificar o eliminar registros de `activity_log` mediante [`App\Models\RegistroBitacora`](../app/Models/RegistroBitacora.php) y [`RegistroBitacoraBuilder`](../app/Models/RegistroBitacoraBuilder.php) (incluido `activitylog:clean`).

Para reforzar la inalterabilidad a nivel de base de datos en **producción**, se recomienda utilizar una cuenta de aplicación con privilegios mínimos que no tenga `UPDATE` ni `DELETE` sobre `activity_log` (y ejecutar migraciones con una cuenta administrativa separada):

```sql
-- Referencia para producción (ajustar nombres de base de datos, usuario y host)
REVOKE ALL PRIVILEGES ON `siger`.* FROM 'siger_app'@'%';

-- Permisos de operación normal por tabla según corresponda, evitando UPDATE/DELETE en activity_log:
GRANT SELECT, INSERT, UPDATE, DELETE ON `siger`.* TO 'siger_app'@'%';
-- Nota: MySQL no soporta "REVOKE UPDATE, DELETE ON tabla" si el GRANT fue global a la BD.
-- Para aplicar restricción estricta en activity_log, otorgar privilegios por tabla
-- o usar un rol de solo inserción:
-- GRANT SELECT, INSERT ON `siger`.`activity_log` TO 'siger_app'@'%';
FLUSH PRIVILEGES;
```

> Verificación: con la cuenta de aplicación, `SELECT` e `INSERT` sobre `activity_log` deben funcionar normalmente; `UPDATE` y `DELETE` deben ser rechazados por MySQL.

---

## 2. Respaldos diarios automatizados (RNF-08)

RNF-08 exige respaldo diario automatizado de **base de datos** y **archivos digitales** con retención mínima de **30 días**.

### Qué respaldar
1. Base de datos MySQL (`siger`).
2. Almacenamiento privado de documentos y evidencias (`storage/app/private`).

### Script de referencia (Linux / cron)

```bash
#!/usr/bin/env bash
set -euo pipefail

BACKUP_DIR="/var/backups/siger"
RETENCION_DIAS=30
FECHA="$(date +%Y-%m-%d_%H%M%S)"

mkdir -p "$BACKUP_DIR"

# 1. Base de datos (usar ~/.my.cnf o variables seguras en lugar de pasar contraseñas en CLI)
mysqldump --single-transaction --routines --triggers --quick siger \
  | gzip > "$BACKUP_DIR/db_${FECHA}.sql.gz"

# 2. Archivos digitales privados
tar -czf "$BACKUP_DIR/storage_${FECHA}.tar.gz" -C /var/www/html/storage/app private

# 3. Retención de 30 días
find "$BACKUP_DIR" -type f -name 'db_*.sql.gz' -mtime +"$RETENCION_DIAS" -delete
find "$BACKUP_DIR" -type f -name 'storage_*.tar.gz' -mtime +"$RETENCION_DIAS" -delete
```

Ejemplo de entrada `crontab` (diario a las 02:00):

```cron
0 2 * * * /usr/local/sbin/backup-siger.sh >> /var/log/siger-backup.log 2>&1
```

### Prueba periódica de restauración
* Al menos una vez al mes, restaurar el último `db_*.sql.gz` en una base temporal y descomprimir `storage_*.tar.gz` en un directorio aislado para confirmar integridad (conteo de filas en `servicios`, `partidas`, `activity_log` y lectura de archivos PDF).

---

## 3. Verificación antes de cada entrega

Ejecutar dentro de Docker:

```powershell
docker compose up -d
docker compose exec app php artisan view:clear
docker compose exec app ./vendor/bin/pint --test
docker compose exec app composer test:all
```

*(Nota: la suite `composer test:policies` requiere MySQL configurado y migraciones aplicadas; el workflow de CI en `.github/workflows/ci.yml` ejecuta `pint --test` y `composer test` sobre SQLite `:memory:`).*
