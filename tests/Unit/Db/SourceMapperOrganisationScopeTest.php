<?php

/**
 * The ordinary SourceMapper reads stay organisation-filtered next to findForSystem().
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/dbal-source-resolution-system-context/spec.md#scenario-non-system-source-reads-remain-organisation-filtered
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Db\SourceMapper;
use OCA\OpenRegister\Db\Tenancy\MapperTenancy;
use OCA\OpenRegister\Kernel\Contracts\EntityEventsInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\SourceMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\Source::class)]
#[UsesClass(\OCA\OpenRegister\Db\Tenancy\MapperTenancy::class)]
#[UsesClass(\OCA\OpenRegister\Db\Organisation::class)]
#[UsesClass(\OCA\OpenRegister\Db\Tenancy\TenancyServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\SourceMapperServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\TenantedTable::class)]
final class SourceMapperOrganisationScopeTest extends TestCase {
	use RecordingQueryBuilderTrait;

	private const ORG_B = 'org-b';

	/**
	 * A mapper for an administrator whose active organisation is B, in SaaS mode
	 * (which switches the admin override off).
	 *
	 * @return SourceMapper
	 */
	private function mapper(): SourceMapper {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(fn () => $this->recordingBuilder());

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('getUserGroupIds')->willReturn(['admin']);
		$groups->method('isAdmin')->willReturn(true);

		$organisations = $this->createMock(OrganisationMapper::class);
		$organisations->method('getActiveOrganisationWithFallback')->willReturn(self::ORG_B);
		$organisations->method('getOrganisationHierarchy')->willReturn([self::ORG_B]);
		$organisations->method('isEntityRbacEnforcementEnabled')->willReturn(true);
		$organisations->method('findByUuid')->willReturn(new Organisation());

		$config = ['multitenancy' => json_encode(['saasMode' => true, 'adminOverride' => true])];
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => ($config[$key] ?? $default)
		);

		return new SourceMapper(new \OCA\OpenRegister\Db\TenantedTable($db, new MapperTenancy($db, $organisations, $session, $groups)), new \OCA\OpenRegister\Db\SourceMapperServices($this->createMock(EntityEventsInterface::class), $appConfig));
	}

	public function testListingSourcesIsScopedToTheActiveOrganisation(): void {
		$this->queuedRows = [[]];

		$this->mapper()->findList(query: ListQuery::unbounded());

		$this->assertSame(
			[
				'#1 select(*)',
				'#1 from(openregister_sources, NULL)',
				'#1 setMaxResults(NULL)',
				'#1 setFirstResult(NULL)',
				'#1 param :p1 = org-b, 2',
				'#1 expr.eq(organisation, :p1, NULL)',
				'#1 expr.orX(eq(organisation, :p1, NULL))',
				'#1 andWhere(orX(eq(organisation, :p1, NULL)))',
				'#1 executeQuery()',
			],
			$this->queryLog,
			'an administrator in SaaS mode lists only the sources of the active organisation'
		);
	}

	public function testFindingOneSourceIsScopedToTheActiveOrganisation(): void {
		$this->queuedRows = [[]];

		try {
			$this->mapper()->find(7);
		} catch (DoesNotExistException) {
		}

		$this->assertSame(
			[
				'#1 select(*)',
				'#1 from(openregister_sources, NULL)',
				'#1 param :p1 = 7, 1',
				'#1 expr.eq(id, :p1, NULL)',
				'#1 where(eq(id, :p1, NULL))',
				'#1 param :p2 = org-b, 2',
				'#1 expr.eq(organisation, :p2, NULL)',
				'#1 expr.orX(eq(organisation, :p2, NULL))',
				'#1 andWhere(orX(eq(organisation, :p2, NULL)))',
				'#1 executeQuery()',
			],
			$this->queryLog,
			'a source of another organisation is not found by id'
		);
	}
}
