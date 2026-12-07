<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ExampleSetRestorePart::count directly: the words a restore report uses
 * for the part it put back.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\ExampleSet\ExampleSetRestorePart;
use PHPUnit\Framework\TestCase;

class ExampleSetRestorePartTest extends TestCase
{
    public function testAppConfigAndEverythingElse(): void
    {
        $revert = static function (): void {
        };

        $this->assertSame('app config', (new ExampleSetRestorePart('appConfig', $revert))->count());
        $this->assertSame('user preferences', (new ExampleSetRestorePart('preferences', $revert))->count());
        $this->assertSame($revert, (new ExampleSetRestorePart('appConfig', $revert))->revert);
    }
}
