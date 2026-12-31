<?php

declare(strict_types=1);

/**
 * Which mime types the text extraction treats as a Word document
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Files\Service\TextExtractionService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * DOCX, DOC and ODT are Word documents; other office and text types are not.
 */
#[CoversClass(\OCA\OpenRegister\Files\Service\TextExtractionService::class)]
class TextExtractionWordMimeTest extends TestCase {

	/**
	 * Ask the service whether a mime type is a Word document.
	 *
	 * @param string $mimeType The mime type.
	 *
	 * @return bool
	 */
	private static function isWord(string $mimeType): bool {
		$reflection = new \ReflectionClass(TextExtractionService::class);
		$service = $reflection->newInstanceWithoutConstructor();
		$method = $reflection->getMethod('isWordDocument');
		$method->setAccessible(true);

		return $method->invoke($service, $mimeType);
	}//end isWord()

	/**
	 * An ODT mime type is recognised as a Word document.
	 *
	 * @spec openspec/specs/text-extraction-word/spec.md#scenario-odt-mime-is-recognised-as-a-word-document
	 *
	 * @return void
	 */
	public function testAnOdtIsAWordDocument(): void {
		$this->assertTrue(self::isWord('application/vnd.oasis.opendocument.text'));
		$this->assertTrue(self::isWord('application/vnd.openxmlformats-officedocument.wordprocessingml.document'));
		$this->assertTrue(self::isWord('application/msword'));
	}//end testAnOdtIsAWordDocument()

	/**
	 * Spreadsheets, presentations and PDF stay with their own readers.
	 *
	 * @return void
	 */
	public function testOtherOfficeTypesAreNotWordDocuments(): void {
		$this->assertFalse(self::isWord('application/vnd.oasis.opendocument.spreadsheet'));
		$this->assertFalse(self::isWord('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'));
		$this->assertFalse(self::isWord('application/pdf'));
		$this->assertFalse(self::isWord('application/vnd.oasis.opendocument.text-template'));
	}//end testOtherOfficeTypesAreNotWordDocuments()
}//end class
