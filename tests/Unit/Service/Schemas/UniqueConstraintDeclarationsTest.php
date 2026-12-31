<?php

/**
 * Unit test for UniqueConstraintDeclarations.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Schemas
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/runtime-schema-api/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

namespace OCA\OpenRegister\Tests\Unit\Service\Schemas;

use OCA\OpenRegister\Service\Schemas\UniqueConstraintDeclarations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Schemas\UniqueConstraintDeclarations::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\UniqueConstraintEvaluator::class)]
class UniqueConstraintDeclarationsTest extends TestCase {

	/**
	 * The reader under test.
	 *
	 * @var UniqueConstraintDeclarations
	 */
	private UniqueConstraintDeclarations $declarations;

	protected function setUp(): void {
		$this->declarations = new UniqueConstraintDeclarations();
	}

	public function testLegacyReadsOneUnnamedRefusal(): void {
		self::assertSame(
			expected: [['name' => 'a+b', 'properties' => ['a', 'b'], 'action' => 'refuse']],
			actual: $this->declarations->legacy(value: ['a', ' b ', '', 5])
		);
		self::assertSame(
			expected: [['name' => 'a', 'properties' => ['a'], 'action' => 'refuse']],
			actual: $this->declarations->legacy(value: 'a')
		);
		self::assertSame(expected: [], actual: $this->declarations->legacy(value: null));
		self::assertSame(expected: [], actual: $this->declarations->legacy(value: [' ', 3]));
	}

	public function testDeclaredIsEmptyForANonArray(): void {
		self::assertSame(expected: [], actual: $this->declarations->declared(declared: 'nope'));
		self::assertSame(expected: [], actual: $this->declarations->declared(declared: null));
	}

	public function testDeclaredNamesByOwnNameThenKeyThenProperties(): void {
		$declared = $this->declarations->declared(
			declared: [
				'byKey' => ['properties' => ['a']],
				['name' => ' own ', 'properties' => 'b'],
				['properties' => ['c', 'd'], 'action' => ' REPORT '],
			]
		);

		self::assertSame(expected: ['byKey', 'own', 'c+d'], actual: array_column($declared, 'name'));
		self::assertSame(expected: ['refuse', 'refuse', 'report'], actual: array_column($declared, 'action'));
		self::assertSame(expected: [['c', 'd']], actual: [$declared[2]['properties']]);
	}

	public function testMalformedEntriesAreDroppedNotGuessedAt(): void {
		$declared = $this->declarations->declared(
			declared: [
				'noProperties' => ['properties' => []],
				'notAnArray' => 'x',
				'unknownAction' => ['properties' => ['a'], 'action' => 'ignore'],
				'good' => ['properties' => ['a']],
			]
		);

		self::assertSame(expected: ['good'], actual: array_column($declared, 'name'));
	}

	public function testOneReturnsNullForAMalformedEntry(): void {
		self::assertNull(actual: $this->declarations->one(key: 'k', entry: ['properties' => []]));
		self::assertSame(
			expected: ['name' => 'k', 'properties' => ['a'], 'action' => 'report'],
			actual: $this->declarations->one(key: 'k', entry: ['properties' => ['a'], 'action' => 'report'])
		);
	}
}
