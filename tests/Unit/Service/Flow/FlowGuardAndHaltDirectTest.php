<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for flow methods no test called before: FlowRunGuard::elapsed
 * and ::beat (a beat is recorded at most once per interval, a beat that
 * cannot be written is a warning, never a failed run), HaltRequest::trimmed
 * and ::prefix, and FlowAdvanceBudget::none.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTime;
use OCA\OpenRegister\Db\FlowRunMapperInterface;
use OCA\OpenRegister\Service\Flow\FlowAdvanceBudget;
use OCA\OpenRegister\Service\Flow\FlowRunGuard;
use OCA\OpenRegister\Service\Flow\FlowRunGuardClock;
use OCA\OpenRegister\Service\Flow\Oversight\HaltRequest;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

class FlowGuardAndHaltDirectTest extends TestCase
{
    public function testElapsedCountsFromTheStartOfTheRun(): void
    {
        $guard = new FlowRunGuard(
            $this->createMock(FlowRunMapperInterface::class),
            $this->createMock(LoggerInterface::class),
            new FlowRunGuardClock(runUuid: 'r', startedAt: (FlowRunGuardClock::now() - 90.0), budget: 0)
        );

        self::assertGreaterThanOrEqual(90.0, $guard->elapsed());
        self::assertLessThan(120.0, $guard->elapsed());
    }

    public function testABeatIsRecordedOncePerInterval(): void
    {
        $mapper = $this->createMock(FlowRunMapperInterface::class);
        $mapper->expects(self::once())->method('touch')->with('run-1', self::isInstanceOf(DateTime::class))->willReturn(true);

        $guard = new FlowRunGuard(
            $mapper,
            $this->createMock(LoggerInterface::class),
            new FlowRunGuardClock(runUuid: 'run-1', startedAt: FlowRunGuardClock::now(), budget: 0, minInterval: 3600)
        );

        $guard->beat();
        $guard->beat();
        $guard->beat();
    }

    public function testWithoutAnIntervalEveryBeatIsRecorded(): void
    {
        $mapper = $this->createMock(FlowRunMapperInterface::class);
        $mapper->expects(self::exactly(2))->method('touch')->willReturn(true);

        $guard = new FlowRunGuard(
            $mapper,
            $this->createMock(LoggerInterface::class),
            new FlowRunGuardClock(runUuid: 'run-1', startedAt: FlowRunGuardClock::now(), budget: 0, minInterval: 0)
        );

        $guard->beat();
        $guard->beat();
    }

    public function testABeatThatCannotBeWrittenIsAWarning(): void
    {
        $mapper = $this->createMock(FlowRunMapperInterface::class);
        $mapper->method('touch')->willThrowException(new RuntimeException('locked'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning')->with(
            '[FlowRunGuard] Could not record a beat: locked',
            self::callback(static fn (array $context): bool => $context['run'] === 'run-2')
        );

        (new FlowRunGuard($mapper, $logger, new FlowRunGuardClock(runUuid: 'run-2', startedAt: FlowRunGuardClock::now(), budget: 0)))->beat();
    }

    public function testAHaltRequestTrimsEveryField(): void
    {
        $request = (new HaltRequest(organisation: ' org-1 ', app: " dossiq\n", reason: '  storing  ', nodeTypePrefix: ' dossiq.mail. '))->trimmed();

        self::assertSame('org-1', $request->organisation);
        self::assertSame('dossiq', $request->app);
        self::assertSame('storing', $request->reason);
        self::assertSame('dossiq.mail.', $request->nodeTypePrefix);
    }

    public function testTheHaltPrefixIsTheAppUnlessOneIsGiven(): void
    {
        self::assertSame('dossiq.', (new HaltRequest(organisation: 'o', app: 'dossiq', reason: 'r'))->prefix());
        self::assertSame('dossiq.mail.', (new HaltRequest(organisation: 'o', app: 'dossiq', reason: 'r', nodeTypePrefix: 'dossiq.mail.'))->prefix());
        self::assertSame('dossiq.', (new HaltRequest(organisation: 'o', app: 'dossiq', reason: 'r', nodeTypePrefix: '  '))->trimmed()->prefix());
    }

    public function testNoBudgetParksTheRun(): void
    {
        $none = FlowAdvanceBudget::none();

        self::assertSame(0, $none->transitions());
        self::assertFalse($none->advancesInRequest());
        self::assertFalse($none->isUnlimited());
        self::assertSame(0, $none->toStored());
    }
}
