<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * GivenDecision directly: the fields as given, plus the note under
 * decisionNote only when the request carried one (null included).
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Decision;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Decision\GivenDecision;
use OCA\OpenRegister\Service\Decision\RelationDecisionService;
use PHPUnit\Framework\TestCase;

class GivenDecisionTest extends TestCase
{
    public function testWithoutANoteOnlyTheFields(): void
    {
        $given = (new GivenDecision(fields: ['decision' => 'approved'], hasNote: false, note: 'ignored'))->given();

        $this->assertSame(['decision' => 'approved'], $given);
    }

    public function testWithANoteItIsAddedUnderTheNoteField(): void
    {
        $given = (new GivenDecision(fields: ['decision' => 'rejected'], hasNote: true, note: 'Onvolledig.'))->given();

        $this->assertSame('decisionNote', RelationDecisionService::NOTE_FIELD);
        $this->assertSame(['decision' => 'rejected', 'decisionNote' => 'Onvolledig.'], $given);
    }

    public function testAnExplicitNullNoteIsKeptToClearIt(): void
    {
        $given = (new GivenDecision(fields: [], hasNote: true, note: null))->given();

        $this->assertArrayHasKey('decisionNote', $given);
        $this->assertNull($given['decisionNote']);
    }
}
