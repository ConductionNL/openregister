<?php

/**
 * Unit test for ObjectFindTarget.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Contract
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

namespace OCA\OpenRegister\Tests\Unit\Contract;

use OCA\OpenRegister\Contract\ObjectFindOptions;
use OCA\OpenRegister\Contract\ObjectFindTarget;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 */
#[CoversClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
class ObjectFindTargetTest extends TestCase {

	public function testWithoutRegisterAndSchemaTheTargetIsEmpty(): void {
		$target = ObjectFindTarget::fromFindOptions(options: new ObjectFindOptions());

		$this->assertNull(actual: $target->register);
		$this->assertNull(actual: $target->schema);
	}

	public function testIdsAndSlugsPassThrough(): void {
		$target = ObjectFindTarget::fromFindOptions(options: new ObjectFindOptions(register: 'people', schema: 7));

		$this->assertSame(expected: 'people', actual: $target->register);
		$this->assertSame(expected: 7, actual: $target->schema);
	}

	public function testRegisterAndSchemaEntitiesAreKept(): void {
		$register = new Register();
		$schema   = new Schema();

		$target = ObjectFindTarget::fromFindOptions(options: new ObjectFindOptions(register: $register, schema: $schema));

		$this->assertSame(expected: $register, actual: $target->register);
		$this->assertSame(expected: $schema, actual: $target->schema);
	}
}//end class
