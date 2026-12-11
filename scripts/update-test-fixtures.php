<?php

$directories = [
    __DIR__.'/../vendor/uri-templates/uritemplate-test' => [
        'https://github.com/uri-templates/uritemplate-test.git',
        'master',
    ],
    __DIR__.'/../vendor/web-platform-tests/wpt' => [
        'https://github.com/web-platform-tests/wpt.git',
        'master',
        'urlpattern',
    ],
];

foreach ($directories as $directory => $config) {
    [$git, $branch] = $config;
    $sparsePath = $config[2] ?? null;
    if (is_dir($directory.'/.git')) {
        passthru(sprintf(
            'git -C %s pull --ff-only origin %s',
            escapeshellarg($directory),
            escapeshellarg($branch),
        ), $exitCode);
    } else {
        passthru(sprintf(
            'git clone --depth 1 --filter=blob:none --sparse --branch %s %s %s',
            escapeshellarg($branch),
            escapeshellarg($git),
            escapeshellarg($directory),
        ), $exitCode);
    }

    if (0 !== $exitCode) {
        exit($exitCode);
    }

    if (null !== $sparsePath) {
        passthru(sprintf(
            'git -C %s sparse-checkout set urlpattern',
            escapeshellarg($directory),
        ), $exitCode);

        if (0 !== $exitCode) {
            exit($exitCode);
        }
    }
}
