<?php

/**
 * LifecycleStaticModeChecks: transitions, initial, final and create states checked against the enum.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Service\Lifecycle\LifecycleDeclarationForms;
use OCA\OpenRegister\Service\Lifecycle\LifecycleStaticModeChecks;
use OCA\OpenRegister\Service\Lifecycle\LifecycleTransitionOptionsValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/object-lifecycle/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleStaticModeChecks::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleDeclarationForms::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleTransitionOptionsValidator::class)]
class LifecycleStaticModeChecksTest extends TestCase {

	/**
	 * The enum `open`, `closed` as a set.
	 *
	 * @var array<string, int>
	 */
	private const ENUM = ['open' => 0, 'closed' => 1];

	/**
	 * The checks under test.
	 *
	 * @return LifecycleStaticModeChecks
	 */
	private static function checks(): LifecycleStaticModeChecks {
		return new LifecycleStaticModeChecks(options: new LifecycleTransitionOptionsValidator(), forms: new LifecycleDeclarationForms());
	}//end checks()

	/**
	 * The codes of a list of errors, in order.
	 *
	 * @param array<int, array{code: string, message: string}> $errors The errors.
	 *
	 * @return array<int, string>
	 */
	private static function codes(array $errors): array {
		return array_column($errors, 'code');
	}//end codes()

	/**
	 * Transitions whose `from` and `to` are in the enum give no errors.
	 *
	 * @return void
	 */
	public function testTransitionsInTheEnumAreAccepted(): void {
		$transitions = ['close' => ['from' => ['open'], 'to' => 'closed'], 'reopen' => ['from' => 'closed', 'to' => 'open']];

		$this->assertSame([], self::checks()->validate(transitions: $transitions, enumSet: self::ENUM));
	}//end testTransitionsInTheEnumAreAccepted()

	/**
	 * Each malformed transition is named by its action.
	 *
	 * @return void
	 */
	public function testEachMalformedTransitionIsNamed(): void {
		$errors = self::checks()->validate(
			transitions: [
				'broken' => 'open',
				'nofrom' => ['to' => 'closed'],
				'stray' => ['from' => ['gone'], 'to' => 'elsewhere'],
				'noto' => ['from' => 'open'],
			],
			enumSet: self::ENUM
		);

		$this->assertSame(
			[
				'lifecycle-transition-malformed',
				'lifecycle-from-missing',
				'lifecycle-from-not-in-enum',
				'lifecycle-to-not-in-enum',
				'lifecycle-to-missing',
			],
			self::codes($errors)
		);
		$this->assertSame('Transition "broken" must be an object with `from` and `to`.', $errors[0]['message']);
		$this->assertSame('Transition "stray" `to` value "elsewhere" is not in the field\'s enum.', $errors[3]['message']);
	}//end testEachMalformedTransitionIsNamed()

	/**
	 * An initial state outside the enum is refused with its name.
	 *
	 * @return void
	 */
	public function testAnInitialStateOutsideTheEnumIsRefused(): void {
		$errors = self::checks()->validateInitialAndFinal(annotation: ['initial' => 'draft', 'final' => ['closed']], enumSet: self::ENUM);

		$this->assertSame(
			[['code' => 'lifecycle-initial-not-in-enum', 'message' => 'x-openregister-lifecycle.initial "draft" is not in the field\'s enum.']],
			$errors
		);
		$this->assertSame([], self::checks()->validateInitialAndFinal(annotation: ['initial' => 'open', 'final' => ['closed']], enumSet: self::ENUM));
	}//end testAnInitialStateOutsideTheEnumIsRefused()

	/**
	 * Create states must be a list of enum states.
	 *
	 * @return void
	 */
	public function testCreateStatesMustBeAListOfEnumStates(): void {
		$checks = self::checks();

		$this->assertSame([], $checks->validateCreateStates(createStates: ['open'], enumSet: self::ENUM));
		$this->assertSame(['lifecycle-create-states-malformed'], self::codes($checks->validateCreateStates(createStates: 'open', enumSet: self::ENUM)));
		$this->assertSame(
			['lifecycle-create-state-not-in-enum'],
			self::codes($checks->validateCreateStates(createStates: ['open', 'draft'], enumSet: self::ENUM))
		);
	}//end testCreateStatesMustBeAListOfEnumStates()
}//end class
