<?php

/**
 * EmlRedactor: a date header given as text, and no text at all.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

use OCA\OpenRegister\Files\Service\File\EmlRedactor;
use OCA\OpenRegister\Files\Service\TextExtraction\EmlBody;
use OCA\OpenRegister\Files\Service\TextExtraction\EmlStructure;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Files\Service\File\EmlRedactor::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\AnonymisedEmlStructure::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\AnonymisedEmlBody::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EmlBody::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EmlStructure::class)]
class EmlRedactorHeadersTest extends TestCase {

	/**
	 * The redactor over one replacement.
	 *
	 * @return EmlRedactor The redactor.
	 */
	private function redactor(): EmlRedactor {
		return new EmlRedactor(['Jan de Vries' => '[PERSON: 1]'], null, $this->createMock(LoggerInterface::class));
	}//end redactor()

	/**
	 * A date header that is text is redacted as text.
	 *
	 * @return void
	 */
	public function testATextDateIsRedactedAsText(): void {
		$structure = new EmlStructure(
			['from' => 'Jan de Vries', 'subject' => 'Hallo', 'date' => 'Mon, 1 Dec 2026 (Jan de Vries)'],
			new EmlBody('tekst', null),
			[]
		);

		$redacted = $this->redactor()->redact($structure);

		$this->assertSame('Mon, 1 Dec 2026 ([PERSON: 1])', $redacted->headers['date']);
		$this->assertSame('[PERSON: 1]', $redacted->headers['from']);
	}//end testATextDateIsRedactedAsText()

	/**
	 * No text stays no text.
	 *
	 * @return void
	 */
	public function testNoTextStaysNoText(): void {
		$this->assertNull($this->redactor()->text(null));
	}//end testNoTextStaysNoText()
}//end class
