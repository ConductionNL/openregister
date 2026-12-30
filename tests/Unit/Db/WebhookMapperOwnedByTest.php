<?php

/**
 * Unit tests for WebhookMapper::findOwnedBy(), run as SQL against the table
 * the migrations build: the owner column exists, a user's own webhooks are
 * found, an administrator's webhook (no owner) never is, and an empty user id
 * owns nothing.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/webhooks-for-owners/specs/webhook-payload-mapping/spec.md#requirement-a-person-with-the-right-may-own-webhook-subscriptions
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Db\Tenancy\MapperTenancy;
use OCA\OpenRegister\Db\Webhook;
use OCA\OpenRegister\Db\TenantedTable;
use OCA\OpenRegister\Db\WebhookMapper;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\WebhookMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\Webhook::class)]
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20261113120200::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\QueryPage::class)]
#[UsesClass(\OCA\OpenRegister\Db\Tenancy\OrganisationFilterOptions::class)]
#[UsesClass(\OCA\OpenRegister\Db\Tenancy\MapperTenancy::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Search\Db\ViewMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\MappingMapper::class)]
#[UsesClass(\OCA\OpenRegister\Service\AnonymousEvaluationContext::class)]
#[UsesClass(\OCA\OpenRegister\Db\Tenancy\EntityRbacTrait::class)]
#[UsesClass(\OCA\OpenRegister\Db\Tenancy\OrganisationFilterTrait::class)]
#[UsesClass(\OCA\OpenRegister\Db\Tenancy\OrganisationWriteGuardTrait::class)]
#[UsesClass(\OCA\OpenRegister\Db\Tenancy\TenancyIdentityTrait::class)]
#[UsesClass(\OCA\OpenRegister\Db\Tenancy\TenancyServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\TenantedTable::class)]
class WebhookMapperOwnedByTest extends TestCase {

	private MigratedSqliteDatabase $database;

	private WebhookMapper $mapper;

	protected function setUp(): void {
		parent::setUp();
		$this->database = new MigratedSqliteDatabase($this, ['openregister_webhooks']);

		// Multitenancy off, so the rows below are filtered on their owner alone.
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($key === 'multitenancy') ? '{"enabled":false}' : $default
		);

		$this->mapper = new WebhookMapper(
			new TenantedTable($this->database->idbConnection(), new MapperTenancy($this->createMock(IDBConnection::class), $this->createMock(OrganisationMapper::class), $this->createMock(IUserSession::class), $this->createMock(IGroupManager::class))),
			$appConfig
		);

		foreach ([['admin-hook', null], ['sanne-1', 'sanne'], ['mark-1', 'mark'], ['sanne-2', 'sanne']] as [$name, $owner]) {
			$this->database->insert('openregister_webhooks', ['uuid' => $name, 'name' => $name, 'url' => 'https://receiver.example/' . $name, 'owner' => $owner]);
		}
	}//end setUp()

	public function testAUsersOwnWebhooksAreFoundAndNoOneElses(): void {
		$found = $this->mapper->findOwnedBy('sanne');

		$this->assertSame(['sanne-1', 'sanne-2'], array_map(static fn (Webhook $hook): string => $hook->getName(), $found));
		$this->assertSame(['sanne', 'sanne'], array_map(static fn (Webhook $hook): ?string => $hook->getOwner(), $found));
	}

	public function testAnAdministratorsWebhookHasNoOwnerAndIsNeverOwned(): void {
		$this->assertSame([], $this->mapper->findOwnedBy('admin'));
		$this->assertSame(['mark-1'], array_map(static fn (Webhook $hook): string => $hook->getName(), $this->mapper->findOwnedBy('mark')));
	}

	public function testAnEmptyUserIdOwnsNothing(): void {
		$this->assertSame([], $this->mapper->findOwnedBy(''));
		$this->assertSame([], $this->mapper->findOwnedBy('  '));
	}

	public function testTheOwnerIsSerialisedAndIsNotTakenFromARequestBody(): void {
		$hook = $this->mapper->findOwnedBy('mark')[0];
		$this->assertSame('mark', $hook->jsonSerialize()['owner']);

		$fresh = new Webhook();
		$fresh->hydrate(['name' => 'x', 'url' => 'https://receiver.example/x', 'owner' => 'eve']);
		$this->assertNull($fresh->getOwner());
		$this->assertNull($fresh->jsonSerialize()['owner']);
	}

	public function testDisablingAnOwnersWebhooksKeepsThemAndLeavesOthersAlone(): void {
		$this->assertSame(2, $this->mapper->disableOwnedBy('sanne'));

		$enabled = [];
		foreach ($this->mapper->findAll(\OCA\OpenRegister\Kernel\Contracts\ListQuery::unbounded()) as $hook) {
			$enabled[$hook->getName()] = $hook->getEnabled();
		}

		ksort($enabled);
		$this->assertSame(['admin-hook' => true, 'mark-1' => true, 'sanne-1' => false, 'sanne-2' => false], $enabled);
		$this->assertSame(0, $this->mapper->disableOwnedBy('sanne'), 'already disabled ones are not counted again');
		$this->assertSame(0, $this->mapper->disableOwnedBy(''));
	}

	public function testAnOwnedWebhookIsCreatedWithTheGivenOwnerNotTheBodys(): void {
		$created = $this->mapper->createOwnedFromArray(
			['name' => 'mine', 'url' => 'https://receiver.example/mine', 'events' => ['OCA\OpenRegister\Event\ObjectCreatedEvent'], 'owner' => 'eve'],
			'mark'
		);

		$this->assertSame('mark', $created->getOwner());
		$this->assertSame(['mark-1', 'mine'], array_map(static fn (Webhook $hook): string => $hook->getName(), $this->mapper->findOwnedBy('mark')));
		$this->assertSame([], $this->mapper->findOwnedBy('eve'));
	}
}
