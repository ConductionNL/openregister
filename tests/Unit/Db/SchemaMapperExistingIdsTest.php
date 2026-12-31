<?php

/**
 * SchemaMapper::existingIds(): which ids name a stored schema, read per chunk of ids.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Db
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\OrganisationMapper;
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

#[CoversClass(\OCA\OpenRegister\Db\SchemaMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaMapperServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\Tenancy\TenancyServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaListAnswerCache::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaRowCache::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationCheck::class)]
final class SchemaMapperExistingIdsTest extends TestCase {
	use RecordingQueryBuilderTrait;

	public function testOnlyNumericIdsAreAskedForOnceAndTheFoundOnesAreKeyedByThemselves(): void {
		$this->queuedRows = [[['id' => '3'], ['id' => 4]]];

		$found = $this->makeMapper()->existingIds([3, '4', 'slug', 3, '9']);

		self::assertSame([3 => 3, 4 => 4], $found);
		$log = implode("\n", $this->queryLog);
		self::assertSame(1, substr_count($log, 'executeQuery()'));
		self::assertStringContainsString('in(id, :p1', $log);
	}

	public function testMoreIdsThanOneInListHoldAreReadInChunksAndMerged(): void {
		$this->queuedRows = [[['id' => 1]], [['id' => 1001]]];

		$found = $this->makeMapper()->existingIds(range(1, 1001));

		self::assertSame([1 => 1, 1001 => 1001], $found);
		self::assertSame(2, substr_count(implode("\n", $this->queryLog), 'executeQuery()'));
	}

	public function testNoNumericIdReadsNothing(): void {
		self::assertSame([], $this->makeMapper()->existingIds(['a', 'b']));
		self::assertStringNotContainsString('executeQuery()', implode("\n", $this->queryLog));
	}

	private function makeMapper(): SchemaMapper {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(fn () => $this->recordingBuilder());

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
