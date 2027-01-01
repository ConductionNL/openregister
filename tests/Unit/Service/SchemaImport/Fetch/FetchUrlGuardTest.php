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
		$guard = new FetchUrlGuard(check: static function (string $url) use ($thrown): void {
			throw $thrown;
		});

		try {
			$guard->assertSafe('https://static.example.org/a.json');
		} catch (SchemaFetchException $exception) {
			return $exception;
		}

		self::fail(message: 'The guard let the URL through');
	}//end refusal()

	public function testAnUnresolvedHostIsHostUnresolvedNotUnsafe(): void {
		$refusal = self::refusal(thrown: new UnresolvedHostException(message: 'URL host could not be resolved.'));

		$this->assertSame(expected: 'host_unresolved', actual: $refusal->errorCode);
		$this->assertSame(expected: 502, actual: $refusal->httpStatus);
		$this->assertSame(expected: 'This address could not be looked up. Try again in a moment.', actual: $refusal->getMessage());
		$this->assertSame(expected: ['url' => 'https://static.example.org/a.json'], actual: $refusal->detail);
	}//end testAnUnresolvedHostIsHostUnresolvedNotUnsafe()

	public function testANonPublicAddressStaysUnsafeUrl(): void {
		$refusal = self::refusal(thrown: new InvalidArgumentException('URL resolves to a non-public address and cannot be fetched.'));

		$this->assertSame(expected: 'unsafe_url', actual: $refusal->errorCode);
		$this->assertSame(expected: 400, actual: $refusal->httpStatus);
		$this->assertSame(expected: 'This address cannot be fetched: it is not a public http or https address.', actual: $refusal->getMessage());
	}//end testANonPublicAddressStaysUnsafeUrl()

	public function testAPublicAddressPasses(): void {
		(new FetchUrlGuard(check: static function (string $url): void {
		}))->assertSafe('https://static.example.org/a.json');

		$this->addToAssertionCount(count: 1);
	}//end testAPublicAddressPasses()
}//end class
