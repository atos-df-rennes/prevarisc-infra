<?php

use Castor\Attribute\AsArgument;
use Castor\Attribute\AsOption;
use Castor\Attribute\AsTask;
use Symfony\Component\Console\Input\InputOption;
use function Castor\context;
use function Castor\exit_code;
use function Castor\io;
use function Castor\run;

#[AsTask(namespace: 'docker', description: 'Démarrer Prevarisc')]
function start(
    #[ASOption(name: 'watch', mode: InputOption::VALUE_NONE, description: 'Surveille les fichiers Apache/PHP et recharge automatiquement')]
    bool $watch
): void
{
    io()->title('Starting Prevarisc.');

    exit_code(['docker', 'compose', '--file', 'compose.dev.yaml', 'up', '-d']);

    if ($watch) {
        watchForApacheConfigurationChanges();
    }
}

#[AsTask(namespace: 'docker', description: 'Arrêter Prevarisc')]
function stop(): void
{
    io()->title('Stoping Prevarisc.');

    exit_code(['docker', 'compose', '--file', 'compose.dev.yaml', 'down', '--remove-orphans']);
}

#[AsTask(namespace: 'docker', description: 'Redémarrer Prevarisc')]
function restart(): void
{
    io()->title('Restarting Prevarisc.');

    stop();
    start(false);
}

#[AsTask(namespace: 'docker', description: 'Reconstruire et redémarrer les conteneurs Prevarisc')]
function rebuild(): void
{
    io()->title('Rebuilding Prevarisc containers.');

    run(['docker', 'compose', '--file', 'compose.dev.yaml', 'build']);
    exit_code(['docker', 'compose', '--file', 'compose.dev.yaml', 'up', '-d']);

    io()->success('Containers rebuilt and restarted.');
}

#[AsTask(namespace: 'docker', description: 'Suivre les journaux Docker (tous les conteneurs ou un conteneur spécifique)')]
function logs(
    #[AsArgument(name: 'service', description: 'Nom du service Docker à surveiller (ex: app, db, platau). Tous si omis.')]
    string $service = ''
): void
{
    io()->title('Prevarisc logs' . ('' !== $service ? " — {$service}" : ''));

    $cmd = ['docker', 'compose', '--file', 'compose.dev.yaml', 'logs', '--follow', '--tail=100'];
    if ('' !== $service) {
        $cmd[] = $service;
    }

    run($cmd);
}

#[AsTask(name: 'shell', namespace: 'docker', description: 'Ouvrir un shell interactif dans le conteneur de l’application')]
function dockerShell(): void
{
    io()->title('Opening shell in app container.');

    run(
        ['docker', 'compose', '--file', 'compose.dev.yaml', 'exec', 'app', 'bash'],
        context: context()->withTty()
    );
}