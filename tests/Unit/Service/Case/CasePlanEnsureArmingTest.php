<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What an ensure call does to the plan-item timers once its rows are
 * written: a newly created active item arms its timers, an active item that
 * already existed is only marked statutory, and nothing else is touched.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Case;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\CaseItem;
use OCA\OpenRegister\Service\Case\CaseAnchor;
use OCA\OpenRegister\Service\Case\CaseEnsuredHistory;
use OCA\OpenRegister\Service\Case\CaseEnsureRun;
use OCA\OpenRegister\Service\Case\CasePlanEnsureArming;
use OCA\OpenRegister\Service\Case\CasePlanInsertion;
use OCA\OpenRegister\Service\Case\CasePlanItemTimers;
use OCA\OpenRegister\Service\Flow\Timer\FlowTimerAct;
use PHPUnit\Framework\TestCase;

class CasePlanEnsureArmingTest extends TestCase
{
    private function ensureRun(array $created, array $kept, ?string $actor = 'alice'): CaseEnsureRun
    {
        $insertion = new CasePlanInsertion(anchor: new CaseAnchor(objectUuid: 'case-1', registerId: 2, schemaId: 9), settings: [], actor: $actor);
        $run       = new CaseEnsureRun(insertion: $insertion, history: new CaseEnsuredHistory([], []), existing: []);
        $run->created = $created;
        $run->kept    = $kept;

        return $run;
    }

    private function rows(): array
    {
        return [
            CaseFixtures::row(id: 1, key: 'intake', type: CaseItem::TYPE_HUMAN_TASK, state: CaseItem::STATE_ACTIVE),
            CaseFixtures::row(id: 2, key: 'besluit', type: CaseItem::TYPE_HUMAN_TASK, state: CaseItem::STATE_AVAILABLE),
            CaseFixtures::row(id: 3, key: 'termijn', type: CaseItem::TYPE_MILESTONE, state: CaseItem::STATE_ACTIVE),
            CaseFixtures::row(id: 4, key: 'archief', type: CaseItem::TYPE_HUMAN_TASK, state: CaseItem::STATE_AVAILABLE),
        ];
    }

    public function testANewActiveItemArmsItsTimersAndAnExistingActiveOneIsOnlyMarked(): void
    {
        $timers  = $this->createMock(CasePlanItemTimers::class);
        $entered = [];
        $acts    = [];
        $timers->expects(self::once())->method('onEntered')->willReturnCallback(
            static function (CaseItem $item, FlowTimerAct $act) use (&$entered, &$acts): int {
                $entered[] = $item->getItemKey();
                $acts[]    = $act;
                return 1;
            }
        );
        $marked = [];
        $timers->expects(self::once())->method('markIfStatutory')->willReturnCallback(
            static function (CaseItem $item) use (&$marked): bool {
                $marked[] = $item->getItemKey();
                return true;
            }
        );

        (new CasePlanEnsureArming($timers))->settle($this->ensureRun(created: ['intake', 'besluit'], kept: ['termijn', 'archief']), $this->rows());

        self::assertSame(['intake'], $entered, 'only the created item that is active arms its timers');
        self::assertSame(['termijn'], $marked, 'only the kept item that is active is checked for a statutory term');
        self::assertSame('alice', $acts[0]->actor);
    }

    public function testTheResultNamesCreatedAndKeptItemsAndSerialisesEveryRow(): void
    {
        $rows   = $this->rows();
        $result = (new CasePlanEnsureArming())->settle($this->ensureRun(created: ['intake', 'besluit'], kept: ['termijn', 'archief']), $rows);

        self::assertSame(['intake', 'besluit'], $result['created']);
        self::assertSame(['termijn', 'archief'], $result['existing']);
        self::assertCount(4, $result['items']);
        self::assertSame(array_map(static fn (CaseItem $row): array => $row->jsonSerialize(), $rows), $result['items']);
    }

    public function testWithoutAnActorTheTimersAreArmedForTheEmptyActor(): void
    {
        $timers = $this->createMock(CasePlanItemTimers::class);
        $acts   = [];
        $timers->method('onEntered')->willReturnCallback(
            static function (CaseItem $item, FlowTimerAct $act) use (&$acts): int {
                $acts[] = $act;
                return 0;
            }
        );
        $timers->expects(self::never())->method('markIfStatutory');

        (new CasePlanEnsureArming($timers))->settle($this->ensureRun(created: ['intake', 'termijn'], kept: [], actor: null), $this->rows());

        self::assertCount(2, $acts);
        self::assertSame('', $acts[0]->actor);
    }

    public function testNoActiveRowTouchesNoTimer(): void
    {
        $timers = $this->createMock(CasePlanItemTimers::class);
        $timers->expects(self::never())->method('onEntered');
        $timers->expects(self::never())->method('markIfStatutory');
        $rows = [CaseFixtures::row(id: 2, key: 'besluit', type: CaseItem::TYPE_HUMAN_TASK, state: CaseItem::STATE_AVAILABLE)];

        $result = (new CasePlanEnsureArming($timers))->settle($this->ensureRun(created: ['besluit'], kept: []), $rows);

        self::assertSame(['besluit'], $result['created']);
    }
}
