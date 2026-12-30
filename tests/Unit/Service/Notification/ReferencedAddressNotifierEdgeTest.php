<?php

/**
 * ReferencedAddressNotifier edge tests: degenerate paths, a reference whose
 * lookup throws, and a referenced object whose schema cannot be read.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Notification;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\MailOptOutInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\MessageChannelsInterface;
use OCA\OpenRegister\Service\Notification\AddressDeliveryServices;
use OCA\OpenRegister\Service\Notification\ReferencedAddressNotifier;
use OCA\OpenRegister\Service\Notification\ReferencedAddressResolver;
use OCA\OpenRegister\Service\Notification\ReferenceLookupServices;
use OCA\OpenRegister\Service\Notification\ReferenceOrigin;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaReferenceResolverInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Edge tests for ReferencedAddressNotifier::resolveAddress.
 */
#[CoversClass(\OCA\OpenRegister\Service\Notification\ReferencedAddressNotifier::class)]
#[UsesClass(\OCA\OpenRegister\Service\Notification\ReferencedAddressResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Notification\ReferenceLookupServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Notification\AddressDeliveryServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Notification\ReferenceOrigin::class)]
#[UsesClass(\OCA\OpenRegister\Service\Notification\ReferenceProperty::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindOptions::class)]
class ReferencedAddressNotifierEdgeTest extends TestCase {

	private const REF = '#/components/schemas/supplier';

	/**
	 * The notifier on doubles.
	 *
	 * @param ObjectOperationsInterface $objects The object lookup.
	 * @param SchemaMapperInterface     $schemas The schema lookup.
	 * @param LoggerInterface|null      $logger  The logger.
	 *
	 * @return ReferencedAddressNotifier
	 */
	private function notifier(ObjectOperationsInterface $objects, SchemaMapperInterface $schemas, ?LoggerInterface $logger = null): ReferencedAddressNotifier {
		$refs = $this->createMock(SchemaReferenceResolverInterface::class);
		$refs->method('resolveSchemaReference')->willReturnCallback(
			static fn (string $reference): ?string => ($reference === self::REF ? '7' : null)
		);

		return new ReferencedAddressNotifier(
			addresses: new ReferencedAddressResolver(
				lookups: new ReferenceLookupServices(objects: $objects, schemas: $schemas, refs: $refs),
				logger: ($logger ?? $this->createMock(LoggerInterface::class))
			),
			delivery: new AddressDeliveryServices(
				email: $this->createMock(MessageChannelsInterface::class),
				optOut: $this->createMock(MailOptOutInterface::class)
			)
		);
	}//end notifier()

	/**
	 * A schema whose named properties reference a supplier.
	 *
	 * @param list<string> $properties The reference properties.
	 *
	 * @return Schema
	 */
	private function referencing(array $properties): Schema {
		$schema = new Schema();
		$declared = [];
		foreach ($properties as $property) {
			$declared[$property] = ['type' => 'string', '$ref' => self::REF];
		}

		$schema->setProperties($declared);
		return $schema;
	}//end referencing()

	/**
	 * A stored object of schema 7.
	 *
	 * @param string               $uuid Its uuid.
	 * @param array<string, mixed> $data Its data.
	 *
	 * @return ObjectEntity
	 */
	private function object(string $uuid, array $data): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setSchema('7');
		$object->setObject($data);
		$object->setOrganisation('org-1');
		return $object;
	}//end object()

	/**
	 * An empty path and a path longer than MAX_HOPS + 1 resolve to no reference without a lookup.
	 *
	 * @return void
	 */
	public function testEmptyAndOverlongPathsAreNoReference(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->never())->method('find');
		$notifier = $this->notifier($objects, $this->createMock(SchemaMapperInterface::class));
		$origin = new ReferenceOrigin(object: $this->object('o', ['email' => 'a@example.org']), data: ['email' => 'a@example.org']);

		foreach (['', '...', 'a.b.c.d.email'] as $path) {
			$this->assertSame(
				['address' => null, 'reason' => ReferencedAddressNotifier::REASON_NO_REFERENCE],
				$notifier->resolveAddress(origin: $origin, path: $path),
				$path
			);
		}

	}//end testEmptyAndOverlongPathsAreNoReference()

	/**
	 * A lookup that throws is a reference not found, logged at debug with the id.
	 *
	 * @return void
	 */
	public function testThrowingLookupIsReferenceNotFound(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->once())->method('find')
			->with('ref-1', $this->anything(), false, false)
			->willThrowException(new RuntimeException('gone'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('debug')
			->with('[ReferencedAddressNotifier] reference "ref-1" did not resolve: gone');
		$notifier = $this->notifier($objects, $this->createMock(SchemaMapperInterface::class), $logger);
		$origin = $this->object('o', ['supplier' => 'ref-1']);

		$this->assertSame(
			['address' => null, 'reason' => ReferencedAddressNotifier::REASON_REFERENCE_NOT_FOUND],
			$notifier->resolveAddress(
				origin: new ReferenceOrigin(object: $origin, data: $origin->getObject(), schema: $this->referencing(['supplier'])),
				path: 'supplier.contactEmail'
			)
		);
	}//end testThrowingLookupIsReferenceNotFound()

	/**
	 * When the referenced object's schema cannot be read, the last hop still resolves,
	 * but a further hop has no schema to read its `$ref` from and is not followed.
	 *
	 * @return void
	 */
	public function testUnreadableSchemaOfReferencedObjectStopsTheNextHop(): void {
		$supplier = $this->object('s-1', ['contactEmail' => ' s@example.org ', 'next' => 's-2']);
		$next = $this->object('s-2', ['contactEmail' => 'n@example.org']);
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willReturnCallback(
			static fn (int|string $id): ?ObjectEntity => ['s-1' => $supplier, 's-2' => $next][(string)$id] ?? null
		);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->with('7', $this->anything(), false, false)->willThrowException(new RuntimeException('schema gone'));
		$notifier = $this->notifier($objects, $schemas);
		$origin = $this->object('o', ['supplier' => 's-1']);
		$referenceOrigin = new ReferenceOrigin(object: $origin, data: $origin->getObject(), schema: $this->referencing(['supplier']));

		$this->assertSame(
			['address' => 's@example.org', 'reason' => null],
			$notifier->resolveAddress(origin: $referenceOrigin, path: 'supplier.contactEmail')
		);
		$this->assertSame(
			['address' => null, 'reason' => ReferencedAddressNotifier::REASON_REFERENCE_NOT_FOUND],
			$notifier->resolveAddress(origin: $referenceOrigin, path: 'supplier.next.contactEmail')
		);
	}//end testUnreadableSchemaOfReferencedObjectStopsTheNextHop()
}//end class
