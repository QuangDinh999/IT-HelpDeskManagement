#!/bin/sh
set -eu

php artisan helpdesk:prepare-staging --no-interaction "$@"
exec apache2-foreground
