<?php

/**
 * Unit tests for ReportReadGuard: a figure is only computed over a schema and fields the user may read.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\PropertyReadRulesInterface;
use OCA\OpenRegister\Kernel\Contracts\SchemaPermissionCheckInterface;
use OCA\OpenRegister\Search\Service\Reporting\ReportReadGuard;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportRowFields::class)]
#[CoversClass(\OCA\OpenRegister\Search\Service\Reporting\ReportReadGuard::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Exception\NotAuthorizedException::class)]
final class ReportReadGuardTest extends TestCase {

	/**
	 * A guard whose property rules allow only the listed properties.
	 *
	 * @param SchemaPermissionCheckInterface $permissions The schema check.
	 * @param array<int, string>             $readable    The properties the user may read.
	 *
	 * @return ReportReadGuard The guard.
	 */
	private function guard(SchemaPermissionCheckInterface $permissions, array $readable): ReportReadGuard {
		$rules = $this->createMock(PropertyReadRulesInterface::class);
		$rules->method('couldReadProperty')->willReturnCallback(static fn (Schema $schema, string $property): bool => in_array($property, $readable, true));
		return new ReportReadGuard($permissions, $rules);
	}//end guard()

	/**
	 * A readable schema and readable fields pass, and the schema is checked for read.
	 *
	 * @return void
	 */
	public function testReadableSchemaAndFieldsPass(): void {
		$schema      = new Schema();
		$permissions = $this->createMock(SchemaPermissionCheckInterface::class);
		$permissions->expects($this->once())->method('checkPermission')->with($schema, 'read');

		$this->guard($permissions, ['amount', 'status'])->assertReadable($schema, ['amount', 'status']);
	}//end testReadableSchemaAndFieldsPass()

	/**
	 * A field the user may not read refuses the figure and names the field.
	 *
	 * @return void
	 */
	public function testAnUnreadableFieldRefusesTheFigure(): void {
		$this->expectException(NotAuthorizedException::class);
		$this->expectExceptionMessage('This figure reads salary, which you may not read, so it cannot be computed for you.');

		$this->guard($this->createMock(SchemaPermissionCheckInterface::class), ['amount'])->assertReadable(new Schema(), ['amount', 'salary']);
	}//end testAnUnreadableFieldRefusesTheFigure()

	/**
	 * A metadata column is readable without a property rule.
	 *
	 * @return void
	 */
	public function testMetadataColumnsNeedNoPropertyRule(): void {
		$this->guard($this->createMock(SchemaPermissionCheckInterface::class), [])->assertReadable(new Schema(), ['@self.created']);
		$this->addToAssertionCount(1);
	}//end testMetadataColumnsNeedNoPropertyRule()

	/**
	 * A refused schema read is passed on as it was thrown.
	 *
	 * @return void
	 */
	public function testARefusedSchemaIsPassedOn(): void {
		$refusal     = new NotAuthorizedException(message: 'no read on this schema');
		$permissions = $this->createMock(SchemaPermissionCheckInterface::class);
		$permissions->method('checkPermission')->willThrowException($refusal);

		try {
			$this->guard($permissions, ['amount'])->assertReadable(new Schema(), ['amount']);
			$this->fail('The schema refusal was not passed on.');
		} catch (NotAuthorizedException $e) {
			$this->assertSame($refusal, $e);
		}
	}//end testARefusedSchemaIsPassedOn()

	/**
	 * Any other failure of the schema check fails closed, as a refusal with the same message.
	 *
	 * @return void
	 */
	public function testAFailingSchemaCheckFailsClosed(): void {
		$permissions = $this->createMock(SchemaPermissionCheckInterface::class);
		$permissions->method('checkPermission')->willThrowException(new RuntimeException('lookup failed'));

		$this->expectException(NotAuthorizedException::class);
		$this->expectExceptionMessage('lookup failed');

		$this->guard($permissions, ['amount'])->assertReadable(new Schema(), ['amount']);
	}//end testAFailingSchemaCheckFailsClosed()
}//end class
