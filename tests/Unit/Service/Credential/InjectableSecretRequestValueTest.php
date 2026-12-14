<?php

/**
 * Unit tests for the InjectableSecretRequest value object.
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

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Service\Credential\InjectableSecretRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A request to inject one stored secret into an outgoing call. Every constructor argument is carried unchanged.
 */
#[CoversClass(InjectableSecretRequest::class)]
final class InjectableSecretRequestValueTest extends TestCase {

	/**
	 * Each argument comes back on its own public property, by identity.
	 *
	 * @return void
	 */
	public function testCarriesEveryArgumentUnchanged(): void {
		$credentialId = 'cred-1';
		$appId = 'opencatalogi';
		$actingUserId = 'alice';
		$actingOrganisationId = 'org-1';

		$value = new InjectableSecretRequest(credentialId: $credentialId, appId: $appId, actingUserId: $actingUserId, actingOrganisationId: $actingOrganisationId);

		$this->assertSame($credentialId, $value->credentialId);
		$this->assertSame($appId, $value->appId);
		$this->assertSame($actingUserId, $value->actingUserId);
		$this->assertSame($actingOrganisationId, $value->actingOrganisationId);

	}//end testCarriesEveryArgumentUnchanged()
}//end class
