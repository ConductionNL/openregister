<?php

/**
 * CredentialSecretPurgeListener removes a deleted brokered credential's stored secret.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Listener\CredentialSecretPurgeListener;
use OCA\OpenRegister\Listener\CredentialSecretRemoval;
use OCA\OpenRegister\Service\Credential\CredentialStore;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Soft and permanent deletes of a credential purge its secret in its own scope; nothing else does.
 *
 * @spec openspec/changes/credential-delete-purges-secret/specs/credential-broker/spec.md#requirement-deleting-a-credential-by-any-route-removes-its-stored-secret
 */
class CredentialSecretPurgeListenerTest extends TestCase {

	/**
	 * Every delete the store double received: [uuid, scope].
	 *
	 * @var array<int,array{0:string,1:string}>
	 */
	private array $deleted = [];

	/**
	 * A listener over a store double that records deletes, or throws when asked.
	 *
	 * @param LoggerInterface|null $logger The logger, a silent double when null.
	 * @param bool                 $fail   Whether the store fails.
	 *
	 * @return CredentialSecretPurgeListener
	 */
	private function listener(?LoggerInterface $logger = null, bool $fail = false): CredentialSecretPurgeListener {
		$store = $this->createMock(originalClassName: CredentialStore::class);
		$store->method('delete')->willReturnCallback(
			function (string $uuid, string $scope = 'personal') use ($fail): void {
				if ($fail === true) {
					throw new RuntimeException(message: 'store down');
				}

				$this->deleted[] = [$uuid, $scope];
			}
		);
		$slugs = $this->createMock(originalClassName: SchemaMapperInterface::class);
		$slugs->method('getIdToSlugMap')->willReturn([7 => 'brokeredcredential', 8 => 'person']);

		return new CredentialSecretPurgeListener(
			schemaSlugs: $slugs,
			removal: new CredentialSecretRemoval(
				store: $store,
				logger: ($logger ?? $this->createMock(originalClassName: LoggerInterface::class))
			)
		);
	}//end listener()

	/**
	 * An object of the given schema with the given data.
	 *
	 * @param string              $schema The schema id.
	 * @param array<string,mixed> $data   The object data.
	 *
	 * @return ObjectEntity
	 */
	private static function object(string $schema, array $data = []): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('c0ffee00-0000-4000-8000-000000000001');
		$object->setSchema($schema);
		$object->setObject($data);

		return $object;
	}//end object()

	/**
	 * A soft and a permanent delete of a credential both purge its secret, in its scope.
	 *
	 * @return void
	 */
	public function testADeletedCredentialLosesItsSecretInItsScope(): void {
		$listener = $this->listener();

		$listener->handle(event: new ObjectDeletedEvent(object: self::object(schema: '7', data: ['scope' => 'organisation'])));
		$listener->handle(event: (new ObjectDeletedEvent(object: self::object(schema: '7')))->asSoft());

		$this->assertSame(
			expected: [
				['c0ffee00-0000-4000-8000-000000000001', 'organisation'],
				['c0ffee00-0000-4000-8000-000000000001', 'personal'],
			],
			actual: $this->deleted
		);
	}//end testADeletedCredentialLosesItsSecretInItsScope()

	/**
	 * Another schema, an unknown schema, a schemaless object and another event purge nothing.
	 *
	 * @return void
	 */
	public function testNothingElseIsPurged(): void {
		$listener = $this->listener();

		$listener->handle(event: new ObjectDeletedEvent(object: self::object(schema: '8')));
		$listener->handle(event: new ObjectDeletedEvent(object: self::object(schema: '99')));
		$listener->handle(event: new ObjectDeletedEvent(object: self::object(schema: '')));
		$listener->handle(event: new ObjectCreatedEvent(object: self::object(schema: '7')));

		$this->assertSame(expected: [], actual: $this->deleted);
	}//end testNothingElseIsPurged()

	/**
	 * A store failure is logged by uuid and class only, and never thrown into the delete.
	 *
	 * @return void
	 */
	public function testAStoreFailureIsLoggedNotThrown(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			$this->stringContains(string: 'could not be removed'),
			['uuid' => 'c0ffee00-0000-4000-8000-000000000001', 'class' => RuntimeException::class]
		);

		$this->listener(logger: $logger, fail: true)->handle(event: new ObjectDeletedEvent(object: self::object(schema: '7')));
	}//end testAStoreFailureIsLoggedNotThrown()
}//end class
