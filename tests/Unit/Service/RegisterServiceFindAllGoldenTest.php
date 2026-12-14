<?php

/**
 * RegisterService::findAll() and searchRegistersSerialized() hand the mapper the same query.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/register-service-extensions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterListing;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\FileService;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Service\RegisterSearch;
use OCA\OpenRegister\Service\RegisterService;
use OCA\OpenRegister\Service\RegisterServiceHelpers;
use OCA\OpenRegister\Service\RegisterServiceStorage;
use OCA\OpenRegister\Service\Serializer\RegisterSerializer;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Pins the mapper arguments, including the multitenancy flag, of the register list methods.
 */
class RegisterServiceFindAllGoldenTest extends TestCase {

	/**
	 * The register mapper double.
	 *
	 * @var RegisterMapper&MockObject
	 */
	private RegisterMapper&MockObject $registerMapper;

	/**
	 * The listing each mapper findListed() call received.
	 *
	 * @var array<int, RegisterListing>
	 */
	private array $calls = [];

	/**
	 * The service under test.
	 *
	 * @var RegisterService
	 */
	private RegisterService $service;

	/**
	 * Build the service with a recording register mapper.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->registerMapper = $this->createMock(RegisterMapper::class);
		$this->registerMapper->method('findListed')->willReturnCallback(
			function (RegisterListing $listing): array {
				$this->calls[] = $listing;
				$register = new Register();
				$register->setId(1);
				$register->setTitle('One');

				return [$register];
			}
		);
		$schemaMapper = $this->createMock(SchemaMapper::class);
		$logger = $this->createMock(LoggerInterface::class);

		$this->service = new RegisterService(
			storage: new RegisterServiceStorage(db: $this->createMock(IDBConnection::class), catalog: new \OCA\OpenRegister\Db\SchemaCatalog(registers: $this->registerMapper, schemas: $schemaMapper, tables: $this->createMock(\OCA\OpenRegister\Db\MagicMapperInterface::class))),
			helpers: new RegisterServiceHelpers($this->createMock(FileService::class), new RegisterSerializer($schemaMapper, $logger)),
			organisationService: $this->createMock(OrganisationService::class),
			logger: $logger
		);
	}//end setUp()

	/**
	 * No limit asks the mapper for every row; the multitenancy flag is handed on as given.
	 *
	 * @return void
	 */
	public function testFindAllHandsTheMapperTheQuery(): void {
		$this->service->findAll();
		$this->service->findAll(limit: 10, offset: 5, filters: ['title' => 'x'], searchConditions: ['a = :a'], searchParams: ['a' => 1], _multitenancy: false);
		$this->service->findAll(filters: null, searchConditions: null, searchParams: null);

		$this->assertSame(
			[
				[ListQuery::UNBOUNDED, 0, [], [], [], true],
				[10, 5, ['title' => 'x'], ['a = :a'], ['a' => 1], false],
				[ListQuery::UNBOUNDED, 0, [], [], [], true],
			],
			$this->normalised()
		);
	}//end testFindAllHandsTheMapperTheQuery()

	/**
	 * The serialized list runs the same query and serializes every register.
	 *
	 * @return void
	 */
	public function testSearchRegistersSerializedHandsTheMapperTheQuery(): void {
		$search = new RegisterSearch(query: new ListQuery(limit: 3, offset: 0, filters: ['slug' => 's']));
		$out    = $this->service->searchRegistersSerialized(search: $search, _multitenancy: false);

		$this->assertSame([[3, 0, ['slug' => 's'], [], [], false]], $this->normalised());
		$this->assertSame(1, $out[0]['id']);
	}//end testSearchRegistersSerializedHandsTheMapperTheQuery()

	/**
	 * The recorded listings as their page, column filters, search conditions,
	 * search parameters and organisation filter.
	 *
	 * @return array<int, array<int, mixed>> One list of six values per call.
	 */
	private function normalised(): array {
		return array_map(
			static fn (RegisterListing $listing): array => [
				$listing->query->limit,
				$listing->query->offset,
				$listing->query->filters,
				$listing->searchConditions,
				$listing->searchParams,
				$listing->multitenancy,
			],
			$this->calls
		);
	}//end normalised()
}//end class
