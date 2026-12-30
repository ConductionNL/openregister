<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use OCA\OpenRegister\Service\Archival\ArchivalRetentionGuard;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The refusal wording ArchivalRetentionGuard reads from archival-retention-wording.json:
 * every context has a text for every ground, keyed by the class's own constants, and
 * every text says what happened, on what basis and what happens next.
 */
#[CoversClass(\OCA\OpenRegister\Service\Archival\ArchivalRetentionGuard::class)]
class ArchivalRetentionWordingFileTest extends TestCase {

	/**
	 * @return array<string, array<string, array<string, string>>>
	 */
	private static function wording(): array {
		return (new ReflectionMethod(ArchivalRetentionGuard::class, 'wording'))->invoke(null);
	}

	public function testEveryContextHasATextForEveryGround(): void {
		$grounds = [
			ArchivalRetentionGuard::GROUND_ARCHIVAL,
			ArchivalRetentionGuard::GROUND_LEGAL_HOLD,
			ArchivalRetentionGuard::GROUND_UNRESOLVED,
		];

		$this->assertSame([ArchivalRetentionGuard::CONTEXT_ERASURE, ArchivalRetentionGuard::CONTEXT_CASCADE], array_keys(self::wording()));
		foreach (self::wording() as $context => $texts) {
			$this->assertSame($grounds, array_keys($texts), $context);
		}
	}

	public function testEveryTextHasAMessageABasisAndAnAction(): void {
		foreach (self::wording() as $context => $texts) {
			foreach ($texts as $ground => $text) {
				$this->assertSame(['message', 'basis', 'action'], array_keys($text), $context . '/' . $ground);
				foreach ($text as $part) {
					$this->assertNotSame('', trim($part), $context . '/' . $ground);
				}
			}
		}

		$this->assertSame(
			'Name this record in your answer to the requester. A records officer decides when it may be destroyed.',
			self::wording()[ArchivalRetentionGuard::CONTEXT_ERASURE][ArchivalRetentionGuard::GROUND_ARCHIVAL]['action']
		);
	}
}
