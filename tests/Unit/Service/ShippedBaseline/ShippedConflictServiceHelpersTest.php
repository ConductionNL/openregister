<?php

/**
 * ShippedConflictService helpers: a schema without slug has no record, malformed conflicts and missing paths.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ShippedBaseline;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\ShippedBaseline\ShippedConflictService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\ShippedBaseline\ShippedConflictService::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class ShippedConflictServiceHelpersTest extends TestCase {

	/**
	 * Invoke a private method.
	 *
	 * @param string $method The method
	 * @param array  $args   The arguments
	 *
	 * @return mixed
	 */
	private function call(string $method, array $args): mixed {
		$service = (new \ReflectionClass(ShippedConflictService::class))->newInstanceWithoutConstructor();
		return (new \ReflectionMethod(ShippedConflictService::class, $method))->invokeArgs($service, $args);
	}//end call()

	/**
	 * A schema without a slug has no conflict record to read.
	 *
	 * @return void
	 */
	public function testASchemaWithoutSlugHasNoRecord(): void {
		$this->assertNull($this->call('recordOf', [new Schema()]));
	}//end testASchemaWithoutSlugHasNoRecord()

	/**
	 * Conflicts stored as anything but a list read as none.
	 *
	 * @return void
	 */
	public function testMalformedConflictsReadAsNone(): void {
		$this->assertSame([], $this->call('conflictsIn', [['definition' => ['conflicts' => 'oops']]]));
	}//end testMalformedConflictsReadAsNone()

	/**
	 * A path that leaves the tree reads as null; one that stays in it reads the value.
	 *
	 * @return void
	 */
	public function testValueAtFollowsThePath(): void {
		$tree = ['properties' => ['title' => ['type' => 'string']]];

		$this->assertNull($this->call('valueAt', [$tree, ['properties', 'missing', 'type']]));
		$this->assertSame('string', $this->call('valueAt', [$tree, ['properties', 'title', 'type']]));
	}//end testValueAtFollowsThePath()
}//end class
