<?php

/**
 * Unit test for TalkRoomLinks.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\TalkRoomLinks;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\TalkLink;
use OCA\OpenRegister\Service\TalkLink\LinkedObject;
use OCA\OpenRegister\Service\TalkLink\RoomCreation;
use OCA\OpenRegister\Service\TalkLinkServiceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Linking Talk rooms to an object, through the Talk link service.
 */
#[CoversClass(TalkRoomLinks::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\TalkLink::class)]
final class TalkRoomLinksTest extends TestCase {

	/**
	 * The Talk link service.
	 *
	 * @var TalkLinkServiceInterface&MockObject
	 */
	private TalkLinkServiceInterface&MockObject $service;

	protected function setUp(): void {
		$this->service = $this->createMock(TalkLinkServiceInterface::class);
	}//end setUp()

	private static function object(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('9f1c2d3e-0000-4000-8000-000000000001');
		$object->setRegister('3');
		$object->setSchema('12');
		return $object;
	}//end object()

	public function testLinkingARoomNamesTheObjectByUuidRegisterAndSchema(): void {
		$link = new TalkLink();
		$linked = static function (LinkedObject $object, string $token) use ($link): TalkLink {
			self::assertSame(['9f1c2d3e-0000-4000-8000-000000000001', 3, 12, 'abc123'], [$object->objectUuid, $object->registerId, $object->schemaId, $token]);
			return $link;
		};
		$this->service->expects($this->once())->method('linkRoom')->willReturnCallback($linked);

		$this->assertSame($link, (new TalkRoomLinks($this->service))->link(self::object(), 'abc123'));
	}

	public function testCreatingARoomPassesItsNameDescriptionAndType(): void {
		$link = new TalkLink();
		$created = static function (RoomCreation $creation) use ($link): TalkLink {
			self::assertSame('Zaak Z-1', $creation->roomName);
			self::assertNull($creation->description);
			self::assertSame(3, $creation->roomType);
			self::assertSame(12, $creation->object->schemaId);
			return $link;
		};
		$this->service->expects($this->once())->method('createAndLinkRoom')->willReturnCallback($created);

		$this->assertSame($link, (new TalkRoomLinks($this->service))->create(self::object(), 'Zaak Z-1', null, 3));
	}

	public function testTheOtherCallsAreHandedToTheService(): void {
		$this->service->method('isTalkAvailable')->willReturn(true);
		$this->service->method('getLinkedRooms')->with('uuid-1')->willReturn([['token' => 'abc']]);
		$this->service->method('getAvailableRoomsForUser')->with('zaak')->willReturn([['token' => 'def']]);
		$this->service->expects($this->once())->method('unlinkRoom')->with('uuid-1', 'abc');
		$links = new TalkRoomLinks($this->service);

		$this->assertTrue($links->isAvailable());
		$this->assertSame([['token' => 'abc']], $links->linkedTo('uuid-1'));
		$this->assertSame([['token' => 'def']], $links->availableFor('zaak'));
		$links->unlink('uuid-1', 'abc');
	}
}//end class
