<?php

// Source-only audit. Never load .env, bootstrap Laravel or print environment values.
$root = dirname(__DIR__);
if (! is_dir($root.'/vendor/laravel/framework/config')) {
    fwrite(STDERR, 'Install the locked Composer dependencies before auditing inherited Laravel configuration.'.PHP_EOL);
    exit(1);
}
$paths = [];
foreach (['config', 'app', 'bootstrap', 'routes', 'database', 'scripts'] as $directory) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$directory, FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->getExtension() === 'php') {
            $paths[] = $file->getPathname();
        }
    }
}
// Laravel merges framework defaults; audit even overwritten defaults so omitted
// alternatives are documented explicitly, rather than silently disappearing.
$paths = array_merge($paths, glob($root.'/vendor/laravel/framework/config/*.php'));
$found = [];
$dynamic = [];
foreach ($paths as $path) {
    $tokens = token_get_all(file_get_contents($path));
    $tokenCount = count($tokens);
    for ($index = 0; $index < $tokenCount; $index++) {
        $token = $tokens[$index];
        if (! is_array($token) || $token[0] !== T_STRING || $token[1] !== 'env') {
            continue;
        }
        $argument = $index + 1;
        while (isset($tokens[$argument]) && is_array($tokens[$argument]) && in_array($tokens[$argument][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT])) {
            $argument++;
        }
        if (($tokens[$argument] ?? null) !== '(') {
            continue;
        }
        $argument++;
        while (isset($tokens[$argument]) && is_array($tokens[$argument]) && in_array($tokens[$argument][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT])) {
            $argument++;
        }
        $reference = substr($path, strlen($root) + 1).':'.$token[2];
        if (is_array($tokens[$argument] ?? null) && $tokens[$argument][0] === T_CONSTANT_ENCAPSED_STRING) {
            $name = trim($tokens[$argument][1], "'\"");
            $found[$name][] = $reference;
        } else {
            $dynamic[] = $reference;
        }
    }
}
ksort($found);
foreach ($found as &$references) {
    $references = array_values(array_unique($references));
}
unset($references);

if (in_array('--check', $argv, true)) {
    if (! is_file($root.'/docs/handbook/Production-Environment.md') || ! is_file($root.'/.env.production.example')) {
        fwrite(STDERR, 'The production inventory and environment example must both exist.'.PHP_EOL);
        exit(1);
    }
    $inventory = file_get_contents($root.'/docs/handbook/Production-Environment.md');
    $template = file_get_contents($root.'/.env.production.example');
    preg_match_all('/^\| `([A-Z][A-Z0-9_]*)` \| (REQUIRED FOR LAUNCH|REQUIRED FOR SPECIFIC FEATURE|OPTIONAL|DEVELOPMENT ONLY) \|/m', $inventory, $rows);
    $documented = $rows[1];
    preg_match_all('/^(?:#\s*)?([A-Z][A-Z0-9_]*)=/m', $template, $assignments);
    $errors = [];
    foreach (array_count_values($documented) as $name => $count) {
        if ($count > 1) {
            $errors[] = "Duplicate inventory variable: {$name}";
        }
    }
    foreach (array_diff(array_keys($found), $documented) as $name) {
        $errors[] = "Undocumented source variable: {$name}";
    }
    foreach (array_diff($assignments[1], $documented) as $name) {
        $errors[] = "Unclassified template variable: {$name}";
    }
    foreach (array_count_values($assignments[1]) as $name => $count) {
        if ($count > 1) {
            $errors[] = "Duplicate template setting: {$name}";
        }
    }
    foreach ($assignments[1] as $name) {
        if (preg_match('/^AWS_.*(?:ACCESS_KEY_ID|SECRET_ACCESS_KEY|SESSION_TOKEN)$/', $name)) {
            $errors[] = "Static AWS credential setting must be omitted: {$name}";
        }
    }
    foreach ($dynamic as $reference) {
        $errors[] = "Review dynamic env lookup: {$reference}";
    }
    if ($errors !== []) {
        fwrite(STDERR, implode(PHP_EOL, $errors).PHP_EOL);
        exit(1);
    }
    fwrite(STDOUT, count($found).' source variables classified; template coverage and AWS credential omission passed.'.PHP_EOL);
    exit(0);
}

echo json_encode(['variables' => $found, 'dynamic' => $dynamic], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR).PHP_EOL;
