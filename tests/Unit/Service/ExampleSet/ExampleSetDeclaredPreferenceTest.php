<?php

/**
 * ExampleSetDeclaredPreferenceTest: a declared preference is named by app, account and key and resolved when no lookup is left.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ExampleSet
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/example-sets/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\Service\ExampleSet\ExampleSetDeclaredPreference;
use OCA\OpenRegister\Service\ExampleSet\UserPreferenceKey;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetDeclaredPreference::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\UserPreferenceKey::class)]
class ExampleSetDeclaredPreferenceTest extends TestCase {

	/**
	 * Build a preference for one account, app and key.
	 *
	 * @param array<int,string> $gaps The unresolved lookups.
	 *
	 * @return ExampleSetDeclaredPreference
	 */
	private function preference(array $gaps): ExampleSetDeclaredPreference {
		$key = new UserPreferenceKey(['user' => 'alice', 'app' => 'dashboard', 'key' => 'layout']);

		return new ExampleSetDeclaredPreference(key: $key, value: 'grid', gaps: $gaps);
	}//end preference()

	/**
	 * The record key is app, account and key joined by slashes.
	 *
	 * @return void
	 */
	public function testTheNameIsAppAccountAndKey(): void {
		$this->assertSame('dashboard/alice/layout', $this->preference(gaps: [])->name());
	}//end testTheNameIsAppAccountAndKey()

	/**
	 * With no unresolved lookup the preference is resolved.
	 *
	 * @return void
	 */
	public function testNoGapsMeansResolved(): void {
		$this->assertTrue($this->preference(gaps: [])->resolved());
	}//end testNoGapsMeansResolved()

	/**
	 * One unresolved lookup is enough to leave it unresolved.
	 *
	 * @return void
	 */
	public function testAnyGapMeansUnresolved(): void {
		$this->assertFalse($this->preference(gaps: ['{{user.team}}'])->resolved());
	}//end testAnyGapMeansUnresolved()
}//end class
