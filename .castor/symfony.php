<?php

use Castor\Attribute\AsTask;
use Castor\Attribute\AsRawTokens;
use Castor\Attribute\ASOption;
use Symfony\Component\Console\Input\InputOption;
use function Castor\capture;
use function Castor\context;
use function Castor\exit_code;
use function Castor\fs;
use function Castor\io;
use function Castor\parallel;
use function Castor\run;

#[AsTask(name: 'cs', namespace: 'symfony', description: 'Corriger le style de code de l’application Symfony')]
function symfonyCs(): void
{
    io()->title('Fixing coding style for Symfony application');

    io()->section('Executing PHP-CS-FIXER');
    exit_code(['docker', 'compose', '--file', 'compose.dev.yaml', 'exec', '-w', '/var/www/html/prevarisc-migration', 'app', 'tools/vendor/bin/php-cs-fixer', 'fix']);

    io()->section('Executing TWIG-CS-FIXER');
    exit_code(['docker', 'compose', '--file', 'compose.dev.yaml', 'exec', '-w', '/var/www/html/prevarisc-migration', 'app', 'tools/vendor/bin/twig-cs-fixer', 'fix']);
}

#[AsTask(name: 'refactor', namespace: 'symfony', description: 'Refactoriser l’application Symfony')]
function symfonyRefactor(): void
{
    io()->title('Refactoring Symfony application');

    io()->section('Executing Rector');
    exit_code(['docker', 'compose', '--file', 'compose.dev.yaml', 'exec', '-w', '/var/www/html/prevarisc-migration', 'app', 'tools/vendor/bin/rector']);
}

#[AsTask(name: 'analyse', namespace: 'symfony', description: 'Analyser l’application Symfony')]
function symfonyAnalyse(): void
{
    io()->title('Analysing Symfony application');

    io()->section('Executing PHPStan');
    run(['docker', 'compose', '--file', 'compose.dev.yaml', 'exec', '-w', '/var/www/html/prevarisc-migration', 'app', 'tools/vendor/bin/phpstan', '--memory-limit=-1']);
}

#[AsTask(name: 'dependencies', namespace: 'symfony', description: 'Vérifier les dépendances directes obsolètes de l’application et des outils')]
function symfonyDependencies(
    #[AsOption(name: 'target', mode: InputOption::VALUE_REQUIRED, description: 'Projet Composer à vérifier : all, app ou tools')]
    string $target = 'all',
    #[AsOption(name: 'limit', mode: InputOption::VALUE_REQUIRED, description: 'Échouer lorsque le nombre de paquets obsolètes atteint cette limite (par projet)')]
    int $limit = 5
): void
{
    if (!in_array($target, ['all', 'app', 'tools'], true)) {
        throw new InvalidArgumentException('Invalid target. Expected all, app or tools.');
    }
    if ($limit < 1) {
        throw new InvalidArgumentException('The dependency limit must be greater than zero.');
    }

    io()->title('Checking Symfony project dependencies');
    $application = '/var/www/html/prevarisc-migration';
    $projects = ['app' => $application, 'tools' => $application . '/tools'];
    $failedProjects = [];

    foreach ($projects as $name => $directory) {
        if ('all' !== $target && $target !== $name) {
            continue;
        }

        io()->section('Checking dependencies: ' . $name);
        $code = exit_code([
            'docker', 'compose', '--file', 'compose.dev.yaml', 'exec', '-T', '-w', $directory,
            'app', $application . '/tools/vendor/bin/swiss-knife', 'breakpoint', '--limit', (string) $limit,
        ]);
        if (0 !== $code) {
            $failedProjects[] = sprintf('%s (exit code %d)', $name, $code);
        }
    }

    if ([] !== $failedProjects) {
        io()->error('Dependency checks failed: ' . implode(', ', $failedProjects));
        exit(1);
    }
}

#[AsTask(name: 'conflicts', namespace: 'symfony', description: 'Vérifier l’absence de marqueurs de conflit Git dans l’application')]
function symfonyConflicts(): void
{
    io()->section('Checking Git conflict markers');
    run([
        'docker', 'compose', '--file', 'compose.dev.yaml', 'exec', '-T', '-w', '/var/www/html/prevarisc-migration',
        'app', 'tools/vendor/bin/swiss-knife', 'check-conflicts', '.',
        '--exclude', '/.git/',
        '--exclude', '/prevarisc-migration/var/',
        '--exclude', '/public/bundles/',
        '--exclude', '/cypress/screenshots/',
        '--exclude', '/cypress/videos/',
        '--exclude', '/bin/.phpunit/',
    ]);
}

#[AsTask(name: 'duplicates', namespace: 'symfony', description: 'Détecter le code PHP dupliqué dans src (indépendamment des vérifications)')]
function symfonyDuplicates(
    #[AsOption(name: 'min-tokens', mode: InputOption::VALUE_REQUIRED, description: 'Nombre minimal de tokens dans un bloc dupliqué')]
    int $minTokens = 150,
    #[AsOption(name: 'min-lines', mode: InputOption::VALUE_REQUIRED, description: 'Nombre minimal de lignes dans un bloc dupliqué')]
    int $minLines = 5
): void
{
    if ($minTokens < 1 || $minLines < 1) {
        throw new InvalidArgumentException('Duplicate detection thresholds must be greater than zero.');
    }

    io()->title('Diagnosing duplicated PHP code');
    run([
        'docker', 'compose', '--file', 'compose.dev.yaml', 'exec', '-T', '-w', '/var/www/html/prevarisc-migration',
        'app', 'tools/vendor/bin/swiss-knife', 'duplicated-code', 'src',
        '--min-tokens', (string) $minTokens, '--min-lines', (string) $minLines,
    ]);
}

#[AsTask(name: 'metrics', namespace: 'symfony', description: 'Générer des rapports PhpMetrics locaux pour src (sans analyse réseau de Composer)')]
function symfonyMetrics(
    #[AsOption(name: 'keep-baseline', mode: InputOption::VALUE_NONE, description: 'Conserver la baseline existante au lieu de la remplacer par le rapport actuel')]
    bool $keepBaseline
): void
{
    io()->title('Measuring Symfony application complexity');

    $application = dirname(__DIR__) . '/prevarisc-migration';
    $directory = $application . '/var/metrics';
    $baselineDirectory = $directory . '/baseline';
    $docker = ['docker', 'compose', '--file', 'compose.dev.yaml', 'exec', '-T', '-w', '/var/www/html/prevarisc-migration', 'app'];
    $options = [
        '--composer=false',
        '--extensions=php',
        '--report-json=var/metrics/phpmetrics.json',
        '--report-html=var/metrics/html',
        '--report-violations=var/metrics/violations.xml',
        'src',
    ];
    $versions = json_decode(capture([...$docker, 'php', '-r', <<<'PHP'
require 'tools/vendor/autoload.php';
echo json_encode([
    'php' => PHP_VERSION,
    'phpmetrics' => Composer\InstalledVersions::getPrettyVersion('phpmetrics/phpmetrics'),
    'phpmetrics_reference' => Composer\InstalledVersions::getReference('phpmetrics/phpmetrics'),
    'php_parser' => Composer\InstalledVersions::getPrettyVersion('nikic/php-parser'),
    'php_parser_reference' => Composer\InstalledVersions::getReference('nikic/php-parser'),
], JSON_THROW_ON_ERROR);
PHP
    ]), true, flags: JSON_THROW_ON_ERROR);
    $readCompleteManifest = static function (string $path): ?array {
        if (!is_file($path)) {
            return null;
        }

        $manifest = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        if (!is_array($manifest)) {
            throw new RuntimeException('Invalid metrics manifest: ' . $path);
        }

        return 'complete' === ($manifest['status'] ?? null) ? $manifest : null;
    };
    $baselineManifest = null;
    if ($keepBaseline) {
        $baselineManifest = $readCompleteManifest($baselineDirectory . '/manifest.json');
        if (null === $baselineManifest) {
            throw new RuntimeException('No complete metrics baseline to keep. Run castor symfony:metrics first without --keep-baseline.');
        }
    } else {
        $currentManifest = $readCompleteManifest($directory . '/manifest.json');
        if (null !== $currentManifest) {
            $stagingDirectory = $directory . '/baseline.tmp';
            fs()->remove($stagingDirectory);
            fs()->mkdir($stagingDirectory);
            foreach (['manifest.json', 'diagnostics.log', 'phpmetrics.json', 'violations.xml'] as $file) {
                if (!is_file($directory . '/' . $file)) {
                    throw new RuntimeException('Cannot archive complete metrics snapshot; missing ' . $file);
                }
                fs()->copy($directory . '/' . $file, $stagingDirectory . '/' . $file);
            }
            if (!is_dir($directory . '/html')) {
                throw new RuntimeException('Cannot archive complete metrics snapshot; missing html report');
            }
            fs()->mirror($directory . '/html', $stagingDirectory . '/html');
            fs()->remove($baselineDirectory);
            fs()->rename($stagingDirectory, $baselineDirectory);
            $baselineManifest = $currentManifest;
        } else {
            $baselineManifest = $readCompleteManifest($baselineDirectory . '/manifest.json');
        }
    }
    $baseline = null === $baselineManifest ? null : [
        'path' => 'baseline',
        'project_sha' => $baselineManifest['project_sha'] ?? null,
        'finished_at' => $baselineManifest['finished_at'] ?? null,
    ];
    $manifest = [
        'status' => 'running',
        'started_at' => gmdate('c'),
        'project_sha' => trim(capture(['git', '-C', $application, 'rev-parse', 'HEAD'])),
        'worktree_dirty' => '' !== trim(capture(['git', '-C', $application, 'status', '--porcelain'])),
        'baseline' => $baseline,
        'versions' => $versions,
        'scope' => ['src'],
        'options' => $options,
    ];

    fs()->mkdir($directory);
    // Discard previous reports, including HTML history, so a failed run cannot expose an old snapshot.
    fs()->remove([
        $directory . '/phpmetrics.json',
        $directory . '/html',
        $directory . '/violations.xml',
        $directory . '/diagnostics.log',
        $directory . '/manifest.json',
    ]);
    fs()->dumpFile($directory . '/manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n");
    fs()->dumpFile($directory . '/diagnostics.log', '');

    $process = run(
        [...$docker, 'tools/vendor/bin/phpmetrics', ...$options],
        context: context()->withAllowFailure()->withQuiet()->withTimeout(null),
        callback: static function (string $type, string $output) use ($directory): void {
            fs()->appendToFile($directory . '/diagnostics.log', $output);
        },
    );
    $rawOutput = $process->getOutput() . "\n" . $process->getErrorOutput();
    $output = preg_replace('/\x1b\[[0-9;]*[A-Za-z]/', '', $rawOutput);
    preg_match_all('/Cannot parse ([^\r\n\x1b]+)/', $rawOutput, $matches);
    $rejectedFiles = array_values(array_unique($matches[1]));
    $errors = [];
    if ([] !== $rejectedFiles) {
        $errors[] = 'Files rejected by the parser: ' . implode(', ', $rejectedFiles);
    }
    foreach (['phpmetrics.json', 'html/index.html', 'violations.xml'] as $report) {
        if (!is_file($directory . '/' . $report) || 0 === filesize($directory . '/' . $report)) {
            $errors[] = 'Missing or empty report: ' . $report;
        }
    }
    // PhpMetrics also exits with code 1 for critical metric violations; these are not execution errors.
    $criticalViolations = 1 === preg_match('/\[ERR\] Failed du to \d+ critical violations/', $output);
    if (!$process->isSuccessful() && !(1 === $process->getExitCode() && $criticalViolations)) {
        $errors[] = 'PhpMetrics exited with code ' . $process->getExitCode();
    }
    if (is_file($directory . '/phpmetrics.json')) {
        try {
            json_decode(file_get_contents($directory . '/phpmetrics.json'), true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            $errors[] = 'Invalid JSON report: ' . $exception->getMessage();
        }
    }
    $manifest['status'] = [] === $errors ? 'complete' : 'failed';
    $manifest['finished_at'] = gmdate('c');
    $manifest['phpmetrics_exit_code'] = $process->getExitCode();
    $manifest['critical_violations'] = $criticalViolations;
    $manifest['runtime_warnings'] = 1 === preg_match('/(?:PHP )?(?:Deprecated|Warning):/', $output);
    $manifest['rejected_files'] = $rejectedFiles;
    $manifest['errors'] = $errors;
    fs()->dumpFile($directory . '/manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n");

    if ([] !== $errors) {
        throw new RuntimeException(implode("\n", $errors) . "\nSee " . $directory . '/diagnostics.log');
    }
    if ($criticalViolations) {
        io()->warning('PhpMetrics reports critical metric violations. See violations.xml; measurement remains non-blocking.');
    }
    if ($manifest['runtime_warnings']) {
        io()->warning('PhpMetrics emitted PHP warnings or deprecations. See diagnostics.log.');
    }
    io()->success('Reports generated in prevarisc-migration/var/metrics/ (HTML: html/index.html).');
    if (null !== $baseline) {
        io()->note(sprintf('Comparison baseline: %s, commit %s, measured %s.', $baseline['path'], $baseline['project_sha'] ?? 'unknown', $baseline['finished_at'] ?? 'unknown'));
    }
    if ($keepBaseline) {
        io()->note('Existing comparison baseline was kept.');
    }
}

#[AsTask(name: 'fixtures', namespace: 'symfony', description: 'Recrée la base de développement et charge les jeux de données (confirmation nécessaire)')]
function symfonyFixtures(): void
{
    io()->title('Loading Symfony development fixtures');
    io()->warning('The database configured in dev will be erased and recreated. Check the target connection before confirming.');

    run(
        ['docker', 'compose', '--file', 'compose.dev.yaml', 'exec', '-w', '/var/www/html/prevarisc-migration', 'app', 'php', 'bin/console', 'foundry:load-fixtures', 'developpement', '--env=dev'],
        context: context()->withTty()
    );
}

#[AsTask(name: 'test', namespace: 'symfony', description: 'Tester l’application Symfony')]
function symfonyTest(
    #[AsOption(name: 'all', mode: InputOption::VALUE_NONE, description: 'Lance la suite complète de tests incluant les tests fonctionnels')]
    bool $all
): void
{
    io()->title('Testing Symfony application');

    io()->section('Executing PHPUnit');

    $options = [];
    if (false === $all) {
        $options = ['--exclude-group', 'functional'];
    }

    run(['docker', 'compose', '--file', 'compose.dev.yaml', 'exec', '-w', '/var/www/html/prevarisc-migration', 'app', 'php', 'vendor/bin/phpunit', '--testdox', ...$options]);
}

#[AsTask(name: 'validate', namespace: 'symfony', description: 'Vérifier les conflits, lancer PHPStan, Rector/CS (dry-run) et les tests — arrêt à la première erreur')]
function symfonyValidate(): void
{
    io()->title('Validating Symfony application');

    symfonyConflicts();

    io()->section('Step 1/3 — PHPStan');
    run(['docker', 'compose', '--file', 'compose.dev.yaml', 'exec', '-w', '/var/www/html/prevarisc-migration', 'app', 'tools/vendor/bin/phpstan', '--memory-limit=-1']);

    io()->section('Step 2/3 — Rector (dry-run)');
    run(['docker', 'compose', '--file', 'compose.dev.yaml', 'exec', '-w', '/var/www/html/prevarisc-migration', 'app', 'tools/vendor/bin/rector', '--dry-run']);

    io()->section('Step 2/3 — PHP-CS-Fixer (dry-run)');
    run(['docker', 'compose', '--file', 'compose.dev.yaml', 'exec', '-w', '/var/www/html/prevarisc-migration', 'app', 'tools/vendor/bin/php-cs-fixer', 'fix', '--dry-run']);

    io()->section('Step 2/3 — Twig-CS-Fixer (check)');
    run(['docker', 'compose', '--file', 'compose.dev.yaml', 'exec', '-w', '/var/www/html/prevarisc-migration', 'app', 'tools/vendor/bin/twig-cs-fixer', 'check']);

    io()->section('Step 3/3 — PHPUnit');
    run(['docker', 'compose', '--file', 'compose.dev.yaml', 'exec', '-w', '/var/www/html/prevarisc-migration', 'app', 'php', 'vendor/bin/phpunit', '--testdox', '--exclude-group', 'functional']);

    io()->success('All checks passed!');
}
