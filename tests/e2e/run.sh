#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/../.."

if [ "$#" -eq 0 ]; then
    set -- 8 9 1.7.8.11
fi
stage=$(mktemp -d)
trap 'rm -r -- "$stage"' EXIT
bash scripts/package.sh "$stage"
unzip -q "$stage/clictopay.zip" -d "$stage"
export MODULE_DIR="$stage/clictopay"

for tag in "$@"; do
    (
        export PS_TAG="$tag"
        project="clictopay-e2e-$$-${tag//./-}"
        dc() { docker compose -f tests/e2e/compose.yml -p "$project" "$@"; }
        # shellcheck disable=SC2329 # Invoked by the EXIT trap.
        cleanup() {
            code=$?
            if [ "$code" -ne 0 ]; then
                dc logs --tail=100 shop || true
            fi
            dc down -v --remove-orphans
        }
        trap cleanup EXIT
        dc up -d --wait
        address=$(dc port shop 80)
        python3 tests/e2e/backoffice.py "$address" ready
        dc exec -T shop chmod -R a+rwX /var/www/html/modules/clictopay/vendor
        dc exec -T -u www-data shop php bin/console prestashop:module install clictopay --no-interaction
        dc exec -T -u www-data shop php bin/console cache:clear --no-warmup
        dc exec -T -u www-data shop php bin/console clictopay:reconcile --hours=24 --limit=2
        python3 tests/e2e/backoffice.py "$address" config
        dc exec -T -u www-data shop php /fixtures/smoke.php verify
        dc exec -T -u www-data shop php bin/console prestashop:module uninstall clictopay --no-interaction
        dc exec -T -u www-data shop php /fixtures/smoke.php removed
        printf 'PrestaShop %s integration passed\n' "$tag"
    )
done
