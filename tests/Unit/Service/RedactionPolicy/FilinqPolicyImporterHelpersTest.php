<?php

/**
 * FilinqPolicyImporter helpers: junk match rules, empty grounds and a non-string uuid.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\RedactionPolicy;

use OCA\OpenRegister\Service\RedactionPolicy\FilinqPolicyRule;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\RedactionPolicy\FilinqPolicyRule
 */
final class FilinqPolicyImporterHelpersTest extends TestCase {

	/**
	 * Invoke a private helper of the rule shaper split off FilinqPolicyImporter.
	 *
	 * @param string $method The method
	 * @param array  $args   The arguments
	 *
	 * @return mixed
	 */
	private static function call(string $method, array $args): mixed {
		return (new \ReflectionMethod(FilinqPolicyRule::class, $method))->invokeArgs(new FilinqPolicyRule(), $args);
	}//end call()

	/**
	 * A match rule that is no array is skipped; the usable one is kept.
	 *
	 * @return void
	 */
	public function testJunkMatchRulesAreSkipped(): void {
		$rules = self::call('matchRules', [['junk', 7, ['type' => 'bsn', 'value' => '123456782']], 'Jansen']);

		$this->assertSame([['type' => 'bsn', 'value' => '123456782']], $rules);
	}//end testJunkMatchRulesAreSkipped()

	/**
	 * Grounds with no usable string are none.
	 *
	 * @return void
	 */
	public function testGroundsWithoutStringsAreNone(): void {
		$this->assertNull(self::call('bases', [['', 3, null]]));
		$this->assertSame(['art. 5.1'], self::call('bases', [['', 'art. 5.1']]));
	}//end testGroundsWithoutStringsAreNone()

	/**
	 * A uuid that is not a string reads as none.
	 *
	 * @return void
	 */
	public function testANonStringUuidIsNone(): void {
		$this->assertSame('', self::call('sourceOf', [['@self' => ['id' => 12]]]));
		$this->assertSame('u-1', self::call('sourceOf', [['id' => 'u-1']]));
	}//end testANonStringUuidIsNone()
}//end class
