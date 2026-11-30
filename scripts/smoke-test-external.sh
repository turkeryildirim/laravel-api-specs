#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PROJECTS_DIR="${ROOT_DIR}/test-projects"

if [[ ! -d "${PROJECTS_DIR}" ]]; then
    echo "No test-projects/ directory found at ${PROJECTS_DIR}."
    exit 1
fi

TARGET="${1:-}"
TMP_OUT="$(mktemp -d)"
trap 'rm -rf "${TMP_OUT}"' EXIT

run_app_smoke() {
    local app_dir="$1"
    local app_name
    app_name="$(basename "${app_dir}")"

    if [[ ! -f "${app_dir}/artisan" ]]; then
        echo "[SKIP] ${app_name}: no artisan entry point"
        return 0
    fi

    if [[ ! -d "${app_dir}/vendor" ]]; then
        echo "[SKIP] ${app_name}: vendor/ not installed (run composer install inside ${app_dir})"
        return 0
    fi

    echo "[TEST] ${app_name}..."
    php "${app_dir}/artisan" about --only=laravel_api_specs --json > "${TMP_OUT}/${app_name}-about.json"
    php "${app_dir}/artisan" spec:openapi --output="${TMP_OUT}/${app_name}-openapi.json"
    php "${app_dir}/artisan" spec:asyncapi --output="${TMP_OUT}/${app_name}-asyncapi.json"
    php "${app_dir}/artisan" spec:postman --output="${TMP_OUT}/${app_name}-postman.json"

    for spec in "${TMP_OUT}/${app_name}-"*.json; do
        php -r 'json_decode(file_get_contents($argv[1]), true, 512, JSON_THROW_ON_ERROR);' "${spec}"
    done

    echo "[PASS] ${app_name}: about, openapi, asyncapi, and postman outputs are valid JSON."
}

if [[ -n "${TARGET}" ]]; then
    run_app_smoke "${PROJECTS_DIR}/${TARGET}"
    exit 0
fi

for app_dir in "${PROJECTS_DIR}"/*; do
    if [[ -d "${app_dir}" ]]; then
        run_app_smoke "${app_dir}"
    fi
done
