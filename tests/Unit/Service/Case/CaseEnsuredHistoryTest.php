<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The recorded history an ensure call imports, read and turned into audit
 * rows directly (before only through CasePlanEnsurer).
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Case;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\CaseItem;
use OCA\OpenRegister\Db\CaseItemAudit;
use OCA\OpenRegister\Exception\CaseValidationException;
use OCA\OpenRegister\Service\Case\CaseEnsuredHistory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CaseEnsuredHistoryTest extends TestCase
{
    private const TYPES = ['check' => CaseItem::TYPE_HUMAN_TASK, 'volledig' => CaseItem::TYPE_MILESTONE];

    public function testAnItemWithoutHistoryGetsOnlyItsCreationRow(): void
    {
        $item   = CaseFixtures::row(id: 7, key: 'volledig', type: CaseItem::TYPE_MILESTONE, state: CaseItem::STATE_AVAILABLE);
        $audits = (new CaseEnsuredHistory([], self::TYPES))->auditsFor($item, 'system:dossiq');

        self::assertCount(1, $audits);
        self::assertSame(7, $audits[0]->getCaseItemId());
        self::assertSame('', $audits[0]->getFromState());
        self::assertSame(CaseItem::STATE_AVAILABLE, $audits[0]->getToState());
        self::assertSame(CaseItemAudit::CAUSE_IMPORT, $audits[0]->getCause());
        self::assertSame('ensure:system:dossiq', $audits[0]->getCauseRef());
        self::assertSame('system:dossiq', $audits[0]->getActor());
        self::assertFalse($audits[0]->getImported());
    }

    public function testRecordedEntriesFollowTheCreationRowInOrder(): void
    {
        $history = [
            [
                'item'   => ' check ',
                'from'   => 'available',
                'to'     => 'active',
                'at'     => '2026-09-01T10:00:00Z',
                'actor'  => ' alice ',
                'reason' => ' gestart ',
            ],
            ['item' => 'volledig', 'to' => 'completed', 'at' => '2026-09-01T11:00:00+02:00'],
            ['item' => 'check', 'from' => 'active', 'to' => 'completed', 'at' => '2026-09-02T10:00:00.250+0100', 'actor' => '  ', 'reason' => ''],
        ];
        $item    = CaseFixtures::row(id: 3, key: 'check', type: CaseItem::TYPE_HUMAN_TASK, state: CaseItem::STATE_COMPLETED);
        $audits  = (new CaseEnsuredHistory($history, self::TYPES))->auditsFor($item, 'system:dossiq');

        self::assertCount(3, $audits);

        self::assertSame(['available', 'active'], [$audits[1]->getFromState(), $audits[1]->getToState()]);
        self::assertSame('alice', $audits[1]->getActor());
        self::assertSame('gestart', $audits[1]->getReason());
        self::assertTrue($audits[1]->getImported());
        self::assertSame('2026-09-01T10:00:00+00:00', $audits[1]->getCreated()->format(DATE_ATOM));
        self::assertSame('ensure:system:dossiq', $audits[1]->getCauseRef());

        self::assertSame(['active', 'completed'], [$audits[2]->getFromState(), $audits[2]->getToState()]);
        self::assertSame('system:dossiq', $audits[2]->getActor(), 'A blank actor falls back to the caller.');
        self::assertNull($audits[2]->getReason());
        self::assertSame('2026-09-02T10:00:00+01:00', $audits[2]->getCreated()->format(DATE_ATOM));
    }

    /**
     * @return array<string, array{0: array<int, mixed>, 1: string}>
     */
    public static function refusals(): array
    {
        $at = '2026-09-01T10:00:00Z';

        return [
            'entry not an object'   => [['check'], 'history[0] must be an object.'],
            'unknown item'          => [[['item' => 'ghost', 'to' => 'active', 'at' => $at]], "names item 'ghost'"],
            'missing item'          => [[['to' => 'active', 'at' => $at]], "names item ''"],
            'unknown to-state'      => [[['item' => 'check', 'to' => 'done', 'at' => $at]], "to-state 'done'"],
            'unknown from-state'    => [[['item' => 'check', 'from' => 'open', 'to' => 'active', 'at' => $at]], "from-state 'open'"],
            'date without a time'   => [[['item' => 'check', 'to' => 'active', 'at' => '2026-09-01']], 'unreadable moment'],
            'time without a zone'   => [[['item' => 'check', 'to' => 'active', 'at' => '2026-09-01T10:00:00']], 'unreadable moment'],
            'moment not a string'   => [[['item' => 'check', 'to' => 'active', 'at' => 1756720800]], 'unreadable moment'],
            'impossible date'       => [[['item' => 'check', 'to' => 'active', 'at' => '2026-13-45T99:00:00Z']], 'unreadable moment'],
            'second entry is named' => [
                [['item' => 'check', 'to' => 'active', 'at' => $at], ['item' => 'check', 'to' => 'x', 'at' => $at]],
                'history[1]',
            ],
        ];
    }

    /**
     * @param array<int, mixed> $history  The recorded history.
     * @param string            $fragment Text the refusal names.
     *
     * @return void
     */
    #[DataProvider('refusals')]
    public function testMalformedHistoryIsRefused(array $history, string $fragment): void
    {
        try {
            new CaseEnsuredHistory($history, self::TYPES);
            self::fail('The history must be refused.');
        } catch (CaseValidationException $refusal) {
            self::assertStringContainsString($fragment, $refusal->getMessage());
        }
    }
}
