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
 * @spec openspec/changes/identifier-match-seam/specs/semantic-schema-references/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\IdentifierMatch;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\SemanticProvidersInterface;
use OCA\OpenRegister\Service\Calculation\ReferenceTenantGuard;
use OCA\OpenRegister\Service\IdentifierMatch\IdentifierMatchService;
use OCA\OpenRegister\Service\IdentifierMatch\IdentifierQuery;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * The identifier match: which rows it answers, and that it answers nothing more than where they live.
 */
#[CoversClass(IdentifierMatchService::class)]
#[CoversClass(IdentifierQuery::class)]
class IdentifierMatchServiceTest extends TestCase {

	private const REQUESTER = 'https://openregister.app/ns#Requester';

	private const BSN = '999993653';

	/**
	 * @var SemanticProvidersInterface&MockObject
	 */
	private SemanticProvidersInterface $providers;

	/**
	 * @var SchemaMapperInterface&MockObject
	 */
	private SchemaMapperInterface $schemas;

	/**
	 * @var ObjectService&MockObject
	 */
	private ObjectService $objects;

	/**
	 * @var ReferenceTenantGuard&MockObject
	 */
	private ReferenceTenantGuard $guard;

	private IdentifierMatchService $service;

	protected function setUp(): void {
		$this->providers = $this->createMock(SemanticProvidersInterface::class);
		$this->schemas   = $this->createMock(SchemaMapperInterface::class);
		$this->objects   = $this->createMock(ObjectService::class);
		$this->guard     = $this->createMock(ReferenceTenantGuard::class);
		$catalog         = $this->createMock(SchemaCatalogInterface::class);
		$catalog->method('schemas')->willReturn($this->schemas);

		$this->service = new IdentifierMatchService(
			providers: $this->providers,
			catalog: $catalog,
			objectService: $this->objects,
			tenantGuard: $this->guard,
			logger: new NullLogger()
		);
	}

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
	}

	private static function schema(array $bsnDefinition=['type' => 'string', 'x-openregister-identifier' => 'bsn']): Schema {
		$schema = new Schema();
		$schema->setProperties(['citizenServiceNumber' => $bsnDefinition, 'name' => ['type' => 'string']]);
		return $schema;
	}

	private static function row(string $bsn=self::BSN): ObjectEntity {
		$row = new ObjectEntity();
		$row->setUuid('11111111-2222-3333-4444-555555555555');
		$row->setName('Anna de Vries');
		$row->setObject(['citizenServiceNumber' => $bsn, 'name' => 'Anna de Vries']);
		return $row;
	}

	public function testAMatchingRowAnswersOnlyWhereItLives(): void {
		$this->providers->method('list')->willReturn([self::provider()]);
		$this->schemas->method('find')->willReturn(self::schema());
		$this->objects->expects($this->once())->method('findAll')
			->with(
				$this->callback(static fn (array $config): bool => $config['filters'] === ['register' => 3, 'schema' => 7, 'citizenServiceNumber' => self::BSN]),
				false,
				false
			)
			->willReturn([self::row()]);
		$this->guard->method('admits')->willReturn(true);

		$matches = $this->service->findByIdentifier('bsn', self::BSN, [self::REQUESTER], 'org-1');

		$this->assertSame(
			[[
				'app' => 'dossiq',
				'register' => 'dossiq',
				'schema' => 'brp-person',
				'id' => '11111111-2222-3333-4444-555555555555',
				'displayName' => 'Anna de Vries',
			]],
			$matches
		);
		$this->assertStringNotContainsString(self::BSN, (string) json_encode($matches));
	}

	public function testAnUnknownKindOrUnusableValueReadsNothing(): void {
		$this->providers->expects($this->never())->method('list');
		$this->objects->expects($this->never())->method('findAll');

		$this->assertSame([], $this->service->findByIdentifier('iban', self::BSN, [self::REQUESTER]));
		$this->assertSame([], $this->service->findByIdentifier('bsn', '  ', [self::REQUESTER]));
		$this->assertSame([], $this->service->findByIdentifier('bsn', str_repeat('9', 65), [self::REQUESTER]));
	}

	public function testUnavailableOtherKindAndUnplacedProvidersAreSkipped(): void {
		$this->providers->method('list')->willReturn([
			self::provider(['available' => false, 'reason' => 'app-disabled']),
			self::provider(['uri' => 'https://openregister.app/ns#Case', 'schema' => 8]),
			self::provider(['register' => null, 'schema' => 9]),
		]);
		$this->schemas->expects($this->never())->method('find');
		$this->objects->expects($this->never())->method('findAll');

		$this->assertSame([], $this->service->findByIdentifier('bsn', self::BSN, [self::REQUESTER]));
	}

	public function testAPropertyWithoutTheAnnotationIsNotSearched(): void {
		$this->providers->method('list')->willReturn([self::provider()]);
		$this->schemas->method('find')->willReturn(self::schema(['type' => 'string']));
		$this->objects->expects($this->never())->method('findAll');

		$this->assertSame([], $this->service->findByIdentifier('bsn', self::BSN, [self::REQUESTER]));
	}

	public function testAnotherKindOfIdentifierIsNotSearched(): void {
		$this->providers->method('list')->willReturn([self::provider()]);
		$this->schemas->method('find')->willReturn(self::schema());
		$this->objects->expects($this->never())->method('findAll');

		$this->assertSame([], $this->service->findByIdentifier('kvk', self::BSN, [self::REQUESTER]));
	}

	public function testAnotherTenantsRowIsLeftOut(): void {
		$this->providers->method('list')->willReturn([self::provider()]);
		$this->schemas->method('find')->willReturn(self::schema());
		$this->objects->method('findAll')->willReturn([self::row()]);
		$this->guard->expects($this->once())->method('admits')
			->with('org-1', $this->isInstanceOf(ObjectEntity::class))
			->willReturn(false);

		$this->assertSame([], $this->service->findByIdentifier('bsn', self::BSN, [self::REQUESTER], 'org-1'));
	}

	public function testARowWhoseValueIsNotExactlyTheNumberIsLeftOut(): void {
		$this->providers->method('list')->willReturn([self::provider()]);
		$this->schemas->method('find')->willReturn(self::schema());
		$this->objects->method('findAll')->willReturn([self::row('0' . self::BSN), ['not' => 'an entity']]);
		$this->guard->expects($this->never())->method('admits');

		$this->assertSame([], $this->service->findByIdentifier('bsn', self::BSN, [self::REQUESTER]));
	}

	public function testAFailingProviderAnswersNoMatchForItOnly(): void {
		$this->providers->method('list')->willReturn([self::provider(), self::provider(['schema' => 8, 'schemaSlug' => 'customer', 'appId' => 'shillinq'])]);
		$this->schemas->method('find')->willReturnCallback(
			static function ($id): Schema {
				if ($id === 7) {
					throw new RuntimeException('gone');
				}

				return self::schema();
			}
		);
		$this->objects->method('findAll')->willReturn([self::row()]);
		$this->guard->method('admits')->willReturn(true);

		$matches = $this->service->findByIdentifier('bsn', self::BSN, [self::REQUESTER]);

		$this->assertCount(1, $matches);
		$this->assertSame('shillinq', $matches[0]['app']);
	}
}
