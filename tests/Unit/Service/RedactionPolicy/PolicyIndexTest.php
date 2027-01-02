<?php

/**
 * Unit tests for the redaction policy index.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\RedactionPolicy
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\RedactionPolicy;

use OCA\OpenRegister\Service\RedactionPolicy\PolicyIndex;
use OCA\OpenRegister\Service\RedactionPolicy\TermRule;
use PHPUnit\Framework\TestCase;

/**
 * PolicyIndexTest.
 */
class PolicyIndexTest extends TestCase {


	/**
	 * Build a rule.
	 *
	 * @param string      $uuid       The uuid.
	 * @param string      $list       The list.
	 * @param string|null $requestRef The request the rule is bound to.
	 *
	 * @return TermRule The rule.
	 */
	private function rule(string $uuid, string $list, ?string $requestRef=null): TermRule {
		return new TermRule(['uuid' => $uuid, 'list' => $list, 'requestRef' => $requestRef]);
	}//end rule()


	/**
	 * A rule is found by uuid across both lists, and an unknown uuid gives null.
	 *
	 * @return void
	 */
	public function testFindsARuleByUuidAcrossLists(): void {
		$always = $this->rule('u-1', TermRule::LIST_ALWAYS);
		$never  = $this->rule('u-2', TermRule::LIST_NEVER);
		$index  = new PolicyIndex(rules: [$always, $never]);

		self::assertSame($always, $index->find('u-1'));
		self::assertSame($never, $index->find('u-2'));
		self::assertNull($index->find('missing'));
	}//end testFindsARuleByUuidAcrossLists()


	/**
	 * Rules of a list come back ordered by uuid, whatever order they were given in.
	 *
	 * @return void
	 */
	public function testRulesAreOrderedByUuid(): void {
		$b     = $this->rule('b', TermRule::LIST_ALWAYS);
		$a     = $this->rule('a', TermRule::LIST_ALWAYS);
		$c     = $this->rule('c', TermRule::LIST_ALWAYS);
		$index = new PolicyIndex(rules: [$b, $c, $a]);

		self::assertSame([$a, $b, $c], $index->rules(TermRule::LIST_ALWAYS, null));
	}//end testRulesAreOrderedByUuid()


	/**
	 * A list holds only its own rules, and an unknown list is empty.
	 *
	 * @return void
	 */
	public function testListsAreSeparate(): void {
		$always = $this->rule('u-1', TermRule::LIST_ALWAYS);
		$never  = $this->rule('u-2', TermRule::LIST_NEVER);
		$index  = new PolicyIndex(rules: [$always, $never]);

		self::assertSame([$always], $index->rules(TermRule::LIST_ALWAYS, null));
		self::assertSame([$never], $index->rules(TermRule::LIST_NEVER, null));
		self::assertSame([], $index->rules('other', null));
	}//end testListsAreSeparate()


	/**
	 * A rule bound to a request applies to that request only; an unbound rule applies to every request.
	 *
	 * @return void
	 */
	public function testRulesAreFilteredByRequest(): void {
		$unbound = $this->rule('a', TermRule::LIST_ALWAYS);
		$bound   = $this->rule('b', TermRule::LIST_ALWAYS, 'req-1');
		$index   = new PolicyIndex(rules: [$unbound, $bound]);

		self::assertSame([$unbound, $bound], $index->rules(TermRule::LIST_ALWAYS, 'req-1'));
		self::assertSame([$unbound], $index->rules(TermRule::LIST_ALWAYS, 'req-2'));
		self::assertSame([$unbound], $index->rules(TermRule::LIST_ALWAYS, null));
	}//end testRulesAreFilteredByRequest()
}//end class
