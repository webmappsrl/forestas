<?php

declare(strict_types=1);

use Illuminate\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

// scripts/deploy-host.sh gira sull'host di ogni ambiente (oc:9171). Qui l'host è una cartella
// temporanea: un repo «remoto» con i due submodule, un clone che fa da server e un finto `docker`
// che registra i comandi, il commit su cui è il server e, se richiesto, fallisce.

beforeEach(function () {
    $this->sandbox = deployHostSandbox();
});

afterEach(function () {
    (new Filesystem)->deleteDirectory($this->sandbox);
});

/** @param array<string, string> $env */
function deployHostRun(array $command, string $cwd, array $env = []): Process
{
    $process = new Process($command, $cwd, $env + [
        'GIT_AUTHOR_NAME' => 'test', 'GIT_AUTHOR_EMAIL' => 'test@example.org',
        'GIT_COMMITTER_NAME' => 'test', 'GIT_COMMITTER_EMAIL' => 'test@example.org',
        // git rifiuta i submodule su percorsi locali, se non lo si autorizza.
        'GIT_CONFIG_COUNT' => '1',
        'GIT_CONFIG_KEY_0' => 'protocol.file.allow',
        'GIT_CONFIG_VALUE_0' => 'always',
    ]);
    $process->setTimeout(60)->run();

    return $process;
}

function deployHostGit(string $cwd, string ...$arguments): string
{
    $process = deployHostRun(['git', ...$arguments], $cwd);
    if (! $process->isSuccessful()) {
        throw new RuntimeException($process->getCommandLine().PHP_EOL.$process->getErrorOutput());
    }

    return trim($process->getOutput());
}

function deployHostSandbox(): string
{
    $sandbox = sys_get_temp_dir().'/deploy-host-'.uniqid();
    mkdir("$sandbox/bin", 0755, true);

    foreach (['wm-package', 'wp-forestas'] as $module) {
        mkdir("$sandbox/$module");
        deployHostGit("$sandbox/$module", 'init', '-q', '-b', 'main');
        deployHostGit("$sandbox/$module", 'commit', '-q', '--allow-empty', '-m', 'init');
    }

    mkdir("$sandbox/remote/scripts", 0755, true);
    copy(dirname(__DIR__, 3).'/scripts/compose-args.sh', "$sandbox/remote/scripts/compose-args.sh");
    file_put_contents("$sandbox/remote/scripts/wordpress-up.sh", 'echo "wordpress-up" >> "$DOCKER_LOG"; [ -z "${FAKE_WORDPRESS_FAIL:-}" ]'.PHP_EOL);
    file_put_contents("$sandbox/remote/.gitignore", "storage\n");
    deployHostGit("$sandbox/remote", 'init', '-q', '-b', 'main');
    foreach (['wm-package', 'wp-forestas'] as $module) {
        deployHostGit("$sandbox/remote", 'submodule', '--quiet', 'add', "$sandbox/$module", $module);
    }
    deployHostGit("$sandbox/remote", 'add', '.');
    deployHostGit("$sandbox/remote", 'commit', '-q', '-m', 'init');

    deployHostGit($sandbox, 'clone', '-q', '--recurse-submodules', "$sandbox/remote", 'server');
    mkdir("$sandbox/server/storage/framework", 0755, true);

    file_put_contents("$sandbox/bin/docker", <<<'BASH'
        #!/bin/bash
        case "$*" in
            inspect*State.Running*) echo true; exit 0 ;;
            inspect*) echo "$DEPLOY_DIR/compose.yml"; exit 0 ;;
        esac
        echo "$(git -C "$DEPLOY_DIR" rev-parse HEAD) $*" >> "$DOCKER_LOG"
        if [ -n "${FAKE_DOCKER_SLOW:-}" ] && [[ "$*" =~ $FAKE_DOCKER_SLOW ]]; then sleep 0.3; fi
        if [ -n "${FAKE_DOCKER_TERM:-}" ] && [[ "$*" =~ $FAKE_DOCKER_TERM ]]; then kill -TERM "$PPID"; fi
        if [ -n "${FAKE_DOCKER_FAIL:-}" ] && [[ "$*" =~ $FAKE_DOCKER_FAIL ]]; then exit 1; fi
        case "$*" in
            *"artisan down"*) touch "$DEPLOY_DIR/storage/framework/down" ;;
            *"artisan up"*) rm -f "$DEPLOY_DIR/storage/framework/down" ;;
        esac
        exit 0
        BASH);
    chmod("$sandbox/bin/docker", 0755);

    return $sandbox;
}

/** Un commit nuovo sul remoto; con $module sposta anche il puntatore di quel submodule. */
function deployHostRelease(string $sandbox, ?string $module = null): string
{
    if ($module !== null) {
        deployHostGit("$sandbox/remote/$module", 'commit', '-q', '--allow-empty', '-m', 'release');
        deployHostGit("$sandbox/remote/$module", 'push', '-q', 'origin', 'HEAD:refs/heads/'.uniqid('release-'));
        deployHostGit("$sandbox/remote", 'add', $module);
    }
    deployHostGit("$sandbox/remote", 'commit', '-q', '--allow-empty', '-m', 'release');

    return deployHostGit("$sandbox/remote", 'rev-parse', 'HEAD');
}

/** @param array<string, string> $env */
function deployHostDeploy(string $sandbox, string $sha, bool $backup = false, array $env = []): Process
{
    file_put_contents("$sandbox/docker.log", '');

    return deployHostRun(['bash', dirname(__DIR__, 3).'/scripts/deploy-host.sh'], $sandbox, $env + [
        'PATH' => "$sandbox/bin:".getenv('PATH'),
        'DOCKER_LOG' => "$sandbox/docker.log",
        'APP_NAME' => 'forestastest',
        'BRANCH' => 'main',
        'DEPLOY_DIR' => "$sandbox/server",
        'DEPLOY_SHA' => $sha,
        'DEPLOY_BACKUP' => $backup ? 'true' : 'false',
    ]);
}

function deployHostHead(string $sandbox, string $path = ''): string
{
    return deployHostGit("$sandbox/server/$path", 'rev-parse', 'HEAD');
}

function deployHostLog(string $sandbox): string
{
    return (string) file_get_contents("$sandbox/docker.log");
}

function deployHostIsDown(string $sandbox): bool
{
    return file_exists("$sandbox/server/storage/framework/down");
}

it('deploys the requested commit even if the branch moved on', function () {
    $sha = deployHostRelease($this->sandbox, 'wm-package');
    deployHostRelease($this->sandbox);

    $process = deployHostDeploy($this->sandbox, $sha);

    expect($process->getExitCode())->toBe(0, $process->getErrorOutput())
        ->and(deployHostHead($this->sandbox))->toBe($sha)
        ->and(deployHostHead($this->sandbox, 'wm-package'))->toBe(deployHostGit($this->sandbox.'/remote', 'rev-parse', "$sha:wm-package"));
});

it('runs again on the commit already deployed', function () {
    $process = deployHostDeploy($this->sandbox, deployHostHead($this->sandbox));

    expect($process->getExitCode())->toBe(0, $process->getErrorOutput())
        ->and(deployHostLog($this->sandbox))->toContain('scripts/deploy.sh');
});

it('refuses a commit older than the server', function () {
    $old = deployHostHead($this->sandbox);
    $new = deployHostRelease($this->sandbox);
    deployHostDeploy($this->sandbox, $new);

    $process = deployHostDeploy($this->sandbox, $old, backup: true);

    expect($process->getExitCode())->not->toBe(0)
        ->and(deployHostHead($this->sandbox))->toBe($new)
        ->and(deployHostLog($this->sandbox))->toBe('');
});

it('refuses a diverged server', function () {
    deployHostGit($this->sandbox.'/server', 'commit', '-q', '--allow-empty', '-m', 'local');
    $local = deployHostHead($this->sandbox);

    $process = deployHostDeploy($this->sandbox, deployHostRelease($this->sandbox), backup: true);

    expect($process->getExitCode())->not->toBe(0)
        ->and($process->getErrorOutput())->toContain($local)
        ->and(deployHostHead($this->sandbox))->toBe($local)
        ->and(deployHostLog($this->sandbox))->toBe('');
});

it('backs up before changing the code', function () {
    $old = deployHostHead($this->sandbox);
    $new = deployHostRelease($this->sandbox);

    $process = deployHostDeploy($this->sandbox, $new, backup: true);

    $compose = "compose -f {$this->sandbox}/server/compose.yml";
    expect($process->getExitCode())->toBe(0, $process->getErrorOutput())
        ->and(explode(PHP_EOL, trim(deployHostLog($this->sandbox))))->toBe([
            "$old exec php-forestastest php artisan down",
            "$old exec php-forestastest php artisan wm:backup-run --only-db --disable-notifications",
            "$new $compose build php horizon",
            "$new $compose up -d php",
            "$new exec php-forestastest bash scripts/deploy.sh",
            "$new $compose up -d horizon",
        ]);
});

it('brings the previous version back online when the backup fails', function () {
    $old = deployHostHead($this->sandbox);

    $process = deployHostDeploy($this->sandbox, deployHostRelease($this->sandbox), backup: true, env: ['FAKE_DOCKER_FAIL' => 'backup-run']);

    expect($process->getExitCode())->not->toBe(0)
        ->and(deployHostHead($this->sandbox))->toBe($old)
        ->and(deployHostIsDown($this->sandbox))->toBeFalse()
        ->and(deployHostLog($this->sandbox))->toContain('artisan up')
        ->and(deployHostLog($this->sandbox))->not->toContain('scripts/deploy.sh');
});

it('restores the previous commit when the build or the php container fails', function (string $failure) {
    $old = deployHostHead($this->sandbox);
    $oldPackage = deployHostHead($this->sandbox, 'wm-package');

    $process = deployHostDeploy($this->sandbox, deployHostRelease($this->sandbox, 'wm-package'), backup: true, env: ['FAKE_DOCKER_FAIL' => $failure]);

    expect($process->getExitCode())->not->toBe(0)
        ->and(deployHostHead($this->sandbox))->toBe($old)
        ->and(deployHostHead($this->sandbox, 'wm-package'))->toBe($oldPackage)
        ->and(deployHostIsDown($this->sandbox))->toBeFalse()
        ->and(deployHostLog($this->sandbox))->toContain('build php horizon')
        ->and(deployHostLog($this->sandbox))->not->toContain('scripts/deploy.sh');
})->with([
    'build' => 'build php horizon',
    'container php che non riparte, artisan non risponde' => 'up -d php|artisan up',
]);

it('restores the previous commit without touching maintenance when there is no backup', function () {
    $old = deployHostHead($this->sandbox);

    $process = deployHostDeploy($this->sandbox, deployHostRelease($this->sandbox), env: ['FAKE_DOCKER_FAIL' => 'build php horizon']);

    expect($process->getExitCode())->not->toBe(0)
        ->and(deployHostHead($this->sandbox))->toBe($old)
        ->and(deployHostLog($this->sandbox))->toContain('build php horizon')
        ->and(deployHostLog($this->sandbox))->not->toContain('artisan');
});

it('brings the previous version back online when interrupted', function () {
    $old = deployHostHead($this->sandbox);

    $process = deployHostDeploy($this->sandbox, deployHostRelease($this->sandbox), backup: true, env: ['FAKE_DOCKER_TERM' => 'backup-run']);

    expect($process->getExitCode())->not->toBe(0)
        ->and(deployHostHead($this->sandbox))->toBe($old)
        ->and(deployHostIsDown($this->sandbox))->toBeFalse()
        ->and(deployHostLog($this->sandbox))->toContain('artisan up')
        ->and(deployHostLog($this->sandbox))->not->toContain('build php horizon');
});

it('brings the previous version back online when the connection drops', function () {
    $old = deployHostHead($this->sandbox);
    $oldPackage = deployHostHead($this->sandbox, 'wm-package');
    $new = deployHostRelease($this->sandbox, 'wm-package');
    file_put_contents($this->sandbox.'/docker.log', '');

    // Chi legge l'output se ne va prima del backup, come una sessione SSH che si chiude: da lì ogni
    // scrittura dello script riceve SIGPIPE, anche quelle del ripristino. PHP avvia i processi con
    // SIGPIPE ignorato, e bash non può intercettarlo: `env` lo rimette com'è sotto sshd.
    deployHostRun(['bash', '-c', 'env --default-signal=PIPE bash "$0" 2>&1 | grep -q -m 1 "File compose"', dirname(__DIR__, 3).'/scripts/deploy-host.sh'], $this->sandbox, [
        'PATH' => $this->sandbox.'/bin:'.getenv('PATH'),
        'DOCKER_LOG' => $this->sandbox.'/docker.log',
        'FAKE_DOCKER_SLOW' => 'backup-run',
        'APP_NAME' => 'forestastest',
        'BRANCH' => 'main',
        'DEPLOY_DIR' => $this->sandbox.'/server',
        'DEPLOY_SHA' => $new,
        'DEPLOY_BACKUP' => 'true',
    ]);

    expect(deployHostLog($this->sandbox))->toContain('backup-run')
        ->and(deployHostIsDown($this->sandbox))->toBeFalse()
        ->and(deployHostHead($this->sandbox))->toBe($old)
        ->and(deployHostHead($this->sandbox, 'wm-package'))->toBe($oldPackage);
});

it('explains when the commit is not in the branch of the environment', function () {
    $process = deployHostDeploy($this->sandbox, str_repeat('a', 40), backup: true);

    expect($process->getExitCode())->not->toBe(0)
        ->and($process->getErrorOutput())->toContain('non e\' nel branch main')
        ->and(deployHostLog($this->sandbox))->toBe('');
});

it('keeps maintenance when the previous deploy failed during migrations', function (string $failure, bool $codeUpdated) {
    $old = deployHostHead($this->sandbox);
    $new = deployHostRelease($this->sandbox);
    touch($this->sandbox.'/server/storage/framework/down');

    $process = deployHostDeploy($this->sandbox, $new, backup: true, env: ['FAKE_DOCKER_FAIL' => $failure]);

    expect($process->getExitCode())->not->toBe(0)
        ->and(deployHostHead($this->sandbox))->toBe($codeUpdated ? $new : $old)
        ->and(deployHostIsDown($this->sandbox))->toBeTrue()
        ->and(deployHostLog($this->sandbox))->toContain('backup-run')
        ->and(deployHostLog($this->sandbox))->not->toContain('artisan up');
})->with([
    'backup' => ['backup-run', false],
    'build' => ['build php horizon', true],
]);

it('skips maintenance and backup by default', function () {
    deployHostDeploy($this->sandbox, deployHostRelease($this->sandbox));

    expect(deployHostLog($this->sandbox))->toContain('scripts/deploy.sh')
        ->and(deployHostLog($this->sandbox))->not->toContain('artisan');
});

it('updates WordPress after a previous failed deploy', function (array $failure) {
    $sha = deployHostRelease($this->sandbox, 'wp-forestas');

    expect(deployHostDeploy($this->sandbox, $sha, env: $failure)->getExitCode())->not->toBe(0);
    $process = deployHostDeploy($this->sandbox, $sha);

    expect($process->getExitCode())->toBe(0, $process->getErrorOutput())
        ->and(deployHostLog($this->sandbox))->toContain('wordpress-up')
        ->and(deployHostHead($this->sandbox, 'wp-forestas'))->toBe(deployHostGit($this->sandbox.'/remote', 'rev-parse', "$sha:wp-forestas"));
})->with([
    'fallito prima di WordPress' => [['FAKE_DOCKER_FAIL' => 'scripts/deploy.sh']],
    'fallito in WordPress' => [['FAKE_WORDPRESS_FAIL' => '1']],
]);

it('does not touch WordPress when its pointer is unchanged', function () {
    deployHostDeploy($this->sandbox, deployHostRelease($this->sandbox));

    expect(deployHostLog($this->sandbox))->toContain('scripts/deploy.sh')
        ->and(deployHostLog($this->sandbox))->not->toContain('wordpress-up');
});
