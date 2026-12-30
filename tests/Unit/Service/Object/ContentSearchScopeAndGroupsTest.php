<?php

/**
 * Unit test for the scope and grouping readers of ContentSearchProbes.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/search-index/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Object\ContentSearchProbes;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Object\ContentSearchProbes::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
class ContentSearchScopeAndGroupsTest extends TestCase {

	/**
	 * The probes under test.
	 *
	 * @var ContentSearchProbes
	 */
	private ContentSearchProbes $probes;

	protected function setUp(): void {
		$this->probes = new ContentSearchProbes();
	}

	public function testScopeReadsSingleIdsAndListsFromEveryKeyAndDeduplicates(): void {
		$scope = $this->probes->resolveScope(
			query: [
				'@self' => ['register' => '3', 'schemas' => [5, '6', 5, ['x']]],
				'_schema' => 9,
			]
		);

		self::assertSame(expected: [3], actual: $scope['registers']);
		self::assertSame(expected: [9, 5, 6], actual: $scope['schemas']);
	}

	public function testAnUnscopedQueryHasAnEmptyScopeThatMatchesEverything(): void {
		$scope  = $this->probes->resolveScope(query: []);
		$object = $this->owner(uuid: 'u', register: 4, schema: 8);

		self::assertSame(expected: ['registers' => [], 'schemas' => []], actual: $scope);
		self::assertTrue(condition: $this->probes->matchesScope(object: $object, scope: $scope));
	}

	public function testAnObjectOutsideTheRegisterOrSchemaScopeDoesNotMatch(): void {
		$object = $this->owner(uuid: 'u', register: 4, schema: 8);

		self::assertTrue(condition: $this->probes->matchesScope(object: $object, scope: ['registers' => [4], 'schemas' => [8, 9]]));
		self::assertFalse(condition: $this->probes->matchesScope(object: $object, scope: ['registers' => [5], 'schemas' => []]));
		self::assertFalse(condition: $this->probes->matchesScope(object: $object, scope: ['registers' => [], 'schemas' => [9]]));
	}

	public function testOwnersAreGroupedByTableAndOnesWithoutOneAreSkipped(): void {
		$groups = $this->probes->groupOwnersByTable(
			owners: [
				'a' => $this->owner(uuid: 'a', register: 1, schema: 2),
				'b' => $this->owner(uuid: 'b', register: 1, schema: 2),
				'c' => $this->owner(uuid: 'c', register: 1, schema: 3),
				'd' => $this->owner(uuid: 'd', register: null, schema: 3),
			]
		);

		self::assertSame(
			expected: [
				'1/2' => ['register' => 1, 'schema' => 2, 'uuids' => ['a', 'b']],
				'1/3' => ['register' => 1, 'schema' => 3, 'uuids' => ['c']],
			],
			actual: $groups
		);
	}

	public function testTheTableProbeIsAimedAtOneTablesOwners(): void {
		$probe = $this->probes->tableProbe(
			probe: ['name' => 'x', '_limit' => 99],
			group: ['register' => 1, 'schema' => 2, 'uuids' => ['a', 'b']]
		);

		self::assertSame(
			expected: ['name' => 'x', '_limit' => 2, '_register' => 1, '_schema' => 2, '_ids' => ['a', 'b']],
			actual: $probe
		);
	}

	public function testUuidSetKeysOnUuidAndIgnoresOtherRows(): void {
		$rows = [$this->owner(uuid: 'a', register: 1, schema: 1), 'junk', $this->owner(uuid: 'b', register: 1, schema: 1)];

		self::assertSame(expected: ['a' => true, 'b' => true], actual: $this->probes->uuidSet(rows: $rows));
	}

	/**
	 * An object with the given uuid and table.
	 *
	 * @param string   $uuid     The uuid.
	 * @param int|null $register The register id.
	 * @param int|null $schema   The schema id.
	 *
	 * @return ObjectEntity
	 */
	private function owner(string $uuid, ?int $register, ?int $schema): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setRegister($register === null ? null : (string) $register);
		$object->setSchema($schema === null ? null : (string) $schema);

		return $object;
	}
}
