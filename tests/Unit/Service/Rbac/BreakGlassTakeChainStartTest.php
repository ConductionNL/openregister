<?php

/**
 * Reading a break-glass take back from its trail row when the chain start is blank or not a moment.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Service\Rbac\BreakGlassTake;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A blank or non-string chain start falls back to the take's own moment, never to "now".
 */
#[CoversClass(BreakGlassTake::class)]
final class BreakGlassTakeChainStartTest extends TestCase {

	public function testABlankChainStartIsTheTakenAtMoment(): void {
		$take = BreakGlassTake::fromContext(
			[
				'grantee' => 'kees',
				'verbs' => ['read'],
				'takenAt' => '2026-01-01T10:00:00+00:00',
				'until' => '2026-01-01T14:00:00+00:00',
				'chainStart' => '',
			]
		);

		$this->assertNotNull($take);
		$this->assertSame($take->takenAt, $take->chainStart);
		$this->assertSame(1767261600, $take->chainStart);
	}//end testABlankChainStartIsTheTakenAtMoment()

	public function testANonStringTakenAtIsNoTake(): void {
		$this->assertNull(
			BreakGlassTake::fromContext(['grantee' => 'kees', 'verbs' => ['read'], 'takenAt' => 1767261600, 'until' => '2026-01-01T14:00:00+00:00'])
		);
	}//end testANonStringTakenAtIsNoTake()
}//end class
