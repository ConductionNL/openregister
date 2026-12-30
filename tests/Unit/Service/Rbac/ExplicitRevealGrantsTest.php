<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct test of ExplicitReveal's grant and trust side: reveals are
 * granted per object for a comma list of trimmed names, a grant on any of
 * the asked ids counts, trust holds only during the operation (nested, and
 * restored after a throw), and a definition is explicit only with
 * authorization.reveal = explicit.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Rbac\ExplicitReveal;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Rbac\ExplicitReveal::class)]
#[UsesClass(\OCA\OpenRegister\Service\AnonymousEvaluationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\SystemOperationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitRevealRules::class)]
final class ExplicitRevealGrantsTest extends TestCase {

	public function testRevealsAreGrantedPerObjectForEachNamedProperty(): void {
		$reveal = new ExplicitReveal();
		$reveal->grantFor(' obj-1 ', ' bsn , iban,,');
		$reveal->grantFor('  ', 'bsn');
		$reveal->grantFor('obj-2', 'adres');

		$this->assertTrue($reveal->isGranted(['obj-1'], 'bsn'));
		$this->assertTrue($reveal->isGranted(['obj-1'], 'iban'));
		$this->assertFalse($reveal->isGranted(['obj-1'], 'adres'));
		$this->assertFalse($reveal->isGranted(['obj-1'], ''));
		$this->assertTrue($reveal->isGranted(['other', 'obj-2'], 'adres'));
		$this->assertFalse($reveal->isGranted(['', 'other'], 'bsn'));
		$this->assertFalse($reveal->isGranted([], 'bsn'));
	}//end testRevealsAreGrantedPerObjectForEachNamedProperty()

	public function testTrustHoldsOnlyDuringTheOperation(): void {
		$reveal = new ExplicitReveal();
		$this->assertFalse($reveal->isTrusted());

		$inner = fn (): bool => $reveal->isTrusted();
		$seen = $reveal->trustedDuring(fn (): array => [$reveal->isTrusted(), $reveal->trustedDuring($inner), $reveal->isTrusted()]);
		$this->assertSame([true, true, true], $seen);
		$this->assertFalse($reveal->isTrusted());

		try {
			$reveal->trustedDuring(static function (): void {
				throw new RuntimeException('boom');
			});
		} catch (RuntimeException) {
			// The throw is the point: trust must end with it.
		}

		$this->assertFalse($reveal->isTrusted());
		$this->assertSame('value', $reveal->trustedDuring(static fn (): string => 'value'));
	}//end testTrustHoldsOnlyDuringTheOperation()

	public function testADefinitionIsExplicitOnlyWithRevealExplicit(): void {
		$this->assertTrue(ExplicitReveal::isExplicit(['authorization' => ['reveal' => 'explicit', 'read' => []]]));
		$this->assertFalse(ExplicitReveal::isExplicit(['authorization' => ['reveal' => 'Explicit']]));
		$this->assertFalse(ExplicitReveal::isExplicit(['authorization' => ['reveal' => true]]));
		$this->assertFalse(ExplicitReveal::isExplicit(['authorization' => 'explicit']));
		$this->assertFalse(ExplicitReveal::isExplicit(['reveal' => 'explicit']));
		$this->assertFalse(ExplicitReveal::isExplicit('explicit'));
		$this->assertTrue(ExplicitReveal::isExplicitRules(['reveal' => 'explicit']));
		$this->assertFalse(ExplicitReveal::isExplicitRules(null));
	}//end testADefinitionIsExplicitOnlyWithRevealExplicit()
}//end class
