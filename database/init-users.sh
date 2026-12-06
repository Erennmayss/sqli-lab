#!/bin/bash
set -euo pipefail

mysql -u root -p"${MYSQL_ROOT_PASSWORD}" <<EOSQL
CREATE USER IF NOT EXISTS '${DB_VULN_USER}'@'%' IDENTIFIED BY '${DB_VULN_PASS}';
CREATE USER IF NOT EXISTS '${DB_SECURE_USER}'@'%' IDENTIFIED BY '${DB_SECURE_PASS}';

REVOKE ALL PRIVILEGES, GRANT OPTION FROM '${DB_VULN_USER}'@'%';
REVOKE ALL PRIVILEGES, GRANT OPTION FROM '${DB_SECURE_USER}'@'%';

-- Compte vulnérable : lecture seule stricte sur les tables fictives de démo uniquement
GRANT SELECT ON ${DB_NAME}.categories TO '${DB_VULN_USER}'@'%';
GRANT SELECT ON ${DB_NAME}.students TO '${DB_VULN_USER}'@'%';
GRANT SELECT ON ${DB_NAME}.products TO '${DB_VULN_USER}'@'%';
GRANT SELECT ON ${DB_NAME}.users_vuln TO '${DB_VULN_USER}'@'%';

-- Compte sécurisé : lecture sur les tables métier + lecture/écriture sur journaux, tests et défis
GRANT SELECT, INSERT, UPDATE, DELETE ON ${DB_NAME}.categories TO '${DB_SECURE_USER}'@'%';
GRANT SELECT, INSERT, UPDATE, DELETE ON ${DB_NAME}.students TO '${DB_SECURE_USER}'@'%';
GRANT SELECT, INSERT, UPDATE, DELETE ON ${DB_NAME}.products TO '${DB_SECURE_USER}'@'%';
GRANT SELECT, INSERT, UPDATE, DELETE ON ${DB_NAME}.users_vuln TO '${DB_SECURE_USER}'@'%';
GRANT SELECT, INSERT, UPDATE, DELETE ON ${DB_NAME}.users_secure TO '${DB_SECURE_USER}'@'%';
GRANT SELECT, INSERT, DELETE ON ${DB_NAME}.audit_logs TO '${DB_SECURE_USER}'@'%';
GRANT SELECT, INSERT, DELETE ON ${DB_NAME}.test_runs TO '${DB_SECURE_USER}'@'%';
GRANT SELECT, INSERT, UPDATE, DELETE ON ${DB_NAME}.challenge_progress TO '${DB_SECURE_USER}'@'%';

DROP USER IF EXISTS 'sqli_reset'@'%';
FLUSH PRIVILEGES;
EOSQL
