#!/bin/sh
set -eu
cd "$(dirname "$0")/.."
find . -name '*.php' -not -path './vendor/*' -print0 | xargs -0 -n1 php -l
