<?php
if (in_array(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), ['/style.css', '/operator.js'], true)) {
    return false;
}
require __DIR__ . '/public/index.php';
