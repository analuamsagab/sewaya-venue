#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
ENV_FILE="$ROOT/.env.podman"
POD_NAME="sewaya-dev"
DB_CONTAINER="sewaya-dev-db"
WEB_CONTAINER="sewaya-dev-web"
WEB_IMAGE="localhost/sewaya-venue-web:dev"
DB_IMAGE="docker.io/library/mysql:8.4"

if [[ ! -f "$ENV_FILE" ]]; then
    cp "$ROOT/.env.podman.example" "$ENV_FILE"
    printf 'Membuat %s dari contoh development. Periksa nilainya sebelum dipakai.\n' "$ENV_FILE"
fi

set -a
# shellcheck disable=SC1090
source "$ENV_FILE"
set +a

SEWAYA_HTTP_PORT="${SEWAYA_HTTP_PORT:-8081}"
SEWAYA_DB_NAME="${SEWAYA_DB_NAME:-sewaya}"
SEWAYA_DB_USER="${SEWAYA_DB_USER:-sewaya}"
SEWAYA_DB_PASSWORD="${SEWAYA_DB_PASSWORD:-sewaya-dev-only}"
MYSQL_ROOT_PASSWORD="${MYSQL_ROOT_PASSWORD:-sewaya-root-dev-only}"

buat_konfigurasi() {
    if [[ ! -f "$ROOT/config/config.php" ]]; then
        cp "$ROOT/config/config.example.php" "$ROOT/config/config.php"
    fi
}

tunggu_database() {
    local percobaan
    for percobaan in $(seq 1 60); do
        if podman exec \
            --env "MYSQL_PWD=$SEWAYA_DB_PASSWORD" \
            "$DB_CONTAINER" mysql -h127.0.0.1 -u"$SEWAYA_DB_USER" "$SEWAYA_DB_NAME" \
            --batch --skip-column-names -e 'SELECT COUNT(*) FROM users' >/dev/null 2>&1; then
            return 0
        fi
        sleep 2
    done

    printf 'Database belum siap; periksa dengan: podman logs %s\n' "$DB_CONTAINER" >&2
    return 1
}

mulai() {
    buat_konfigurasi
    podman build -t "$WEB_IMAGE" -f "$ROOT/Containerfile" "$ROOT"

    if ! podman pod exists "$POD_NAME"; then
        podman pod create --name "$POD_NAME" -p "0.0.0.0:${SEWAYA_HTTP_PORT}:80"
    else
        podman pod start "$POD_NAME" >/dev/null 2>&1 || true
    fi

    if ! podman container exists "$DB_CONTAINER"; then
        podman run -d \
            --pod "$POD_NAME" \
            --name "$DB_CONTAINER" \
            -e "MYSQL_DATABASE=$SEWAYA_DB_NAME" \
            -e "MYSQL_USER=$SEWAYA_DB_USER" \
            -e "MYSQL_PASSWORD=$SEWAYA_DB_PASSWORD" \
            -e "MYSQL_ROOT_PASSWORD=$MYSQL_ROOT_PASSWORD" \
            -v sewaya-dev-db:/var/lib/mysql \
            -v "$ROOT/database/000_base.sql:/docker-entrypoint-initdb.d/000_base.sql:ro,Z" \
            -v "$ROOT/database/001_init.sql:/docker-entrypoint-initdb.d/001_init.sql:ro,Z" \
            -v "$ROOT/database/002_katalog.sql:/docker-entrypoint-initdb.d/002_katalog.sql:ro,Z" \
            "$DB_IMAGE"
    else
        podman start "$DB_CONTAINER" >/dev/null 2>&1 || true
    fi

    tunggu_database
    podman rm -f "$WEB_CONTAINER" >/dev/null 2>&1 || true
    podman run -d \
        --pod "$POD_NAME" \
        --name "$WEB_CONTAINER" \
        -e SEWAYA_DB_HOST=127.0.0.1 \
        -e SEWAYA_DB_PORT=3306 \
        -e "SEWAYA_DB_NAME=$SEWAYA_DB_NAME" \
        -e "SEWAYA_DB_USER=$SEWAYA_DB_USER" \
        -e "SEWAYA_DB_PASSWORD=$SEWAYA_DB_PASSWORD" \
        -e SEWAYA_APP_DEBUG=true \
        -v "$ROOT/config/config.php:/var/www/html/config/config.php:ro,Z" \
        -v sewaya-dev-uploads:/var/www/html/uploads:Z,U \
        "$WEB_IMAGE"

    local jumlahData
    jumlahData="$(podman exec \
        --env "MYSQL_PWD=$SEWAYA_DB_PASSWORD" \
        "$DB_CONTAINER" mysql -h127.0.0.1 -u"$SEWAYA_DB_USER" "$SEWAYA_DB_NAME" \
        --batch --skip-column-names \
        -e 'SELECT (SELECT COUNT(*) FROM role) + (SELECT COUNT(*) FROM room) + (SELECT COUNT(*) FROM users)')"
    if [[ "$jumlahData" == "0" ]]; then
        podman exec "$WEB_CONTAINER" php database/seed.php
    fi

    printf '\nSEWAYA aktif di http://<alamat-server>:%s/\n' "$SEWAYA_HTTP_PORT"
    printf 'Lokal: http://localhost:%s/\n' "$SEWAYA_HTTP_PORT"
}

case "${1:-up}" in
    up)
        mulai
        ;;
    down)
        podman pod stop "$POD_NAME"
        ;;
    logs)
        podman logs -f "$WEB_CONTAINER"
        ;;
    seed)
        printf 'Seeder menghapus lalu mengisi ulang semua data demo. Jalankan hanya pada DB development.\n'
        podman exec "$WEB_CONTAINER" php database/seed.php
        ;;
    *)
        printf 'Penggunaan: %s {up|down|logs|seed}\n' "$0" >&2
        exit 2
        ;;
esac
