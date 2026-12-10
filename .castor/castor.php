<?php

defined('CASTOR_USE_CHDIR') || define('CASTOR_USE_CHDIR', true);

use Castor\Attribute\AsTask;

use function Castor\import;
use function Castor\io;
use function Castor\parallel;

import(__DIR__);

#[AsTask(description: 'Corriger le style de code de toutes les applications')]
function cs(): void
{
    io()->title('Fixing coding style for all applications');

    parallel(
        function () {
            symfonyCs();
        },
        function () {
            platauCs();
        }
    );
}

#[AsTask(description: 'Refactoriser toutes les applications')]
function refactor(): void
{
    io()->title('Refactoring all applications');

    parallel(
        function () {
            symfonyRefactor();
        },
        function () {
            platauRefactor();
        }
    );
}

#[AsTask(description: 'Analyser toutes les applications')]
function analyse(): void
{
    io()->title('Analysing all applications');

    parallel(
        function () {
            symfonyAnalyse();
        },
        function () {
            platauAnalyse();
        }
    );
}

#[AsTask(description: 'Tester toutes les applications')]
function test(): void
{
    io()->title('Testing all applications');

    parallel(
        function () {
            symfonyTest(false);
        },
        function () {
            platauTest();
        }
    );
}
