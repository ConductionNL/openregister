<?php

/**
 * Unit tests for the ServiceAccountRequest value object.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Authorization
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Authorization;

use OCA\OpenRegister\Service\Authorization\ServiceAccountRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The form an administrator fills in to create a service account. Every constructor argument is carried unchanged.
 */
#[CoversClass(ServiceAccountRequest::class)]
final class ServiceAccountRequestValueTest extends TestCase {

	/**
	 * Each argument comes back on its own public property, by identity.
	 *
	 * @return void
	 */
	public function testCarriesEveryArgumentUnchanged(): void {
		$name = 'sync-bot';
		$ownerGroup = 'admin';
		$contactName = 'Ops';
		$contactEmail = 'ops@example.org';
		$purpose = 'nightly sync';

		$value = new ServiceAccountRequest(name: $name, ownerGroup: $ownerGroup, contactName: $contactName, contactEmail: $contactEmail, purpose: $purpose);

		$this->assertSame($name, $value->name);
		$this->assertSame($ownerGroup, $value->ownerGroup);
		$this->assertSame($contactName, $value->contactName);
		$this->assertSame($contactEmail, $value->contactEmail);
		$this->assertSame($purpose, $value->purpose);

	}//end testCarriesEveryArgumentUnchanged()
}//end class
