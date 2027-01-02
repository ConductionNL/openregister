<?php

/**
 * Unit tests for the holder's view of a linked file and its download.
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\AccessLinkHolderFile;
use OCP\Files\File;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * The holder sees no storage path, only the link's own download address; a
 * file that cannot be opened gives no response.
 */
#[CoversClass(AccessLinkHolderFile::class)]
class AccessLinkHolderFileTest extends TestCase {

	/**
	 * The file descriptor loses its path and gets the link's download address.
	 *
	 * @return void
	 */
	public function testTheHolderSeesTheLinkDownloadAddress(): void {
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('linkToRoute')->with('openregister.accessLink.download', ['anchor' => 'abc'])->willReturn('/dl/abc');

		$body = (new AccessLinkHolderFile(logger: new NullLogger(), urls: $urls))->withHolderFile(
			body: ['file' => ['name' => 'a.pdf', 'path' => '/secret/a.pdf'], 'other' => 1],
			anchor: 'abc'
		);

		$this->assertSame(['file' => ['name' => 'a.pdf', 'accessUrl' => null, 'downloadUrl' => '/dl/abc'], 'other' => 1], $body);
	}//end testTheHolderSeesTheLinkDownloadAddress()

	/**
	 * Without a URL generator the download address is null; a body without a file is unchanged.
	 *
	 * @return void
	 */
	public function testWithoutUrlsTheAddressIsNull(): void {
		$holder = new AccessLinkHolderFile(logger: new NullLogger(), urls: null);

		$this->assertNull($holder->withHolderFile(body: ['file' => ['path' => 'x']], anchor: 'a')['file']['downloadUrl']);
		$this->assertSame(['title' => 't'], $holder->withHolderFile(body: ['title' => 't'], anchor: 'a'));
	}//end testWithoutUrlsTheAddressIsNull()

	/**
	 * No file, or a file that fails to open, gives no response.
	 *
	 * @return void
	 */
	public function testAMissingOrUnreadableFileGivesNoResponse(): void {
		$holder = new AccessLinkHolderFile(logger: new NullLogger(), urls: null);
		$this->assertNull($holder->attachmentOf(file: null));

		$file = $this->createMock(File::class);
		$file->method('fopen')->willThrowException(new RuntimeException('gone'));
		$this->assertNull($holder->attachmentOf(file: $file));
	}//end testAMissingOrUnreadableFileGivesNoResponse()

	/**
	 * A readable file streams as a private attachment with a safe name and a fallback type.
	 *
	 * @return void
	 */
	public function testAReadableFileStreamsAsAnAttachment(): void {
		$file = $this->createMock(File::class);
		$file->method('fopen')->willReturn(fopen('php://memory', 'rb'));
		$file->method('getMimeType')->willReturn('');
		$file->method('getName')->willReturn('my file.pdf');

		$headers = (new AccessLinkHolderFile(logger: new NullLogger(), urls: null))->attachmentOf(file: $file)->getHeaders();

		$this->assertSame('application/octet-stream', $headers['Content-Type']);
		$this->assertSame('attachment; filename="my%20file.pdf"', $headers['Content-Disposition']);
		$this->assertSame('nosniff', $headers['X-Content-Type-Options']);
		$this->assertSame('private, no-store', $headers['Cache-Control']);
	}//end testAReadableFileStreamsAsAnAttachment()
}//end class
