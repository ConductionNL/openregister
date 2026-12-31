<?php

/**
 * Tail tests for ConfigurationMapper: find() and findListing() are organisation-filtered by default.
 *
 * One configuration by id, and one listing page, are both read inside the
 * caller's organisation; a caller without an active organisation reads nothing.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/configuration-import/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\ConfigurationMapper;
use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Db\Tenancy\MapperTenancy;
use OCA\OpenRegister\Kernel\Contracts\EntityEventsInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCP\IDBConnection;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;

#[CoversClass(ConfigurationMapper::class)]
#[UsesClass(MapperTenancy::class)]
#[UsesClass(\OCA\OpenRegister\Db\Tenancy\TenancyServices::class)]
#[UsesClass(ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Db\Tenancy\OrganisationFilterOptions::class)]
#[UsesTrait(\OCA\OpenRegister\Db\Tenancy\OrganisationFilterTrait::class)]
#[UsesTrait(\OCA\OpenRegister\Db\Tenancy\TenancyIdentityTrait::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\AdministratorCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\Configuration::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Tenancy\MapperTenancy::class)]
final class ConfigurationMapperFindTailTest extends TestCase {
	use RecordsQueries;

	private function mapper(): ConfigurationMapper {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('jan');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn(false);

		return new ConfigurationMapper(
			$this->recordingDb(),
			new MapperTenancy($this->createMock(IDBConnection::class), $this->createMock(OrganisationMapper::class), $session, $groups),
			$session,
			$this->createMock(EntityEventsInterface::class)
		);
	}

	public function testFindByIdIsOrganisationFiltered(): void {
		try {
			$this->mapper()->find(5);
			$this->fail('A caller without an organisation found a configuration.');
		} catch (DoesNotExistException $none) {
			$this->assertStringContainsString('andWhere(1 = 0)', $this->sql());
		}
	}

	public function testAListingPageIsOrganisationFiltered(): void {
		$this->assertSame([], $this->mapper()->findListing(new ListQuery(limit: 5, filters: ['app' => 'dossiq'])));
		$this->assertStringContainsString('andWhere(1 = 0)', $this->sql());
	}

	/**
	 * The deprecated findAll() without search conditions runs the same query as an unbounded findListing().
	 *
	 * @return void
	 */
	public function testFindAllRunsTheSameQueryAsAnUnboundedListing(): void {
		$mapper = $this->mapper();
		$mapper->findAll(filters: ['app' => 'dossiq']);
		$mapper->findListing(query: new ListQuery(limit: ListQuery::UNBOUNDED, filters: ['app' => 'dossiq']));

		// Placeholder numbers run on across the test's queries, so they are left out of the comparison.
		$wrapped = preg_replace('/:p\\d+/', ':p', $this->sql(index: 0));
		$typed   = preg_replace('/:p\\d+/', ':p', $this->sql(index: 1));

		$this->assertStringContainsString(needle: 'eq(app, :p)', haystack: (string) $wrapped);
		$this->assertSame(expected: $wrapped, actual: $typed);
	}
}
