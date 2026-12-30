<?php

/**
 * The passwords of an example-set run: the run password is unsealed for the run,
 * made passwords are sealed into the record, and a password that cannot be read
 * is treated as absent and logged without its value.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\Service\ExampleSet\ExampleSetRunPasswords;
use OCP\Security\ICrypto;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(ExampleSetRunPasswords::class)]
final class ExampleSetRunPasswordsTest extends TestCase {

	/**
	 * A crypto double that "seals" by prefixing and refuses anything else.
	 *
	 * @return ICrypto
	 */
	private function crypto(): ICrypto {
		$crypto = $this->createMock(ICrypto::class);
		$crypto->method('encrypt')->willReturnCallback(fn (string $plain): string => 'sealed:' . $plain);
		$crypto->method('decrypt')->willReturnCallback(
			function (string $sealed): string {
				if (str_starts_with($sealed, 'sealed:') === false) {
					throw new RuntimeException('HMAC does not match.');
				}

				return substr($sealed, 7);
			}
		);
		return $crypto;
	}//end crypto()

	/**
	 * The passwords over the crypto double and a logger.
	 *
	 * @param LoggerInterface|null $logger The logger; a silent double when null.
	 *
	 * @return ExampleSetRunPasswords
	 */
	private function passwords(?LoggerInterface $logger=null): ExampleSetRunPasswords {
		return new ExampleSetRunPasswords(crypto: $this->crypto(), logger: ($logger ?? $this->createMock(LoggerInterface::class)));
	}//end passwords()

	/**
	 * A sealed run password is unsealed; a run without one answers ''.
	 *
	 * @return void
	 */
	public function testTheRunPasswordIsUnsealedForTheRun(): void {
		$passwords = $this->passwords();

		$this->assertSame('s3cret', $passwords->taken(run: ['set' => 'demo', 'password' => 'sealed:s3cret']));
		$this->assertSame('', $passwords->taken(run: ['set' => 'demo']));
		$this->assertSame('', $passwords->taken(run: ['set' => 'demo', 'password' => '']));
		$this->assertSame('', $passwords->taken(run: ['set' => 'demo', 'password' => 42]));
	}//end testTheRunPasswordIsUnsealedForTheRun()

	/**
	 * A run password that cannot be read is logged without its value and treated as absent.
	 *
	 * @return void
	 */
	public function testAnUnreadableRunPasswordIsLoggedAndTreatedAsAbsent(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains('run password of an example set could not be read'),
			$this->callback(fn (array $context): bool => $context['set'] === 'demo' && str_contains(json_encode($context), 'tampered') === false)
		);

		$this->assertSame('', $this->passwords(logger: $logger)->taken(run: ['set' => 'demo', 'password' => 'tampered']));
	}//end testAnUnreadableRunPasswordIsLoggedAndTreatedAsAbsent()

	/**
	 * Made passwords are sealed into the record with the new account names; none leaves it unchanged.
	 *
	 * @return void
	 */
	public function testMadePasswordsAreSealedWithTheNewAccountNames(): void {
		$passwords = $this->passwords();
		$run       = ['set' => 'demo', 'state' => 'done'];

		$sealed = $passwords->withNewAccounts(run: $run, passwords: ['alice' => 'pw-a', 'bob' => 'pw-b']);

		$this->assertSame('sealed:{"alice":"pw-a","bob":"pw-b"}', $sealed['passwords']);
		$this->assertSame(['alice', 'bob'], $sealed['newAccounts']);
		$this->assertSame($run, $passwords->withNewAccounts(run: $run, passwords: []));
	}//end testMadePasswordsAreSealedWithTheNewAccountNames()

	/**
	 * Sealed passwords open to strings by account; unreadable ones open to nothing.
	 *
	 * @return void
	 */
	public function testSealedPasswordsOpenAndUnreadableOnesAreLost(): void {
		$passwords = $this->passwords();

		$this->assertSame(['alice' => 'pw-a', 'carol' => '7'], $passwords->opened(sealed: 'sealed:{"alice":"pw-a","carol":7}'));
		$this->assertSame([], $passwords->opened(sealed: 'tampered'));
		$this->assertSame([], $passwords->opened(sealed: 'sealed:not json'));
	}//end testSealedPasswordsOpenAndUnreadableOnesAreLost()
}//end class
