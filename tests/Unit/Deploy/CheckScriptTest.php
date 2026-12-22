<?php

declare(strict_types=1);

use Illuminate\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

// scripts/check.sh è la sequenza dei controlli, la stessa in locale e nelle Actions (oc:9171).
// Qui gira in una cartella temporanea, con comandi finti che registrano la chiamata.

beforeEach(function () {
    $this->sandbox = sys_get_temp_dir().'/check-'.uniqid();
    foreach (['scripts', 'bin', 'vendor/bin'] as $directory) {
        mkdir("{$this->sandbox}/$directory", 0755, true);
    }
    copy(dirname(__DIR__, 3).'/scripts/check.sh', "{$this->sandbox}/scripts/check.sh");
    touch("{$this->sandbox}/.env.testing");

    $command = <<<'BASH'
        #!/bin/bash
        CALL="$(basename "$0") $*"
        case "$CALL" in
            *config:show*) echo "  database.connections.pgsql.database ..... $FAKE_DATABASE"; exit 0 ;;
        esac
        echo "$CALL" >> calls.log
        if [ -n "$FAKE_FAIL" ] && [[ "$CALL" =~ $FAKE_FAIL ]]; then exit 1; fi
        exit 0
        BASH;
    foreach (['bin/php', 'vendor/bin/pint', 'vendor/bin/phpstan'] as $file) {
        file_put_contents("{$this->sandbox}/$file", $command);
        chmod("{$this->sandbox}/$file", 0755);
    }
});

afterEach(function () {
    (new Filesystem)->deleteDirectory($this->sandbox);
});

/** @param list<string> $arguments */
function checkScriptRun(string $sandbox, array $arguments = [], string $fail = '', string $database = 'forestas_testing'): Process
{
    $process = new Process(['bash', "$sandbox/scripts/check.sh", ...$arguments], $sandbox, [
        'PATH' => "$sandbox/bin:".getenv('PATH'),
        'FAKE_FAIL' => $fail,
        'FAKE_DATABASE' => $database,
    ]);
    $process->run();

    return $process;
}

/** @return list<string> */
function checkScriptCalls(string $sandbox): array
{
    $log = "$sandbox/calls.log";

    return file_exists($log) ? explode(PHP_EOL, trim((string) file_get_contents($log))) : [];
}

dataset('sequence', [
    'pint --test',
    'phpstan analyse --no-progress --memory-limit=2G',
    'php artisan migrate --env=testing --force',
    'php artisan wm-package:publish-missing-migrations --env=testing --with=trail_registry --dry-run',
    'php artisan test',
]);

it('runs every check in order', function () {
    $process = checkScriptRun($this->sandbox);

    expect($process->getExitCode())->toBe(0, $process->getErrorOutput())
        ->and(checkScriptCalls($this->sandbox))->toBe([
            'pint --test',
            'phpstan analyse --no-progress --memory-limit=2G',
            'php artisan migrate --env=testing --force',
            'php artisan wm-package:publish-missing-migrations --env=testing --with=trail_registry --dry-run',
            'php artisan test',
        ]);
});

it('stops at the first failed check', function (string $failed) {
    $process = checkScriptRun($this->sandbox, fail: $failed);
    $calls = checkScriptCalls($this->sandbox);

    expect($process->getExitCode())->not->toBe(0)
        ->and(end($calls))->toBe($failed);
})->with('sequence');

it('runs a single check, passing its arguments on', function () {
    checkScriptRun($this->sandbox, ['tests', '--filter=Deploy']);

    expect(checkScriptCalls($this->sandbox))->toBe(['php artisan test --filter=Deploy']);
});

it('never touches a database other than the testing one', function (string $check) {
    $process = checkScriptRun($this->sandbox, [$check], database: 'forestas');

    expect($process->getExitCode())->not->toBe(0)
        ->and($process->getErrorOutput())->toContain('forestas_testing')
        ->and(checkScriptCalls($this->sandbox))->toBe([]);
})->with(['migrations', 'tests']);

it('refuses to run the tests without .env.testing', function () {
    unlink($this->sandbox.'/.env.testing');

    expect(checkScriptRun($this->sandbox, ['tests'])->getExitCode())->not->toBe(0)
        ->and(checkScriptCalls($this->sandbox))->toBe([]);
});

it('refuses an unknown check', function () {
    expect(checkScriptRun($this->sandbox, ['typo'])->getExitCode())->toBe(2);
});
