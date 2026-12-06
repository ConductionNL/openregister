<?php

/**
 * Unit tests for NextcloudAppPasswordIssuer.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Authorization
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Authorization;

use OCA\OpenRegister\Service\Authorization\NextcloudAppPasswordIssuer;
use OCP\Authentication\Token\IProvider as PublicTokenProvider;
use OCP\Authentication\Token\IToken;
use OCP\Security\ISecureRandom;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * The app password issuer reaches the server's private token provider by name,
 * so these tests stand that provider in with a small recording double.
 *
 * @spec openspec/specs/auth-system/spec.md#requirement-an-administrator-provisions-lists-and-revokes-machine-credentials-with-a-named-owner-req-sat-007
 */
class NextcloudAppPasswordIssuerTest extends TestCase {

	/**
	 * The name the issuer asks the container for.
	 */
	private const SERVER_PROVIDER = 'OC\\Authentication\\Token\\IProvider';

	/** @var ContainerInterface&MockObject */
	private ContainerInterface $container;

	/** @var PublicTokenProvider&MockObject */
	private PublicTokenProvider $tokens;

	/** @var ISecureRandom&MockObject */
	private ISecureRandom $random;

	/**
	 * Set up the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->container = $this->createMock(originalClassName: ContainerInterface::class);
		$this->tokens    = $this->createMock(originalClassName: PublicTokenProvider::class);
		$this->random    = $this->createMock(originalClassName: ISecureRandom::class);
	}//end setUp()

	/**
	 * The issuer under test.
	 *
	 * @return NextcloudAppPasswordIssuer
	 */
	private function issuer(): NextcloudAppPasswordIssuer {
		return new NextcloudAppPasswordIssuer(container: $this->container, tokens: $this->tokens, random: $this->random);
	}//end issuer()

	/**
	 * A stand-in for the server's token provider that records generateToken() calls.
	 *
	 * @param object|null $byId What getTokenById() returns; null makes it throw.
	 *
	 * @return object
	 */
	private function serverProvider(?object $byId = null): object {
		return new class($byId) {
			/** @var array<int, array<int, mixed>> */
			public array $generated = [];

			/**
			 * @param object|null $byId What getTokenById() returns.
			 */
			public function __construct(private ?object $byId) {
			}

			/**
			 * Record the call and hand back a token with id 42.
			 *
			 * @param mixed ...$args The arguments the server provider takes.
			 *
			 * @return object
			 */
			public function generateToken(mixed ...$args): object {
				$this->generated[] = $args;
				return new class {
					/**
					 * @return int
					 */
					public function getId(): int {
						return 42;
					}
				};
			}

			/**
			 * The configured token, or the server's "unknown token" failure.
			 *
			 * @param int $id The token id.
			 *
			 * @return object
			 */
			public function getTokenById(int $id): object {
				if ($this->byId === null) {
					throw new \RuntimeException('Token does not exist');
				}

				return $this->byId;
			}
		};
	}//end serverProvider()

	/**
	 * Issuing makes a 72-character alphanumeric password and stores it as a permanent token of the user.
	 *
	 * @return void
	 */
	public function testIssueGeneratesAPermanentTokenAndReturnsThePasswordOnce(): void {
		$provider = $this->serverProvider();
		$this->container->expects($this->once())->method('get')->with(self::SERVER_PROVIDER)->willReturn($provider);
		$this->random->expects($this->once())
			->method('generate')
			->with(72, ISecureRandom::CHAR_UPPER.ISecureRandom::CHAR_LOWER.ISecureRandom::CHAR_DIGITS)
			->willReturn('secret-password');

		$result = $this->issuer()->issue(uid: 'svc-bag', name: 'BAG import');

		$this->assertSame(expected: ['token' => 'secret-password', 'tokenId' => '42'], actual: $result);
		$this->assertCount(expectedCount: 1, haystack: $provider->generated);
		$this->assertSame(
			expected: ['secret-password', 'svc-bag', 'svc-bag', null, 'BAG import', IToken::PERMANENT_TOKEN, IToken::DO_NOT_REMEMBER],
			actual: $provider->generated[0]
		);
	}//end testIssueGeneratesAPermanentTokenAndReturnsThePasswordOnce()

	/**
	 * A server without the named provider fails with a clear message, not a container error.
	 *
	 * @return void
	 */
	public function testIssueFailsClearlyWhenTheServerHasNoTokenProvider(): void {
		$missing = new class('not found') extends \Exception implements \Psr\Container\NotFoundExceptionInterface {
		};
		$this->container->method('get')->willThrowException($missing);
		$this->random->method('generate')->willReturn('secret-password');

		try {
			$this->issuer()->issue(uid: 'svc-bag', name: 'BAG import');
			$this->fail(message: 'Expected a RuntimeException.');
		} catch (RuntimeException $e) {
			$this->assertSame(expected: 'This Nextcloud offers no token provider to issue an app password with.', actual: $e->getMessage());
			$this->assertSame(expected: $missing, actual: $e->getPrevious());
		}
	}//end testIssueFailsClearlyWhenTheServerHasNoTokenProvider()

	/**
	 * The last activity of a known token is returned as a timestamp.
	 *
	 * @return void
	 */
	public function testLastUsedReadsTheTokensLastActivity(): void {
		$token = new class {
			/**
			 * @return string
			 */
			public function getLastActivity(): string {
				return '1764936000';
			}
		};
		$this->container->method('get')->willReturn($this->serverProvider(byId: $token));

		$this->assertSame(expected: 1764936000, actual: $this->issuer()->lastUsed(tokenId: '42'));
	}//end testLastUsedReadsTheTokensLastActivity()

	/**
	 * An unknown token id answers null instead of throwing.
	 *
	 * @return void
	 */
	public function testLastUsedIsNullForAnUnknownToken(): void {
		$this->container->method('get')->willReturn($this->serverProvider(byId: null));

		$this->assertNull(actual: $this->issuer()->lastUsed(tokenId: '404'));
	}//end testLastUsedIsNullForAnUnknownToken()

	/**
	 * A token that keeps no activity answers null.
	 *
	 * @return void
	 */
	public function testLastUsedIsNullWhenTheTokenKeepsNoActivity(): void {
		$this->container->method('get')->willReturn($this->serverProvider(byId: new \stdClass()));

		$this->assertNull(actual: $this->issuer()->lastUsed(tokenId: '42'));
	}//end testLastUsedIsNullWhenTheTokenKeepsNoActivity()

	/**
	 * Without a provider the last-used lookup also answers null: it never breaks a credential listing.
	 *
	 * @return void
	 */
	public function testLastUsedIsNullWhenTheServerHasNoTokenProvider(): void {
		$this->container->method('get')->willThrowException(new \RuntimeException('no provider'));

		$this->assertNull(actual: $this->issuer()->lastUsed(tokenId: '42'));
	}//end testLastUsedIsNullWhenTheServerHasNoTokenProvider()

	/**
	 * Revoking goes through the public provider for every client of the user, never the private one.
	 *
	 * @return void
	 */
	public function testRevokeAllInvalidatesEveryTokenOfTheUser(): void {
		$this->container->expects($this->never())->method('get');
		$this->tokens->expects($this->once())->method('invalidateTokensOfUser')->with('svc-bag', null);

		$this->issuer()->revokeAll(uid: 'svc-bag');
	}//end testRevokeAllInvalidatesEveryTokenOfTheUser()
}//end class
