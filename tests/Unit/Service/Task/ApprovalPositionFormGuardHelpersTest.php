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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Task\ApprovalPositionFormGuard::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\ApprovalPositionForm::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskForm::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskFormFields::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\ApprovalChainDeclarations::class)]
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

	/**
	 * A position that is no object or declares no form is skipped; every reason of a refused
	 * form carries where the position is, counting positions from one.
	 *
	 * @return void
	 */
	public function testOnlyPositionsWithAFormAreJudgedAndEachReasonNamesThePosition(): void {
		$forms = $this->createMock(TaskFormReader::class);
		$forms->expects($this->once())->method('fromRecord')->willThrowException(new \UnexpectedValueException('no such kind'));
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $args): string => vsprintf($text, $args));
		$check = $this->createMock(SchemaConfigurationCheckInterface::class);
		$check->method('checked')->willReturnArgument(0);

		$guard = new ApprovalPositionFormGuard($forms, $l10n, $check);
		$chains = [
			'budget' => [
				'approvers' => [
					'not-an-object',
					['role' => 'clerk'],
					['role' => ' manager ', 'form' => ['kind' => 'bogus']],
				],
			],
			'skipped' => 'not-a-chain',
		];

		$this->assertSame(
			['Approval chain "budget", position 3 (manager): no such kind'],
			$guard->violations(data: ['slug' => 'zaak', 'configuration' => ['x-openregister-approval-chains' => $chains]])
		);
	}//end testOnlyPositionsWithAFormAreJudgedAndEachReasonNamesThePosition()
}//end class
