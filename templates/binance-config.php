<?php
/* Keep this file server-side. Direct web access is denied by .htaccess. */
if (!defined('KNIGHT_BINANCE_PROXY')) { http_response_code(404); exit; }
return [
    'verify_api_url' => 'https://api-astroinfotools.42web.io/crAPI/binance-api.php?action=verify',
    'verify_api_key' => '7db6ddd9ed467b99a0a5fd2dfcf8f1e760171db99536302f20e3c29be8f2c099'
];
