<?php

/**
 * Unit tests for ExternalObjectDelete.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\OrganisationMapperInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectSourceProviderInterface;
use OCA\OpenRegister\Service\Object\AuditRecording;
use OCA\OpenRegister\Service\Object\DeletionAttribution;
use OCA\OpenRegister\Service\Object\DeletionDelegates;
use OCA\OpenRegister\Service\Object\DeletionOptions;
use OCA\OpenRegister\Service\Object\DeletionRecording;
use OCA\OpenRegister\Service\Object\DeletionRequest;
use OCA\OpenRegister\Service\Object\ExternalObjectDelete;
use OCA\OpenRegister\Service\ObjectSource\ObjectSourceRegistry;
use OCA\OpenRegister\Service\ObjectSource\SourcedTable;
use OCA\OpenRegister\Service\ObjectSource\WritableObjectSourceProvider;
use OCA\OpenRegister\Kernel\Contracts\Core\SettingsServiceInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A delete on a schema backed by an external object source removes the row there and audits the old row.
 */
#[CoversClass(ExternalObjectDelete::class)]
#[UsesClass(AuditRecording::class)]
#[UsesClass(DeletionDelegates::class)]
#[UsesClass(DeletionRecording::class)]
#[UsesClass(DeletionRequest::class)]
#[UsesClass(DeletionOptions::class)]
#[UsesClass(DeletionAttribution::class)]
#[UsesClass(SourcedTable::class)]
#[UsesClass(RegisterSchema::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
final class ExternalObjectDeleteTest extends TestCase {

	/**
	 * The audit trail.
	 *
	 * @var AuditTrailMapperInterface&MockObject
	 */
	private AuditTrailMapperInterface&MockObject $trail;

	/**
	 * The object-source registry.
	 *
	 * @var ObjectSourceRegistry&MockObject
	 */
	private ObjectSourceRegistry&MockObject $registry;

	/**
	 * The register the request names.
	 *
	 * @var Register
	 */
	private Register $register;

	/**
	 * Build the collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->trail = $this->createMock(AuditTrailMapperInterface::class);
		$this->registry = $this->createMock(ObjectSourceRegistry::class);
		$this->register = new Register();
	}

	/**
	 * The delete under test, over the registry and audit trail.
	 *
	 * @param ObjectSourceRegistry|null $registry The registry, or none.
	 *
	 * @return ExternalObjectDelete
	 */
	private function deleter(?ObjectSourceRegistry $registry): ExternalObjectDelete {
		$logger = $this->createMock(LoggerInterface::class);
		$recording = new DeletionRecording(
			audit: new AuditRecording(trail: $this->trail, logger: $logger),
			settingsService: $this->createMock(SettingsServiceInterface::class),
			attribution: new DeletionAttribution(
				userSession: $this->createMock(IUserSession::class),
				organisationMapper: $this->createMock(OrganisationMapperInterface::class),
				logger: $logger,
			),
		);

		return new ExternalObjectDelete(
			$recording,
			new DeletionDelegates(objectSourceRegistry: $registry, registerMapper: $this->createMock(RegisterMapperInterface::class))
		);
	}

	/**
	 * A schema projecting the provider `pg-cases`.
	 *
	 * @param array<string, mixed> $declaration The schema's objectSource declaration.
	 *
	 * @return Schema
	 */
	private function schema(array $declaration): Schema {
		$schema = $this->getMockBuilder(Schema::class)->onlyMethods(['getObjectSource'])->getMock();
		$schema->method('getObjectSource')->willReturn($declaration);
		$schema->setSlug('cases');
		return $schema;
	}

	/**
	 * A writable provider registered as `pg-cases`.
	 *
	 * @return WritableObjectSourceProvider&MockObject
	 */
	private function writable(): WritableObjectSourceProvider&MockObject {
		$provider = $this->createMock(WritableObjectSourceProvider::class);
		$this->registry->method('get')->with('pg-cases')->willReturn($provider);
		return $provider;
	}

	/**
	 * A writable opt-in on a writable provider removes the row with the schema's source config and audits the old row.
	 *
	 * @return void
	 */
	public function testAWritableSourceRemovesAndAudits(): void {
		$old = new ObjectEntity();
		$provider = $this->writable();
		$seen = [];
		$provider->method('find')->willReturnCallback(
			function (SourcedTable $source, string $id) use ($old, &$seen): ObjectEntity {
				$seen[] = ['find', $source, $id];
				return $old;
			}
		);
		$provider->expects($this->once())->method('remove')->willReturnCallback(
			function (SourcedTable $source, string $id) use (&$seen): bool {
				$seen[] = ['remove', $source, $id];
				return true;
			}
		);
		$this->trail->expects($this->once())->method('createAuditTrail')->with($old, null, 'delete');

		$schema = $this->schema(['provider' => 'pg-cases', 'readOnly' => false, 'config' => ['table' => 'cases']]);
		$deleted = $this->deleter($this->registry)->delete($schema, new DeletionRequest($this->register, $schema, 'u-1'));

		$this->assertTrue($deleted);
		$this->assertSame(['find', 'remove'], array_column($seen, 0));
		$this->assertSame('u-1', $seen[1][2]);
		$this->assertSame(['table' => 'cases'], $seen[1][1]->config);
		$this->assertSame($this->register, $seen[1][1]->table->register);
		$this->assertSame($schema, $seen[1][1]->table->schema);
	}

	/**
	 * A row the source no longer has is a DoesNotExistException, and nothing is audited.
	 *
	 * @return void
	 */
	public function testAMissingRowIsNotFound(): void {
		$provider = $this->writable();
		$provider->method('find')->willReturn(null);
		$provider->method('remove')->willReturn(false);
		$this->trail->expects($this->never())->method('createAuditTrail');

		$schema = $this->schema(['provider' => 'pg-cases', 'readOnly' => false]);
		$this->expectException(DoesNotExistException::class);
		$this->expectExceptionMessage('No external row matches id u-2');

		$this->deleter($this->registry)->delete($schema, new DeletionRequest($this->register, $schema, 'u-2'));
	}

	/**
	 * A source without the writable opt-in is refused before anything is removed.
	 *
	 * @return void
	 */
	public function testAReadOnlySourceIsRefused(): void {
		$provider = $this->writable();
		$provider->expects($this->never())->method('remove');

		$schema = $this->schema(['provider' => 'pg-cases']);
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage(
			'Schema "cases" is a read-only projection of object-source provider "pg-cases"; deletes are not allowed.'
		);

		$this->deleter($this->registry)->delete($schema, new DeletionRequest($this->register, $schema, 'u-3'));
	}

	/**
	 * An opt-in on a provider that cannot write is refused.
	 *
	 * @return void
	 */
	public function testAReadOnlyProviderIsRefused(): void {
		$this->registry->method('get')->willReturn($this->createMock(ObjectSourceProviderInterface::class));

		$schema = $this->schema(['provider' => 'pg-cases', 'readOnly' => false]);
		$this->expectException(RuntimeException::class);

		$this->deleter($this->registry)->delete($schema, new DeletionRequest($this->register, $schema, 'u-4'));
	}

	/**
	 * Without a registry, or without a register, the delete is refused.
	 *
	 * @return void
	 */
	public function testNoRegistryOrNoRegisterIsRefused(): void {
		$schema = $this->schema(['provider' => 'pg-cases', 'readOnly' => false]);
		try {
			$this->deleter(null)->delete($schema, new DeletionRequest($this->register, $schema, 'u-5'));
			$this->fail('A delete without a registry went through.');
		} catch (RuntimeException $refused) {
			$this->assertStringContainsString('read-only projection', $refused->getMessage());
		}

		$provider = $this->writable();
		$provider->expects($this->never())->method('remove');
		$this->expectException(RuntimeException::class);
		$this->deleter($this->registry)->delete($schema, new DeletionRequest(null, $schema, 'u-5'));
	}
}
