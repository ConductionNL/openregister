<?php

/**
 * SchemaMapperConfigurationCheckTest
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

use InvalidArgumentException;
use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Db\SchemaMapper\SchemaMapperServices;
use OCA\OpenRegister\Db\Tenancy\TenancyServices;
use OCA\OpenRegister\Service\Schemas\PropertyValidatorHandler;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * SchemaMapper runs the Core configuration check first in every write, so a
 * refused configuration fails the write before any access check or query, as
 * the entity's setter did when it validated itself.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Db\SchemaMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaListAnswerCache::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaMapperServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaRowCache::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\WriteOnlyPathsDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Db\Tenancy\TenancyServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValueRules::class)]
final class SchemaMapperConfigurationCheckTest extends TestCase {
	use RecordingQueryBuilderTrait;

	private const REFUSED_PATH = ['x-openregister-writeonly-paths' => ['secrt.key']];

	/**
	 * A stored schema whose configuration was checked, then set to a refused one.
	 *
	 * @return Schema The schema.
	 */
	private static function refusedSchema(): Schema {
		$schema = new Schema();
		$schema->setId(7);
		$schema->setProperties(['secret' => ['type' => 'object']]);
		$schema->setConfiguration(['objectNameField' => 'title']);
		$schema->acceptCheckedConfiguration(configuration: ['objectNameField' => 'title'], droppedKeys: []);
		$schema->setConfiguration(self::REFUSED_PATH);

		return $schema;
	}

	public function testUpdateRefusesARefusedConfigurationBeforeAnyQuery(): void {
		$mapper = $this->makeMapper();
		$schema = self::refusedSchema();

		$refused = null;
		try {
			$mapper->update($schema);
		} catch (InvalidArgumentException $e) {
			$refused = $e;
		}

		$this->assertNotNull($refused);
		$this->assertSame([], $this->queryLog);
		$this->assertSame(['objectNameField' => 'title'], $schema->getConfiguration());
	}

	public function testInsertRefusesARefusedConfigurationBeforeAnyQuery(): void {
		$mapper = $this->makeMapper();
		$schema = self::refusedSchema();

		$refused = null;
		try {
			$mapper->insert($schema);
		} catch (InvalidArgumentException $e) {
			$refused = $e;
		}

		$this->assertNotNull($refused);
		$this->assertSame([], $this->queryLog);
	}

	/**
	 * An authorization block naming an action that is neither canonical nor
	 * declared refuses the insert, naming the action and the allowed set,
	 * before any query: the schema is not written.
	 *
	 * @spec openspec/specs/declared-actions/spec.md#scenario-an-undeclared-action-fails-the-import
	 *
	 * @return void
	 */
	public function testAnUndeclaredAuthorizationActionRefusesTheInsertBeforeAnyQuery(): void {
		$mapper = $this->makeMapper();
		$schema = (new Schema())->hydrate(
			object: [
				'slug'          => 'case',
				'authorization' => ['publishToPortal' => ['dossiq-users']],
			]
		);

		$refused = null;
		try {
			$mapper->insert($schema);
		} catch (InvalidArgumentException $e) {
			$refused = $e;
		}

		$this->assertNotNull($refused, 'an undeclared action must refuse the insert');
		$this->assertStringContainsString("Invalid authorization action 'publishToPortal'", $refused->getMessage());
		$this->assertMatchesRegularExpression('/Must be one of: .*\bread\b.*\bupdate\b/', $refused->getMessage());
		$this->assertSame([], $this->queryLog, 'nothing may be written for a refused schema');
	}//end testAnUndeclaredAuthorizationActionRefusesTheInsertBeforeAnyQuery()

	private function makeMapper(): SchemaMapper {
		$this->queryLog = [];
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(fn () => $this->recordingBuilder());
		$db->method('escapeLikeParameter')->willReturnArgument(0);

		return new SchemaMapper(
			db: $db,
			tenancy: new TenancyServices(
				organisationMapper: $this->createMock(OrganisationMapper::class),
				userSession: $this->createMock(IUserSession::class),
				groupManager: $this->createMock(IGroupManager::class)
			),
			appConfig: $this->createMock(IAppConfig::class),
			services: new SchemaMapperServices(
				eventDispatcher: $this->createMock(IEventDispatcher::class),
				validator: $this->createMock(PropertyValidatorHandler::class),
				logger: $this->createMock(LoggerInterface::class)
			)
		);
	}//end makeMapper()
}//end class
