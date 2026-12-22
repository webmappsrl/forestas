<?php

declare(strict_types=1);

use Symfony\Component\Yaml\Yaml;

// Senza queste dipendenze il push su main porterebbe in produzione, senza altre conferme, un commit non
// provato, e actionlint non lo segnalerebbe (oc:9171).
it('production deploys on its own only a commit that passed the checks and came from uat', function () {
    $workflow = Yaml::parseFile(dirname(__DIR__, 3).'/.github/workflows/deploy-prod.yml');
    $deploy = $workflow['jobs']['deploy'];

    expect(array_keys($workflow['jobs']))->toBe(['origin', 'tests', 'deploy', 'notify'])
        ->and($deploy['needs'])->toContain('tests', 'origin')
        ->and($deploy['with'])->toBe(['environment' => 'prod', 'branch' => 'main', 'backup' => true]);
});
