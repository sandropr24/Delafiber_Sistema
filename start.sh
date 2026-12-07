#!/bin/bash
rm -f .env
php -r '
foreach ($_SERVER as $k => $v) {
    if (is_string($v) && preg_match("/^(CI_ENVIRONMENT|app\.|database\.|APISPERU|seed\.)/", $k)) {
        file_put_contents(".env", $k . "=\"" . addslashes($v) . "\"\n", FILE_APPEND);
    }
}
'
exec php -S 0.0.0.0:8080 -t public
