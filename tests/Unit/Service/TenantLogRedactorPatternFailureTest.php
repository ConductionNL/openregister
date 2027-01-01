<?php

/**
 * TenantLogRedactor drops a line whose text a redaction pattern cannot be run against.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\TenantLogRedactor;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\TenantLogRedactor::class)]
final class TenantLogRedactorPatternFailureTest extends TestCase {

	/**
	 * With PCRE unable to finish a match, the line is dropped and the drop counted, never passed on unredacted.
	 *
	 * @return void
	 */
	public function testAPatternThatCannotRunDropsTheLine(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueInt')->willReturn(4);
		$appConfig->expects($this->once())->method('setValueInt')->with('openregister', $this->isType('string'), 5);

		$jit       = ini_get('pcre.jit');
		$backtrack = ini_get('pcre.backtrack_limit');
		ini_set('pcre.jit', '0');
		ini_set('pcre.backtrack_limit', '1');
		try {
			$line = (new TenantLogRedactor($appConfig))->line(['message' => 'Bearer ' . str_repeat('b', 50) . '!']);
		} finally {
			ini_set('pcre.backtrack_limit', (string)$backtrack);
			ini_set('pcre.jit', (string)$jit);
		}

		$this->assertNull($line);
	}//end testAPatternThatCannotRunDropsTheLine()
}//end class
