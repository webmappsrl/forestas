<?php

declare(strict_types=1);

use Illuminate\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

// In produzione arriva solo un commit già passato da uat, salvo un hotfix dichiarato (oc:9171).

beforeEach(function () {
    $this->repository = sys_get_temp_dir().'/release-origin-'.uniqid();
    mkdir($this->repository);
    releaseOriginGit($this->repository, 'init', '-q', '-b', 'main');
    releaseOriginGit($this->repository, 'commit', '-q', '--allow-empty', '-m', 'released');
    $this->released = releaseOriginGit($this->repository, 'rev-parse', 'HEAD');
    releaseOriginGit($this->repository, 'branch', 'uat');
    releaseOriginGit($this->repository, 'commit', '-q', '--allow-empty', '-m', 'hotfix');
    $this->hotfix = releaseOriginGit($this->repository, 'rev-parse', 'HEAD');
});

afterEach(function () {
    (new Filesystem)->deleteDirectory($this->repository);
});

function releaseOriginGit(string $repository, string ...$arguments): string
{
    $process = new Process(['git', '-c', 'user.name=test', '-c', 'user.email=test@example.org', ...$arguments], $repository);

    return trim($process->mustRun()->getOutput());
}

function releaseOriginCheck(string $repository, string $sha, string $hotfix): Process
{
    $process = new Process(['bash', dirname(__DIR__, 3).'/scripts/check-release-origin.sh', $sha, 'uat', $hotfix], $repository);
    $process->run();

    return $process;
}

it('accepts a commit already in uat', function () {
    expect(releaseOriginCheck($this->repository, $this->released, 'false')->getExitCode())->toBe(0);
});

it('refuses a commit never seen in uat', function (string $hotfix) {
    $process = releaseOriginCheck($this->repository, $this->hotfix, $hotfix);

    expect($process->getExitCode())->toBe(1)
        ->and($process->getErrorOutput())->toContain('hotfix');
})->with(['non dichiarato' => 'false', 'valore vuoto' => '']);

it('accepts a declared hotfix', function () {
    expect(releaseOriginCheck($this->repository, $this->hotfix, 'true')->getExitCode())->toBe(0);
});
