<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-a-run-password-is-given-to-the-sets-own-accounts-and-never-recorded
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use OCA\OpenRegister\Service\ExampleSet\ExampleSetRunPasswords;
use OCP\Security\ICrypto;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A sealed run password and the made passwords unseal; anything unreadable is logged and treated as absent.
 */
final class ExampleSetRunPasswordsTest extends TestCase {

	public function testTheRunPasswordIsUnsealed(): void {
		$crypto = $this->createMock(ICrypto::class);
		$crypto->expects($this->once())->method('decrypt')->with('sealed')->willReturn('chosen');

		$this->assertSame('chosen', $this->passwords(crypto: $crypto)->runPassword(run: ['set' => 'demo', 'password' => 'sealed']));
	}

	public function testARunWithoutAPasswordHasNone(): void {
		$crypto = $this->createMock(ICrypto::class);
		$crypto->expects($this->never())->method('decrypt');
		$passwords = $this->passwords(crypto: $crypto);

		$this->assertSame('', $passwords->runPassword(run: ['set' => 'demo']));
		$this->assertSame('', $passwords->runPassword(run: ['set' => 'demo', 'password' => '']));
		$this->assertSame('', $passwords->runPassword(run: ['set' => 'demo', 'password' => 42]));
	}

	public function testAnUnreadableRunPasswordIsLoggedAndNone(): void {
		$crypto = $this->createMock(ICrypto::class);
		$crypto->method('decrypt')->willThrowException(new RuntimeException('bad key'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains('run password of an example set could not be read'),
			$this->callback(static fn (array $context): bool => $context['set'] === 'demo' && $context['exception'] === 'bad key')
		);

		$this->assertSame('', $this->passwords(crypto: $crypto, logger: $logger)->runPassword(run: ['set' => 'demo', 'password' => 'sealed']));
	}

	public function testTheMadePasswordsAreUnsealedAsStrings(): void {
		$crypto = $this->createMock(ICrypto::class);
		$crypto->method('decrypt')->with('sealed')->willReturn('{"alice":"a-1","bob":1234}');

		$this->assertSame(['alice' => 'a-1', 'bob' => '1234'], $this->passwords(crypto: $crypto)->madePasswords(sealed: 'sealed'));
	}

	public function testUnreadableMadePasswordsAreLoggedAndLost(): void {
		$crypto = $this->createMock(ICrypto::class);
		$crypto->method('decrypt')->willReturn('not json');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with($this->stringContains('new passwords of an example set could not be read'));

		$this->assertSame([], $this->passwords(crypto: $crypto, logger: $logger)->madePasswords(sealed: 'sealed'));
	}

	private function passwords(ICrypto $crypto, ?LoggerInterface $logger=null): ExampleSetRunPasswords {
		return new ExampleSetRunPasswords(crypto: $crypto, logger: $logger ?? $this->createMock(LoggerInterface::class));
	}
}//end class
