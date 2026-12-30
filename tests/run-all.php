<?php
/**
 * Mechavision — run every module test suite.
 * Usage: php tests/run-all.php [module]
 * Each module tests.php must print PASS/FAIL lines and exit 0 on success.
 */
$base = dirname(__DIR__) . '/modules';
$only = $argv[1] ?? null;
$modules = [];
foreach (glob($base . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
    $name = basename($dir);
    if ($only && $only !== $name) continue;
    if (is_file($dir . '/tests.php')) $modules[$name] = $dir . '/tests.php';
}
ksort($modules);
if (!$modules) {
    fwrite(STDERR, "No module tests found.\n");
    exit(2);
}
$failed = [];
$totalPass = 0;
$totalFail = 0;
foreach ($modules as $name => $file) {
    echo "\n=== {$name} ===\n";
    $out = [];
    $code = 0;
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $out, $code);
    foreach ($out as $line) {
        echo $line . "\n";
        if (preg_match('/\bPASS\b/', $line)) $totalPass++;
        if (preg_match('/\bFAIL\b/', $line)) $totalFail++;
    }
    if ($code !== 0) $failed[] = $name;
}
echo "\n----------------------------------------\n";
echo "Modules: " . count($modules) . " · PASS lines: {$totalPass} · FAIL lines: {$totalFail}\n";
if ($failed) {
    echo "FAILED modules: " . implode(', ', $failed) . "\n";
    exit(1);
}
echo "ALL MODULE TESTS PASSED ✓\n";
exit(0);
