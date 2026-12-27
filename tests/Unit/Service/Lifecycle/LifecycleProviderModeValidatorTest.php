<?php

/**
 * Unit tests for LifecycleProviderModeValidator: a lifecycle delegated to a provider service.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Lifecycle
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Lifecycle\LifecycleProviderModeValidator;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Lifecycle\LifecycleProviderModeValidator
 * @uses   \OCA\OpenRegister\Service\Lifecycle\LifecycleDeclarationForms
 */
final class LifecycleProviderModeValidatorTest extends TestCase {

	private const SCHEMA = ['properties' => ['status' => ['type' => 'string']]];

	/**
	 * The codes of a list of errors.
	 *
	 * @param array<int, array{code: string, message: string}> $errors The errors.
	 *
	 * @return array<int, string> The codes.
	 */
	private static function codes(array $errors): array {
		return array_column($errors, 'code');
	}

	public function testANamedProviderOnADeclaredFieldHasNoErrors(): void {
		$annotation = ['field' => 'status', 'provider' => 'OCA\\Procest\\Lifecycle\\CaseLifecycle'];

		$this->assertSame([], (new LifecycleProviderModeValidator())->validate($annotation, self::SCHEMA));
	}

	public function testAProviderThatNamesNothingIsRefused(): void {
		$checks = new LifecycleProviderModeValidator();

		foreach (['', '   ', 42, null] as $provider) {
			$errors = $checks->validate(['field' => 'status', 'provider' => $provider], self::SCHEMA);
			$this->assertSame(['lifecycle-provider-invalid'], self::codes($errors));
		}
	}

	public function testTheFieldMustBeDeclared(): void {
		$checks = new LifecycleProviderModeValidator();

		$this->assertSame(['lifecycle-missing-key'], self::codes($checks->validate(['provider' => 'p'], self::SCHEMA)));
		$this->assertSame(
			['lifecycle-field-missing'],
			self::codes($checks->validate(['field' => 'phase', 'provider' => 'p'], self::SCHEMA))
		);
	}

	public function testASecondModeBesideTheProviderIsRefusedByName(): void {
		$errors = (new LifecycleProviderModeValidator())->validate(
			['field' => 'status', 'provider' => 'p', 'transitions' => ['a' => []], 'graph' => ['x' => 1]],
			self::SCHEMA
		);

		$this->assertSame(['lifecycle-provider-mode-conflict', 'lifecycle-provider-mode-conflict'], self::codes($errors));
		$this->assertStringContainsString('declares both `provider` and `transitions`.', $errors[0]['message']);
		$this->assertStringContainsString('declares both `provider` and `graph`.', $errors[1]['message']);
	}

	public function testAnEmptySecondModeIsNotAConflict(): void {
		$errors = (new LifecycleProviderModeValidator())->validate(
			['field' => 'status', 'provider' => 'p', 'transitions' => [], 'graph' => []],
			self::SCHEMA
		);

		$this->assertSame([], $errors);
	}

	public function testTheProviderErrorComesBeforeTheFieldError(): void {
		$errors = (new LifecycleProviderModeValidator())->validate(['provider' => ''], self::SCHEMA);

		$this->assertSame(['lifecycle-provider-invalid', 'lifecycle-missing-key'], self::codes($errors));
	}
}//end class
