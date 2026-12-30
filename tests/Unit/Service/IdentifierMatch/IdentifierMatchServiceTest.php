<?php

/**
 * IdentifierMatchServiceTest.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\IdentifierMatch
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/semantic-schema-references/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\IdentifierMatch;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\SemanticProvidersInterface;
use OCA\OpenRegister\Service\DeepLinkResolverInterface;
use OCA\OpenRegister\Service\IdentifierMatch\IdentifierMatchAudit;
use OCA\OpenRegister\Service\IdentifierMatch\IdentifierMatchOptions;
use OCA\OpenRegister\Service\IdentifierMatch\IdentifierMatchReads;
use OCA\OpenRegister\Service\IdentifierMatch\IdentifierMatchService;
use OCA\OpenRegister\Service\IdentifierMatch\IdentifierQuery;
use OCA\OpenRegister\Service\Rbac\ExplicitRevealInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * The identifier match: which rows it answers, and that it answers nothing more than where they live.
 *
 * @spec openspec/specs/semantic-schema-references/spec.md
 */
#[CoversClass(IdentifierMatchService::class)]
#[CoversClass(IdentifierQuery::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[CoversClass(\OCA\OpenRegister\Service\IdentifierMatch\IdentifierLookup::class)]
#[CoversClass(\OCA\OpenRegister\Service\IdentifierMatch\IdentifierMatchOptions::class)]
#[CoversClass(\OCA\OpenRegister\Service\IdentifierMatch\IdentifierMatchReads::class)]
class IdentifierMatchServiceTest extends TestCase {

	private const REQUESTER = 'https://openregister.app/ns#Requester';

	private const BSN = '999993653';

	private const UUID = '11111111-2222-3333-4444-555555555555';

	/**
	 * The semantic provider list.
	 *
	 * @var SemanticProvidersInterface&MockObject
	 */
	private SemanticProvidersInterface $providers;

	/**
	 * The schema mapper behind the catalogue.
	 *
	 * @var SchemaMapperInterface&MockObject
	 */
	private SchemaMapperInterface $schemas;

	/**
	 * The object read.
	 *
	 * @var ObjectOperationsInterface&MockObject
	 */
	private ObjectOperationsInterface $objects;

	/**
	 * The service under test.
	 *
	 * @var IdentifierMatchService
	 */
	private IdentifierMatchService $service;

	/**
	 * Wire the service over mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->providers = $this->createMock(SemanticProvidersInterface::class);
		$this->schemas   = $this->createMock(SchemaMapperInterface::class);
		$this->objects   = $this->createMock(ObjectOperationsInterface::class);
		$catalog         = $this->createMock(SchemaCatalogInterface::class);
		$catalog->method('schemas')->willReturn($this->schemas);

		$this->service = new IdentifierMatchService(
			reads: new IdentifierMatchReads(providers: $this->providers, catalog: $catalog, objectService: $this->objects),
			logger: new NullLogger()
		);
	}//end setUp()

	/**
	 * A provider row as the semantic provider list returns it.
	 *
	 * @param array<string, mixed> $overrides Fields to replace.
	 *
	 * @return array<string, mixed>
	 */
	private static function provider(array $overrides=[]): array {
		return array_replace(
			[
				'uri' => self::REQUESTER,
				'register' => 3,
				'registerSlug' => 'dossiq',
				'schema' => 7,
				'schemaSlug' => 'brp-person',
				'appId' => 'dossiq',
				'available' => true,
				'reason' => null,
			],
			$overrides
		);
	}//end provider()

	/**
	 * A requester schema whose BSN property has the given definition.
	 *
	 * @param array<string, mixed> $bsnDefinition The BSN property's definition.
	 *
	 * @return Schema
	 */
	private static function schema(array $bsnDefinition=['type' => 'string', 'x-openregister-identifier' => 'bsn']): Schema {
		$schema = new Schema();
		$schema->setProperties(['citizenServiceNumber' => $bsnDefinition, 'name' => ['type' => 'string']]);
		return $schema;
	}//end schema()

	/**
	 * A requester row carrying the given BSN.
	 *
	 * @param string $bsn The stored BSN.
	 *
	 * @return ObjectEntity
	 */
	private static function row(string $bsn=self::BSN): ObjectEntity {
		$row = new ObjectEntity();
		$row->setUuid(self::UUID);
		$row->setName('Anna de Vries');
		$row->setObject(['citizenServiceNumber' => $bsn, 'name' => 'Anna de Vries']);
		return $row;
	}//end row()

	/**
	 * A matching row answers where it lives and its name, read without RBAC but with organisation scoping.
	 *
	 * @return void
	 */
	public function testAMatchingRowAnswersOnlyWhereItLives(): void {
		$this->providers->method('list')->willReturn([self::provider()]);
		$this->schemas->method('find')->willReturn(self::schema());
		$this->objects->expects($this->once())->method('findAll')
			->with(
				$this->callback(
					static fn (array $config): bool => $config['filters'] === ['register' => 3, 'schema' => 7, 'citizenServiceNumber' => self::BSN]
				),
				false,
				true
			)
			->willReturn([self::row()]);

		$matches = $this->service->findByIdentifier(identifier: 'bsn', value: self::BSN, kindUris: [self::REQUESTER]);

		$expected = [[
			'app' => 'dossiq',
			'register' => 'dossiq',
			'schema' => 'brp-person',
			'id' => self::UUID,
			'displayName' => 'Anna de Vries',
		]];
		$this->assertSame($expected, $matches);
		$this->assertStringNotContainsString(self::BSN, (string) json_encode($matches));
	}//end testAMatchingRowAnswersOnlyWhereItLives()

	/**
	 * A row of an organisation the account is not a member of is not answered: the read keeps organisation scoping on, so the row never reaches the matcher.
	 *
	 * @return void
	 */
	public function testAnotherTenantsRowIsNotAnswered(): void {
		$this->providers->method('list')->willReturn([self::provider()]);
		$this->schemas->method('find')->willReturn(self::schema());
		$this->objects->expects($this->once())->method('findAll')
			->with($this->anything(), false, true)
			->willReturn([]);

		$matches = $this->service->findByIdentifier(identifier: 'bsn', value: self::BSN, kindUris: [self::REQUESTER]);

		$this->assertSame(expected: [], actual: $matches);
	}//end testAnotherTenantsRowIsNotAnswered()

	/**
	 * A match carries the owning app's page when that app claimed the register and schema, resolved from the uuid only.
	 *
	 * @return void
	 */
	public function testAMatchCarriesTheOwningAppsPage(): void {
		$this->providers->method('list')->willReturn([self::provider()]);
		$this->schemas->method('find')->willReturn(self::schema());
		$this->objects->method('findAll')->willReturn([self::row()]);

		$deepLinks = $this->createMock(DeepLinkResolverInterface::class);
		$deepLinks->expects($this->once())->method('resolveUrl')
			->with(3, 7, ['uuid' => self::UUID, 'id' => self::UUID, 'register' => '3', 'schema' => '7'])
			->willReturn('/apps/dossiq/contacts/' . self::UUID);

		$matches = $this->serviceWith(deepLinks: $deepLinks)->findByIdentifier(identifier: 'bsn', value: self::BSN, kindUris: [self::REQUESTER]);

		$this->assertSame('/apps/dossiq/contacts/' . self::UUID, $matches[0]['url']);
		$this->assertStringNotContainsString(self::BSN, (string) json_encode($matches));
	}//end testAMatchCarriesTheOwningAppsPage()

	/**
	 * Without a claimed page, or with a template that asks for a field of the row, a match carries no url.
	 *
	 * @return void
	 */
	public function testAMatchWithoutAPageCarriesNoUrl(): void {
		$this->providers->method('list')->willReturn([self::provider()]);
		$this->schemas->method('find')->willReturn(self::schema());
		$this->objects->method('findAll')->willReturn([self::row()]);

		$deepLinks = $this->createMock(DeepLinkResolverInterface::class);
		$deepLinks->method('resolveUrl')->willReturnOnConsecutiveCalls(null, '/apps/dossiq/people/{citizenServiceNumber}');

		$service = $this->serviceWith(deepLinks: $deepLinks);
		$this->assertArrayNotHasKey('url', $service->findByIdentifier(identifier: 'bsn', value: self::BSN, kindUris: [self::REQUESTER])[0]);
		$this->assertArrayNotHasKey('url', $service->findByIdentifier(identifier: 'bsn', value: self::BSN, kindUris: [self::REQUESTER])[0]);
	}//end testAMatchWithoutAPageCarriesNoUrl()

	/**
	 * The service with a deep link resolver.
	 *
	 * @param DeepLinkResolverInterface $deepLinks The resolver.
	 *
	 * @return IdentifierMatchService
	 */
	private function serviceWith(DeepLinkResolverInterface $deepLinks): IdentifierMatchService {
		$catalog = $this->createMock(SchemaCatalogInterface::class);
		$catalog->method('schemas')->willReturn($this->schemas);

		return new IdentifierMatchService(
			reads: new IdentifierMatchReads(providers: $this->providers, catalog: $catalog, objectService: $this->objects),
			logger: new NullLogger(),
			options: new IdentifierMatchOptions(deepLinks: $deepLinks)
		);
	}//end serviceWith()

	/**
	 * An unknown kind, a blank value and an overlong value read nothing.
	 *
	 * @return void
	 */
	public function testAnUnknownKindOrUnusableValueReadsNothing(): void {
		$this->providers->expects($this->never())->method('list');
		$this->objects->expects($this->never())->method('findAll');

		$this->assertSame([], $this->service->findByIdentifier(identifier: 'iban', value: self::BSN, kindUris: [self::REQUESTER]));
		$this->assertSame([], $this->service->findByIdentifier(identifier: 'bsn', value: '  ', kindUris: [self::REQUESTER]));
		$overlong = str_repeat('9', 65);
		$this->assertSame([], $this->service->findByIdentifier(identifier: 'bsn', value: $overlong, kindUris: [self::REQUESTER]));
	}//end testAnUnknownKindOrUnusableValueReadsNothing()

	/**
	 * Unavailable providers, providers of another kind and unplaced schemas are skipped.
	 *
	 * @return void
	 */
	public function testUnavailableOtherKindAndUnplacedProvidersAreSkipped(): void {
		$this->providers->method('list')->willReturn(
			[
				self::provider(overrides: ['available' => false, 'reason' => 'app-disabled']),
				self::provider(overrides: ['uri' => 'https://openregister.app/ns#Case', 'schema' => 8]),
				self::provider(overrides: ['register' => null, 'schema' => 9]),
			]
		);
		$this->schemas->expects($this->never())->method('find');
		$this->objects->expects($this->never())->method('findAll');

		$this->assertSame([], $this->service->findByIdentifier(identifier: 'bsn', value: self::BSN, kindUris: [self::REQUESTER]));
	}//end testUnavailableOtherKindAndUnplacedProvidersAreSkipped()

	/**
	 * A property without the annotation is not searched.
	 *
	 * @return void
	 */
	public function testAPropertyWithoutTheAnnotationIsNotSearched(): void {
		$this->providers->method('list')->willReturn([self::provider()]);
		$this->schemas->method('find')->willReturn(self::schema(bsnDefinition: ['type' => 'string']));
		$this->objects->expects($this->never())->method('findAll');

		$this->assertSame([], $this->service->findByIdentifier(identifier: 'bsn', value: self::BSN, kindUris: [self::REQUESTER]));
	}//end testAPropertyWithoutTheAnnotationIsNotSearched()

	/**
	 * A property annotated with another identifier kind is not searched.
	 *
	 * @return void
	 */
	public function testAnotherKindOfIdentifierIsNotSearched(): void {
		$this->providers->method('list')->willReturn([self::provider()]);
		$this->schemas->method('find')->willReturn(self::schema());
		$this->objects->expects($this->never())->method('findAll');

		$this->assertSame([], $this->service->findByIdentifier(identifier: 'kvk', value: self::BSN, kindUris: [self::REQUESTER]));
	}//end testAnotherKindOfIdentifierIsNotSearched()

	/**
	 * A row whose value is not exactly the number, and a non-entity, are left out.
	 *
	 * @return void
	 */
	public function testARowWhoseValueIsNotExactlyTheNumberIsLeftOut(): void {
		$this->providers->method('list')->willReturn([self::provider()]);
		$this->schemas->method('find')->willReturn(self::schema());
		$this->objects->method('findAll')->willReturn([self::row(bsn: '0' . self::BSN), ['not' => 'an entity']]);

		$this->assertSame([], $this->service->findByIdentifier(identifier: 'bsn', value: self::BSN, kindUris: [self::REQUESTER]));
	}//end testARowWhoseValueIsNotExactlyTheNumberIsLeftOut()

	/**
	 * A provider whose read fails answers no match for that provider only.
	 *
	 * @return void
	 */
	public function testAFailingProviderAnswersNoMatchForItOnly(): void {
		$this->providers->method('list')->willReturn(
			[self::provider(), self::provider(overrides: ['schema' => 8, 'schemaSlug' => 'customer', 'appId' => 'shillinq'])]
		);
		$this->schemas->method('find')->willReturnCallback(
			static function (int|string $id): Schema {
				if ($id === 7) {
					throw new RuntimeException('gone');
				}

				return self::schema();
			}
		);
		$this->objects->method('findAll')->willReturn([self::row()]);

		$matches = $this->service->findByIdentifier(identifier: 'bsn', value: self::BSN, kindUris: [self::REQUESTER]);

		$this->assertCount(1, $matches);
		$this->assertSame('shillinq', $matches[0]['app']);
	}//end testAFailingProviderAnswersNoMatchForItOnly()

	/**
	 * A reveal-only identifier (dossiq's BSN) is read as trusted server code, so the filter is not refused.
	 *
	 * Measured live, NC 34 with dossiq: without it the read threw
	 * ExplicitRevealQueryException and the seam answered no match.
	 *
	 * @return void
	 */
	public function testARevealOnlyIdentifierIsReadAsTrustedServerCode(): void {
		$this->providers->method('list')->willReturn([self::provider()]);
		$this->schemas->method('find')->willReturn(
			self::schema(
				bsnDefinition: [
					'type' => 'string',
					'x-openregister-identifier' => 'bsn',
					'authorization' => ['read' => [['group' => 'sensitive']], 'reveal' => 'explicit'],
				]
			)
		);
		$trusted = false;
		$reveal  = $this->createMock(ExplicitRevealInterface::class);
		$reveal->expects($this->once())->method('trustedDuring')->willReturnCallback(
			static function (callable $operation) use (&$trusted): mixed {
				$trusted = true;
				try {
					return $operation();
				} finally {
					$trusted = false;
				}
			}
		);
		$this->objects->expects($this->once())->method('findAll')->willReturnCallback(
			static function () use (&$trusted): array {
				if ($trusted === false) {
					throw new RuntimeException('citizenServiceNumber is shown only on request');
				}

				return [self::row()];
			}
		);
		$audit = $this->createMock(IdentifierMatchAudit::class);
		$audit->expects($this->once())->method('record')->willReturn(true);
		$catalog = $this->createMock(SchemaCatalogInterface::class);
		$catalog->method('schemas')->willReturn($this->schemas);
		$service = new IdentifierMatchService(
			reads: new IdentifierMatchReads(providers: $this->providers, catalog: $catalog, objectService: $this->objects),
			logger: new NullLogger(),
			options: new IdentifierMatchOptions(explicitReveal: $reveal, audit: $audit)
		);

		$matches = $service->findByIdentifier(identifier: 'bsn', value: self::BSN, kindUris: [self::REQUESTER], callingApp: 'pipelinq');

		$this->assertCount(1, $matches);
		$this->assertSame(self::UUID, $matches[0]['id']);
		$this->assertStringNotContainsString(self::BSN, (string) json_encode($matches));
	}//end testARevealOnlyIdentifierIsReadAsTrustedServerCode()
}//end class
