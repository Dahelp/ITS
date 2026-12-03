# Production snapshot — 2026-12-03

The deployed application at `/home/s/shinaspec/its-center.ru/public_html` on Beget is the source for this snapshot. Deployment workflows were not run.

Application files, static assets and custom framework code were synchronized from the production archive. Repository-only build/audit tools, tests, documentation and deployment configuration were retained. Credentials, database dumps and runtime data are excluded from Git.

Private backup directory on server: `/home/s/shinaspec/backup-20261203`. Local backup directory: `outputs/backup-20261203/` (ignored by Git). The full site archive and the `shinaspec_tamozh` database dump were downloaded and their SHA-256 checksums verified. Original local source directories, Git bundle and patch were preserved.

The primary database backup was completed using the user-provided `shinaspec_its.sql.zip`, exported on 2026-12-03 at 19:42 (dump timezone unspecified). The original ZIP is preserved locally and on the server; SHA-256 matches `b7b0ff03056d1474a04e5ad4d913af14d9adaaf58a5fcac553815db57d6990e7`.

The dump was restored into a clean local MariaDB instance on `127.0.0.1:3307`. All 397 tables and 3,780,711 rows match the dump; 2 stored functions and 6 triggers were restored. The local homepage and catalog return HTTP 200. Local connection configuration is ignored by Git. The previous XAMPP database directory was left untouched because its server had stopped and its logs contained corruption errors.

Start the dedicated local database after a reboot with `outputs/local-mysql/Start-Local-Database.ps1`. Instance configuration and data are under `outputs/local-mysql/`, excluded from Git. Detailed restore checks are in `outputs/backup-20261203/local-restore-verification.json`.

Production database credentials still rejected direct backup attempts, and the production homepage returned HTTP 500 during the earlier check. Production application files and settings were not changed during backup or local restoration.
