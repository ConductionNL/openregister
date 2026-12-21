<?php

/**
 * The brokered credential's status is a closed vocabulary.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/credential-oauth2-token-set/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Settings;

use Opis\JsonSchema\Validator;
use PHPUnit\Framework\TestCase;

/**
 * Validates a credential's status against the shipped register's own declaration.
 */
final class BrokeredCredentialStatusVocabularyTest extends TestCase {

	/**
	 * The `status` property of the shipped `brokeredcredential` schema.
	 *
	 * @return array<string, mixed>
	 */
	private static function statusProperty(): array {
		$register = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/credential_broker_register.json'), true);

		return $register['components']['schemas']['brokeredcredential']['properties']['status'];
	}//end statusProperty()

	/**
	 * Whether the shipped declaration accepts a credential with this status.
	 *
	 * @param string $status The status written.
	 *
	 * @return bool
	 */
	private static function accepts(string $status): bool {
		$schema = (object)[
			'type' => 'object',
			'properties' => (object)['status' => json_decode((string)json_encode(self::statusProperty()))],
		];

		return (new Validator())->validate((object)['status' => $status], $schema)->isValid();
	}//end accepts()

	/**
	 * A status outside the enumeration is rejected; every declared one is accepted.
	 *
	 * @spec openspec/specs/credential-oauth2-token-set/spec.md#scenario-status-vocabulary-is-closed
	 *
	 * @return void
	 */
	public function testAStatusOutsideTheEnumerationIsRejected(): void {
		$this->assertSame(['pending', 'active', 'expired', 'relink_needed', 'disabled'], self::statusProperty()['enum']);

		foreach (['revoked', 'Active', 'relink-needed', ''] as $status) {
			$this->assertFalse(self::accepts(status: $status), $status . ' must be refused');
		}

		foreach (self::statusProperty()['enum'] as $status) {
			$this->assertTrue(self::accepts(status: $status), $status . ' must be accepted');
		}
	}//end testAStatusOutsideTheEnumerationIsRejected()
}//end class
