<?php

/**
 * Tests for MagicSetterNamedArgumentRule (#2509).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\PHPStan
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\PHPStan;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * A named argument is reported only on an entity's magic setter.
 *
 * @extends RuleTestCase<MagicSetterNamedArgumentRule>
 */
class MagicSetterNamedArgumentRuleTest extends RuleTestCase {

	/**
	 * The rule under test.
	 *
	 * @return Rule<\PhpParser\Node\Expr\MethodCall> The rule.
	 */
	protected function getRule(): Rule {
		return new MagicSetterNamedArgumentRule();
	}//end getRule()

	/**
	 * Let the analyser see Nextcloud's Entity base.
	 *
	 * @return list<string> The configuration files.
	 */
	public static function getAdditionalConfigFiles(): array {
		return [__DIR__.'/rule-test.neon'];
	}//end getAdditionalConfigFiles()

	/**
	 * Only the magic setter called with a named argument is reported, nullsafe once.
	 *
	 * @return void
	 */
	public function testANamedArgumentToAMagicSetterIsReported(): void {
		$message = 'Named argument to the magic setter OCA\OpenRegister\Tests\PHPStan\Data\FixtureEntity::setTitle() sets nothing: '
			.'Entity::__call() reads $args[0]. Pass the value positionally.';

		$this->analyse(
			files: [__DIR__.'/Data/FixtureCaller.php'],
			expectedErrors: [
				[$message, 29],
				[$message, 33],
			]
		);
	}//end testANamedArgumentToAMagicSetterIsReported()
}//end class
