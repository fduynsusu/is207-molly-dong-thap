<?php

$body = @file_get_contents('http://127.0.0.1:8080/health');
if ($body === false || json_decode($body, true) !== ['status' => 'ok']) {
    fwrite(STDERR, "HTTP /health smoke test failed.\n");
    exit(1);
}
echo "HTTP /health returned 200 with status ok.\n";
