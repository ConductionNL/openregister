<?php

/**
 * Unit tests for ReferencedAddressResolver.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/external-recipient-opt-out/spec.md#requirement-an-email-recipient-reads-its-address-through-a-reference-req-ero-007
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Notification;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaReferenceResolverInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Notification\ReferencedAddressResolver;
use OCA\OpenRegister\Service\Notification\ReferenceLookupServices;
use OCA\OpenRegister\Service\Notification\ReferenceOrigin;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Unit tests for ReferencedAddressResolver.
 */
#[CoversClass(\OCA\OpenRegister\Service\Notification\ReferencedAddressResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Notification\ReferenceLookupServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Notification\ReferenceOrigin::class)]
#[UsesClass(\OCA\OpenRegister\Service\Notification\ReferenceProperty::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindOptions::class)]
class ReferencedAddressResolverTest extends TestCase {

	private const REF = '#/components/schemas/supplier';

	/**
	 * The stored objects find() answers, by uuid.
	 *
	 * @var array<string, ObjectEntity>
	 */
	private array $stored = [];

	/**
	 * The resolver on doubles that answer from $stored, with schema 7 behind REF.
	 *
	 * @return ReferencedAddressResolver
	 */
	private function resolver(): ReferencedAddressResolver {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willReturnCallback(fn (int|string $id): ?ObjectEntity => $this->stored[(string)$id] ?? null);

		$refs = $this->createMock(SchemaReferenceResolverInterface::class);
		$refs->method('resolveSchemaReference')->willReturnCallback(
			static fn (string $reference): ?string => ($reference === self::REF ? '7' : null)
		);

		return new ReferencedAddressResolver(
			lookups: new ReferenceLookupServices(objects: $objects, schemas: $this->createMock(SchemaMapperInterface::class), refs: $refs),
			logger: $this->createMock(LoggerInterface::class)
		);
	}//end resolver()

	/**
	 * A stored object.
	 *
	 * @param string               $uuid   Its uuid.
	 * @param array<string, mixed> $data   Its data.
	 * @param string               $schema Its schema id.
	 * @param string               $org    Its organisation.
	 *
	 * @return ObjectEntity
	 */
	private function object(string $uuid, array $data, string $schema = '7', string $org = 'org-1'): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setSchema($schema);
		$object->setObject($data);
		$object->setOrganisation($org);
		return $object;
	}//end object()

	/**
	 * The origin of a triggering object whose `supplier` property references REF.
	 *
	 * @param array<string, mixed> $data The triggering object's data.
	 *
	 * @return ReferenceOrigin
	 */
	private function origin(array $data): ReferenceOrigin {
		$schema = new Schema();
		$schema->setProperties(['supplier' => ['type' => 'string', '$ref' => self::REF]]);
		$object = $this->object('melding', $data);
		return new ReferenceOrigin(object: $object, data: $data, schema: $schema);
	}//end origin()

	public function testAnAddressOnTheObjectItselfIsReadTrimmed(): void {
		$this->assertSame(
			['address' => 'melder@example.org', 'reason' => null],
			$this->resolver()->resolve(origin: $this->origin(['email' => ' melder@example.org ']), path: 'email')
		);
	}

	public function testAValueThatIsNoAddressIsNamedSo(): void {
		$this->assertSame(
			['address' => null, 'reason' => ReferencedAddressResolver::REASON_NOT_AN_ADDRESS],
			$this->resolver()->resolve(origin: $this->origin(['email' => 'not an address']), path: 'email')
		);
	}

	public function testAReferenceIsFollowedToTheAddressOfTheReferencedObject(): void {
		$this->stored['s-1'] = $this->object('s-1', ['contactEmail' => 'supplier@example.org']);

		$this->assertSame(
			['address' => 'supplier@example.org', 'reason' => null],
			$this->resolver()->resolve(origin: $this->origin(['supplier' => ['id' => 's-1']]), path: 'supplier.contactEmail')
		);
	}

	public function testAnObjectOfAnotherOrganisationIsRefused(): void {
		$this->stored['s-1'] = $this->object('s-1', ['contactEmail' => 'supplier@example.org'], org: 'org-2');

		$this->assertSame(
			['address' => null, 'reason' => ReferencedAddressResolver::REASON_OTHER_TENANT],
			$this->resolver()->resolve(origin: $this->origin(['supplier' => 's-1']), path: 'supplier.contactEmail')
		);
	}

	public function testAnObjectOfAnotherSchemaThanTheRefIsNotFollowed(): void {
		$this->stored['s-1'] = $this->object('s-1', ['contactEmail' => 'supplier@example.org'], schema: '8');

		$this->assertSame(
			['address' => null, 'reason' => ReferencedAddressResolver::REASON_REFERENCE_NOT_FOUND],
			$this->resolver()->resolve(origin: $this->origin(['supplier' => 's-1']), path: 'supplier.contactEmail')
		);
	}

	public function testAMissingReferenceOrObjectIsNamedSo(): void {
		$resolver = $this->resolver();

		$this->assertSame(
			['address' => null, 'reason' => ReferencedAddressResolver::REASON_NO_REFERENCE],
			$resolver->resolve(origin: $this->origin([]), path: 'supplier.contactEmail')
		);
		$this->assertSame(
			['address' => null, 'reason' => ReferencedAddressResolver::REASON_REFERENCE_NOT_FOUND],
			$resolver->resolve(origin: $this->origin(['supplier' => 'gone']), path: 'supplier.contactEmail')
		);
	}
}//end class
