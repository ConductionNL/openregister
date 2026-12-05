<?php

/**
 * Tests for PrincipalBars.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Hardening
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Hardening;

use InvalidArgumentException;
use OCA\OpenRegister\Service\Hardening\HardeningAuditWriter;
use OCA\OpenRegister\Service\Hardening\HardeningFact;
use OCA\OpenRegister\Service\Hardening\PrincipalBars;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;

/**
 * A bar has a reason, can be lifted, and both acts are on the trail.
 */
class PrincipalBarsTest extends TestCase {

	/**
	 * The stored value.
	 *
	 * @var string
	 */
	private string $stored = '{}';

	/**
	 * The facts written to the trail.
	 *
	 * @var array<int, HardeningFact>
	 */
	private array $facts = [];

	/**
	 * Bars over an in-memory configuration.
	 *
	 * @return PrincipalBars The bars.
	 */
	private function bars(): PrincipalBars {
		$config = $this->createMock(originalClassName: IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(fn (): string => $this->stored);
		$config->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->stored = $value;
				return true;
			}
		);
		$audit = $this->createMock(originalClassName: HardeningAuditWriter::class);
		$audit->method('accepted')->willReturnCallback(
			function (HardeningFact $change): void {
				$this->facts[] = $change;
			}
		);

		return new PrincipalBars(appConfig: $config, audit: $audit);
	}//end bars()

	/**
	 * Barring records the reason and who barred; lifting removes it; both are audited.
	 *
	 * @return void
	 */
	public function testABarIsMadeWithAReasonAndLifted(): void {
		$bars = $this->bars();
		$this->assertNull(actual: $bars->barOf(userId: 'piet'));

		$bar = $bars->bar(userId: 'piet', reason: 'Herhaalde onredelijke verzoeken', barredBy: 'admin');
		$this->assertSame(expected: 'Herhaalde onredelijke verzoeken', actual: $bar['reason']);
		$this->assertSame(expected: 'admin', actual: $bars->barOf(userId: 'piet')['barredBy']);

		$this->assertTrue(condition: $bars->lift(userId: 'piet', liftedBy: 'admin'));
		$this->assertNull(actual: $bars->barOf(userId: 'piet'));
		$this->assertFalse(condition: $bars->lift(userId: 'piet', liftedBy: 'admin'));
		$this->assertSame(
			expected: ['principal.barred', 'principal.lifted'],
			actual: array_map(static fn (HardeningFact $fact): string => $fact->fact, $this->facts)
		);
	}//end testABarIsMadeWithAReasonAndLifted()

	/**
	 * A bar without a reason, or on the administrator's own account, is refused.
	 *
	 * @return void
	 */
	public function testABarNeedsAReasonAndAnotherAccount(): void {
		$bars = $this->bars();
		foreach ([['piet', '  ', 'admin'], ['admin', 'reden', 'admin'], ['', 'reden', 'admin']] as [$uid, $reason, $by]) {
			try {
				$bars->bar(userId: $uid, reason: $reason, barredBy: $by);
				$this->fail(message: 'Refused: '.$uid);
			} catch (InvalidArgumentException) {
				$this->assertSame(expected: [], actual: $bars->all());
			}
		}

		$this->assertSame(expected: [], actual: $this->facts);
	}//end testABarNeedsAReasonAndAnotherAccount()

	/**
	 * A malformed stored value reads as no bars.
	 *
	 * @return void
	 */
	public function testAnUnreadableValueBarsNobody(): void {
		$this->stored = 'not json';
		$this->assertSame(expected: [], actual: $this->bars()->all());

		$this->stored = '{"piet":"x","jan":{"reason":"r","barredBy":"a","barredAt":"t"}}';
		$this->assertSame(expected: ['jan'], actual: array_keys($this->bars()->all()));
	}//end testAnUnreadableValueBarsNobody()
}//end class
