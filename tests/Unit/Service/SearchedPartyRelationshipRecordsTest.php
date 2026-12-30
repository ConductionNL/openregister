<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct test of SearchedPartyRelationshipRecords: recordsNaming searches each
 * register of the schema for the party in the property (no RBAC, no tenancy)
 * and keys the records by uuid; partiesOfRecord keeps active party links by
 * role, and the primary party only when no role is asked.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTime;
use OCA\OpenRegister\Db\ContactLink;
use OCA\OpenRegister\Db\ContactLinkMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\SearchedPartyRelationshipRecords;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

#[CoversClass(\OCA\OpenRegister\Service\SearchedPartyRelationshipRecords::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\ContactLink::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSelection::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SearchOptions::class)]
final class SearchedPartyRelationshipRecordsTest extends TestCase {

	private function object(string $uuid, array $data): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setObject($data);
		return $object;
	}//end object()

	public function testRecordsNamingSearchesEveryRegisterOfTheSchema(): void {
		$registers = $this->createStub(RegisterMapperInterface::class);
		$registers->method('getAllRegisterIdsWithSchema')->willReturn([3, 4, 5]);

		$queries    = [];
		$operations = $this->createStub(ObjectOperationsInterface::class);
		$operations->method('searchObjects')->willReturnCallback(
			function (array $query, bool $rbac, bool $multitenancy) use (&$queries): array|int {
				$queries[] = [$query, $rbac, $multitenancy];
				return match ($query['@self']['register']) {
					'3' => [$this->object('a', ['title' => 'A']), 'not an entity'],
					'4' => 7,
					default => [$this->object('b', ['title' => 'B']), $this->object('a', ['title' => 'A again'])],
				};
			}
		);
		$container = $this->createStub(ContainerInterface::class);
		$container->method('get')->willReturn($operations);

		$records = (new SearchedPartyRelationshipRecords($container, $registers, $this->createStub(ContactLinkMapperInterface::class)))
			->recordsNaming(9, 'aanvrager', 'p-1');

		$this->assertSame(['a', 'b'], array_keys($records));
		$this->assertSame('A again', $records['a']['title']);
		$this->assertSame('B', $records['b']['title']);
		$this->assertSame(
			[['@self' => ['register' => '3', 'schema' => '9'], 'aanvrager' => 'p-1'], false, false],
			$queries[0]
		);
		$this->assertCount(3, $queries);
	}//end testRecordsNamingSearchesEveryRegisterOfTheSchema()

	private function link(?string $party, ?string $role, bool $primary = false, ?string $until = null): ContactLink {
		$link = new ContactLink();
		$link->setPartyUuid($party);
		$link->setRole($role);
		$link->setPrimaryParty($primary);
		if ($until !== null) {
			$link->setValidUntil(new DateTime($until));
		}

		return $link;
	}//end link()

	public function testPartiesOfRecordByRoleOrPrimary(): void {
		$links = $this->createStub(ContactLinkMapperInterface::class);
		$links->method('findPartiesForObject')->willReturn(
			[
				$this->link('p-4', ' aanvrager '),
				$this->link('p-1', 'aanvrager'),
				$this->link('p-2', 'gemachtigde', true),
				$this->link('p-3', 'aanvrager', false, '2020-01-01'),
				$this->link(null, 'aanvrager'),
				'not a link',
			]
		);
		$records = new SearchedPartyRelationshipRecords(
			$this->createStub(ContainerInterface::class),
			$this->createStub(RegisterMapperInterface::class),
			$links
		);
		$today = new DateTime('2026-12-06');

		$this->assertSame(['p-4', 'p-1'], $records->partiesOfRecord('u-1', ['aanvrager'], $today));
		$this->assertSame(['p-2'], $records->partiesOfRecord('u-1', [], $today));
		$this->assertSame([], $records->partiesOfRecord('u-1', ['belanghebbende'], $today));
	}//end testPartiesOfRecordByRoleOrPrimary()
}//end class
