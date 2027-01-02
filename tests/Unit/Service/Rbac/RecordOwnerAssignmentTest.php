<?php

/**
 * The owner-assignment port hands the ownership service the right record and handover.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\OwnerHandoff;
use OCA\OpenRegister\Kernel\Contracts\Core\OwnerTarget;
use OCA\OpenRegister\Service\Rbac\ObjectOwnershipServiceInterface;
use OCA\OpenRegister\Service\Rbac\OwnedRecord;
use OCA\OpenRegister\Service\Rbac\OwnershipHandover;
use OCA\OpenRegister\Service\Rbac\RecordOwnerAssignment;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class RecordOwnerAssignmentTest extends TestCase {

	/**
	 * The ownership service.
	 *
	 * @var ObjectOwnershipServiceInterface&MockObject
	 */
	private ObjectOwnershipServiceInterface&MockObject $ownership;

	/**
	 * The object to assign, owned by alice.
	 *
	 * @var OwnerTarget
	 */
	private OwnerTarget $target;

	protected function setUp(): void {
		$this->ownership = $this->createMock(ObjectOwnershipServiceInterface::class);

		$object = new ObjectEntity();
		$object->setOwner('alice');
		$this->target = new OwnerTarget(new RegisterSchema(new Register(), new Schema()), $object);
	}

	private function assignment(): RecordOwnerAssignment {
		return new RecordOwnerAssignment($this->ownership);
	}

	public function testTheUserMayAssignWhenTheOwnershipServiceSaysSo(): void {
		$this->ownership->expects($this->once())->method('mayAssign')
			->with($this->callback(fn (OwnedRecord $record): bool => $record->object === $this->target->object
				&& $record->register === $this->target->scope->register
				&& $record->schema === $this->target->scope->schema
				&& $record->previousOwner === 'alice'))
			->willReturn(true);

		$this->assertTrue($this->assignment()->mayAssignOwner($this->target));
	}

	public function testTheUserMayNotAssignWhenTheOwnershipServiceRefuses(): void {
		$this->ownership->method('mayAssign')->willReturn(false);

		$this->assertFalse($this->assignment()->mayAssignOwner($this->target));
	}

	public function testAnAssignmentMovesOnlyTheObjectAndTellsTheCaller(): void {
		$this->ownership->expects($this->once())->method('assign')
			->with(
				$this->callback(fn (OwnedRecord $record): bool => $record->object === $this->target->object && $record->previousOwner === 'alice'),
				$this->callback(fn (OwnershipHandover $handover): bool => $handover->newOwner === 'bob'
					&& $handover->cascade === false
					&& $handover->quietForCaller === false)
			)
			->willReturn(['changed' => true]);

		$this->assertTrue($this->assignment()->assignOwner($this->target, OwnerHandoff::toOwner('bob')));
	}

	public function testAQuietHandoffKeepsTheCallerQuiet(): void {
		$this->ownership->expects($this->once())->method('assign')
			->with(
				$this->anything(),
				$this->callback(fn (OwnershipHandover $handover): bool => $handover->newOwner === 'carol' && $handover->quietForCaller === true)
			)
			->willReturn(['changed' => true]);

		$this->assertTrue($this->assignment()->assignOwner($this->target, OwnerHandoff::quietlyTo('carol')));
	}

	public function testAnUnchangedOwnerIsReportedAsNotChanged(): void {
		$this->ownership->method('assign')->willReturn(['changed' => false]);

		$this->assertFalse($this->assignment()->assignOwner($this->target, OwnerHandoff::toOwner('alice')));
	}

	public function testAnOutcomeWithoutAChangedKeyIsNotAChange(): void {
		$this->ownership->method('assign')->willReturn([]);

		$this->assertFalse($this->assignment()->assignOwner($this->target, OwnerHandoff::toOwner('bob')));
	}
}
