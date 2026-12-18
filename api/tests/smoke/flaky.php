<?php

declare(strict_types=1);

// Answers 503 to the first request and 200 to the next one.
$marker = (string) getenv('SMOKE_MARKER');
if (!file_exists($marker)) {
    touch($marker);
    http_response_code(503);
    header('Retry-After: 0');
    return;
}
echo 'recovered';
