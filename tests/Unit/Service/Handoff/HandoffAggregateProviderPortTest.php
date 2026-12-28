<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Handoff
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/semantic-object-handoff/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Handoff;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SemanticTypeResolverInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Handoff\HandoffAggregate;
use OCA\OpenRegister\Service\Handoff\HandoffAggregateProvider;
use OCA\OpenRegister\Service\Handoff\HandoffAggregateProviderPort;
use OCA\OpenRegister\Service\Handoff\HandoffAggregateRequest;
use OCA\OpenRegister\Service\Handoff\HandoffBindings;
use OCA\OpenRegister\Service\Handoff\HandoffMappingEvaluator;
use OCA\OpenRegister\Service\Handoff\HandoffObjectAccess;
use OCA\OpenRegister\Service\Handoff\HandoffProviders;
use PHPUnit\Framework\TestCase;

/**
 * The provider port reads the selected source objects, saves a member's status over its own data, and binds a payload.
 */
class HandoffAggregateProviderPortTest extends TestCase {

	/**
	 * The saves, as [data, uuid or null].
	 *
	 * @var list<array{0: array<string, mixed>, 1: string|null}>
	 */
	private array $saves = [];

	/**
	 * The filters each findAll was called with.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $finds = [];

	/**
	 * A port over one source object (and one non-object row), with a provider binding members and the key.
	 *
	 * @return HandoffAggregateProviderPort
	 */
	private function port(): HandoffAggregateProviderPort {
		$object = new ObjectEntity();
		$object->setUuid('e-1');
		$object->setObject(['client' => 'anker', 'status' => 'approved']);

		$objects = $this->createMock(originalClassName: ObjectOperationsInterface::class);
		$objects->method('findAll')->willReturnCallback(
			function (array $config) use ($object): array {
				$this->finds[] = $config;
				if ($config['schema'] === '7') {
					return [];
				}

				return [$object, 'not an object'];
			}
		);
		$objects->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options): ObjectEntity {
				$this->saves[] = [$object, $options->uuid];
				return new ObjectEntity();
			}
		);

		$schema = new Schema();
		$schema->setId(7);
		$register = new Register();
		$register->setId(3);
		$providers = new HandoffProviders(
			semanticTypeResolver: $this->createMock(originalClassName: SemanticTypeResolverInterface::class),
			mappingEvaluator: new HandoffMappingEvaluator()
		);

		return new HandoffAggregateProviderPort(
			objects: new HandoffObjectAccess(
				objectService: $objects,
				schemaMapper: $this->createMock(originalClassName: SchemaMapperInterface::class),
				objectMapper: $this->createMock(originalClassName: MagicMapperInterface::class),
				permissionHandler: $this->createMock(originalClassName: ObjectAccessInterface::class),
			),
			request: new HandoffAggregateRequest(register: 'hours', schema: 'time-entry', handoffId: 'time-to-invoice'),
			aggregate: new HandoffAggregate(select: ['status' => 'approved'], groupBy: ['client'], statusField: 'deliveryStatus'),
			provider: new HandoffAggregateProvider(schema: $schema, register: $register, fieldMap: ['members' => 'lines', 'idempotencyKey' => 'batchKey']),
			bindings: new HandoffBindings(providers: $providers)
		);
	}//end port()

	/**
	 * Candidates are the selected objects with their uuid as id; a status save keeps the object's own data.
	 *
	 * @return void
	 */
	public function testCandidatesAndStatusSaves(): void {
		$port = $this->port();

		self::assertEquals(expected: [['client' => 'anker', 'status' => 'approved', 'id' => 'e-1']], actual: $port->candidates());
		self::assertSame(expected: ['status' => 'approved'], actual: $this->finds[0]['filters']);

		$port->saveStatus(memberId: 'e-1', set: ['deliveryStatus' => 'synced']);
		self::assertEquals(
			expected: [[['client' => 'anker', 'status' => 'approved', 'id' => 'e-1', 'deliveryStatus' => 'synced'], 'e-1']],
			actual: $this->saves
		);
	}//end testCandidatesAndStatusSaves()

	/**
	 * A payload is saved through the binding, after a lookup on the bound key property.
	 *
	 * @return void
	 */
	public function testAPayloadIsSavedThroughTheBinding(): void {
		$accepted = $this->port()->deliver(payload: ['members' => [['minutes' => 60]], 'idempotencyKey' => 'k-1', 'group' => ['client' => 'anker']]);

		self::assertTrue(condition: $accepted);
		self::assertSame(expected: ['batchKey' => 'k-1'], actual: $this->finds[0]['filters']);
		self::assertSame(expected: [[['lines' => [['minutes' => 60]], 'batchKey' => 'k-1'], null]], actual: $this->saves);
	}//end testAPayloadIsSavedThroughTheBinding()
}//end class
