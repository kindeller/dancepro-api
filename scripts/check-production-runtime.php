<?php

// Standalone check: works before Composer installs vendor dependencies.
$errors = [];
if (PHP_VERSION_ID < 80401) {
    $errors[] = 'Locked production dependencies require PHP >= 8.4.1.';
}

$lock = json_decode(file_get_contents(dirname(__DIR__).'/composer.lock'), true, flags: JSON_THROW_ON_ERROR);
$extensions = ['pdo', 'pdo_mysql', 'gd', 'exif', 'zip', 'pcntl', 'posix', 'zlib', 'Zend OPcache'];
foreach ($lock['packages'] as $package) {
    foreach (array_keys($package['require'] ?? []) as $requirement) {
        if (str_starts_with($requirement, 'ext-')) {
            $extensions[] = substr($requirement, 4);
        }
    }
}
foreach (array_unique($extensions) as $extension) {
    if (! extension_loaded($extension)) {
        $errors[] = "Missing PHP extension: {$extension}.";
    }
}
if (extension_loaded('gd')) {
    $gd = gd_info();
    foreach (['JPEG Support', 'PNG Support', 'WebP Support', 'FreeType Support'] as $capability) {
        if (empty($gd[$capability])) {
            $errors[] = "GD is missing {$capability}.";
        }
    }
}
foreach (['pcntl_alarm', 'pcntl_async_signals', 'proc_open', 'gzopen'] as $function) {
    if (! function_exists($function)) {
        $errors[] = "Required PHP function is disabled or unavailable: {$function}.";
    }
}

if (function_exists('proc_open')) {
    $tools = [
        ['python3', '-c', 'import csv, json, resource, subprocess, tempfile, statistics, uuid, xml.etree.ElementTree'],
        ['pdfinfo', '-v'],
        ['pdftotext', '-v'],
        ['pdftoppm', '-v'],
        ['tesseract', '--list-langs'],
        ['mysqldump', '--version'],
        ['mysql', '--version'],
    ];
    foreach ($tools as $command) {
        $pipes = [];
        $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
        if (! is_resource($process)) {
            $errors[] = "Unable to launch {$command[0]}.";

            continue;
        }
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        if (proc_close($process) !== 0) {
            $errors[] = "Missing or unusable tool: {$command[0]}.";
        } elseif ($command[0] === 'tesseract' && ! preg_match('/^eng\s*$/m', $output)) {
            $errors[] = 'Tesseract English language data (eng) is missing.';
        }
    }
}

if ($errors !== []) {
    fwrite(STDERR, implode(PHP_EOL, $errors).PHP_EOL);
    exit(1);
}

fwrite(STDOUT, 'Production PHP/extensions/GD/Python/Poppler/Tesseract/MySQL runtime check passed.'.PHP_EOL);
