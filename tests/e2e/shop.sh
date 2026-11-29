#!/bin/sh
set -eu
cd /var/www/html
if [ "$CLICTOPAY_PS_TAG" != 9 ]; then
    exec /tmp/docker_run.sh
fi
mv admin control-panel
ln -s control-panel admin-dev
runuser -u www-data -- php -d memory_limit=-1 install/index_cli.php \
    --domain=shop.test --db_server=db:3306 --db_name=prestashop --db_user=prestashop \
    --db_password=local-fixture-db --prefix=ps_ --firstname=John --lastname=Doe \
    --email=admin@example.test --password='LocalFixtureOnly123!' --language=en --country=us \
    --all_languages=0 --newsletter=0 --send_email=0 --ssl=0 --fixtures=0 --modules=ps_wirepayment
unlink admin-dev
if [ -d install ]; then
    mv install /tmp/clictopay-test-install
fi
exec apache2-foreground
