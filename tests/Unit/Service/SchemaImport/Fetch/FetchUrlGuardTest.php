<?php

/**
 * Unit tests for FetchUrlGuard's error mapping.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Fetch
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Fetch;

use InvalidArgumentException;
use OCA\OpenRegister\Service\SchemaImport\Fetch\FetchUrlGuard;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException;
use OCA\OpenRegister\Service\Security\UnresolvedHostException;
use PHPUnit\Framework\TestCase;

/**
 * A host that could not be looked up is host_unresolved (502); every other refusal stays unsafe_url (400).
 */
class FetchUrlGuardTest extends TestCase {
	/**
	 * The refusal the guard throws when its check throws the given exception.
	 *
	 * @param InvalidArgumentException $thrown What the check throws.
	 *
	 * @return SchemaFetchException
	 */
	private static function refusal(InvalidArgumentException $thrown): SchemaFetchException {
		$guard = new FetchUrlGuard(static function (string $url) use ($thrown): void {
			throw $thrown;
		});

		try {
			$guard->assertSafe('https://static.example.org/a.json');
		} catch (SchemaFetchException $exception) {
			return $exception;
		}

		self::fail('The guard let the URL through');
	}//end refusal()

	public function testAnUnresolvedHostIsHostUnresolvedNotUnsafe(): void {
		$refusal = self::refusal(new UnresolvedHostException('URL host could not be resolved.'));

		$this->assertSame('host_unresolved', $refusal->errorCode);
		$this->assertSame(502, $refusal->httpStatus);
		$this->assertSame('This address could not be looked up. Try again in a moment.', $refusal->getMessage());
		$this->assertSame(['url' => 'https://static.example.org/a.json'], $refusal->detail);
	}//end testAnUnresolvedHostIsHostUnresolvedNotUnsafe()

	public function testANonPublicAddressStaysUnsafeUrl(): void {
		$refusal = self::refusal(new InvalidArgumentException('URL resolves to a non-public address and cannot be fetched.'));

		$this->assertSame('unsafe_url', $refusal->errorCode);
		$this->assertSame(400, $refusal->httpStatus);
		$this->assertSame('This address cannot be fetched: it is not a public http or https address.', $refusal->getMessage());
	}//end testANonPublicAddressStaysUnsafeUrl()

	public function testAPublicAddressPasses(): void {
		(new FetchUrlGuard(static function (string $url): void {
		}))->assertSafe('https://static.example.org/a.json');

		$this->addToAssertionCount(1);
	}//end testAPublicAddressPasses()
}//end class
