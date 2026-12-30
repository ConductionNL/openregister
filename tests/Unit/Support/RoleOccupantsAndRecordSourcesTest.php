<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for methods no test named: ContactLinkRoleOccupants::activeUserRoles
 * (only the user's own, active, named roles, once each), FlowCalendarRecords::recordsOf
 * (uuid per row shape, rows without one dropped) and the RbacRuleChecks factories.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTime;
use JsonSerializable;
use OCA\OpenRegister\Db\ContactLink;
use OCA\OpenRegister\Db\ContactLinkMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\ContactLinkRoleOccupants;
use OCA\OpenRegister\Service\Flow\FlowCalendarRecords;
use OCA\OpenRegister\Service\Rbac\AggregateVisibility;
use OCA\OpenRegister\Service\Rbac\CrossOrganisationMarkerChange;
use OCA\OpenRegister\Service\Rbac\DefinitionWriteRights;
use OCA\OpenRegister\Service\Rbac\OrphanCleanupFlag;
use OCA\OpenRegister\Service\Rbac\RbacRuleChecks;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

#[CoversClass(\OCA\OpenRegister\Service\ContactLinkRoleOccupants::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowCalendarRecords::class)]
#[CoversClass(\OCA\OpenRegister\Service\Rbac\RbacRuleChecks::class)]
#[UsesClass(\OCA\OpenRegister\Db\ContactLink::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\AggregateVisibility::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DefinitionWriteRights::class)]
final class RoleOccupantsAndRecordSourcesTest extends TestCase {

	private function link(?string $userId, ?string $role, ?string $from = null, ?string $until = null): ContactLink {
		$link = new ContactLink();
		$link->setUserId($userId);
		$link->setRole($role);
		if ($from !== null) {
			$link->setValidFrom(new DateTime($from));
		}

		if ($until !== null) {
			$link->setValidUntil(new DateTime($until));
		}

		return $link;
	}//end link()

	public function testActiveUserRolesKeepsOnlyTheUsersActiveNamedRoles(): void {
		$links = $this->createMock(ContactLinkMapperInterface::class);
		$links->expects($this->once())->method('findByObjectUuid')->with('u-1')->willReturn(
			[
				$this->link('anna', ' behandelaar '),
				$this->link('anna', 'behandelaar'),
				$this->link('anna', 'aanvrager', '-10 days', '+10 days'),
				$this->link('anna', 'adviseur', '+1 day'),
				$this->link('anna', 'oud', null, '-1 day'),
				$this->link('anna', '  '),
				$this->link('anna', null),
				$this->link('bram', 'beslisser'),
				$this->link(null, 'contact'),
				'not a link',
			]
		);

		$this->assertSame(['behandelaar', 'aanvrager'], (new ContactLinkRoleOccupants($links))->activeUserRoles('u-1', 'anna'));
	}//end testActiveUserRolesKeepsOnlyTheUsersActiveNamedRoles()

	public function testAnEmptyUserIdMatchesNoLink(): void {
		$links = $this->createStub(ContactLinkMapperInterface::class);
		$links->method('findByObjectUuid')->willReturn([$this->link('', 'behandelaar')]);

		$this->assertSame([], (new ContactLinkRoleOccupants($links))->activeUserRoles('u-1', ''));
	}//end testAnEmptyUserIdMatchesNoLink()

	public function testActiveUserRolesWithoutLinks(): void {
		$links = $this->createStub(ContactLinkMapperInterface::class);
		$links->method('findByObjectUuid')->willReturn([]);

		$this->assertSame([], (new ContactLinkRoleOccupants($links))->activeUserRoles('u-1', 'anna'));
	}//end testActiveUserRolesWithoutLinks()

	public function testRecordsOfReadsEveryRowShape(): void {
		$entity = new ObjectEntity();
		$entity->setUuid('e-1');
		$entity->setObject(['title' => 'entity']);

		$serialisable = new class implements JsonSerializable {
			public function jsonSerialize(): array {
				return ['@self' => ['id' => 's-1'], 'title' => 'serialisable'];
			}
		};

		$operations = $this->createMock(ObjectOperationsInterface::class);
		$operations->expects($this->once())->method('findAll')
			->with(['filters' => ['register' => 'r', 'schema' => 's'], 'limit' => FlowCalendarRecords::LIMIT], false, false)
			->willReturn(
				[
					$entity,
					$serialisable,
					['id' => 'i-1', 'uuid' => 'ignored'],
					['uuid' => 'q-1'],
					['title' => 'no id'],
					'scalar',
				]
			);
		$container = $this->createStub(ContainerInterface::class);
		$container->method('get')->willReturn($operations);

		$records = (new FlowCalendarRecords($container))->recordsOf('r', 's');

		$this->assertSame(['e-1', 's-1', 'i-1', 'q-1'], array_keys($records));
		$this->assertSame('entity', $records['e-1']['title']);
		$this->assertSame('serialisable', $records['s-1']['title']);
		$this->assertSame(['uuid' => 'q-1'], $records['q-1']);
	}//end testRecordsOfReadsEveryRowShape()

	public function testRbacRuleCheckFactories(): void {
		$this->assertInstanceOf(
			DefinitionWriteRights::class,
			RbacRuleChecks::definitionWriteRights($this->createStub(IUserSession::class), $this->createStub(IGroupManager::class))
		);
		$this->assertInstanceOf(CrossOrganisationMarkerChange::class, RbacRuleChecks::crossOrganisationMarkerChange());
		$this->assertInstanceOf(OrphanCleanupFlag::class, RbacRuleChecks::orphanCleanupFlag());
		$this->assertInstanceOf(AggregateVisibility::class, RbacRuleChecks::aggregateVisibility());
	}//end testRbacRuleCheckFactories()
}//end class
