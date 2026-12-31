<?php

/**
 * The DSAR register declares its notification rules in the canonical dialect only.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The legacy keys a rule must not carry (ADR-031).
 */
class DsarNotificationDialectTest extends TestCase {

	private const LEGACY_KEYS = ['channel', 'recipient', 'alsoDispatchLifecycle', 'idempotencyKey'];

	private const LEGACY_TRIGGERS = ['lifecycleEnter', 'calculated'];

	/**
	 * @return array<string, mixed> The DSAR schema's notification rules.
	 */
	private function rules(): array {
		$register = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/data_subject_request_register.json'), true, 512, JSON_THROW_ON_ERROR);
		$rules    = $register['components']['schemas']['dataSubjectRequest']['x-openregister-notifications'] ?? [];

		return $rules;
	}//end rules()

	public function testRulesUseTheCanonicalNotificationDialect(): void {
		$rules = $this->rules();
		$this->assertNotEmpty($rules, 'the DSAR schema declares notification rules');

		foreach ($rules as $key => $rule) {
			foreach (self::LEGACY_KEYS as $legacy) {
				$this->assertArrayNotHasKey($legacy, $rule, $key . ' uses the legacy key ' . $legacy);
			}

			$this->assertIsArray($rule['channels'], $key . ' declares channels as a list');
			$this->assertNotEmpty($rule['channels'], $key . ' declares a channel');
			$this->assertIsArray($rule['recipients'], $key . ' declares recipients as a list');
			$this->assertNotEmpty($rule['recipients'], $key . ' declares a recipient');
			$this->assertNotContains($rule['trigger']['type'] ?? '', self::LEGACY_TRIGGERS, $key . ' uses a legacy trigger');
			$this->assertStringNotContainsString('@self.', json_encode($rule), $key . ' uses the legacy @self. reference');
		}
	}//end testRulesUseTheCanonicalNotificationDialect()
}//end class
