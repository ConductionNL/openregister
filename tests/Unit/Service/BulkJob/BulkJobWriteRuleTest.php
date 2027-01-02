<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\BulkJob;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\BulkJob\BulkJobRefusal;
use OCA\OpenRegister\Service\BulkJob\BulkJobWriteRule;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionCheckInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A member the actor may not update is refused with the rule that refused it.
 *
 * @spec openspec/specs/bulk-action-jobs/spec.md
 */
#[CoversClass(BulkJobWriteRule::class)]
final class BulkJobWriteRuleTest extends TestCase {

	private static function object(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setSchema('12');
		$object->setOwner('ann');

		return $object;
	}//end object()

	private function rule(bool $allowed, bool $schemaFound = true, ?array &$asked = null): BulkJobWriteRule {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		if ($schemaFound === true) {
			$schema = new Schema();
			$schema->setTitle('Cases');
			$schemas->method('find')->willReturn($schema);
		} else {
			$schemas->method('find')->willThrowException(new DoesNotExistException('gone'));
		}

		$permissions = $this->createMock(PermissionCheckInterface::class);
		$permissions->method('hasPermission')->willReturnCallback(
			static function (PermissionAsk $ask) use ($allowed, &$asked): bool {
				$asked = $ask;
				return $allowed;
			}
		);

		return new BulkJobWriteRule($schemas, $permissions);
	}//end rule()

	public function testAnAllowedWriteIsNotRefused(): void {
		$asked = null;

		$this->assertNull($this->rule(allowed: true, asked: $asked)->refusalFor(self::object(), 'bob'));
		$this->assertInstanceOf(PermissionAsk::class, $asked, 'The permission check is asked.');
	}//end testAnAllowedWriteIsNotRefused()

	public function testADeniedWriteNamesTheSchemaAndTheActor(): void {
		$refusal = $this->rule(allowed: false)->refusalFor(self::object(), 'bob');

		$this->assertInstanceOf(BulkJobRefusal::class, $refusal);
		$this->assertSame("the update rule on schema 'Cases' does not include bob", $refusal->getReason());
	}//end testADeniedWriteNamesTheSchemaAndTheActor()

	public function testAnUnresolvableSchemaIsRefusedWithoutAskingThePermission(): void {
		$asked   = null;
		$refusal = $this->rule(allowed: true, schemaFound: false, asked: $asked)->refusalFor(self::object(), 'bob');

		$this->assertSame('the schema of this object could not be resolved, so no write rule could be read', $refusal->getReason());
		$this->assertNull($asked);
	}//end testAnUnresolvableSchemaIsRefusedWithoutAskingThePermission()
}//end class
