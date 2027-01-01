<?php

/**
 * The processing purpose mapper against the table the app's migrations create.
 *
 * The purpose services mock this mapper, so its queries only ran on mocked
 * query builders. These tests run them as SQL on the migrated
 * `openregister_processing_purposes` table: one purpose by id, code or uuid,
 * a reference resolved by code first and uuid second, the listing in code
 * order narrowed by status and organisation, and the insert and update stamps.
 *
 * It needs a Nextcloud server's classes for the migrated table, like the other
 * MigratedSqliteDatabase tests, so it runs in CI and not in a bare clone.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\ProcessingPurpose;
use OCA\OpenRegister\Db\ProcessingPurposeMapper;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\ProcessingPurposeMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\ProcessingPurpose::class)]
#[UsesClass(\OCA\OpenRegister\Db\NewRowStamps::class)]
#[UsesClass(\OCA\OpenRegister\Db\LinkColumn::class)]
#[UsesTrait(\OCA\OpenRegister\Db\SelectByColumnTrait::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class ProcessingPurposeMapperMigratedTest extends TestCase {

	private ProcessingPurposeMapper $mapper;

	/**
	 * Purpose uuids by code, as stored.
	 *
	 * @var array<string, string>
	 */
	private array $uuids = [];

	protected function setUp(): void {
		$database     = new MigratedSqliteDatabase($this, ['openregister_processing_purposes']);
		$this->mapper = new ProcessingPurposeMapper(db: $database->idbConnection());

		// [code, status, organisation], stored out of code order.
		$rows = [
			['wmo', ProcessingPurpose::STATUS_ACTIVE, 'org-1'],
			['bijstand', ProcessingPurpose::STATUS_RETIRED, 'org-1'],
			['parkeren', ProcessingPurpose::STATUS_ACTIVE, 'org-2'],
			['afval', ProcessingPurpose::STATUS_ACTIVE, 'org-1'],
		];
		foreach ($rows as [$code, $status, $organisation]) {
			$purpose = new ProcessingPurpose();
			$purpose->setCode($code);
			$purpose->setName('Purpose ' . $code);
			$purpose->setStatus($status);
			$purpose->setOrganisationId($organisation);
			$this->uuids[$code] = (string) $this->mapper->insert($purpose)->getUuid();
		}
	}//end setUp()

	/**
	 * The codes of the given purposes, in the order they came back.
	 *
	 * @param ProcessingPurpose[] $purposes The purposes.
	 *
	 * @return string[]
	 */
	private static function codes(array $purposes): array {
		return array_map(static fn (ProcessingPurpose $purpose): string => (string) $purpose->getCode(), $purposes);
	}//end codes()

	/**
	 * One purpose by id, code and uuid; a reference resolves by code, then by uuid.
	 *
	 * @return void
	 */
	public function testFindOne(): void {
		$this->assertSame(36, strlen($this->uuids['wmo']));

		$wmo = $this->mapper->findByCode(code: 'wmo');
		$this->assertSame('Purpose wmo', $wmo?->getName());
		$this->assertSame('wmo', $this->mapper->find(id: (int) $wmo->getId())->getCode());
		$this->assertSame('afval', $this->mapper->findByUuid(uuid: $this->uuids['afval'])?->getCode());
		$this->assertNull($this->mapper->findByCode(code: 'none'));
		$this->assertNull($this->mapper->findByUuid(uuid: 'none'));

		$this->assertSame('parkeren', $this->mapper->resolveReference(reference: 'parkeren')?->getCode());
		$this->assertSame('parkeren', $this->mapper->resolveReference(reference: $this->uuids['parkeren'])?->getCode());
		$this->assertNull($this->mapper->resolveReference(reference: ''));
		$this->assertNull($this->mapper->resolveReference(reference: 'none'));
	}//end testFindOne()

	/**
	 * A code that equals another purpose's uuid resolves to the purpose with that code.
	 *
	 * @return void
	 */
	public function testResolveReferencePrefersCode(): void {
		$shadow = new ProcessingPurpose();
		$shadow->setCode($this->uuids['wmo']);
		$shadow->setName('Shadow');
		$this->mapper->insert($shadow);

		$this->assertSame('Shadow', $this->mapper->resolveReference(reference: $this->uuids['wmo'])?->getName());
	}//end testResolveReferencePrefersCode()

	/**
	 * The listing in code order, narrowed by status and organisation; blank filters are ignored.
	 *
	 * @return void
	 */
	public function testFindAll(): void {
		$this->assertSame(['afval', 'bijstand', 'parkeren', 'wmo'], self::codes($this->mapper->findAll()));
		$this->assertSame(['afval', 'parkeren', 'wmo'], self::codes($this->mapper->findAll(status: ProcessingPurpose::STATUS_ACTIVE)));
		$this->assertSame(['afval', 'wmo'], self::codes($this->mapper->findAll(status: ProcessingPurpose::STATUS_ACTIVE, organisationId: 'org-1')));
		$this->assertSame(['afval', 'bijstand', 'parkeren', 'wmo'], self::codes($this->mapper->findAll(status: '', organisationId: '')));
	}//end testFindAll()

	/**
	 * Update stamps the update time.
	 *
	 * @return void
	 */
	public function testUpdateStamps(): void {
		$purpose = $this->mapper->findByCode(code: 'wmo');
		$this->assertNotNull($purpose?->getCreated());

		$purpose->setStatus(ProcessingPurpose::STATUS_RETIRED);
		$purpose->setUpdated(null);
		$this->mapper->update($purpose);

		$read = $this->mapper->findByCode(code: 'wmo');
		$this->assertSame(ProcessingPurpose::STATUS_RETIRED, $read?->getStatus());
		$this->assertNotNull($read->getUpdated());
	}//end testUpdateStamps()
}//end class
