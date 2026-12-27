<?php

/**
 * Tests for WebhookSecretSeal.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\Consumer;
use OCA\OpenRegister\Db\Support\SecretAtRest;
use OCA\OpenRegister\Db\Webhook;
use OCA\OpenRegister\Db\WebhookSecretSeal;
use OCP\Security\ICrypto;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A webhook's secret is sealed for the database and opened again for the caller.
 */
final class WebhookSecretSealTest extends TestCase {

	/**
	 * A sealed secret differs from the secret, and opens back to it.
	 *
	 * @return void
	 */
	public function testASealedSecretOpensToItself(): void {
		$seal = new WebhookSecretSeal(secrets: new SecretAtRest($this->crypto()));
		$webhook = new Webhook();
		$webhook->setSecret('s3cret');

		$seal->seal(entity: $webhook);
		$sealed = $webhook->getSecret();
		$seal->open(entity: $webhook);

		$this->assertNotSame('s3cret', $sealed);
		$this->assertSame('s3cret', $webhook->getSecret());
		$this->assertSame(['secret' => 's3cret', 'name' => 'n'], $seal->openRow(row: ['secret' => $sealed, 'name' => 'n']));
	}//end testASealedSecretOpensToItself()

	/**
	 * A stored secret that cannot be opened reads as unreadable, never as its ciphertext.
	 *
	 * @return void
	 */
	public function testASecretThatCannotBeOpenedReadsAsUnreadable(): void {
		$seal = new WebhookSecretSeal(secrets: new SecretAtRest($this->crypto()));
		$sealed = (new SecretAtRest($this->crypto()))->seal(value: 'x');
		$broken = substr((string)$sealed, 0, -2) . '!)';

		$this->assertSame(SecretAtRest::UNREADABLE, $seal->openRow(row: ['secret' => $broken])['secret']);
	}//end testASecretThatCannotBeOpenedReadsAsUnreadable()

	/**
	 * Without a SecretAtRest the secret is written and read as given, and other entities are left alone.
	 *
	 * @return void
	 */
	public function testWithoutSecretsNothingChanges(): void {
		$seal = new WebhookSecretSeal();
		$webhook = new Webhook();
		$webhook->setSecret('plain');

		$seal->seal(entity: $webhook);
		$this->assertSame('plain', $webhook->getSecret());
		$this->assertSame(['secret' => 'plain'], $seal->openRow(row: ['secret' => 'plain']));

		$sealing = new WebhookSecretSeal(secrets: new SecretAtRest($this->crypto()));
		$consumer = new Consumer();
		$sealing->seal(entity: $consumer);
		$this->assertSame(['name' => 'n'], $sealing->openRow(row: ['name' => 'n']));
	}//end testWithoutSecretsNothingChanges()

	/**
	 * A crypto that wraps the value, and refuses anything it did not wrap.
	 *
	 * @return ICrypto The crypto.
	 */
	private function crypto(): ICrypto {
		$crypto = $this->createMock(ICrypto::class);
		$crypto->method('encrypt')->willReturnCallback(static fn (string $plain): string => 'C(' . base64_encode($plain) . ')');
		$crypto->method('decrypt')->willReturnCallback(
			static function (string $cipher): string {
				if (preg_match('/^C\(([A-Za-z0-9+\/=]*)\)$/', $cipher, $m) !== 1) {
					throw new RuntimeException('HMAC does not match.');
				}

				return base64_decode($m[1]);
			}
		);

		return $crypto;
	}//end crypto()
}//end class
