<?php

/**
 * RevealFlusher: an identifier-match entry records who asked and whether it matched, never the number.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Service\Rbac\RevealFlusher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Rbac\RevealFlusher::class)]
final class RevealFlusherChangedFieldTest extends TestCase {

	/**
	 * The changed field of an identifier match carries identifier, app and match flag only.
	 *
	 * @return void
	 */
	public function testAnIdentifierMatchRecordsIdentifierAppAndMatchFlag(): void {
		$changed = (new \ReflectionMethod(RevealFlusher::class, 'changedFor'))->invoke(
			null,
			[
				'property' => 'bsn',
				'value' => '999999999',
				'match' => ['identifier' => 'bsn', 'callingApp' => 'zaakafhandel', 'matched' => true, 'number' => '999999999'],
			]
		);

		$this->assertSame(
			['property' => 'bsn', 'identifierMatch' => 'bsn', 'callingApp' => 'zaakafhandel', 'matched' => 1],
			$changed
		);
	}//end testAnIdentifierMatchRecordsIdentifierAppAndMatchFlag()
}//end class
