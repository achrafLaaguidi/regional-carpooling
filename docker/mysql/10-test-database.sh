#!/bin/bash
# Sourced by the official image on first initialization of an empty volume.
case "${CARPOOL_TEST_PASSWORD:-}" in
    ''|*[!0-9a-f]*) echo 'Invalid development test database configuration.' >&2; return 1 ;;
esac
if [[ ${#CARPOOL_TEST_PASSWORD} != 48 ]]; then
    echo 'Invalid development test database configuration.' >&2
    return 1
fi
docker_process_sql --database=mysql <<SQL
CREATE DATABASE IF NOT EXISTS regional_carpooling_test CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
CREATE USER IF NOT EXISTS 'regional_carpooling_test'@'%' IDENTIFIED BY '${CARPOOL_TEST_PASSWORD}';
SQL
docker_process_sql --database=mysql <<'SQL'
GRANT ALL PRIVILEGES ON `regional\_carpooling\_test`.* TO 'regional_carpooling_test'@'%';
SQL
