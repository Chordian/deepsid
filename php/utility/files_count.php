<?php

$path = __DIR__.'/../../music/_High Voltage SID Collection';

$count = 0;

$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator(
        $path,
        FilesystemIterator::SKIP_DOTS
    )
);

foreach ($iterator as $file) {
    if ($file->isFile() && strtolower($file->getExtension()) === 'sid') {
        $count++;
    }
}

echo 'Physical SID files: '.number_format($count);