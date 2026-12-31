<?php

/**
 * AnonymisedEmlAttachment tests: the JSON form base64-encodes the redacted
 * bytes, keeps null content as null and carries the nested message.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/eml-anonymisation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

use OCA\OpenRegister\Files\Service\File\AnonymisedEmlAttachment;
use OCA\OpenRegister\Files\Service\File\AnonymisedEmlBody;
use OCA\OpenRegister\Files\Service\File\AnonymisedEmlStructure;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests AnonymisedEmlAttachment.
 */
#[CoversClass(AnonymisedEmlAttachment::class)]
#[UsesClass(AnonymisedEmlStructure::class)]
#[UsesClass(AnonymisedEmlBody::class)]
class AnonymisedEmlAttachmentTest extends TestCase
{
	/**
	 * The redacted bytes are base64-encoded in the JSON form and the other fields are kept.
	 *
	 * @return void
	 */
	public function testJsonSerializeBase64EncodesTheRedactedContent(): void
	{
		$attachment = new AnonymisedEmlAttachment(
			filename: 'letter.pdf',
			mimeType: 'application/pdf',
			redactedContent: "\x00binary\xff",
			unsupported: false,
		);

		$json = $attachment->jsonSerialize();

		$this->assertSame(base64_encode("\x00binary\xff"), $json['redactedContent']);
		$this->assertSame('letter.pdf', $json['filename']);
		$this->assertSame('application/pdf', $json['mimeType']);
		$this->assertFalse($json['unsupported']);
		$this->assertNull($json['nestedEml']);

	}//end testJsonSerializeBase64EncodesTheRedactedContent()

	/**
	 * An unsupported attachment drops its content: the JSON form holds null, not an empty string.
	 *
	 * @return void
	 */
	public function testJsonSerializeKeepsNullContentNullForAnUnsupportedAttachment(): void
	{
		$attachment = new AnonymisedEmlAttachment(
			filename: 'archive.bin',
			mimeType: 'application/octet-stream',
			redactedContent: null,
			unsupported: true,
		);

		$json = $attachment->jsonSerialize();

		$this->assertNull($json['redactedContent']);
		$this->assertTrue($json['unsupported']);

	}//end testJsonSerializeKeepsNullContentNullForAnUnsupportedAttachment()

	/**
	 * An empty redacted content is encoded, not turned into null.
	 *
	 * @return void
	 */
	public function testJsonSerializeEncodesEmptyContentAsAnEmptyString(): void
	{
		$attachment = new AnonymisedEmlAttachment(
			filename: 'empty.txt',
			mimeType: 'text/plain',
			redactedContent: '',
			unsupported: false,
		);

		$this->assertSame('', $attachment->jsonSerialize()['redactedContent']);

	}//end testJsonSerializeEncodesEmptyContentAsAnEmptyString()

	/**
	 * A nested message attachment carries its structure and no content of its own.
	 *
	 * @return void
	 */
	public function testJsonSerializeCarriesTheNestedMessage(): void
	{
		$nested = new AnonymisedEmlStructure(
			headers: ['subject' => 'Inner'],
			body: new AnonymisedEmlBody(plain: 'text', html: null),
			attachments: [],
			inlineImages: [],
		);
		$attachment = new AnonymisedEmlAttachment(
			filename: 'inner.eml',
			mimeType: 'message/rfc822',
			redactedContent: null,
			unsupported: false,
			nestedEml: $nested,
		);

		$json = $attachment->jsonSerialize();

		$this->assertSame($nested, $json['nestedEml']);
		$this->assertNull($json['redactedContent']);

	}//end testJsonSerializeCarriesTheNestedMessage()
}//end class
