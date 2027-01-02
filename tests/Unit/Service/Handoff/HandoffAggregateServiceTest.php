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
use OCA\OpenRegister\Service\Handoff\HandoffAggregateStatus;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\HandoffException;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SemanticTypeResolverInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Handoff\HandoffAggregateRequest;
use OCA\OpenRegister\Service\Handoff\HandoffAggregateService;
use OCA\OpenRegister\Service\Handoff\HandoffMappingEvaluator;
use OCA\OpenRegister\Service\Handoff\HandoffObjectAccess;
use OCA\OpenRegister\Service\Handoff\HandoffProviders;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * An aggregate handoff on real objects: one target per group, a held key is not created twice, members get their status.
 */
class HandoffAggregateServiceTest extends TestCase {

	private const KIND = 'https://openregister.app/ns#Batch';

	/**
	 * The object service mock.
	 *
	 * @var ObjectOperationsInterface&MockObject
	 */
	private ObjectOperationsInterface $objectService;

	/**
	 * The saves, as [data, uuid or null].
	 *
	 * @var list<array{0: array<string, mixed>, 1: string|null}>
	 */
	private array $saves = [];

	/**
	 * The service over a source schema with one aggregate handoff and a provider that binds the payload.
	 *
	 * @param bool                       $providerHoldsKey Whether the provider already holds every idempotency key.
	 * @param ObjectAccessInterface|null $access           The permission check; a permissive mock when null.
	 *
	 * @return HandoffAggregateService
	 */
	private function service(bool $providerHoldsKey=false, ?ObjectAccessInterface $access=null): HandoffAggregateService {
		$source = new Schema();
		$source->setConfiguration(
			[
				'x-openregister-handoff' => [
					[
						'id'                 => 'time-to-invoice',
						'targetSemanticType' => self::KIND,
						'trigger'            => 'manual',
						'mapping'            => ['minutes' => ['from' => 'minutes']],
						'aggregate'          => ['select' => ['status' => 'approved'], 'groupBy' => ['client'], 'statusField' => 'deliveryStatus'],
					],
				],
			]
		);
		$provider = new Schema();
		$provider->setId(7);
		$provider->setProperties(['lines' => ['type' => 'array'], 'batchKey' => ['type' => 'string'], 'customer' => ['type' => 'object']]);
		$provider->setConfiguration(['handoffContract' => [self::KIND => ['members' => 'lines', 'idempotencyKey' => 'batchKey', 'group' => 'customer']]]);
		$register = new Register();
		$register->setId(3);

		$schemas = $this->createMock(type: SchemaMapperInterface::class);
		$schemas->method('find')->willReturnCallback(
			static function (string $id) use ($source): Schema {
				if ($id === 'missing') {
					throw new DoesNotExistException('no such schema');
				}

				return $source;
			}
		);
		$resolver = $this->createMock(type: SemanticTypeResolverInterface::class);
		$resolver->method('resolveSchemaByImplements')->willReturn($provider);
		$resolver->method('findRegisterForSchema')->willReturn($register);

		$this->objectService = $this->createMock(type: ObjectOperationsInterface::class);
		$this->objectService->method('findAll')->willReturnCallback(
			function (array $config) use ($providerHoldsKey): array {
				if ($config['schema'] === '7') {
					if ($providerHoldsKey === true) {
						return [new ObjectEntity()];
					}

					return [];
				}

				return [
					$this->entry(uuid: 'e-2', client: 'anker', minutes: 30),
					$this->entry(uuid: 'e-1', client: 'anker', minutes: 60),
					$this->entry(uuid: 'e-3', client: 'kade', minutes: 15),
				];
			}
		);
		$this->objectService->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options): ObjectEntity {
				$this->saves[] = [$object, $options->uuid];
				return new ObjectEntity();
			}
		);

		return new HandoffAggregateService(
			objects: new HandoffObjectAccess(
				objectService: $this->objectService,
				schemaMapper: $schemas,
				objectMapper: $this->createMock(type: MagicMapperInterface::class),
				permissionHandler: ($access ?? $this->createMock(type: ObjectAccessInterface::class)),
			),
			providers: new HandoffProviders(semanticTypeResolver: $resolver, mappingEvaluator: new HandoffMappingEvaluator()),
		);
	}//end service()

	/**
	 * One approved time entry.
	 *
	 * @param string $uuid    Its uuid.
	 * @param string $client  Its client.
	 * @param int    $minutes Its minutes.
	 *
	 * @return ObjectEntity
	 */
	private function entry(string $uuid, string $client, int $minutes): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setObject(['client' => $client, 'status' => 'approved', 'minutes' => $minutes]);
		return $object;
	}//end entry()

	/**
	 * Scenario: An aggregate is delivered as one payload. One target per group, bound through the provider's contract.
	 *
	 * @return void
	 */
	public function testEachGroupBecomesOneTargetObject(): void {
		$results = $this->service()->execute(request: new HandoffAggregateRequest(register: 'hours', schema: 'time-entry', handoffId: 'time-to-invoice'));

		$targets = array_values(array: array_filter(array: $this->saves, callback: static fn (array $save): bool => $save[1] === null));
		self::assertCount(expectedCount: 2, haystack: $targets);
		self::assertSame(expected: ['client' => 'anker'], actual: $targets[0][0]['customer']);
		self::assertSame(expected: [['minutes' => 30], ['minutes' => 60]], actual: $targets[0][0]['lines']);
		self::assertSame(expected: $results[0]['idempotencyKey'], actual: $targets[0][0]['batchKey']);
		self::assertSame(expected: ['synced', 'synced'], actual: array_column(array: $results, column_key: 'status'));
	}//end testEachGroupBecomesOneTargetObject()

	/**
	 * Scenario: The delivery status is written back per member, on the member's own uuid.
	 *
	 * @return void
	 */
	public function testEveryMemberIsSavedPendingThenSynced(): void {
		$this->service()->execute(request: new HandoffAggregateRequest(register: 'hours', schema: 'time-entry', handoffId: 'time-to-invoice'));

		$members = array_values(array: array_filter(array: $this->saves, callback: static fn (array $save): bool => $save[1] !== null));
		$written = array_map(callback: static fn (array $save): string => $save[1].'='.$save[0]['deliveryStatus'], array: $members);
		self::assertSame(expected: ['e-1=pending', 'e-2=pending', 'e-1=synced', 'e-2=synced', 'e-3=pending', 'e-3=synced'], actual: $written);
		self::assertSame(expected: 30, actual: $members[1][0]['minutes']);
	}//end testEveryMemberIsSavedPendingThenSynced()

	/**
	 * Scenario: A repeated delivery is idempotent. A key the provider holds creates no second target.
	 *
	 * @return void
	 */
	public function testAHeldKeyCreatesNoSecondTarget(): void {
		$service = $this->service(providerHoldsKey: true);
		$results = $service->execute(request: new HandoffAggregateRequest(register: 'hours', schema: 'time-entry', handoffId: 'time-to-invoice'));

		$targets = array_filter(array: $this->saves, callback: static fn (array $save): bool => $save[1] === null);
		self::assertSame(expected: [], actual: array_values(array: $targets));
		self::assertSame(expected: ['synced', 'synced'], actual: array_column(array: $results, column_key: 'status'));
	}//end testAHeldKeyCreatesNoSecondTarget()

	/**
	 * The caller needs create permission on the provider schema; without it nothing is read, written or created.
	 *
	 * @return void
	 */
	public function testACallerWithoutCreatePermissionOnTheProviderChangesNothing(): void {
		$asked  = null;
		$access = $this->createMock(type: ObjectAccessInterface::class);
		$access->expects($this->once())->method('checkPermission')->willReturnCallback(
			static function (mixed $schema, string $action) use (&$asked): void {
				$asked = [$schema->getId(), $action];
				throw new NotAuthorizedException(message: 'no create');
			}
		);
		$service = $this->service(access: $access);
		$this->objectService->expects($this->never())->method('findAll');
		$this->objectService->expects($this->never())->method('saveObject');

		try {
			$service->execute(request: new HandoffAggregateRequest(register: 'hours', schema: 'time-entry', handoffId: 'time-to-invoice'));
			self::fail(message: 'A caller without create permission must be refused.');
		} catch (NotAuthorizedException) {
			self::assertSame(expected: [7, 'create'], actual: $asked);
			self::assertSame(expected: [], actual: $this->saves);
		}
	}//end testACallerWithoutCreatePermissionOnTheProviderChangesNothing()

	/**
	 * An entry that is not declared, or declares no aggregate, is refused.
	 *
	 * @return void
	 */
	public function testAnUndeclaredHandoffIsRefused(): void {
		$this->expectException(exception: HandoffException::class);
		$this->service()->execute(request: new HandoffAggregateRequest(register: 'hours', schema: 'time-entry', handoffId: 'to-case'));
	}//end testAnUndeclaredHandoffIsRefused()

	/**
	 * A schema that does not exist is refused as not declared, so the route answers 404, not 500.
	 *
	 * @return void
	 */
	public function testAnUnknownSchemaIsRefusedAsNotDeclared(): void {
		try {
			$this->service()->execute(request: new HandoffAggregateRequest(register: 'hours', schema: 'missing', handoffId: 'time-to-invoice'));
			self::fail(message: 'An unknown schema must be refused.');
		} catch (HandoffException $e) {
			self::assertSame(expected: HandoffException::NOT_DECLARED, actual: $e->getErrorCode());
		}
	}//end testAnUnknownSchemaIsRefusedAsNotDeclared()
}//end class
