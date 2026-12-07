#!/bin/sh
printenv > .env
exec php -S 0.0.0.0:8080 -t public
