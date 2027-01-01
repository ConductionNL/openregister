<?php

/**
 * Tests for the keyed pseudonym of an erased value
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Gdpr\Erasure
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

namespace OCA\OpenRegister\Tests\Unit\Service\Gdpr\Erasure;

use OCA\OpenRegister\Service\Gdpr\Erasure\PseudonymKey;
use OCP\IConfig;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The pseudonym is stable on one instance, keyed, and never an unkeyed hash a reader could reverse.
 */
class PseudonymKeyTest extends TestCase {
	/**
	 * The same value, in any case, gives the same 16-hex pseudonym on one instance.
	 *
	 * @return void
	 */
	public function testTheSameValueGivesTheSamePseudonym(): void {
		$key = $this->keyWith(secret: 'instance-a');

		$this->assertMatchesRegularExpression(pattern: '/^pseudonym:[0-9a-f]{16}$/', string: $key->pseudonymOf(value: '123456782'));
		$this->assertSame(expected: $key->pseudonymOf(value: 'Jane@Example.org'), actual: $key->pseudonymOf(value: 'jane@example.org'));
		$this->assertSame(expected: $key->pseudonymOf(value: ' Jan '), actual: $key->pseudonymOf(value: 'jan'));
	}//end testTheSameValueGivesTheSamePseudonym()

	/**
	 * Hashing the candidate without the key does not give the pseudonym, and another instance gives another one.
	 *
	 * @return void
	 */
	public function testThePseudonymCannotBeRebuiltWithoutTheKey(): void {
		$pseudonym = $this->keyWith(secret: 'instance-a')->pseudonymOf(value: '123456782');

		$this->assertNotSame(expected: 'pseudonym:' . substr(hash('sha256', '123456782'), 0, 16), actual: $pseudonym);
		$this->assertNotSame(expected: $this->keyWith(secret: 'instance-b')->pseudonymOf(value: '123456782'), actual: $pseudonym);
	}//end testThePseudonymCannotBeRebuiltWithoutTheKey()

	/**
	 * Without an instance secret nothing is pseudonymised, rather than falling back to an unkeyed hash.
	 *
	 * @return void
	 */
	public function testNoSecretRefusesInsteadOfHashingUnkeyed(): void {
		$this->expectException(exception: RuntimeException::class);

		$this->keyWith(secret: '')->pseudonymOf(value: '123456782');
	}//end testNoSecretRefusesInsteadOfHashingUnkeyed()

	/**
	 * A key over an instance with the given secret.
	 *
	 * @param string $secret The instance secret.
	 *
	 * @return PseudonymKey
	 */
	private function keyWith(string $secret): PseudonymKey {
		$config = $this->createStub(originalClassName: IConfig::class);
		$config->method('getSystemValueString')->willReturn($secret);

		return new PseudonymKey(config: $config);
	}//end keyWith()
}//end class
