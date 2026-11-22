#!/bin/sh
set -eu
# Spark runs in development; CI's testing bootstrap requires PHPUnit constants.
# Redirect its default group to the dedicated test service for CLI seed/query.
test "$database_tests_hostname" = db-test
case "$database_tests_database" in *_test) ;; *) exit 1 ;; esac
export CI_ENVIRONMENT=development
export database_default_hostname="$database_tests_hostname"
export database_default_database="$database_tests_database"
export database_default_username="$database_tests_username"
export database_default_password="$database_tests_password"
export database_default_DBDriver=MySQLi
export database_default_DBPrefix=
exec "$@"
