#!/bin/sh
env | grep -E '^(CI_ENVIRONMENT|app\.|database\.|APISPERU|seed\.)' > .env || true
exec php -S 0.0.0.0:8080 -t public
