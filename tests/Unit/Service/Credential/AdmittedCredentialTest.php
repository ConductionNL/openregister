<?php

/**
 * AdmittedCredential hands back the data, id and kind it was built with.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/credential-broker/spec.md#requirement-a-multi-field-credential-is-read-field-by-field
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Service\Credential\AdmittedCredential;
use OCA\OpenRegister\Service\Credential\CredentialKind;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The value InjectableSecretRead reads an admitted credential from.
 */
#[CoversClass(AdmittedCredential::class)]
#[UsesClass(CredentialKind::class)]
class AdmittedCredentialTest extends TestCase {

	/**
	 * Every property is the constructor's own value.
	 *
	 * @return void
	 */
	public function testItCarriesTheDataIdAndKind(): void {
		$kind = new CredentialKind(provider: ['inject_only' => true]);
		$credential = new AdmittedCredential(data: ['provider' => 'github'], credentialId: 'c-1', kind: $kind);

		$this->assertSame(expected: ['provider' => 'github'], actual: $credential->data);
		$this->assertSame(expected: 'c-1', actual: $credential->credentialId);
		$this->assertSame(expected: $kind, actual: $credential->kind);
	}//end testItCarriesTheDataIdAndKind()
}//end class
