<?php

/**
 * ODataService: the service document, $metadata and an entity set page, read with the caller's rights.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\OData;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.MissingReturn -- PHPUnit fixtures and tests; the signature IS the contract.
// phpcs:disable Squiz.Commenting.VariableComment.Missing -- typed mock fixtures; the declaration IS the description.

use DateTime;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\EncryptedFieldFilterException;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Service\Audit\PurposeRefusedException;
use OCA\OpenRegister\Kernel\Contracts\Core\ReadPurposeGuardInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Search\Service\OData\ODataReadRules;
use OCA\OpenRegister\Search\Service\OData\ODataRefusal;
use OCA\OpenRegister\Search\Service\OData\ODataEntityReads;
use OCA\OpenRegister\Search\Service\OData\ODataPageSearch;
use OCA\OpenRegister\Search\Service\OData\ODataReadablePairs;
use OCA\OpenRegister\Search\Service\OData\ODataService;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\PropertyRbacHandlerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class ODataServiceTest extends TestCase {
	private const ROOT = 'https://nc.example/index.php/apps/openregister/api/odata/';

	private RegisterMapperInterface&MockObject $registers;
	private SchemaMapperInterface&MockObject $schemas;
	private ObjectOperationsInterface&MockObject $objects;
	private PermissionHandlerInterface&MockObject $permissions;
	private PropertyRbacHandlerInterface&MockObject $propertyRbac;
	private Register $register;
	private Schema $meldingen;
	private Schema $geheim;

	protected function setUp(): void {
		$this->register = new Register();
		$this->register->setId(4);
		$this->register->setSlug('zaken');
		$this->register->setSchemas([12, 13]);

		$this->meldingen = self::schema(id: 12, slug: 'meldingen', properties: [
			'status' => ['type' => 'string'],
			'bedrag' => ['type' => 'number'],
			'gemeld' => ['type' => 'string', 'format' => 'date-time'],
			'bsn' => ['type' => 'string'],
			'adres' => ['type' => 'object'],
		]);
		$this->geheim = self::schema(id: 13, slug: 'geheim', properties: ['x' => ['type' => 'string']]);

		$this->registers = $this->createMock(RegisterMapperInterface::class);
		$this->registers->method('findAll')->willReturn([$this->register]);
		$this->registers->method('find')->willReturnCallback(
			function (string|int $id): Register {
				if (in_array($id, ['zaken', 4, '4'], true) === false) {
					throw new \RuntimeException('no');
				}

				return $this->register;
			}
		);

		$this->schemas = $this->createMock(SchemaMapperInterface::class);
		$byId = [12 => $this->meldingen, 13 => $this->geheim];
		$this->schemas->method('find')->willReturnCallback(fn (string|int $id): Schema => $byId[(int)$id] ?? throw new \RuntimeException('no'));
		$this->schemas->method('findBySlugInIds')->willReturnCallback(
			fn (string $slug): ?Schema => ['meldingen' => $this->meldingen, 'geheim' => $this->geheim][$slug] ?? null
		);

		$this->permissions = $this->createMock(PermissionHandlerInterface::class);
		$this->permissions->method('checkPermission')->willReturnCallback(
			function (Schema $schema): void {
				if ($schema->getSlug() === 'geheim') {
					throw new NotAuthorizedException('no');
				}
			}
		);

		// The caller may not read `bsn`.
		$this->propertyRbac = $this->createMock(PropertyRbacHandlerInterface::class);
		$this->propertyRbac->method('filterReadableProperties')->willReturnCallback(
			static function (Schema $schema, array $object): array {
				unset($object['bsn']);
				return $object;
			}
		);

		$this->objects = $this->createMock(ObjectOperationsInterface::class);
		$this->objects->method('buildSearchQuery')->willReturnCallback(
			static fn (array $requestParams): array => $requestParams
		);
	}

	private static function schema(int $id, string $slug, array $properties): Schema {
		$schema = new Schema();
		$schema->setId($id);
		$schema->setSlug($slug);
		$schema->setProperties($properties);

		return $schema;
	}

	private function service(?ReadPurposeGuardInterface $guard=null): ODataService {
		$reads = new ODataEntityReads(
			rules: new ODataReadRules(
				permissions: new \OCA\OpenRegister\Service\Rbac\SchemaPermissionCheck($this->permissions),
				propertyRbac: new \OCA\OpenRegister\Service\Rbac\PropertyReadRules($this->propertyRbac),
				masks: new \OCA\OpenRegister\Service\Rbac\ExplicitRevealMasks(),
				purposeGuard: $guard === null ? null : new \OCA\OpenRegister\Service\Rbac\ReadPurposeCheck($guard)
			)
		);

		return new ODataService(
			pairs: new ODataReadablePairs(registers: $this->registers, schemas: $this->schemas, reads: $reads),
			pages: new ODataPageSearch(objects: $this->objects),
			reads: $reads
		);
	}

	private static function object(string $uuid, array $data): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setObject($data);
		$object->setCreated(new DateTime('2026-01-05T10:00:00+00:00'));
		$object->setUpdated(new DateTime('2026-02-01T08:30:00+00:00'));
		$object->setOwner('medewerker-1');

		return $object;
	}

	public function testTheServiceDocumentListsOnlyTheSchemasTheCallerMayRead(): void {
		$document = $this->service()->serviceDocument(serviceRoot: self::ROOT);

		$this->assertSame(self::ROOT.'$metadata', $document['@odata.context']);
		$this->assertSame([['name' => 'zaken_meldingen', 'kind' => 'EntitySet', 'url' => 'zaken/meldingen']], $document['value']);
	}

	public function testASchemaWhosePurposeIsNotAcceptedIsLeftOutOfTheServiceDocument(): void {
		$guard = $this->createMock(ReadPurposeGuardInterface::class);
		$guard->method('allows')->willReturn(false);

		$this->assertSame([], $this->service(guard: $guard)->serviceDocument(serviceRoot: self::ROOT)['value']);
	}

	public function testMetadataDescribesTheReadableEntitySetsWithTypedScalarProperties(): void {
		$xml = $this->service()->metadata();

		$this->assertStringContainsString('<EntityType Name="zaken_meldingen" OpenType="true"><Key><PropertyRef Name="id"/></Key>', $xml);
		$this->assertStringContainsString('<Property Name="bedrag" Type="Edm.Double"/>', $xml);
		$this->assertStringContainsString('<Property Name="gemeld" Type="Edm.DateTimeOffset"/>', $xml);
		$this->assertStringContainsString('<Property Name="created" Type="Edm.DateTimeOffset"/>', $xml);
		$this->assertStringContainsString('<EntitySet Name="zaken_meldingen" EntityType="OpenRegister.zaken_meldingen"/>', $xml);
		$this->assertStringNotContainsString('adres', $xml);
		$this->assertStringNotContainsString('geheim', $xml);
		$this->assertNotFalse(simplexml_load_string($xml));
	}

	public function testAPageTranslatesTheFilterRunsTheRbacSearchAndDropsUnreadableProperties(): void {
		$this->objects->expects($this->once())->method('searchObjectsPaginated')
			->with(
				$this->callback(static fn (array $query): bool => $query['status'] === 'nieuw'
					&& $query['@self'] === ['created' => ['gt' => '2026-01-01']]
					&& $query['_limit'] === 100
					&& $query['_offset'] === 0),
				true,
				true
			)
			->willReturn(['results' => [self::object(uuid: 'u-1', data: ['status' => 'nieuw', 'bedrag' => 12.5, 'bsn' => '123456782'])], 'total' => 250]);

		$page = $this->service()->entitySet(
			address: ['root' => self::ROOT, 'register' => 'zaken', 'schema' => 'meldingen'],
			params: ['$filter' => "status eq 'nieuw' and created gt 2026-01-01"]
		);

		$this->assertSame(self::ROOT.'$metadata#zaken_meldingen', $page['@odata.context']);
		$this->assertSame(250, $page['@odata.count']);
		$this->assertSame(
			[[
				'id' => 'u-1',
				'status' => 'nieuw',
				'bedrag' => 12.5,
				'created' => '2026-01-05T10:00:00+00:00',
				'updated' => '2026-02-01T08:30:00+00:00',
				'owner' => 'medewerker-1',
				'organisation' => null,
			]],
			$page['value']
		);
		$this->assertSame(
			self::ROOT.'zaken/meldingen?$filter='.rawurlencode("status eq 'nieuw' and created gt 2026-01-01").'&$skip=100',
			$page['@odata.nextLink']
		);
	}

	public function testSelectPicksTheColumnsAndAnUnreadableOneStaysAbsent(): void {
		$this->objects->method('searchObjectsPaginated')
			->willReturn(['results' => [self::object(uuid: 'u-1', data: ['status' => 'nieuw', 'bsn' => '123456782'])], 'total' => 1]);

		$page = $this->service()->entitySet(address: ['root' => self::ROOT, 'register' => 'zaken', 'schema' => 'meldingen'], params: ['$select' => 'status,bsn']);

		$this->assertSame([['id' => 'u-1', 'status' => 'nieuw']], $page['value']);
		$this->assertSame(self::ROOT.'$metadata#zaken_meldingen(status,bsn)', $page['@odata.context']);
		$this->assertArrayNotHasKey('@odata.nextLink', $page);
	}

	/**
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-odata-service-and-metadata-documents-read-the-schemas-in-one-query
	 */
	public function testTheServiceAndMetadataDocumentsPreloadEveryRegisterSchemaOnce(): void {
		$other = new Register();
		$other->setId(5);
		$other->setSlug('meldingen-register');
		$other->setSchemas([12, '13', 'a-slug', null]);
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('findAll')->willReturn([$this->register, $other]);
		$this->registers = $registers;
		$this->schemas->expects($this->exactly(2))->method('preloadFiltered')->with([12, 13]);

		$this->service()->serviceDocument(serviceRoot: self::ROOT);
		$this->service()->metadata();
	}

	public function testSelectingANameTheSchemaDoesNotHaveIsABadRequest(): void {
		$this->objects->expects($this->never())->method('searchObjectsPaginated');

		try {
			$this->service()->entitySet(address: ['root' => self::ROOT, 'register' => 'zaken', 'schema' => 'meldingen'], params: ['$select' => 'onbekend']);
			$this->fail('expected a refusal');
		} catch (ODataRefusal $refusal) {
			$this->assertSame(400, $refusal->status);
			$this->assertSame('BadRequest', $refusal->body['error']['code']);
		}
	}

	public function testAnUnreadableOrUnknownEntitySetIsNotFound(): void {
		$this->objects->expects($this->never())->method('searchObjectsPaginated');
		foreach ([['zaken', 'geheim'], ['zaken', 'onbekend'], ['elders', 'meldingen']] as [$register, $schema]) {
			try {
				$this->service()->entitySet(address: ['root' => self::ROOT, 'register' => $register, 'schema' => $schema], params: []);
				$this->fail('expected a refusal for '.$register.'/'.$schema);
			} catch (ODataRefusal $refusal) {
				$this->assertSame(404, $refusal->status);
			}
		}
	}

	public function testAMalformedFilterIsABadRequestBeforeAnythingIsRead(): void {
		$this->objects->expects($this->never())->method('searchObjectsPaginated');
		$this->expectException(ODataRefusal::class);
		$this->expectExceptionMessage('"or" is not supported');

		$this->service()->entitySet(
			address: ['root' => self::ROOT, 'register' => 'zaken', 'schema' => 'meldingen'],
			params: ['$filter' => "status eq 'a' or status eq 'b'"]
		);
	}

	public function testNextLinkPagesThroughEverythingWithoutTopAndStopsAtTheRequestedTop(): void {
		$this->assertSame('$skip=200', ODataService::nextLink(options: ['top' => null, 'skip' => 100, 'limit' => 100, 'total' => 250], params: []));
		$this->assertNull(ODataService::nextLink(options: ['top' => null, 'skip' => 200, 'limit' => 100, 'total' => 250], params: []));
		$this->assertNull(ODataService::nextLink(options: ['top' => 10, 'skip' => 0, 'limit' => 10, 'total' => 250], params: ['$top' => '10']));
		$this->assertSame(
			'$orderby=naam&$top=1500&$skip=1000',
			ODataService::nextLink(options: ['top' => 2500, 'skip' => 0, 'limit' => 1000, 'total' => 50000], params: ['$orderby' => 'naam', '$top' => '2500'])
		);
	}

	public function testARowArrayAnswersFromItsSelfBlockAndFallsBackToItsUuidThenItsId(): void {
		$this->objects->method('searchObjectsPaginated')->willReturn([
			'results' => [
				[
					'status' => 'nieuw',
					'bsn' => '123456782',
					'@self' => ['id' => 'self-id', 'uuid' => 'self-uuid', 'created' => '2026-01-05T10:00:00+00:00', 'owner' => 'medewerker-2', 'organisation' => 'org-1'],
				],
				['status' => 'open', '@self' => ['uuid' => 'self-uuid-2']],
				['id' => 'row-id', 'status' => 'gesloten', '@self' => 'not-a-block'],
				'not-a-row',
			],
			'total' => 4,
		]);

		$page = $this->service()->entitySet(address: ['root' => self::ROOT, 'register' => 'zaken', 'schema' => 'meldingen'], params: []);

		$this->assertSame(
			[
				[
					'id' => 'self-id',
					'status' => 'nieuw',
					'created' => '2026-01-05T10:00:00+00:00',
					'updated' => null,
					'owner' => 'medewerker-2',
					'organisation' => 'org-1',
				],
				['id' => 'self-uuid-2', 'status' => 'open', 'created' => null, 'updated' => null, 'owner' => null, 'organisation' => null],
				['id' => 'row-id', 'status' => 'gesloten', 'created' => null, 'updated' => null, 'owner' => null, 'organisation' => null],
				['id' => '', 'created' => null, 'updated' => null, 'owner' => null, 'organisation' => null],
			],
			$page['value']
		);
	}

	public function testAFilterOnAnEncryptedPropertyIsABadRequest(): void {
		$this->objects->method('searchObjectsPaginated')->willThrowException(new EncryptedFieldFilterException(property: 'bsn'));

		try {
			$this->service()->entitySet(address: ['root' => self::ROOT, 'register' => 'zaken', 'schema' => 'meldingen'], params: ['$filter' => "bsn eq '1'"]);
			$this->fail('expected a refusal');
		} catch (ODataRefusal $refusal) {
			$this->assertSame(400, $refusal->status);
			$this->assertSame('BadRequest', $refusal->body['error']['code']);
			$this->assertSame((new EncryptedFieldFilterException(property: 'bsn'))->getMessage(), $refusal->body['error']['message']);
		}
	}

	public function testAnEntitySetWhosePurposeIsRefusedAnswersThePurposeRefusalBeforeAnythingIsRead(): void {
		$this->objects->expects($this->never())->method('searchObjectsPaginated');
		$refused = new PurposeRefusedException(rule: PurposeRefusedException::RULE_MISSING, reason: 'Geef een doel op.');
		$guard = $this->createMock(ReadPurposeGuardInterface::class);
		$guard->method('enforce')->willThrowException($refused);

		try {
			$this->service(guard: $guard)->entitySet(address: ['root' => self::ROOT, 'register' => 'zaken', 'schema' => 'meldingen'], params: []);
			$this->fail('expected a refusal');
		} catch (ODataRefusal $refusal) {
			$this->assertSame(403, $refusal->status);
			$this->assertSame($refused->toResponseBody(), $refusal->body);
		}
	}
}
