<?php

/**
 * Unit tests for ProvidedText.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service;

use OCA\OpenRegister\Files\Service\ProvidedText;
use OCA\OpenRegister\Files\Service\ProvidedTextRequest;
use PHPUnit\Framework\TestCase;

/**
 * The provided text, its method and its words reach the request's own fields.
 */
class ProvidedTextTest extends TestCase {
	/**
	 * The request reads text, method and words from the provided text.
	 *
	 * @return void
	 */
	public function testTheRequestReadsTheProvidedTextsFields(): void {
		$words   = [['text' => 'Jan', 'page' => 1, 'box' => ['x' => 0.1, 'y' => 0.1, 'w' => 0.1, 'h' => 0.1]]];
		$request = new ProvidedTextRequest(fileId: 9, provided: new ProvidedText(text: 'Jan', method: 'vision', words: $words), entityTypes: ['PERSON']);

		$this->assertSame([9, 'Jan', 'vision', $words], [$request->fileId, $request->text, $request->method, $request->words]);
		$this->assertSame(['PERSON'], $request->extractionOptions()->entityTypes);
	}//end testTheRequestReadsTheProvidedTextsFields()

	/**
	 * Without a method the text counts as OCR output, and without words it carries none.
	 *
	 * @return void
	 */
	public function testTheDefaultsAreOcrAndNoWords(): void {
		$request = new ProvidedTextRequest(fileId: 9, provided: new ProvidedText(text: 'x'));

		$this->assertSame(['ocr', null], [$request->method, $request->words]);
	}//end testTheDefaultsAreOcrAndNoWords()
}//end class
