<?php

/**
 * UniqueHintWarningsTest
 *
 * The drained-on-read collector for soft-uniqueness warnings.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Quality
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Quality;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Quality\UniqueHintWarnings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Quality\UniqueHintWarnings::class)]
class UniqueHintWarningsTest extends TestCase
{
    public function testAFreshCollectorHasNothingToDrain(): void
    {
        $this->assertSame([], (new UniqueHintWarnings())->drain());
    }

    public function testAVisibleCollisionNamesTheMatchesInOrder(): void
    {
        $warnings = new UniqueHintWarnings();
        $warnings->recordVisible('email', [3 => 'uuid-b', 9 => 'uuid-a']);

        $this->assertSame(
            [['property' => 'email', 'matches' => ['uuid-b', 'uuid-a'], 'visible' => true]],
            $warnings->drain()
        );
    }

    public function testAHiddenCollisionHasNoMatchesAndIsNotVisible(): void
    {
        $warnings = new UniqueHintWarnings();
        $warnings->recordHidden('bsn');

        $this->assertSame(
            [['property' => 'bsn', 'matches' => [], 'visible' => false]],
            $warnings->drain()
        );
    }

    public function testWarningsAreReportedInTheOrderTheyWereRecorded(): void
    {
        $warnings = new UniqueHintWarnings();
        $warnings->recordHidden('bsn');
        $warnings->recordVisible('email', ['u1']);

        $this->assertSame(['bsn', 'email'], array_column($warnings->drain(), 'property'));
    }

    public function testReadingClearsSoTheNextRowStartsEmpty(): void
    {
        $warnings = new UniqueHintWarnings();
        $warnings->recordVisible('email', ['u1']);

        $this->assertCount(1, $warnings->drain());
        $this->assertSame([], $warnings->drain());

        $warnings->recordHidden('bsn');
        $this->assertSame(['bsn'], array_column($warnings->drain(), 'property'));
    }
}
