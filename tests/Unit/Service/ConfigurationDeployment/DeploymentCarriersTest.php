<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for the Service/ConfigurationDeployment carriers no test
 * named: a draft change keeps its address, value and removal flag, a stage
 * run starts without a live snapshot, a deployment run starts with nothing
 * to undo, and a deployment plan writes the row the history records.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ConfigurationDeployment;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTime;
use OCA\OpenRegister\Db\ConfigurationDeployment;
use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationAddress;
use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationDraftChange;
use OCA\OpenRegister\Service\ConfigurationDeployment\DeploymentOrigin;
use OCA\OpenRegister\Service\ConfigurationDeployment\DeploymentPlan;
use OCA\OpenRegister\Service\ConfigurationDeployment\DeploymentRun;
use OCA\OpenRegister\Service\ConfigurationDeployment\DraftStageRun;
use PHPUnit\Framework\TestCase;

class DeploymentCarriersTest extends TestCase
{
    private function address(): ConfigurationAddress
    {
        return new ConfigurationAddress('register', 'r-1', 'retention.days');
    }

    public function testADraftChangeKeepsItsAddressValueAndRemovalFlag(): void
    {
        $address = $this->address();
        $change  = new ConfigurationDraftChange($address, 30, false);
        self::assertSame($address, $change->address);
        self::assertSame(30, $change->value);
        self::assertFalse($change->removes);

        $removal = new ConfigurationDraftChange($address, null, true);
        self::assertNull($removal->value);
        self::assertTrue($removal->removes);
    }

    public function testAStageRunStartsWithoutALiveSnapshot(): void
    {
        $change = new ConfigurationDraftChange($this->address(), 30, false);
        $run    = new DraftStageRun('set-1', $change);
        self::assertSame('set-1', $run->setUuid);
        self::assertSame($change, $run->change);
        self::assertNull($run->live);
    }

    public function testADeploymentRunStartsWithNothingToUndo(): void
    {
        $run = new DeploymentRun('dep-1', 'admin');
        self::assertSame('dep-1', $run->uuid);
        self::assertSame('admin', $run->actor);
        self::assertSame([], $run->undo);
        self::assertNull((new DeploymentRun('dep-2', null))->actor);

        $run->undo[] = ['key' => 'retention.days'];
        self::assertCount(1, $run->undo);
    }

    public function testADeployedSetWritesAnAppliedRowWithItsAuthorAndApprover(): void
    {
        $changes = [['key' => 'retention.days', 'value' => 30]];
        $plan    = new DeploymentPlan($changes, 'Retention', new DeploymentOrigin('set-1', 'anna', 'bram', null));
        $before  = new DateTime();
        $row     = $plan->row('dep-1', 'carla');

        self::assertSame(
            ['uuid', 'name', 'setUuid', 'author', 'approver', 'deployedBy', 'deployedAt', 'restoresUuid', 'changes', 'state'],
            array_keys($row)
        );
        self::assertSame('dep-1', $row['uuid']);
        self::assertSame('Retention', $row['name']);
        self::assertSame('set-1', $row['setUuid']);
        self::assertSame('anna', $row['author']);
        self::assertSame('bram', $row['approver']);
        self::assertSame('carla', $row['deployedBy']);
        self::assertInstanceOf(DateTime::class, $row['deployedAt']);
        self::assertGreaterThanOrEqual($before->getTimestamp(), $row['deployedAt']->getTimestamp());
        self::assertNull($row['restoresUuid']);
        self::assertSame($changes, $row['changes']);
        self::assertSame(ConfigurationDeployment::STATE_APPLIED, $row['state']);
    }

    public function testARollbackWritesARolledBackRowThatNamesWhatItRestores(): void
    {
        $plan = new DeploymentPlan([], 'Rollback', DeploymentOrigin::rollbackOf('dep-1', 'anna'));
        $row  = $plan->row('dep-2', null);

        self::assertNull($row['setUuid']);
        self::assertSame('anna', $row['author']);
        self::assertNull($row['approver']);
        self::assertNull($row['deployedBy']);
        self::assertSame('dep-1', $row['restoresUuid']);
        self::assertSame([], $row['changes']);
        self::assertSame(ConfigurationDeployment::STATE_ROLLED_BACK, $row['state']);
    }
}
