<?php

/**
 * ApprovalPositionFormGuard: a declaration without a form kind asks nothing, a refused configuration is dropped.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\SchemaConfigurationCheckInterface;
use OCA\OpenRegister\Service\Task\ApprovalPositionFormGuard;
use OCA\OpenRegister\Service\Task\TaskForm;
use OCA\OpenRegister\Service\Task\TaskFormReader;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * @covers \OCA\OpenRegister\Service\Task\ApprovalPositionFormGuard
 * @uses   \OCA\OpenRegister\Service\Task\ApprovalPositionForm
 * @uses   \OCA\OpenRegister\Service\Task\TaskForm
 * @uses   \OCA\OpenRegister\Service\Task\TaskFormFields
 * @uses   \OCA\OpenRegister\Db\Schema
 */
final class ApprovalPositionFormGuardHelpersTest extends TestCase {

	/**
	 * A guard over the given form reader and configuration check.
	 *
	 * @param TaskFormReader $forms The form reader
	 * @param object         $check The configuration check
	 *
	 * @return ApprovalPositionFormGuard
	 */
	private function guard(TaskFormReader $forms, object $check): ApprovalPositionFormGuard {
		return new ApprovalPositionFormGuard($forms, $this->createMock(IL10N::class), $check);
	}//end guard()

	/**
	 * A declaration that reads as no form has nothing to check.
	 *
	 * @return void
	 */
	public function testADeclarationWithoutAFormKindHasNoViolations(): void {
		$forms = $this->createMock(TaskFormReader::class);
		$forms->expects($this->once())->method('fromRecord')->willReturn(new TaskForm(kind: null));
		$forms->expects($this->never())->method('declaredFields');

		$violations = (new \ReflectionMethod(ApprovalPositionFormGuard::class, 'formViolations'))
			->invoke($this->guard($forms, $this->createMock(SchemaConfigurationCheckInterface::class)), ['fields' => ['title']], new Schema());

		$this->assertSame([], $violations);
	}//end testADeclarationWithoutAFormKindHasNoViolations()

	/**
	 * A configuration the check refuses leaves the body schema with none, keeping its slug and properties.
	 *
	 * @return void
	 */
	public function testARefusedConfigurationIsDropped(): void {
		$check = $this->createMock(SchemaConfigurationCheckInterface::class);
		$check->expects($this->once())->method('checked')->willThrowException(new RuntimeException('bad vocabulary'));

		$schema = (new \ReflectionMethod(ApprovalPositionFormGuard::class, 'bodySchema'))->invoke(
			$this->guard($this->createMock(TaskFormReader::class), $check),
			['slug' => ' zaak ', 'properties' => ['title' => ['type' => 'string']], 'configuration' => ['bogus' => 1]]
		);

		$this->assertSame('zaak', $schema->getSlug());
		$this->assertEmpty($schema->getConfiguration());
		$this->assertSame(['title' => ['type' => 'string']], $schema->getProperties());
	}//end testARefusedConfigurationIsDropped()
}//end class
