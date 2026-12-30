<?php

/**
 * Edges of the special-rights reader the other suites leave unpinned.
 *
 * Writing a right in every organisation reads the organisations a page at a
 * time and keeps reading while a page is full; an empty group or reference in
 * a stored list names nothing.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface;
use OCA\OpenRegister\Service\Rbac\OrganisationSpecialRights;
use OCA\OpenRegister\Service\Rbac\SpecialRightGrant;
use OCP\IGroupManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * @spec openspec/specs/organisation-special-rights/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Service\Rbac\OrganisationSpecialRights::class)]
#[UsesClass(\OCA\OpenRegister\Db\Organisation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\SpecialRightGrant::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class OrganisationSpecialRightsEdgeTest extends TestCase {

	private OrganisationMapper&MockObject $organisations;

	private IGroupManager&MockObject $groupManager;

	private OrganisationSpecialRights $rights;

	protected function setUp(): void {
		parent::setUp();

		$this->organisations = $this->createMock(OrganisationMapper::class);
		$this->groupManager = $this->createMock(IGroupManager::class);

		$register = new Register();
		$register->setSlug('dossiq');
		$register->setUuid('register-uuid');
		$registers = $this->createMock(RegisterMapper::class);
		$registers->method('find')->willReturn($register);

		$schema = new Schema();
		$schema->setSlug('reviewBatch');
		$schema->setUuid('schema-uuid');
		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('find')->willReturn($schema);

		$this->rights = new OrganisationSpecialRights(
			$this->organisations,
			$this->catalog(registers: $registers, schemas: $schemas),
			new NullLogger(),
			$this->groupManager
		);
	}//end setUp()

	/**
	 * Organisations `org-0` … `org-<n-1>`, each with the given authorization block.
	 *
	 * @param int                  $count         How many.
	 * @param array<string, mixed> $authorization The block each carries.
	 *
	 * @return Organisation[]
	 */
	private function organisations(int $count, array $authorization): array {
		$list = [];
		for ($i = 0; $i < $count; $i++) {
			$organisation = new Organisation();
			$organisation->setUuid('org-' . $i);
			$organisation->setAuthorization($authorization);
			$list[] = $organisation;
		}

		return $list;
	}//end organisations()

	public function testOpeningToEveryoneReadsTheNextPageWhileAPageIsFull(): void {
		$all = $this->organisations(201, [OrganisationSpecialRights::LLM_USE => ['ai-users']]);
		$offsets = [];
		$this->organisations->method('findAll')->willReturnCallback(
			static function (?int $limit = null, ?int $offset = null) use ($all, &$offsets): array {
				$offsets[] = $offset;
				return array_slice($all, (int)$offset, (int)$limit);
			}
		);
		$this->organisations->expects($this->exactly(201))->method('update');

		$answer = $this->rights->openToEveryoneInEveryOrganisation(OrganisationSpecialRights::LLM_USE);

		$this->assertSame(['organisations' => 201, 'changed' => 201], $answer);
		$this->assertSame([0, 200], $offsets);
		$this->assertSame(['ai-users', '*'], $all[200]->getAuthorization()[OrganisationSpecialRights::LLM_USE]);
	}//end testOpeningToEveryoneReadsTheNextPageWhileAPageIsFull()

	public function testOpeningToEveryoneStopsAfterAnExactlyFullLastPage(): void {
		$all = $this->organisations(200, [OrganisationSpecialRights::AGENT_USE => ['*']]);
		$offsets = [];
		$this->organisations->method('findAll')->willReturnCallback(
			static function (?int $limit = null, ?int $offset = null) use ($all, &$offsets): array {
				$offsets[] = $offset;
				return array_slice($all, (int)$offset, (int)$limit);
			}
		);
		$this->organisations->expects($this->never())->method('update');

		$answer = $this->rights->openToEveryoneInEveryOrganisation(OrganisationSpecialRights::AGENT_USE);

		$this->assertSame(['organisations' => 200, 'changed' => 0], $answer);
		$this->assertSame([0, 200], $offsets);
	}//end testOpeningToEveryoneStopsAfterAnExactlyFullLastPage()

	public function testGivingInEveryOrganisationReadsTheNextPageWhileAPageIsFull(): void {
		$all = $this->organisations(201, []);
		$byUuid = [];
		foreach ($all as $organisation) {
			$byUuid[$organisation->getUuid()] = $organisation;
		}

		$this->organisations->method('findAll')->willReturnCallback(
			static fn (?int $limit = null, ?int $offset = null): array => array_slice($all, (int)$offset, (int)$limit)
		);
		$this->organisations->method('findByUuid')->willReturnCallback(static fn (string $uuid): Organisation => $byUuid[$uuid]);

		$answer = $this->rights->giveInEveryOrganisation(new SpecialRightGrant(OrganisationSpecialRights::GRANT_MANAGE, 'svc'));

		$this->assertSame(['organisations' => 201, 'changed' => 201], $answer);
		$this->assertSame(['svc'], $all[200]->getAuthorization()[OrganisationSpecialRights::GRANT_MANAGE]);
	}//end testGivingInEveryOrganisationReadsTheNextPageWhileAPageIsFull()

	public function testAnEmptyGroupInARightInUseAdmitsNobody(): void {
		$organisation = new Organisation();
		$organisation->setAuthorization([OrganisationSpecialRights::LLM_USE => ['']]);
		$this->organisations->method('findByUuid')->willReturn($organisation);
		$this->groupManager->method('isAdmin')->willReturn(false);
		$this->groupManager->expects($this->never())->method('isInGroup');

		$this->assertFalse($this->rights->mayUse(OrganisationSpecialRights::LLM_USE, 'alice', 'org-1'));
	}//end testAnEmptyGroupInARightInUseAdmitsNobody()

	public function testAnEmptyGroupOrReferenceInAGrantManageListNamesNothing(): void {
		$organisation = new Organisation();
		$organisation->setAuthorization([OrganisationSpecialRights::GRANT_MANAGE => ['', ['group' => ''], ['group' => 'svc', 'schemas' => ['', 1.5]]]]);
		$this->organisations->method('findByUuid')->willReturn($organisation);

		$record = new ObjectEntity();
		$record->setRegister('7');
		$record->setSchema('12');
		$record->setOrganisation('org-1');

		$this->assertFalse($this->rights->holdsOn(OrganisationSpecialRights::GRANT_MANAGE, ['', 'svc'], $record));
	}//end testAnEmptyGroupOrReferenceInAGrantManageListNamesNothing()

	/**
	 * A catalog handing out the given register and schema mappers.
	 *
	 * @param RegisterMapperInterface $registers The register mapper.
	 * @param SchemaMapperInterface   $schemas   The schema mapper.
	 *
	 * @return RegisterSchemaCatalogInterface
	 */
	private function catalog(RegisterMapperInterface $registers, SchemaMapperInterface $schemas): RegisterSchemaCatalogInterface {
		$catalog = $this->createStub(RegisterSchemaCatalogInterface::class);
		$catalog->method('registers')->willReturn($registers);
		$catalog->method('schemas')->willReturn($schemas);
		return $catalog;
	}
}//end class
