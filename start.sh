#!/bin/sh
php -r 'foreach(getenv() as  => ) { if (preg_match("/^(CI_ENVIRONMENT|app\.|database\.|APISPERU|seed\.)/", )) file_put_contents(".env", "=\"\"\n", FILE_APPEND); }'
exec php -S 0.0.0.0:8080 -t public
