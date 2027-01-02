<?php

/**
 * Tests for the stripper that removes nested write-only values from a history change set.
 *
 * The old and new values of every property change are handed to the
 * property rules as two object bodies; what the rules strip from both sides
 * is dropped from the change set, what they strip from one side reads null
 * there, and metadata entries and non-pair values are left as they are.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Audit
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Audit;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\PropertyAccessInterface;
use OCA\OpenRegister\Service\Audit\HistoryWriteOnlyStripper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Audit\HistoryWriteOnlyStripper::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class HistoryWriteOnlyStripperTest extends TestCase {
	/**
	 * The property rules.
	 *
	 * @var PropertyAccessInterface&MockObject
	 */
	private PropertyAccessInterface&MockObject $properties;

	/**
	 * The stripper under test.
	 *
	 * @var HistoryWriteOnlyStripper
	 */
	private HistoryWriteOnlyStripper $stripper;

	protected function setUp(): void {
		$this->properties = $this->createMock(PropertyAccessInterface::class);
		$this->stripper   = new HistoryWriteOnlyStripper(properties: $this->properties);
	}

	public function testBothSidesGoThroughTheRulesAsObjectBodies(): void {
		$schema = new Schema();
		$seen   = [];
		$this->properties->method('stripWriteOnlyProperties')->willReturnCallback(
			function (Schema $schema, array $object) use (&$seen): array {
				$seen[] = $object;
				return $object;
			}
		);

		$changed = [
			'name'   => ['old' => 'a', 'new' => 'b'],
			'config' => ['old' => ['x' => 1], 'new' => ['x' => 2]],
		];

		$this->assertSame($changed, $this->stripper->strip(changed: $changed, schema: $schema));
		$this->assertSame(
			[
				['name' => 'a', 'config' => ['x' => 1]],
				['name' => 'b', 'config' => ['x' => 2]],
			],
			$seen
		);
	}

	public function testAChangeStrippedFromBothSidesIsDropped(): void {
		$this->properties->method('stripWriteOnlyProperties')->willReturnCallback(
			static function (Schema $schema, array $object): array {
				unset($object['secret']);
				return $object;
			}
		);

		$result = $this->stripper->strip(
			changed: [
				'secret' => ['old' => 's1', 'new' => 's2'],
				'title'  => ['old' => 't1', 'new' => 't2'],
			],
			schema: new Schema()
		);

		$this->assertSame(['title' => ['old' => 't1', 'new' => 't2']], $result);
	}

	public function testANestedWriteOnlyValueIsRemovedFromBothSides(): void {
		$this->properties->method('stripWriteOnlyProperties')->willReturnCallback(
			static function (Schema $schema, array $object): array {
				unset($object['config']['token']);
				return $object;
			}
		);

		$result = $this->stripper->strip(
			changed: ['config' => ['old' => ['token' => 'a', 'url' => 'u1'], 'new' => ['token' => 'b', 'url' => 'u2']]],
			schema: new Schema()
		);

		$this->assertSame(['config' => ['old' => ['url' => 'u1'], 'new' => ['url' => 'u2']]], $result);
	}

	public function testASideStrippedOnOneSideOnlyReadsNull(): void {
		$calls = 0;
		$this->properties->method('stripWriteOnlyProperties')->willReturnCallback(
			static function (Schema $schema, array $object) use (&$calls): array {
				$calls++;
				if ($calls === 2) {
					unset($object['code']);
				}

				return $object;
			}
		);

		$result = $this->stripper->strip(changed: ['code' => ['old' => 'c1', 'new' => 'c2']], schema: new Schema());

		$this->assertSame(['code' => ['old' => 'c1', 'new' => null]], $result);
	}

	public function testMetadataAndNonPairEntriesAreLeftAlone(): void {
		$this->properties->method('stripWriteOnlyProperties')->willReturnCallback(
			static fn (Schema $schema, array $object): array => []
		);

		$changed = [
			'@self'          => ['old' => ['name' => 'a'], 'new' => ['name' => 'b']],
			'cascadeContext' => ['triggerObject' => 'x'],
			'onlyOld'        => ['old' => 1],
			'scalar'         => 'value',
			'gone'           => ['old' => 1, 'new' => 2],
		];

		$result = $this->stripper->strip(changed: $changed, schema: new Schema());

		unset($changed['gone']);
		$this->assertSame($changed, $result);
	}

	public function testWithoutPropertyChangesTheRulesAreNotAsked(): void {
		$this->properties->expects($this->never())->method('stripWriteOnlyProperties');

		$changed = ['@self' => ['old' => [], 'new' => []], 'note' => 'text'];

		$this->assertSame($changed, $this->stripper->strip(changed: $changed, schema: new Schema()));
	}
}//end class
