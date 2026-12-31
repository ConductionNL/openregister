<?php

/**
 * OAuth2InstanceOrigin: an instance base URL is accepted only as a public https origin, and normalised.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use InvalidArgumentException;
use OCA\OpenRegister\Service\Credential\OAuth2InstanceOrigin;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Credential\OAuth2InstanceOrigin::class)]
class OAuth2InstanceOriginTest extends TestCase {

	/**
	 * Base URLs that are public https origins, and the origin each normalises to.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function origins(): array {
		return [
			'a plain origin' => ['https://login.example.nl', 'https://login.example.nl'],
			'surrounding space and capitals' => ['  HTTPS://Login.Example.NL  ', 'https://login.example.nl'],
			'a trailing slash' => ['https://login.example.nl/', 'https://login.example.nl'],
			'the default port' => ['https://login.example.nl:443', 'https://login.example.nl'],
			'a hyphenated subdomain' => ['https://sso-test.gemeente.example.nl', 'https://sso-test.gemeente.example.nl'],
		];
	}//end origins()

	/**
	 * Base URLs that are refused, and the reason given.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function refusals(): array {
		return [
			'empty' => ['   ', 'is empty'],
			'not a URL' => ['https://', 'is not a URL'],
			'plain http' => ['http://login.example.nl', 'must use https'],
			'no scheme' => ['login.example.nl', 'must use https'],
			'userinfo' => ['https://admin:secret@login.example.nl', 'must carry no userinfo'],
			'a user only' => ['https://admin@login.example.nl', 'must carry no userinfo'],
			'a query' => ['https://login.example.nl?next=/', 'must carry no query or fragment'],
			'a fragment' => ['https://login.example.nl#top', 'must carry no query or fragment'],
			'a path' => ['https://login.example.nl/oauth/authorize', 'must be an origin, with no path'],
			'another port' => ['https://login.example.nl:8443', 'must use the default https port'],
			'localhost' => ['https://localhost', 'may not name the instance itself'],
			'an IPv6 loopback name' => ['https://ip6-localhost', 'may not name the instance itself'],
			'an IPv4 address' => ['https://10.0.0.5', 'must name a domain, not an address'],
			'an IPv6 address' => ['https://[::1]', 'must name a domain, not an address'],
			'a single label' => ['https://intranet', 'must name a registrable domain'],
			'an underscore' => ['https://login_server.example.nl', 'is not a valid domain name'],
			'a label ending in a hyphen' => ['https://login-.example.nl', 'is not a valid domain name'],
			'a .local domain' => ['https://printer.office.local', 'may not name a private-network domain'],
			'an .internal domain' => ['https://sso.corp.internal', 'may not name a private-network domain'],
		];
	}//end refusals()

	/**
	 * A public https origin is accepted and normalised to lower case without port or slash.
	 *
	 * @param string $candidate The base URL given.
	 * @param string $origin    The origin it normalises to.
	 *
	 * @return void
	 */
	#[DataProvider('origins')]
	public function testAPublicHttpsOriginIsNormalised(string $candidate, string $origin): void {
		$this->assertSame($origin, OAuth2InstanceOrigin::normalise($candidate));
	}//end testAPublicHttpsOriginIsNormalised()

	/**
	 * Anything but a public https origin is refused with its reason.
	 *
	 * @param string $candidate The base URL given.
	 * @param string $reason    A part of the refusal.
	 *
	 * @return void
	 */
	#[DataProvider('refusals')]
	public function testAnythingElseIsRefusedWithItsReason(string $candidate, string $reason): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage($reason);

		OAuth2InstanceOrigin::normalise($candidate);
	}//end testAnythingElseIsRefusedWithItsReason()
}//end class
