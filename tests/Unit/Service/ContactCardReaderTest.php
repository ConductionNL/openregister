<?php

/**
 * ContactCardReader: the phone, organisation and avatar read from a linked contact's vCard.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Unit test of the contact card enrichment reader.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use DateTime;
use OCA\DAV\CardDAV\CardDavBackend;
use OCA\OpenRegister\Db\ContactLink;
use OCA\OpenRegister\Service\ContactCardReader;
use OCA\OpenRegister\Service\ContactCardRef;
use OCA\OpenRegister\Service\LinkSessionRuntime;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Sabre\VObject\Reader;

/**
 * Tests for ContactCardReader.
 */
class ContactCardReaderTest extends TestCase {

	/**
	 * The CardDAV backend.
	 *
	 * @var CardDavBackend&MockObject
	 */
	private CardDavBackend&MockObject $cardDav;

	/**
	 * The unit under test.
	 *
	 * @var ContactCardReader
	 */
	private ContactCardReader $reader;

	/**
	 * Wire the reader over a mocked CardDAV backend.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->cardDav = $this->createMock(CardDavBackend::class);
		$this->reader  = new ContactCardReader(
			cardDavBackend: $this->cardDav,
			runtime: new LinkSessionRuntime(
				userSession: $this->createMock(IUserSession::class),
				logger: $this->createMock(LoggerInterface::class)
			)
		);
	}

	/**
	 * A vCard with these extra lines.
	 *
	 * @param string ...$lines Extra vCard lines.
	 *
	 * @return array The CardDAV row.
	 */
	private static function card(string ...$lines): array {
		return ['carddata' => implode("\r\n", array_merge(['BEGIN:VCARD', 'VERSION:3.0', 'FN:Jan Jansen'], $lines, ['END:VCARD']))];
	}

	/**
	 * Phone, primary organisation and a URL photo are read from the card.
	 *
	 * @return void
	 */
	public function testFieldsFromACard(): void {
		$this->cardDav->expects($this->once())->method('getCard')->with(4, 'jan.vcf')
			->willReturn(self::card('TEL:', 'TEL;TYPE=work:+31 20 123', 'ORG: Gemeente Demo ;Burgerzaken', 'PHOTO;VALUE=uri:https://x/p.jpg'));
		$this->assertSame(
			['phone' => '+31 20 123', 'org' => 'Gemeente Demo', 'avatarUrl' => 'https://x/p.jpg'],
			$this->reader->fields(new ContactCardRef(addressbookId: 4, contactUri: 'jan.vcf'), 'uid-1')
		);
	}

	/**
	 * An inline photo becomes a data URL with its type; without a type it is a JPEG.
	 *
	 * @return void
	 */
	public function testInlinePhotosBecomeDataUrls(): void {
		$this->cardDav->method('getCard')->willReturnOnConsecutiveCalls(
			self::card('PHOTO;ENCODING=b;TYPE=PNG:iVBORw0KGgo='),
			self::card('PHOTO;ENCODING=b:/9j/4AAQ')
		);
		$ref = new ContactCardRef(addressbookId: 1, contactUri: 'c.vcf');
		$this->assertSame('data:image/png;base64,iVBORw0KGgo=', $this->reader->fields($ref, null)['avatarUrl']);
		$this->assertSame('data:image/jpeg;base64,/9j/4AAQ', $this->reader->fields($ref, null)['avatarUrl']);
	}

	/**
	 * Without a photo the contacts app's photo route is the avatar; no phone or org is null.
	 *
	 * @return void
	 */
	public function testWithoutAPhotoTheContactsRouteIsUsed(): void {
		$this->cardDav->method('getCard')->willReturn(self::card('ORG:;Afdeling'));
		$this->assertSame(
			['phone' => null, 'org' => null, 'avatarUrl' => '/index.php/apps/contacts/photo/uid%201'],
			$this->reader->fields(new ContactCardRef(addressbookId: 1, contactUri: 'c.vcf'), 'uid 1')
		);
	}

	/**
	 * No card coordinates: only the photo route, and nothing read.
	 *
	 * @return void
	 */
	public function testWithoutCoordinatesNothingIsRead(): void {
		$this->cardDav->expects($this->never())->method('getCard');
		$this->assertSame(['phone' => null, 'org' => null, 'avatarUrl' => '/index.php/apps/contacts/photo/u'], $this->reader->fields(null, 'u'));
		$this->assertSame(['phone' => null, 'org' => null, 'avatarUrl' => null], $this->reader->fields(new ContactCardRef(addressbookId: 1, contactUri: ''), ''));
	}

	/**
	 * A missing card, a lookup failure or an unparsable card gives empty fields.
	 *
	 * @return void
	 */
	public function testUnreadableCardsGiveEmptyFields(): void {
		$this->cardDav->method('getCard')->willReturnOnConsecutiveCalls(
			false,
			['uri' => 'no carddata'],
			$this->throwException(new RuntimeException('dav down')),
			['carddata' => 'not a vcard at all']
		);
		$ref   = new ContactCardRef(addressbookId: 1, contactUri: 'c.vcf');
		$empty = ['phone' => null, 'org' => null, 'avatarUrl' => null];
		for ($i = 0; $i < 4; $i++) {
			$this->assertSame($empty, $this->reader->fields($ref, 'u'), 'case ' . $i);
		}
	}

	/**
	 * A link is stale when never linked or linked more than a day ago.
	 *
	 * @return void
	 */
	public function testIsStale(): void {
		$now  = new DateTime('2026-12-21T12:00:00Z');
		$link = new ContactLink();
		$this->assertTrue($this->reader->isStale($link, $now));
		$link->setLinkedAt(new DateTime('2026-12-20T12:00:00Z'));
		$this->assertFalse($this->reader->isStale($link, $now));
		$link->setLinkedAt(new DateTime('2026-12-20T11:59:59Z'));
		$this->assertTrue($this->reader->isStale($link, $now));
	}

	/**
	 * A link has cached values when any of phone, org or avatar is set.
	 *
	 * @return void
	 */
	public function testHasCachedValues(): void {
		$link = new ContactLink();
		$this->assertFalse($this->reader->hasCachedValues($link));
		foreach (['setPhone', 'setOrg', 'setAvatarUrl'] as $setter) {
			$one = new ContactLink();
			$one->$setter('x');
			$this->assertTrue($this->reader->hasCachedValues($one), $setter);
		}
	}

	/**
	 * text() reads a property as a string, or null when absent.
	 *
	 * @return void
	 */
	public function testText(): void {
		$vcard = Reader::read(self::card('NOTE:hello')['carddata']);
		$this->assertSame('hello', $this->reader->text($vcard, 'NOTE'));
		$this->assertSame('Jan Jansen', $this->reader->text($vcard, 'FN'));
		$this->assertNull($this->reader->text($vcard, 'TITLE'));
	}

	/**
	 * A card row without vCard data is simply absent: nothing is parsed or logged.
	 *
	 * @return void
	 */
	public function testARowWithoutCardDataIsNotParsed(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('debug');
		$this->cardDav->method('getCard')->willReturn(['uri' => 'c.vcf']);
		$reader = new ContactCardReader(
			cardDavBackend: $this->cardDav,
			runtime: new LinkSessionRuntime(userSession: $this->createMock(IUserSession::class), logger: $logger)
		);
		$this->assertSame(
			['phone' => null, 'org' => null, 'avatarUrl' => null],
			$reader->fields(new ContactCardRef(addressbookId: 1, contactUri: 'c.vcf'), 'u')
		);
	}
}
