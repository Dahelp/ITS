# Production snapshot — 2026-12-03

The deployed application at `/home/s/shinaspec/its-center.ru/public_html` on Beget is the source for this snapshot. Deployment workflows were not run.

Application files, static assets and custom framework code were synchronized from the production archive. Repository-only build/audit tools, tests, documentation and deployment configuration were retained. Credentials, database dumps and runtime data are excluded from Git.

Private backup directory on server: `/home/s/shinaspec/backup-20261203`. Local backup directory: `outputs/backup-20261203/` (ignored by Git). The full site archive and the `shinaspec_tamozh` database dump were downloaded and their SHA-256 checksums verified. Original local source directories, Git bundle and patch were preserved.

Incomplete: the primary database `shinaspec_its` rejects the credentials in the production configuration (MySQL 1045), so no valid primary database dump exists. The homepage returned HTTP 500 during a read-only check. The local MySQL server became unavailable during the pre-sync local database dump (2013, subsequently 10061); no production database was imported locally. Local environment configuration was retained.

These files represent the observed production state, not a verified complete recovery point. Completing the database backup requires working primary database access.
