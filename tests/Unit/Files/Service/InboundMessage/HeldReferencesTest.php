<?php

/**
 * HeldReferences keeps a message's file and the number of references held in it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\InboundMessage
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\InboundMessage;

use OCA\OpenRegister\Files\Service\InboundMessage\HeldReferences;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The file and the count come back as given, zero included.
 */
#[CoversClass(HeldReferences::class)]
final class HeldReferencesTest extends TestCase {
	/**
	 * The file id and the held count are kept apart and unchanged.
	 *
	 * @return void
	 */
	public function testTheFileAndTheCountAreKept(): void {
		$message = new HeldReferences(fileId: 42, held: 3);

		$this->assertSame(42, $message->fileId);
		$this->assertSame(3, $message->held);
		$this->assertSame(0, (new HeldReferences(fileId: 7, held: 0))->held);
	}//end testTheFileAndTheCountAreKept()
}//end class
