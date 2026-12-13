<?php

declare(strict_types=1);

use CodeMode\Testing\ConformanceCase;
use CodeMode\Testing\ConformanceCases;
use CodeMode\Testing\ReferenceRunner;

// Rule 16.6: every case agrees with the reference harness. bin/codemode-reference-check does the same on the command line.
it('agrees with the reference', function (ConformanceCase $case): void {
    expect($case->check(fn () => new ReferenceRunner))->toBe([]);
})->with(ConformanceCases::dataset());
