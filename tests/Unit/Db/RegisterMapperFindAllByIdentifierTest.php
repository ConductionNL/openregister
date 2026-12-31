<?php

/**
 * RegisterMapper::findAllByIdentifier() matches every register the importer's register lookup could pick.
 *
 * BundleManageGuard judges every register a federated install would overwrite.
 * The importer resolves a bundle's register with find(strtolower(slug)) without
 * an organisation filter, so the guard's lookup has to match uuid and slug in any
 * case and a numeric id, across all organisations, and return every row.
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
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\RegisterMapperServices;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Db\Tenancy\TenancyServices;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Db\RegisterMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterMapperServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\Tenancy\TenancyServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\RequestIdentityMap::class)]
class RegisterMapperFindAllByIdentifierTest extends TestCase {
	use RecordingQueryBuilderTrait;

	public function testAnUpperCaseUuidIsMatchedCaseInsensitivelyWithoutAnOrganisationFilter(): void {
		$this->queuedRows = [[]];

		self::assertSame([], $this->makeMapper()->findAllByIdentifier('5F1C9D0E-AAAA'));

		$log = implode("\n", $this->queryLog);
		self::assertStringContainsString("param :p1 = 5f1c9d0e-aaaa,", $log);
		self::assertStringContainsString("param :p2 = 5f1c9d0e-aaaa,", $log);
		self::assertStringContainsString('eq(lower(uuid), :p1', $log);
		self::assertStringContainsString('eq(lower(slug), :p2', $log);
		self::assertStringNotContainsString('andWhere', $log);
		self::assertStringNotContainsString('organisation', $log);
	}

	public function testANumericIdentifierAlsoMatchesTheId(): void {
		$this->queuedRows = [[]];

		$this->makeMapper()->findAllByIdentifier('3');

		$log = implode("\n", $this->queryLog);
		self::assertStringContainsString('param :p3 = 3,', $log);
		self::assertStringContainsString('eq(id, :p3', $log);
	}

	public function testEveryMatchingRowIsReturned(): void {
		$this->queuedRows = [[
			['id' => 1, 'uuid' => 'u-1', 'slug' => 'publicatie', 'title' => 'One', 'organisation' => 'org-a'],
			['id' => 2, 'uuid' => 'u-2', 'slug' => 'Publicatie', 'title' => 'Two', 'organisation' => 'org-b'],
		]];

		$registers = $this->makeMapper()->findAllByIdentifier('PUBLICATIE');

		self::assertSame([1, 2], array_map(static fn ($register): ?int => $register->getId(), $registers));
	}

	private function makeMapper(): RegisterMapper {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(fn () => $this->recordingBuilder());

		return new RegisterMapper(
			db: $db,
			tenancy: new TenancyServices($this->createMock(OrganisationMapper::class), $this->createMock(IUserSession::class), $this->createMock(IGroupManager::class)),
			appConfig: $this->createMock(IAppConfig::class),
			services: new RegisterMapperServices(
				schemaMapper: $this->createMock(SchemaMapper::class),
				container: $this->createMock(ContainerInterface::class),
				eventDispatcher: $this->createMock(IEventDispatcher::class),
				logger: $this->createMock(LoggerInterface::class)
			)
		);
	}//end makeMapper()
}//end class
