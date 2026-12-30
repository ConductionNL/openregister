<?php

/**
 * What the remote-recipient gate logs when it refuses: a warning when it cannot judge,
 * an info line naming the verb and the denying principal when a deny rule takes the verb.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Federation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/federation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Federation;

use OCA\OpenRegister\Db\FederatedShare;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\RemoteRecipientDenialInterface;
use OCA\OpenRegister\Service\Federation\RecipientAct;
use OCA\OpenRegister\Service\Federation\RemoteRecipientGate;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The gate's two refusal logs, over a stubbed evaluator.
 */
class RemoteRecipientGateLoggingTest extends TestCase {
	/**
	 * The object's uuid.
	 */
	private const UUID = 'fed00000-0000-4000-8000-000000000002';

	/**
	 * A deny rule taking the verb is logged with the uuid, the verb and the denying principal.
	 *
	 * @return void
	 */
	public function testADenyIsLoggedWithItsVerbAndPrincipal(): void {
		$permissions = $this->createMock(RemoteRecipientDenialInterface::class);
		$permissions->expects($this->once())
			->method('remoteRecipientDenial')
			->with(
				$this->isInstanceOf(Schema::class),
				$this->isInstanceOf(ObjectEntity::class),
				['remote:*', 'remote:alice@other.example'],
				'update'
			)
			->willReturn(['principal' => 'remote:*']);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');
		$logger->expects($this->once())->method('info')->with(
			$this->stringContains('A deny rule took a verb'),
			$this->callback(
				static fn (array $context): bool => $context['uuid'] === self::UUID
					&& $context['action'] === 'update'
					&& $context['principal'] === 'remote:*'
			)
		);

		$gate = new RemoteRecipientGate(permissions: $permissions, schemas: $this->schemas(found: true), logger: $logger);

		$this->assertTrue($gate->refuses(share: $this->share(), act: new RecipientAct(object: $this->object(), verb: 'update')));
	}//end testADenyIsLoggedWithItsVerbAndPrincipal()

	/**
	 * Without a deny nothing is logged and nothing is refused.
	 *
	 * @return void
	 */
	public function testNoDenyLogsNothing(): void {
		$permissions = $this->createMock(RemoteRecipientDenialInterface::class);
		$permissions->method('remoteRecipientDenial')->willReturn(null);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('info');
		$logger->expects($this->never())->method('warning');

		$gate = new RemoteRecipientGate(permissions: $permissions, schemas: $this->schemas(found: true), logger: $logger);

		$this->assertFalse($gate->refuses(share: $this->share(), act: new RecipientAct(object: $this->object(), verb: 'read')));
	}//end testNoDenyLogsNothing()

	/**
	 * A schema that cannot be read is logged as a warning with the reason, and the object is refused.
	 *
	 * @return void
	 */
	public function testAnUnjudgedRecipientIsLoggedAsAWarning(): void {
		$permissions = $this->createMock(RemoteRecipientDenialInterface::class);
		$permissions->expects($this->never())->method('remoteRecipientDenial');

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('info');
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains('Could not judge'),
			$this->callback(
				static fn (array $context): bool => $context['uuid'] === self::UUID && $context['error'] === 'no such schema'
			)
		);

		$gate = new RemoteRecipientGate(permissions: $permissions, schemas: $this->schemas(found: false), logger: $logger);

		$this->assertTrue($gate->refuses(share: $this->share(), act: new RecipientAct(object: $this->object(), verb: 'read')));
	}//end testAnUnjudgedRecipientIsLoggedAsAWarning()

	/**
	 * A schema mapper that finds a schema, or throws.
	 *
	 * @param bool $found Whether the schema is found.
	 *
	 * @return SchemaMapperInterface The mapper.
	 */
	private function schemas(bool $found): SchemaMapperInterface {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		if ($found === true) {
			$schemas->method('find')->willReturn(new Schema());
			return $schemas;
		}

		$schemas->method('find')->willThrowException(new RuntimeException('no such schema'));
		return $schemas;
	}//end schemas()

	/**
	 * A share with a named recipient.
	 *
	 * @return FederatedShare The share.
	 */
	private function share(): FederatedShare {
		$share = new FederatedShare();
		$share->setSharedWith('alice@other.example');

		return $share;
	}//end share()

	/**
	 * The object being served.
	 *
	 * @return ObjectEntity The object.
	 */
	private function object(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid(self::UUID);
		$object->setSchema('7');

		return $object;
	}//end object()
}//end class
