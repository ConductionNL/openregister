<?php

/**
 * PendingDestructionLists: the objects already on an open destruction list.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Archival
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Unit test of the pending destruction list lookup.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicListRequest;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Compliance\ArchivalSettingsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Service\Archival\ArchiveActionDateCalculator;
use OCA\OpenRegister\Service\Archival\PendingDestructionLists;
use OCA\OpenRegister\Service\Archival\RetentionRowScanner;
use OCA\OpenRegister\Service\Archival\SelectielijstResolver;
use OCA\OpenRegister\Service\RetentionRules;
use OCA\OpenRegister\Service\RetentionStores;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Tests for PendingDestructionLists.
 */
class PendingDestructionListsTest extends TestCase {

	/**
	 * The request findAllListed() received.
	 *
	 * @var MagicListRequest|null
	 */
	private ?MagicListRequest $request = null;

	/**
	 * A collaborator the code under test does not use.
	 *
	 * @param class-string $class The class.
	 *
	 * @return object
	 */
	private function blank(string $class): object {
		$reflection = new ReflectionClass($class);
		if ($reflection->isInterface() === true) {
			return $this->createMock($class);
		}
		return $reflection->newInstanceWithoutConstructor();
	}

	/**
	 * The lists over these archival settings and these stored destruction lists.
	 *
	 * @param array          $settings The archival settings.
	 * @param ObjectEntity[] $lists    What findAllListed() returns.
	 *
	 * @return PendingDestructionLists
	 */
	private function lists(array $settings, array $lists=[]): PendingDestructionLists {
		$register = new Register();
		$schema   = new Schema();
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('find')->with(5)->willReturn($register);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->with(9)->willReturn($schema);
		$objects = $this->createMock(ObjectReaderInterface::class);
		$objects->method('findAllListed')->willReturnCallback(
			function (MagicListRequest $request) use ($lists): array {
				$this->request = $request;
				return $lists;
			}
		);
		$settingsHandler = $this->createMock(ArchivalSettingsInterface::class);
		$settingsHandler->method('getArchivalSettingsOnly')->willReturn($settings);
		return new PendingDestructionLists(
			stores: new RetentionStores(
				objectMapper: $objects,
				schemaMapper: $schemas,
				registerMapper: $registers,
				auditMapper: $this->blank(AuditTrailMapper::class)
			),
			rules: new RetentionRules(
				settingsHandler: $settingsHandler,
				rowScanner: $this->blank(RetentionRowScanner::class),
				actionDateCalculator: $this->blank(ArchiveActionDateCalculator::class),
				listResolver: $this->blank(SelectielijstResolver::class)
			)
		);
	}

	/**
	 * A destruction list holding these object entries.
	 *
	 * @param array $objects The list's objects entries.
	 *
	 * @return ObjectEntity
	 */
	private function list(array $objects): ObjectEntity {
		$list = $this->createMock(ObjectEntity::class);
		$list->method('getObject')->willReturn(['objects' => $objects]);
		return $list;
	}

	/**
	 * Both configured ids come back as the register/schema pair.
	 *
	 * @return void
	 */
	public function testIdsWhenConfigured(): void {
		$lists = $this->lists(['destructionListRegister' => 5, 'destructionListSchema' => 9]);
		$this->assertSame(['register' => 5, 'schema' => 9], $lists->ids());
	}

	/**
	 * Either id missing means no destruction-list store.
	 *
	 * @return void
	 */
	public function testIdsAreNullWhenEitherIsMissing(): void {
		$this->assertNull($this->lists(['destructionListRegister' => 5])->ids());
		$this->assertNull($this->lists(['destructionListSchema' => 9])->ids());
		$this->assertNull($this->lists([])->ids());
	}

	/**
	 * The uuids on every pending list come back once each, entries without one skipped.
	 *
	 * @return void
	 */
	public function testListedUuidsAreUniqueAcrossLists(): void {
		$lists = $this->lists(
			settings: [],
			lists: [
				$this->list([['uuid' => 'a'], ['uuid' => 'b'], ['name' => 'no uuid']]),
				$this->list([['uuid' => 'b'], ['uuid' => 'c']]),
				$this->list([]),
			]
		);
		$this->assertSame(['a', 'b', 'c'], array_values($lists->listedUuids(['register' => '5', 'schema' => '9'])));
	}

	/**
	 * Only open lists are read, filtered on the list's own status property.
	 *
	 * @return void
	 */
	public function testOnlyOpenListsAreQueriedByTheirOwnStatus(): void {
		$this->assertSame([], $this->lists(settings: [])->listedUuids(['register' => 5, 'schema' => 9]));
		$this->assertNotNull($this->request);
		$this->assertSame(
			['status' => ['in_review', 'approved', 'awaiting_second_approval']],
			$this->request->query->filters
		);
		$this->assertNotNull($this->request->table);
	}
}
