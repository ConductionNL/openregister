<?php

/**
 * A version diff withholds from its reader what the object withholds.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/content-versioning/spec.md#requirement-the-system-must-support-version-comparison-with-visual-diffs
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\PropertyAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectNameCacheInterface;
use OCA\OpenRegister\Service\Object\DraftAccess;
use OCA\OpenRegister\Service\Object\VersionComparison;
use OCA\OpenRegister\Service\Object\VersionPair;
use OCA\OpenRegister\Service\Object\VersionReadFilter;
use OCA\OpenRegister\Service\Object\VersionSides;
use OCA\OpenRegister\Service\Rbac\ExplicitRevealInterface;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Object\VersionReadFilter
 * @covers \OCA\OpenRegister\Service\Object\VersionComparison
 * @uses   \OCA\OpenRegister\Service\Object\VersionDiff
 * @uses   \OCA\OpenRegister\Service\Object\VersionPair
 * @uses   \OCA\OpenRegister\Service\Rbac\ExplicitRevealRules
 * @uses   \OCA\OpenRegister\Service\Rbac\ExplicitRevealChangeMask
 */
class VersionReadFilterTest extends TestCase {

	/**
	 * The probes the property rules were asked about.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $probes = [];

	/**
	 * A permit: `notes` has a read rule the reader fails, `pin` is writeOnly, `bsn` is explicit-reveal.
	 *
	 * @return DraftAccess The access.
	 */
	private static function access(): DraftAccess {
		$schema = new Schema();
		$schema->setProperties(
			[
				'title' => ['type' => 'string'],
				'notes' => ['type' => 'string', 'authorization' => ['read' => [['group' => 'reviewers']]]],
				'pin'   => ['type' => 'string', 'writeOnly' => true],
				'bsn'   => ['type' => 'string', 'authorization' => [ExplicitRevealInterface::KEY => ExplicitRevealInterface::EXPLICIT]],
			]
		);
		$object = new ObjectEntity();
		$object->setObject(['title' => 'Now', 'bsn' => '123456789']);

		return new DraftAccess(object: $object, schema: $schema, caller: 'reader');
	}//end access()

	/**
	 * The filter, with property rules that hide `notes` and strip `pin`.
	 *
	 * @return VersionReadFilter The filter.
	 */
	private function filter(): VersionReadFilter {
		$properties = $this->createMock(originalClassName: PropertyAccessInterface::class);
		$properties->method('filterReadableProperties')->willReturnCallback(
			function (Schema $schema, array $object): array {
				$this->probes[] = $object;
				unset($object['notes']);

				return $object;
			}
		);
		$properties->method('stripWriteOnlyProperties')->willReturnCallback(
			static function (Schema $schema, array $object): array {
				unset($object['pin']);

				return $object;
			}
		);

		return new VersionReadFilter(properties: $properties, names: $this->createMock(originalClassName: ObjectNameCacheInterface::class));
	}//end filter()

	/**
	 * The comparison over two versions, through the filter.
	 *
	 * @return VersionComparison The comparison.
	 */
	private function comparison(): VersionComparison {
		$versions = [
			'1.0.0' => ['title' => 'Before', 'notes' => 'old note', 'pin' => '1111', 'bsn' => '111222333'],
			'main'  => ['title' => 'Now', 'notes' => 'new note', 'pin' => '2222', 'bsn' => '123456789'],
		];
		$sides    = $this->createMock(originalClassName: VersionSides::class);
		$sides->method('dataAt')->willReturnCallback(static fn (DraftAccess $access, string $name): ?array => ($versions[$name] ?? null));

		return new VersionComparison(sides: $sides, filter: $this->filter());
	}//end comparison()

	/**
	 * A property the reader may not read, and a writeOnly one, are on neither side of the diff.
	 *
	 * @return void
	 */
	public function testAHiddenAndAWriteOnlyPropertyAreLeftOutOfTheDiff(): void {
		$pair = new VersionPair(from: '1.0.0', to: 'main');

		$diffs = [
			$this->comparison()->changes(access: self::access(), pair: $pair),
			$this->comparison()->allFields(access: self::access(), pair: $pair),
		];
		foreach ($diffs as $diff) {
			$this->assertArrayNotHasKey(key: 'notes', array: $diff);
			$this->assertArrayNotHasKey(key: 'pin', array: $diff);
			$this->assertSame(expected: ['old' => 'Before', 'new' => 'Now'], actual: $diff['title']);
		}
	}//end testAHiddenAndAWriteOnlyPropertyAreLeftOutOfTheDiff()

	/**
	 * An explicit-reveal value is masked on both sides, as on the object.
	 *
	 * @return void
	 */
	public function testAnExplicitRevealValueIsMaskedOnBothSides(): void {
		$diff = $this->comparison()->changes(access: self::access(), pair: new VersionPair(from: '1.0.0', to: 'main'));

		$this->assertSame(expected: ['old' => '*****2333', 'new' => '*****6789'], actual: $diff['bsn']);
		$this->assertStringNotContainsString(needle: '111222333', haystack: (string) json_encode(value: $diff));
	}//end testAnExplicitRevealValueIsMaskedOnBothSides()

	/**
	 * The rules are asked about every key either side holds, with the record's metadata as `@self`.
	 *
	 * @return void
	 */
	public function testTheProbeCarriesEveryKeyOfBothSidesAndTheMetadata(): void {
		$filter = $this->filter();
		[$old, $new] = $filter->sides(access: self::access(), old: ['notes' => 'a'], new: ['pin' => 'b', 'extra' => 'c']);

		$probe = $this->probes[0];
		$this->assertSame(expected: ['id', 'title', 'bsn', 'notes', 'pin', 'extra', '@self'], actual: array_keys(array: $probe));
		$this->assertIsArray(actual: $probe['@self']);
		$this->assertSame(expected: [], actual: $old);
		$this->assertSame(expected: ['extra' => 'c'], actual: $new);
	}//end testTheProbeCarriesEveryKeyOfBothSidesAndTheMetadata()
}//end class
