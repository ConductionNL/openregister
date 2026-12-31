<?php

/**
 * ObjectWriteRunState hands run locks, master recomputes and empty-property claims to their owners.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use DateTime;
use OCA\OpenRegister\Db\EmptyPropertyClaim;
use OCA\OpenRegister\Service\Merge\MasterRecomputeInterface;
use OCA\OpenRegister\Service\Object\ObjectWriteRunState;
use OCA\OpenRegister\Service\Object\RunLockReleaseInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Each call reaches the right collaborator with the right arguments, and the claim round-trips.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
#[CoversClass(ObjectWriteRunState::class)]
final class ObjectWriteRunStateTest extends TestCase
{

    /**
     * The run-lock registry double.
     *
     * @var RunLockReleaseInterface&MockObject
     */
    private RunLockReleaseInterface&MockObject $runLocks;

    /**
     * The master recompute double.
     *
     * @var MasterRecomputeInterface&MockObject
     */
    private MasterRecomputeInterface&MockObject $masters;

    /**
     * The state under test.
     *
     * @var ObjectWriteRunState
     */
    private ObjectWriteRunState $state;

    /**
     * Set up the doubles and the state.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->runLocks = $this->createMock(RunLockReleaseInterface::class);
        $this->masters  = $this->createMock(MasterRecomputeInterface::class);
        $this->state    = new ObjectWriteRunState(runLocks: $this->runLocks, masters: $this->masters);
    }//end setUp()

    /**
     * The locks of one run are released by its uuid and the count comes back.
     *
     * @return void
     */
    public function testReleaseRunLocksReturnsTheReleasedCount(): void
    {
        $this->runLocks->expects($this->once())->method('releaseRunLocks')->with('run-1')->willReturn(3);

        $this->assertSame(3, $this->state->releaseRunLocks(runId: 'run-1'));
    }//end testReleaseRunLocksReturnsTheReleasedCount()

    /**
     * The sweep passes its clock and its batch ceiling on, and defaults the ceiling to 100.
     *
     * @return void
     */
    public function testSweepPassesTheClockAndTheCeiling(): void
    {
        $now   = new DateTime('2026-12-30 10:00:00');
        $calls = [];
        $this->runLocks->expects($this->exactly(2))
            ->method('sweepOrphaned')
            ->willReturnCallback(
                static function (DateTime $clock, int $limit) use (&$calls, $now): int {
                    $calls[] = [$clock === $now, $limit];
                    return count($calls);
                }
            );

        $this->assertSame(1, $this->state->sweepOrphanedRunLocks(now: $now));
        $this->assertSame(2, $this->state->sweepOrphanedRunLocks(now: $now, limit: 25));
        $this->assertSame([[true, 100], [true, 25]], $calls);
    }//end testSweepPassesTheClockAndTheCeiling()

    /**
     * A master is recomputed by its uuid.
     *
     * @return void
     */
    public function testRecomputeMasterNamesTheMaster(): void
    {
        $this->masters->expects($this->once())->method('recompute')->with('master-9');

        $this->state->recomputeMaster(objectUuid: 'master-9');
    }//end testRecomputeMasterNamesTheMaster()

    /**
     * A held claim is the property the object's release hands back, once.
     *
     * @return void
     */
    public function testAHeldClaimIsReleasedOnce(): void
    {
        $this->state->holdClaim(uuid: 'obj-claim-1', property: 'title');

        $this->state->releaseClaim(uuid: 'obj-claim-1');

        $this->assertNull(EmptyPropertyClaim::consume(uuid: 'obj-claim-1'));
    }//end testAHeldClaimIsReleasedOnce()

    /**
     * Releasing the claim of one object leaves another object's claim held.
     *
     * @return void
     */
    public function testReleasingOneClaimLeavesTheOther(): void
    {
        $this->state->holdClaim(uuid: 'obj-claim-2', property: 'name');
        $this->state->holdClaim(uuid: 'obj-claim-3', property: 'status');

        $this->state->releaseClaim(uuid: 'obj-claim-2');

        $this->assertSame('status', EmptyPropertyClaim::consume(uuid: 'obj-claim-3'));
    }//end testReleasingOneClaimLeavesTheOther()
}//end class
