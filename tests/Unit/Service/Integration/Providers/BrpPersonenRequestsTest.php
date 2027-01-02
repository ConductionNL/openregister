<?php

/**
 * Unit tests for BrpPersonenRequests.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Integration\Providers
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration\Providers;

use OCA\OpenRegister\Service\Integration\Providers\BrpPersonenRequests;
use PHPUnit\Framework\TestCase;

/**
 * The personen requests: endpoint, headers, bodies and extra options.
 */
final class BrpPersonenRequestsTest extends TestCase {
	/**
	 * A personen request is a HAL+JSON POST with the body, and extra options come after it.
	 *
	 * @return void
	 */
	public function testAPersonenRequestIsAHalJsonPost(): void {
		$request = (new BrpPersonenRequests())->personen(body: ['type' => 'X'], extraOptions: ['timeout' => 5]);

		self::assertSame(expected: 'POST', actual: $request->method);
		self::assertSame(expected: 'personen', actual: $request->path);
		self::assertSame(expected: ['type' => 'X'], actual: $request->options['body']);
		self::assertSame(
			expected: ['Accept' => 'application/hal+json', 'Content-Type' => 'application/json'],
			actual: $request->options['headers']
		);
		self::assertSame(expected: 5, actual: $request->options['timeout']);
	}//end testAPersonenRequestIsAHalJsonPost()

	/**
	 * The by-BSN body asks for that one BSN with the default fields.
	 *
	 * @return void
	 */
	public function testTheByBsnBodyAsksForOneBsnWithTheDefaultFields(): void {
		$body = (new BrpPersonenRequests())->byBsnBody(bsn: '999993653');

		self::assertSame(expected: 'RaadpleegMetBurgerservicenummer', actual: $body['type']);
		self::assertSame(expected: ['999993653'], actual: $body['burgerservicenummer']);
		self::assertSame(expected: BrpPersonenRequests::DEFAULT_FIELDS, actual: $body['fields']);
		self::assertContains(needle: 'indicatieGeheim', haystack: $body['fields']);
	}//end testTheByBsnBodyAsksForOneBsnWithTheDefaultFields()

	/**
	 * The resident count asks only BSNs at the address object and withholds the bodies.
	 *
	 * @return void
	 */
	public function testTheResidentCountAsksOnlyBsnsAndWithholdsBodies(): void {
		$request = (new BrpPersonenRequests())->residentCount(addressObjectId: '0518010000000001');

		self::assertSame(
			expected: [
				'type' => 'ZoekMetAdresseerbaarObjectIdentificatie',
				'adresseerbaarObjectIdentificatie' => '0518010000000001',
				'fields' => ['burgerservicenummer'],
			],
			actual: $request->options['body']
		);
		self::assertTrue(condition: $request->options['withholdBodies']);
		self::assertSame(expected: 'personen', actual: $request->path);
	}//end testTheResidentCountAsksOnlyBsnsAndWithholdsBodies()
}//end class
