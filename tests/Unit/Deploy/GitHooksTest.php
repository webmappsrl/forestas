<?php

declare(strict_types=1);

use Illuminate\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

// L'hook pre-push è versionato e si attiva da composer: vale per tutto il team (oc:9171).
// Qui il repo è una cartella temporanea, con un remoto e un finto `docker` che registra i comandi.

beforeEach(function () {
    $this->sandbox = sys_get_temp_dir().'/git-hooks-'.uniqid();
    $root = dirname(__DIR__, 3);
    foreach (['bin', 'repo/.githooks', 'repo/scripts'] as $directory) {
        mkdir("{$this->sandbox}/$directory", 0755, true);
    }
    foreach (['.githooks/pre-push', 'scripts/setup-git-hooks.sh'] as $file) {
        copy("$root/$file", "{$this->sandbox}/repo/$file");
        chmod("{$this->sandbox}/repo/$file", 0755);
    }
    file_put_contents("{$this->sandbox}/repo/.env", "APP_NAME=forestastest\n");
    file_put_contents("{$this->sandbox}/bin/docker", <<<'BASH'
        #!/bin/bash
        if [ "$1" = inspect ]; then [ -z "$FAKE_STOPPED" ] && echo true; exit 0; fi
        echo "$*" >> "$DOCKER_LOG"
        if [ -n "$FAKE_FAIL" ] && [[ "$*" =~ $FAKE_FAIL ]]; then exit 1; fi
        exit 0
        BASH);
    chmod("{$this->sandbox}/bin/docker", 0755);

    gitHooksRun($this->sandbox, ['git', 'init', '-q', '--bare', '../remote.git']);
    gitHooksRun($this->sandbox, ['git', 'init', '-q', '-b', 'develop']);
    gitHooksRun($this->sandbox, ['git', 'remote', 'add', 'origin', '../remote.git']);
    gitHooksRun($this->sandbox, ['git', 'commit', '-q', '--allow-empty', '-m', 'init']);
});

afterEach(function () {
    (new Filesystem)->deleteDirectory($this->sandbox);
});

/**
 * @param  list<string>  $command
 * @param  array<string, string>  $env
 */
function gitHooksRun(string $sandbox, array $command, array $env = []): Process
{
    $process = new Process($command, "$sandbox/repo", $env + [
        'PATH' => "$sandbox/bin:".getenv('PATH'),
        'DOCKER_LOG' => "$sandbox/docker.log",
        'FAKE_FAIL' => '', 'FAKE_STOPPED' => '',
        'GIT_AUTHOR_NAME' => 'test', 'GIT_AUTHOR_EMAIL' => 'test@example.org',
        'GIT_COMMITTER_NAME' => 'test', 'GIT_COMMITTER_EMAIL' => 'test@example.org',
    ]);
    $process->run();

    return $process;
}

function gitHooksLog(string $sandbox): string
{
    return file_exists("$sandbox/docker.log") ? (string) file_get_contents("$sandbox/docker.log") : '';
}

function gitHooksPath(string $sandbox): string
{
    return trim(gitHooksRun($sandbox, ['git', 'config', '--get', 'core.hooksPath'])->getOutput());
}

it('checks style and PHPStan before a push', function () {
    gitHooksRun($this->sandbox, ['bash', 'scripts/setup-git-hooks.sh']);

    $process = gitHooksRun($this->sandbox, ['git', 'push', '-q', 'origin', 'develop']);

    expect($process->getExitCode())->toBe(0, $process->getErrorOutput())
        ->and(gitHooksLog($this->sandbox))->toBe(
            "exec php-forestastest bash scripts/check.sh style\nexec php-forestastest bash scripts/check.sh phpstan\n"
        );
});

it('stops the push at the first failed check', function () {
    gitHooksRun($this->sandbox, ['bash', 'scripts/setup-git-hooks.sh']);

    $process = gitHooksRun($this->sandbox, ['git', 'push', '-q', 'origin', 'develop'], ['FAKE_FAIL' => 'style']);

    expect($process->getExitCode())->not->toBe(0)
        ->and(gitHooksLog($this->sandbox))->toBe("exec php-forestastest bash scripts/check.sh style\n")
        ->and(gitHooksRun($this->sandbox, ['git', 'ls-remote', 'origin'])->getOutput())->toBe('');
});

it('stops the push when the container is not running', function () {
    gitHooksRun($this->sandbox, ['bash', 'scripts/setup-git-hooks.sh']);

    $process = gitHooksRun($this->sandbox, ['git', 'push', '-q', 'origin', 'develop'], ['FAKE_STOPPED' => '1']);

    expect($process->getExitCode())->not->toBe(0)
        ->and($process->getErrorOutput())->toContain('php-forestastest');
});

it('skips the checks when every commit is already on the remote', function () {
    gitHooksRun($this->sandbox, ['git', 'push', '-q', 'origin', 'develop']);
    gitHooksRun($this->sandbox, ['bash', 'scripts/setup-git-hooks.sh']);

    $release = gitHooksRun($this->sandbox, ['git', 'push', '-q', 'origin', 'origin/develop:refs/heads/uat']);
    $delete = gitHooksRun($this->sandbox, ['git', 'push', '-q', 'origin', ':uat']);

    expect($release->getExitCode())->toBe(0, $release->getErrorOutput())
        ->and($delete->getExitCode())->toBe(0, $delete->getErrorOutput())
        ->and(gitHooksLog($this->sandbox))->toBe('');
});

it('does not vouch for a worktree, which the container cannot see', function () {
    gitHooksRun($this->sandbox, ['git', 'add', '.githooks']);
    gitHooksRun($this->sandbox, ['git', 'commit', '-q', '-m', 'hooks']);
    gitHooksRun($this->sandbox, ['bash', 'scripts/setup-git-hooks.sh']);
    gitHooksRun($this->sandbox, ['git', 'worktree', 'add', '-q', '-b', 'feature', '../worktree']);

    $process = gitHooksRun($this->sandbox, ['git', '-C', '../worktree', 'push', '-q', 'origin', 'feature']);

    expect($process->getExitCode())->toBe(0, $process->getErrorOutput())
        ->and($process->getErrorOutput())->toContain('worktree')
        ->and(gitHooksLog($this->sandbox))->toBe('');
});

it('replaces the default hooks folder', function () {
    gitHooksRun($this->sandbox, ['git', 'config', 'core.hooksPath', "{$this->sandbox}/repo/.git/hooks"]);

    gitHooksRun($this->sandbox, ['bash', 'scripts/setup-git-hooks.sh']);

    expect(gitHooksPath($this->sandbox))->toBe('.githooks');
});

it('does not switch off hooks a developer already has', function () {
    file_put_contents("{$this->sandbox}/repo/.git/hooks/pre-commit", "#!/bin/bash\n");

    $process = gitHooksRun($this->sandbox, ['bash', 'scripts/setup-git-hooks.sh']);

    expect($process->getExitCode())->toBe(0)
        ->and($process->getErrorOutput())->toContain('pre-commit')
        ->and(gitHooksPath($this->sandbox))->toBe('');
});

it('is activated by composer', function () {
    $composer = json_decode((string) file_get_contents(dirname(__DIR__, 3).'/composer.json'), true);

    expect($composer['scripts']['post-autoload-dump'])->toContain('bash scripts/setup-git-hooks.sh');
});
