<?php

/**
 * Which method entity recognition is set to, and which it actually uses.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/app-connections/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Anonymisation;

use OCA\OpenRegister\Service\Anonymisation\BackendInfo;
use OCA\OpenRegister\Service\Anonymisation\BackendMethodRule;
use OCA\OpenRegister\Service\Anonymisation\BackendState;
use OCA\OpenRegister\Service\Anonymisation\ProbeResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(BackendMethodRule::class)]
#[UsesClass(BackendInfo::class)]
#[UsesClass(ProbeResult::class)]
final class BackendMethodRuleTest extends TestCase {

	/**
	 * One backend's record.
	 *
	 * @param string $method     The method.
	 * @param bool   $available  Whether its probe reached it.
	 * @param bool   $configured Whether it is configured.
	 *
	 * @return BackendInfo
	 */
	private static function info(string $method, bool $available, bool $configured): BackendInfo {
		return new BackendInfo(
			name: $method,
			configured: $configured,
			probe: new ProbeResult(reachable: $available, latencyMs: null, error: null, probedAt: '2026-12-26T00:00:00+00:00')
		);
	}//end info()

	/**
	 * Auto picks a reachable OpenAnonymiser, else regex.
	 *
	 * @return void
	 */
	public function testAutoPicksAReachableOpenAnonymiserElseRegex(): void {
		$rule = new BackendMethodRule();
		$up   = [BackendState::METHOD_OPENANONYMISER => self::info(BackendState::METHOD_OPENANONYMISER, true, true)];
		$down = [BackendState::METHOD_OPENANONYMISER => self::info(BackendState::METHOD_OPENANONYMISER, false, true)];

		$this->assertSame(BackendState::METHOD_OPENANONYMISER, $rule->activeMethod(stored: BackendState::METHOD_AUTO, backends: $up));
		$this->assertSame(BackendState::METHOD_REGEX, $rule->activeMethod(stored: BackendState::METHOD_AUTO, backends: $down));
		$this->assertSame(BackendState::METHOD_REGEX, $rule->activeMethod(stored: BackendState::METHOD_AUTO, backends: []));
	}//end testAutoPicksAReachableOpenAnonymiserElseRegex()

	/**
	 * A stored known method wins even when it is down; an unknown one is regex.
	 *
	 * @return void
	 */
	public function testAStoredMethodWinsAndAnUnknownOneIsRegex(): void {
		$rule = new BackendMethodRule();

		$this->assertSame(BackendState::METHOD_PRESIDIO, $rule->activeMethod(stored: BackendState::METHOD_PRESIDIO, backends: []));
		$this->assertSame(BackendState::METHOD_REGEX, $rule->activeMethod(stored: 'spacy', backends: []));
	}//end testAStoredMethodWinsAndAnUnknownOneIsRegex()

	/**
	 * The active method is used only when it is both available and configured.
	 *
	 * @return void
	 */
	public function testTheEffectiveMethodNeedsAvailableAndConfigured(): void {
		$rule = new BackendMethodRule();
		$p    = BackendState::METHOD_PRESIDIO;

		$this->assertSame($p, $rule->effectiveMethod(activeMethod: $p, backends: [$p => self::info($p, true, true)]));
		$this->assertSame(BackendState::METHOD_REGEX, $rule->effectiveMethod(activeMethod: $p, backends: [$p => self::info($p, false, true)]));
		$this->assertSame(BackendState::METHOD_REGEX, $rule->effectiveMethod(activeMethod: $p, backends: [$p => self::info($p, true, false)]));
		$this->assertSame(BackendState::METHOD_REGEX, $rule->effectiveMethod(activeMethod: $p, backends: []));
		$this->assertSame(BackendState::METHOD_REGEX, $rule->effectiveMethod(activeMethod: BackendState::METHOD_REGEX, backends: []));
	}//end testTheEffectiveMethodNeedsAvailableAndConfigured()
}//end class
