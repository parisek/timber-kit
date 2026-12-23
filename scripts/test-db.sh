#!/usr/bin/env bash
# Starts or stops the throwaway MariaDB of the WPML test suite. The data lives in
# memory and is gone after "down". The version matches the CI integration job.
set -euo pipefail

NAME=timber-kit-test-db
IMAGE=mariadb:11.4

case "${1:-}" in
up)
	if [ -z "$(docker ps -q --filter "name=^${NAME}$")" ]; then
		docker run -d --rm --name "$NAME" \
			-e MARIADB_ROOT_PASSWORD=root -e MARIADB_DATABASE=wordpress_test \
			-p 127.0.0.1:33306:3306 --tmpfs /var/lib/mysql "$IMAGE" >/dev/null
	fi
	for _ in $(seq 1 60); do
		if docker exec "$NAME" healthcheck.sh --connect --innodb_initialized >/dev/null 2>&1; then
			echo "$NAME is ready on 127.0.0.1:33306"
			exit 0
		fi
		sleep 1
	done
	echo "$NAME did not become ready in 60 seconds" >&2
	exit 1
	;;
down)
	docker stop "$NAME" >/dev/null
	echo "$NAME stopped"
	;;
*)
	echo "Usage: $0 up|down" >&2
	exit 1
	;;
esac
