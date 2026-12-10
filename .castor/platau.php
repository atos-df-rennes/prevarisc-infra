<?php

use Castor\Attribute\AsTask;
use Castor\Attribute\ASOption;
use Symfony\Component\Console\Input\InputOption;

use function Castor\exit_code;
use function Castor\io;
use function Castor\run;

#[AsTask(name: 'cs', namespace: 'platau', description: 'Corriger le style de code de l’application Plat\'AU')]
function platauCs(): void
{
    io()->title('Fixing coding style for Plat\'AU application');

    io()->section('Executing PHP-CS-FIXER');
    exit_code(['docker', 'compose', '--file', 'compose.dev.yaml', 'exec', '-w', '/var/www/html/prevarisc-passerelle-platau', 'app', 'vendor/bin/php-cs-fixer', '--config=vendor/kdubuc/php-cs-fixer-rules/php-cs-fixer.php', 'fix']);
}

#[AsTask(name: 'refactor', namespace: 'platau', description: 'Refactoriser l’application Plat\'AU')]
function platauRefactor(): void
{
    io()->title('Refactoring Plat\'AU application');

    io()->section('Executing Rector');
    run(['docker', 'compose', '--file', 'compose.dev.yaml', 'exec', '-w', '/var/www/html/prevarisc-passerelle-platau', 'app', 'vendor/bin/rector']);
}

#[AsTask(name: 'analyse', namespace: 'platau', description: 'Analyser l’application Plat\'AU')]
function platauAnalyse(): void
{
    io()->title('Analysing Plat\'AU application');

    io()->section('Executing Psalm');
    run(['docker', 'compose', '--file', 'compose.dev.yaml', 'exec', '-w', '/var/www/html/prevarisc-passerelle-platau', 'app', 'vendor/bin/psalm']);
}

#[AsTask(name: 'dependencies', namespace: 'platau', description: 'Vérifier les dépendances directes obsolètes de l’application Plat\'AU')]
function platauDependencies(
    #[ASOption(name: 'limit', mode: InputOption::VALUE_REQUIRED, description: 'Échouer lorsque le nombre de paquets obsolètes atteint cette limite')]
    int $limit = 5
): void
{
    if ($limit < 1) {
        throw new InvalidArgumentException('The dependency limit must be greater than zero.');
    }

    io()->title('Checking Plat\'AU project dependencies');

    $code = exit_code([
        'docker', 'compose', '--file', 'compose.dev.yaml', 'exec', '-T', '-w', '/var/www/html/prevarisc-passerelle-platau',
        'app', 'vendor/bin/swiss-knife', 'breakpoint', '--limit', (string) $limit,
    ]);
    if (0 !== $code) {
        io()->error(sprintf('Dependency check failed (exit code %d).', $code));
        exit(1);
    }
}

#[AsTask(name: 'test', namespace: 'platau', description: 'Tester l’application Plat\'AU')]
function platauTest(): void
{
    io()->title('Testing Plat\'AU application');

    io()->section('Executing PHPUnit');
    run(['docker', 'compose', '--file', 'compose.dev.yaml', 'exec', '-w', '/var/www/html/prevarisc-passerelle-platau', 'app', 'vendor/bin/phpunit', '--testdox', 'tests/']);
}
