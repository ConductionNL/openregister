<?php

/**
 * Unit tests for LifecycleStaticTransitionsValidator: a static-mode transition map against the enum.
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

use OCA\OpenRegister\Service\Lifecycle\LifecycleStaticTransitionsValidator;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Lifecycle\LifecycleStaticTransitionsValidator
 * @uses   \OCA\OpenRegister\Service\Lifecycle\LifecycleTransitionOptionsValidator
 */
final class LifecycleStaticTransitionsValidatorTest extends TestCase {

	private const ENUM = ['draft' => 0, 'open' => 1, 'closed' => 2];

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

	public function testTransitionsWithinTheEnumHaveNoErrors(): void {
		$transitions = [
			'publish' => ['from' => ['draft'], 'to' => 'open'],
			'close'   => ['from' => 'open', 'to' => 'closed'],
		];

		$this->assertSame([], (new LifecycleStaticTransitionsValidator())->validate($transitions, self::ENUM));
	}

	public function testATransitionThatIsNotAnObjectIsNamed(): void {
		$errors = (new LifecycleStaticTransitionsValidator())->validate(['publish' => 'open'], self::ENUM);

		$this->assertSame(
			[['code' => 'lifecycle-transition-malformed', 'message' => 'Transition "publish" must be an object with `from` and `to`.']],
			$errors
		);
	}

	public function testAMissingOrEmptyFromIsRefused(): void {
		$checks = new LifecycleStaticTransitionsValidator();

		foreach ([null, '', []] as $from) {
			$errors = $checks->validate(['publish' => ['from' => $from, 'to' => 'open']], self::ENUM);
			$this->assertSame(['lifecycle-from-missing'], self::codes($errors));
			$this->assertSame('Transition "publish" must declare a non-empty `from` array.', $errors[0]['message']);
		}
	}

	public function testEveryFromStateOutsideTheEnumIsReported(): void {
		$errors = (new LifecycleStaticTransitionsValidator())->validate(
			['publish' => ['from' => ['draft', 'gone', 'lost'], 'to' => 'open']],
			self::ENUM
		);

		$this->assertSame(['lifecycle-from-not-in-enum', 'lifecycle-from-not-in-enum'], self::codes($errors));
		$this->assertSame('Transition "publish" lists "from" state "gone" which is not in the field\'s enum.', $errors[0]['message']);
	}

	public function testAToThatIsMissingOrOutsideTheEnumIsRefused(): void {
		$checks = new LifecycleStaticTransitionsValidator();

		$this->assertSame(
			['lifecycle-to-missing'],
			self::codes($checks->validate(['publish' => ['from' => 'draft', 'to' => '']], self::ENUM))
		);
		$this->assertSame(
			['lifecycle-to-missing'],
			self::codes($checks->validate(['publish' => ['from' => 'draft', 'to' => 3]], self::ENUM))
		);
		$this->assertSame(
			[['code' => 'lifecycle-to-not-in-enum', 'message' => 'Transition "publish" `to` value "gone" is not in the field\'s enum.']],
			$checks->validate(['publish' => ['from' => 'draft', 'to' => 'gone']], self::ENUM)
		);
	}

	public function testErrorsOfSeveralTransitionsComeInTheirOrderFromBeforeTo(): void {
		$errors = (new LifecycleStaticTransitionsValidator())->validate(
			[
				'a' => ['from' => 'gone', 'to' => 'lost'],
				'b' => 'x',
			],
			self::ENUM
		);

		$this->assertSame(
			['lifecycle-from-not-in-enum', 'lifecycle-to-not-in-enum', 'lifecycle-transition-malformed'],
			self::codes($errors)
		);
	}
}//end class
