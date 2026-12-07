<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for oversight methods no test called before:
 * OrganisationHaltCheck::veto (no halt lets the step run; a halt for the
 * run's organisation refuses with its app, time, actor and reason; a halt for
 * another organisation lets it run; a run whose organisation cannot be found
 * is refused), both checks' ids, and RunSignal::actor.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Oversight;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunMapperInterface;
use OCA\OpenRegister\Service\Flow\FlowRunContext;
use OCA\OpenRegister\Service\Flow\Oversight\KillSwitchCheck;
use OCA\OpenRegister\Service\Flow\Oversight\OrganisationHaltCheck;
use OCA\OpenRegister\Service\Flow\Oversight\OrganisationHaltService;
use OCA\OpenRegister\Service\Flow\RunSignal;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;

class OversightChecksDirectTest extends TestCase
{
    private const HALT = [
        'organisation' => 'org-a',
        'app'          => 'dossiq',
        'engagedAt'    => '2026-12-06T06:00:00+00:00',
        'engagedBy'    => 'ines',
        'reason'       => 'storing bij de koppeling',
    ];

    /**
     * A check over the given halts and runs keyed by uuid (null: not found).
     *
     * @param array<int, array<string, string>> $halts The halts matching any node type.
     * @param array<string, ?string>            $runs  Run uuid to its organisation.
     *
     * @return OrganisationHaltCheck The check.
     */
    private function check(array $halts, array $runs = []): OrganisationHaltCheck
    {
        $service = $this->createMock(OrganisationHaltService::class);
        $service->method('haltsMatching')->willReturn($halts);

        $mapper = $this->createMock(FlowRunMapperInterface::class);
        $mapper->method('findByUuid')->willReturnCallback(
            static function (string $uuid) use ($runs): FlowRun {
                if (array_key_exists($uuid, $runs) === false) {
                    throw new DoesNotExistException('no run');
                }

                $run = new FlowRun();
                $run->setOrganisation($runs[$uuid]);
                return $run;
            }
        );

        return new OrganisationHaltCheck($service, $mapper);
    }

    public function testNoHaltLetsTheStepRunWithoutLookingUpTheRun(): void
    {
        $service = $this->createMock(OrganisationHaltService::class);
        $service->expects(self::once())->method('haltsMatching')->with('dossiq.mail.send')->willReturn([]);
        $mapper = $this->createMock(FlowRunMapperInterface::class);
        $mapper->expects(self::never())->method('findByUuid');

        self::assertNull((new OrganisationHaltCheck($service, $mapper))->veto(['nodeType' => 'dossiq.mail.send', 'runUuid' => 'r-1']));
    }

    public function testAHaltForTheRunsOrganisationRefusesTheStep(): void
    {
        $other = ['organisation' => 'org-b'] + self::HALT;

        self::assertSame(
            'dossiq is halted for this organisation since 2026-12-06T06:00:00+00:00 by ines: storing bij de koppeling',
            $this->check([$other, self::HALT], ['r-1' => ' org-a '])->veto(['nodeType' => 'dossiq.x', 'runUuid' => ' r-1 '])
        );
    }

    public function testTheAttributionRunWinsOverTheRunUuid(): void
    {
        $check = $this->check([self::HALT], ['attributed' => 'org-a', 'r-1' => 'org-b']);

        self::assertNotNull($check->veto([FlowRunContext::CONTEXT_RUN => 'attributed', 'runUuid' => 'r-1']));
    }

    public function testAHaltForAnotherOrganisationLetsTheStepRun(): void
    {
        self::assertNull($this->check([self::HALT], ['r-1' => 'org-b'])->veto(['runUuid' => 'r-1']));
    }

    public function testAHaltIsARefusalWhenTheRunsOrganisationIsUnknown(): void
    {
        $refusal = 'A halt covers this step and the run\'s organisation could not be established, so the step was refused.';
        $check   = $this->check([self::HALT], ['no-org' => null, 'blank-org' => '  ']);

        self::assertSame($refusal, $check->veto([]));
        self::assertSame($refusal, $check->veto(['runUuid' => '  ']));
        self::assertSame($refusal, $check->veto(['runUuid' => 'missing']));
        self::assertSame($refusal, $check->veto(['runUuid' => 'no-org']));
        self::assertSame($refusal, $check->veto(['runUuid' => 'blank-org']));
    }

    public function testABlankRunIsNotLookedUp(): void
    {
        $service = $this->createMock(OrganisationHaltService::class);
        $service->method('haltsMatching')->willReturn([self::HALT]);
        $mapper = $this->createMock(FlowRunMapperInterface::class);
        $mapper->expects(self::never())->method('findByUuid');

        self::assertNotNull((new OrganisationHaltCheck($service, $mapper))->veto(['runUuid' => ' ']));
    }

    public function testEachCheckHasItsOwnId(): void
    {
        self::assertSame('openregister.organisation-halt', $this->check([])->getId());
        self::assertSame('openregister.kill-switch', (new KillSwitchCheck($this->createMock(IAppConfig::class)))->getId());
    }

    public function testTheSignalActorIsTrimmedAndBlankIsNone(): void
    {
        self::assertSame('ines', (new RunSignal(payload: [], actorUid: ' ines '))->actor());
        self::assertNull((new RunSignal(payload: [], actorUid: '   '))->actor());
        self::assertNull((new RunSignal(payload: [], actorUid: null))->actor());
    }
}
