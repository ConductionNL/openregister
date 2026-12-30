<?php

/**
 * WriteCauseLookup: a lookup read is labelled as a lookup unless a deliberate cause is already running.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\CauseFrame;
use OCA\OpenRegister\Service\WriteCause;
use OCA\OpenRegister\Service\WriteCauseLookup;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/enhanced-audit-trail/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Service\WriteCauseLookup::class)]
class WriteCauseLookupTest extends TestCase {

	public function testAPersonsReadRunsAsALookupAndReturnsTheResult(): void {
		$seen = null;
		$out  = (new WriteCauseLookup())->asLookup(
			function () use (&$seen): string {
				$seen = (new WriteCause())->current()['cause'];
				return 'found';
			}
		);

		$this->assertSame('found', $out);
		$this->assertSame(WriteCause::LOOKUP, $seen);
		$this->assertSame(WriteCause::PERSON, (new WriteCause())->current()['cause']);
	}

	public function testAnImportKeepsItsOwnCauseInsideALookup(): void {
		$seen = null;
		(new WriteCause())->runAs(
			new CauseFrame(cause: WriteCause::IMPORT),
			function () use (&$seen): void {
				(new WriteCauseLookup())->asLookup(
					function () use (&$seen): void {
						$seen = (new WriteCause())->current()['cause'];
					}
				);
			}
		);

		$this->assertSame(WriteCause::IMPORT, $seen);
	}

	public function testTheLookupCauseIsPoppedWhenTheReadThrows(): void {
		try {
			(new WriteCauseLookup())->asLookup(
				static function (): void {
					throw new \RuntimeException('boom');
				}
			);
			$this->fail('The exception should pass through.');
		} catch (\RuntimeException $e) {
			$this->assertSame('boom', $e->getMessage());
		}

		$this->assertSame(WriteCause::PERSON, (new WriteCause())->current()['cause']);
	}
}
