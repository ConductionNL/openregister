<?php

/**
 * Two named versions of an object compared, relations named only when the reader may read them.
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
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Object\VersionComparison
 * @uses   \OCA\OpenRegister\Service\Object\VersionDiff
 * @uses   \OCA\OpenRegister\Service\Object\VersionPair
 * @uses   \OCA\OpenRegister\Service\Object\VersionReadFilter
 * @uses   \OCA\OpenRegister\Service\Rbac\ExplicitRevealRules
 */
class VersionComparisonTest extends TestCase {

	/**
	 * A melding whose `assignee` references a contact.
	 *
	 * @return DraftAccess The access.
	 */
	private static function access(): DraftAccess {
		$schema = new Schema();
		$schema->setProperties(
			[
				'title'    => ['type' => 'string'],
				'assignee' => ['type' => 'string', '$ref' => 'contact'],
				'tags'     => ['type' => 'array', 'items' => ['$ref' => 'tag']],
			]
		);

		return new DraftAccess(object: new ObjectEntity(), schema: $schema, caller: 'reader');
	}//end access()

	/**
	 * The comparison over the given versions; the reader may read contact-1 only.
	 *
	 * @param array<string, array<string, mixed>|null> $versions The object data by version name.
	 *
	 * @return VersionComparison The comparison.
	 */
	private function comparison(array $versions): VersionComparison {
		$sides = $this->createMock(originalClassName: VersionSides::class);
		$sides->method('dataAt')->willReturnCallback(static fn (DraftAccess $access, string $name): ?array => ($versions[$name] ?? null));
		$names = $this->createMock(originalClassName: ObjectNameCacheInterface::class);
		$names->method('getMultipleObjectNames')->willReturnCallback(
			static fn (array $identifiers): array => array_intersect_key(['contact-1' => 'Jan de Vries'], array_flip($identifiers))
		);

		$properties = $this->createMock(originalClassName: PropertyAccessInterface::class);
		$properties->method('filterReadableProperties')->willReturnArgument(argumentIndex: 1);
		$properties->method('stripWriteOnlyProperties')->willReturnArgument(argumentIndex: 1);

		return new VersionComparison(sides: $sides, filter: new VersionReadFilter(properties: $properties, names: $names));
	}//end comparison()

	/**
	 * Scenario "Diff for relation changes": both ids, and the display name the reader may see.
	 *
	 * @return void
	 */
	public function testARelationChangeIsNamedOnlyWhereTheReaderMayReadIt(): void {
		$diff = $this->comparison(versions: ['1.0.2' => ['assignee' => 'contact-1'], '1.0.5' => ['assignee' => 'contact-2']])
			->changes(access: self::access(), pair: new VersionPair(from: '1.0.2', to: '1.0.5'));

		$this->assertSame(
			expected: ['assignee' => ['old' => ['id' => 'contact-1', 'display' => 'Jan de Vries'], 'new' => ['id' => 'contact-2', 'display' => null]]],
			actual: $diff
		);
	}//end testARelationChangeIsNamedOnlyWhereTheReaderMayReadIt()

	/**
	 * A version the reader does not have makes the comparison null.
	 *
	 * @return void
	 */
	public function testAnUnknownVersionIsNull(): void {
		$comparison = $this->comparison(versions: ['main' => ['title' => 'a']]);

		$this->assertNull(actual: $comparison->changes(access: self::access(), pair: new VersionPair(from: 'main', to: 'nope')));
	}//end testAnUnknownVersionIsNull()

	/**
	 * Unchanged fields come only when asked for.
	 *
	 * @return void
	 */
	public function testUnchangedFieldsOnlyWhenAskedFor(): void {
		$comparison = $this->comparison(versions: ['main' => ['title' => 'a', 'x' => 1], 'update-1' => ['title' => 'b', 'x' => 1]]);

		$changed = $comparison->changes(access: self::access(), pair: new VersionPair(from: 'main', to: 'update-1'));
		$this->assertSame(expected: ['title'], actual: array_keys($changed));
		$all = $comparison->allFields(access: self::access(), pair: new VersionPair(from: 'main', to: 'update-1'));
		$this->assertFalse(condition: $all['x']['changed']);
	}//end testUnchangedFieldsOnlyWhenAskedFor()

	/**
	 * A property with `$ref`, or with `items.$ref`, is a relation field.
	 *
	 * @return void
	 */
	public function testRelationFieldsAreTheReferencingProperties(): void {
		$this->assertSame(expected: ['assignee', 'tags'], actual: VersionComparison::relationFields(schema: self::access()->schema));
	}//end testRelationFieldsAreTheReferencingProperties()
}//end class
