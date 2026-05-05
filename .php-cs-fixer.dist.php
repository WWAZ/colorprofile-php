<?php

declare(strict_types=1);

$finder = (new PhpCsFixer\Finder())
    ->in([__DIR__ . '/src/Console', __DIR__ . '/scripts', __DIR__ . '/tests/Unit'])
    ->append([__DIR__ . '/src/ProfileArchive.php', __DIR__ . '/src/ProfileDownloader.php', __DIR__ . '/src/ProfileInstaller.php', __DIR__ . '/src/ProfileManifest.php', __DIR__ . '/bin/colorprofile'])
    ->name(['*.php', 'colorprofile'])
    ->notPath('ColorprofileTest.php')
    ->ignoreVCSIgnored(true);

return (new PhpCsFixer\Config())
    ->setRiskyAllowed(false)
    ->setRules([
        '@PSR12' => true,
        'array_syntax' => ['syntax' => 'short'],
        'ordered_imports' => true,
    ])
    ->setFinder($finder);
