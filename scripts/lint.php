<?php

// Use the same PHP executable and syntax checks locally and in CI.
$failed = false;
foreach (['app', 'tests', 'scripts', 'public'] as $directory) {
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory));
    foreach ($files as $file) {
        if ($file->isFile() && $file->getExtension() === 'php') {
            exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($file->getPathname()) . ' 2>&1', $output, $code);
            if ($code !== 0) {
                echo implode(PHP_EOL, $output), PHP_EOL;
                $failed = true;
            }
            $output = [];
        }
    }
}
echo $failed ? "PHP lint failed.\n" : "PHP lint passed.\n";
exit($failed ? 1 : 0);
