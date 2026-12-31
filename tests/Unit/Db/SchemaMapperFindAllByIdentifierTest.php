<?php

/**
 * SchemaMapper::findAllByIdentifier() matches every schema the importer's schema lookups could pick.
 *
 * BundleManageGuard judges every schema a federated install would overwrite. The
 * importer resolves a bundle's schema by uuid, numeric id, slug in any case or a
 * former slug, so the guard's lookup has to match all of them, without an
 * organisation filter, and return every row.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Db
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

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

#[CoversClass(\OCA\OpenRegister\Db\SchemaMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaMapperServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaReadTrace::class)]
#[UsesClass(\OCA\OpenRegister\Db\Tenancy\TenancyServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaListAnswerCache::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaRowCache::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationCheck::class)]
class SchemaMapperFindAllByIdentifierTest extends TestCase {
	use RecordingQueryBuilderTrait;

	public function testACaseVariantMatchesUuidAndSlugLowerCasedWithoutAnOrganisationFilter(): void {
		$this->queuedRows = [[], []];

		self::assertSame([], $this->makeMapper()->findAllByIdentifier('Publication'));

		$log = implode("\n", $this->queryLog);
		self::assertStringContainsString('param :p1 = publication,', $log);
		self::assertStringContainsString('param :p2 = publication,', $log);
		self::assertStringContainsString('eq(lower(uuid), :p1', $log);
		self::assertStringContainsString('eq(lower(slug), :p2', $log);
		self::assertStringNotContainsString('andWhere', $log);
		self::assertStringNotContainsString('organisation', $log);
	}

	public function testANumericIdentifierAlsoMatchesTheId(): void {
		$this->queuedRows = [[], []];

		$this->makeMapper()->findAllByIdentifier('12');

		$log = implode("\n", $this->queryLog);
		self::assertStringContainsString('param :p3 = 12,', $log);
		self::assertStringContainsString('eq(id, :p3', $log);
	}

	public function testASchemaRenamedAwayFromTheSlugIsReturnedToo(): void {
		$this->queuedRows = [
			[['id' => 1, 'uuid' => 'u-1', 'slug' => 'publication', 'title' => 'Current']],
			[
				['id' => 4, 'uuid' => 'u-4', 'slug' => 'publicatie', 'title' => 'Renamed', 'former_slugs' => '["Publication"]'],
				['id' => 5, 'uuid' => 'u-5', 'slug' => 'other', 'title' => 'Near miss', 'former_slugs' => '["publications"]'],
			],
		];

		$schemas = $this->makeMapper()->findAllByIdentifier('publication');

		self::assertSame([1, 4], array_map(static fn (Schema $schema): ?int => $schema->getId(), $schemas));
		self::assertStringContainsString('like(lower(former_slugs)', implode("\n", $this->queryLog));
	}

	private function makeMapper(): SchemaMapper {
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
