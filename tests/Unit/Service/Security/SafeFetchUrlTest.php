<?php

/**
 * Direct tests of SafeFetchUrl::assert(), the SSRF check in front of every
 * user-supplied outbound URL. IP-literal hosts keep it off the network.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Security
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/apphost-store-plane/spec.md#requirement-every-outbound-registry-url-must-be-ssrf-guarded-and-must-not-follow-redirects
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Security;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\OutboundAddressesInterface;
use OCA\OpenRegister\Service\Security\SafeFetchUrl;
use OCA\OpenRegister\Service\Security\UnresolvedHostException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Security\SafeFetchUrl::class)]
#[UsesClass(\OCA\OpenRegister\Service\Security\OutboundAddressGuard::class)]
class SafeFetchUrlTest extends TestCase {

	/**
	 * URLs the check refuses, with the refusal they get.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function refusedUrls(): array {
		return [
			'no scheme'           => ['example.org/feed.json', 'Invalid URL.'],
			'unparseable'         => ['https:///feed.json', 'Invalid URL.'],
			'no host'             => ['http:feed.json', 'Invalid URL.'],
			'not a url'           => ['http://:80', 'Invalid URL.'],
			'ftp'                 => ['ftp://93.184.216.34/feed.json', 'Only http and https URLs are allowed.'],
			'file'                => ['file://localhost/etc/passwd', 'Only http and https URLs are allowed.'],
			'loopback'            => ['http://127.0.0.1/admin', 'URL resolves to a non-public address and cannot be fetched.'],
			'private range'       => ['https://10.1.2.3/', 'URL resolves to a non-public address and cannot be fetched.'],
			'link-local metadata' => ['http://169.254.169.254/latest/meta-data/', 'URL resolves to a non-public address and cannot be fetched.'],
			'ipv6 loopback'       => ['http://[::1]:8080/', 'URL resolves to a non-public address and cannot be fetched.'],
			'unresolvable host'   => ['https://nothing-here.invalid/', 'URL host could not be resolved.'],
		];
	}

	/**
	 * Each refused URL throws with its own message.
	 *
	 * @param string $url     The URL.
	 * @param string $message The expected refusal.
	 *
	 * @return void
	 */
	#[DataProvider('refusedUrls')]
	public function testRefusesUnsafeUrls(string $url, string $message): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage($message);

		SafeFetchUrl::assert(url: $url);
	}

	/**
	 * A host that gives no address is refused as unresolved, which a caller can tell apart from an unsafe address.
	 *
	 * @return void
	 */
	public function testAnUnresolvableHostIsRefusedAsUnresolved(): void {
		try {
			SafeFetchUrl::assert(url: 'https://nothing-here.invalid/');
			$this->fail('An unresolvable host was let through');
		} catch (UnresolvedHostException $exception) {
			$this->assertInstanceOf(InvalidArgumentException::class, $exception);
		}

		$this->expectException(InvalidArgumentException::class);
		try {
			SafeFetchUrl::assert(url: 'http://127.0.0.1/');
		} catch (UnresolvedHostException $exception) {
			$this->fail('A loopback address was refused as unresolved');
		}
	}

	/**
	 * A public address over http or https, in any letter case of the scheme, passes.
	 *
	 * @return void
	 */
	public function testAPublicAddressPasses(): void {
		SafeFetchUrl::assert(url: 'https://93.184.216.34/feed.json');
		SafeFetchUrl::assert(url: 'HTTP://93.184.216.34:8080/');
		SafeFetchUrl::assert(url: 'http://[2606:2800:220:1:248:1893:25c8:1946]/');

		$this->addToAssertionCount(3);
	}
	/**
	 * The address guard handed out is the Kernel contract and classifies like the guard itself.
	 *
	 * @return void
	 */
	public function testAddressGuardAnswersThroughTheKernelContract(): void {
		$guard = SafeFetchUrl::addressGuard();

		$this->assertInstanceOf(OutboundAddressesInterface::class, $guard);
		$this->assertSame(['10.0.0.1'], $guard->addressesOf('10.0.0.1'));
		$this->assertSame(['::1'], $guard->addressesOf('[::1]'));
		$this->assertTrue($guard->isInternal('169.254.169.254'));
		$this->assertTrue($guard->isInternal('::ffff:127.0.0.1'));
		$this->assertFalse($guard->isInternal('93.184.216.34'));
		$this->assertNotSame($guard, SafeFetchUrl::addressGuard());
	}
}
