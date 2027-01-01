<?php

/**
 * A field-encrypted value that travels in an encrypted set is stored under the new host's key.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Exchange
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Exchange;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MagicMapper\MagicFlaggedEncryption;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\FieldDecryptionException;
use OCA\OpenRegister\Service\FieldEncryptionHandler;
use OCP\Security\ICrypto;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * The encrypted set carries the opened `bsn` (EncryptedSerialisationTest proves
 * that and that the load hands it to the import). Every object write on the
 * second host passes MagicFlaggedEncryption, so the stored value is an envelope
 * of the second host's key: that host reads it back, the first host cannot.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
class ProtectedFieldMovesHostTest extends TestCase {

	private const BSN = '123456782';

	public function testTheLoadedValueIsStoredUnderTheSecondHostsKeyAndReadsBack(): void {
		$first  = $this->hostHandler(secret: 'first-instance-secret');
		$second = $this->hostHandler(secret: 'second-instance-secret');

		// The person as the decrypted set hands it to the import on the second host.
		$loaded = ['naam' => 'Jansen', 'bsn' => self::BSN];

		$stored = $this->writeOn(handler: $second, data: $loaded);

		$this->assertSame('Jansen', $stored['naam']);
		$this->assertTrue($second->isEnvelope($stored['bsn']), 'the stored bsn must be an envelope');
		$this->assertStringNotContainsString(self::BSN, $stored['bsn']);
		$this->assertSame(self::BSN, $second->decryptValue($stored['bsn']), 'the second host reads the bsn back');

		// The first host cannot open an envelope of the second host's key.
		$this->expectException(FieldDecryptionException::class);
		$first->decryptValue($stored['bsn']);
	}

	/**
	 * Run a write through the mapper-level encryption with the host's handler.
	 *
	 * @param FieldEncryptionHandler $handler The host's handler.
	 * @param array<string, mixed>   $data    The property values.
	 *
	 * @return array<string, mixed> The values as stored.
	 */
	private function writeOn(FieldEncryptionHandler $handler, array $data): array {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(FieldEncryptionHandler::class)->willReturn($handler);

		return (new MagicFlaggedEncryption($container))->forObject(data: $data, schema: $this->persoon());
	}

	/**
	 * Schema `persoon` with `bsn` flagged for field-level encryption.
	 *
	 * @return Schema
	 */
	private function persoon(): Schema {
		$schema = new Schema();
		$schema->setSlug('persoon');
		$schema->setProperties([
			'naam' => ['type' => 'string'],
			'bsn'  => ['type' => 'string', 'x-openregister-encrypted' => true],
		]);

		return $schema;
	}

	/**
	 * A field-encryption handler over a crypto service bound to one instance secret.
	 *
	 * @param string $secret The instance secret.
	 *
	 * @return FieldEncryptionHandler
	 */
	private function hostHandler(string $secret): FieldEncryptionHandler {
		$crypto = $this->createMock(ICrypto::class);
		$crypto->method('encrypt')->willReturnCallback(
			static fn (string $plain): string => base64_encode($secret.'|'.$plain)
		);
		$crypto->method('decrypt')->willReturnCallback(
			static function (string $cipher) use ($secret): string {
				$decoded = (string)base64_decode($cipher, true);
				if (str_starts_with($decoded, $secret.'|') === false) {
					throw new RuntimeException('HMAC does not match');
				}

				return substr($decoded, strlen($secret) + 1);
			}
		);

		return new FieldEncryptionHandler($crypto, new NullLogger());
	}
}
