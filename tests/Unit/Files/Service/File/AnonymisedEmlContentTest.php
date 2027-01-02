<?php

/**
 * Unit tests for AnonymisedEmlContent.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

use OCA\OpenRegister\Files\Service\File\AnonymisedEmlAttachment;
use OCA\OpenRegister\Files\Service\File\AnonymisedEmlContent;
use PHPUnit\Framework\TestCase;

/**
 * The content reaches the attachment's own fields and its JSON form.
 */
class AnonymisedEmlContentTest extends TestCase {
	/**
	 * Supported content carries its bytes, base64 in JSON, and is not flagged.
	 *
	 * @return void
	 */
	public function testSupportedContentCarriesItsBytes(): void {
		$attachment = new AnonymisedEmlAttachment(filename: 'a.txt', mimeType: 'text/plain', content: new AnonymisedEmlContent(redactedContent: 'xyz'));

		$this->assertSame(['xyz', false, null], [$attachment->redactedContent, $attachment->unsupported, $attachment->nestedEml]);
		$this->assertSame(base64_encode('xyz'), $attachment->jsonSerialize()['redactedContent']);
	}//end testSupportedContentCarriesItsBytes()

	/**
	 * Unsupported content is flagged and carries no bytes.
	 *
	 * @return void
	 */
	public function testUnsupportedContentIsFlaggedWithoutBytes(): void {
		$attachment = new AnonymisedEmlAttachment(filename: 'a.xlsx', mimeType: 'application/vnd.ms-excel', content: new AnonymisedEmlContent(unsupported: true));

		$this->assertSame([null, true], [$attachment->redactedContent, $attachment->unsupported]);
		$this->assertNull($attachment->jsonSerialize()['redactedContent']);
	}//end testUnsupportedContentIsFlaggedWithoutBytes()
}//end class
