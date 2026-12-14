<?php

/**
 * SchemaConfigurationEntryPathsGoldenTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Tests\Support\CheckedSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\ObjectSourceQueryRefusedException;
use PHPUnit\Framework\TestCase;

/**
 * Pins what hydrate() and fromRow() do with a schema's configuration today.
 *
 * SchemaConfigurationDroppedKeysGoldenTest pins setConfiguration() itself. This
 * test pins the two other ways in, so that moving the validation out of the
 * entity setter into the Core write path (functional-areas-depend-in-one-direction,
 * remaining/U01.md, the ConfigurationValidator row) cannot change them unnoticed:
 *
 * - hydrate() validates: it drops and reports the same keys as the setter, accepts
 *   JSON text, turns unparseable text and a refused write-only path into a null
 *   configuration (not the earlier one), and re-throws a refused object-source query
 *   with the earlier configuration kept.
 * - fromRow() does NOT validate: a stored configuration is read back as stored,
 *   refused keys included, whatever order the columns arrive in.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/tasks.md
 */
class SchemaConfigurationEntryPathsGoldenTest extends TestCase {
	private const MIXED = [
		'x-openregister-typo' => true,
		'allowFiles'          => 'yes',
		'objectNameField'     => '',
		'draftLifetimeDays'   => 0,
		'x-openregister-mcp'  => ['tools' => []],
		'linkRoles'           => 'owner',
		'unknownPlainKey'     => 1,
		'allowedTags'         => ['a', 'b'],
	];

	private const KEPT = [
		'objectNameField'    => null,
		'draftLifetimeDays'  => false,
		'x-openregister-mcp' => ['tools' => []],
		'allowedTags'        => ['a', 'b'],
	];

	private const DROPPED = ['x-openregister-typo', 'allowFiles', 'draftLifetimeDays', 'linkRoles'];

	public function testHydrateValidatesAnArrayLikeTheSetter(): void {
		$schema = CheckedSchema::settled((new Schema())->hydrate(['title' => 't', 'properties' => ['secret' => ['type' => 'object']], 'configuration' => self::MIXED]));

		$this->assertSame(self::KEPT, $schema->getConfiguration());
		$this->assertSame(self::DROPPED, $schema->consumeDroppedAnnotationKeys());
	}

	public function testHydrateValidatesJsonTextTheSameWay(): void {
		$schema = CheckedSchema::settled((new Schema())->hydrate(
			['title' => 't', 'properties' => ['secret' => ['type' => 'object']], 'configuration' => json_encode(self::MIXED)]
		));

		$this->assertSame(self::KEPT, $schema->getConfiguration());
		$this->assertSame(self::DROPPED, $schema->consumeDroppedAnnotationKeys());
	}

	public function testHydrateTurnsUnparseableTextIntoNoConfiguration(): void {
		$schema = CheckedSchema::settled((new Schema())->hydrate(['title' => 't', 'configuration' => '{not json']));

		$this->assertNull($schema->getConfiguration());
		$this->assertSame([], $schema->consumeDroppedAnnotationKeys());
	}

	public function testHydrateTurnsARefusedWriteOnlyPathIntoNoConfigurationNotTheEarlierOne(): void {
		$schema = new Schema();
		$schema->setProperties(['secret' => ['type' => 'object']]);
		$schema->setConfiguration(['objectNameField' => 'title']);
		CheckedSchema::settled($schema);

		CheckedSchema::settled($schema->hydrate(['configuration' => ['x-openregister-writeonly-paths' => ['secrt.key']]]));

		$this->assertNull($schema->getConfiguration());
	}

	public function testHydrateRethrowsARefusedObjectSourceQueryAndKeepsTheEarlierConfiguration(): void {
		$schema = new Schema();
		$schema->setConfiguration(['objectNameField' => 'title']);
		CheckedSchema::settled($schema);

		$refused = null;
		try {
			CheckedSchema::settled($schema->hydrate(['configuration' => ['x-openregister-object-source' => ['provider' => 'dbal-source', 'config' => ['query' => 'DELETE FROM x']]]]));
		} catch (ObjectSourceQueryRefusedException $e) {
			$refused = $e->getMessage();
		}

		$this->assertSame('x-openregister-object-source.config.query was refused: A query-backed schema must begin with SELECT or WITH.', $refused);
		$this->assertSame(['objectNameField' => 'title'], $schema->getConfiguration());
	}

	public function testHydrateFoldsTopLevelAnnotationsThroughTheSameValidation(): void {
		$schema = CheckedSchema::settled((new Schema())->hydrate(['title' => 't', 'x-openregister-typo' => true, 'x-openregister-mcp' => ['tools' => []]]));

		$this->assertSame(['x-openregister-mcp' => ['tools' => []]], $schema->getConfiguration());
		$this->assertSame(['x-openregister-typo'], $schema->consumeDroppedAnnotationKeys());
	}

	public function testFromRowReadsTheStoredConfigurationWithoutValidating(): void {
		$properties = json_encode(['secret' => ['type' => 'object']]);
		$schema     = Schema::fromRow(['id' => 1, 'title' => 't', 'properties' => $properties, 'configuration' => json_encode(self::MIXED)]);

		$this->assertSame(self::MIXED, $schema->getConfiguration());
		$this->assertSame([], $schema->consumeDroppedAnnotationKeys());
	}

	public function testFromRowKeepsAStoredWriteOnlyPathTheSetterWouldRefuse(): void {
		$stored = ['objectNameField' => 'title', 'x-openregister-writeonly-paths' => ['secrt.key']];

		$properties = json_encode(['secret' => ['type' => 'object']]);

		$propertiesFirst    = Schema::fromRow(['id' => 1, 'properties' => $properties, 'configuration' => json_encode($stored)]);
		$configurationFirst = Schema::fromRow(['id' => 1, 'configuration' => json_encode($stored), 'properties' => $properties]);

		$this->assertSame($stored, $propertiesFirst->getConfiguration());
		$this->assertSame($stored, $configurationFirst->getConfiguration());
	}

	public function testFromRowReadsUnparseableTextAsNoConfiguration(): void {
		$schema = Schema::fromRow(['id' => 1, 'title' => 't', 'configuration' => '{not json']);

		$this->assertNull($schema->getConfiguration());
	}
}
