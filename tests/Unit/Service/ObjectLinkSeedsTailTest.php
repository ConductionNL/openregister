<?php

/**
 * ObjectLinkSeedsTailTest
 *
 * The refusals of the object link seeds port: a kind that cannot be checked or
 * removed the asked way, a malformed pair key, and removing a Deck link by row id.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/example-sets/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\OpenRegister\Db\CalendarLinkMapperInterface;
use OCA\OpenRegister\Db\DeckLink;
use OCA\OpenRegister\Db\DeckLinkMapperInterface;
use OCA\OpenRegister\Db\EmailLinkMapperInterface;
use OCA\OpenRegister\Db\TalkLinkMapperInterface;
use OCA\OpenRegister\Service\ObjectLinkSeeds;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * ObjectLinkSeeds refusals over mocked link mappers.
 */
#[CoversClass(ObjectLinkSeeds::class)]
final class ObjectLinkSeedsTailTest extends TestCase {

	/** @var DeckLinkMapperInterface&MockObject */
	private DeckLinkMapperInterface $decks;

	private ObjectLinkSeeds $seeds;

	protected function setUp(): void {
		parent::setUp();
		$this->decks = $this->createMock(DeckLinkMapperInterface::class);
		$this->seeds = new ObjectLinkSeeds(
			$this->createMock(EmailLinkMapperInterface::class),
			$this->decks,
			$this->createMock(TalkLinkMapperInterface::class),
			$this->createMock(CalendarLinkMapperInterface::class)
		);
	}//end setUp()

	public function testACalendarLinkCannotBeCheckedByItsKey(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('A "calendar" link cannot be checked by its key');
		$this->seeds->isSeeded(kind: 'calendar', linkId: 'obj-1/ABC');
	}//end testACalendarLinkCannotBeCheckedByItsKey()

	public function testUnseedRefusesAnUnknownKind(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Unknown link kind "fax"');
		$this->seeds->unseed(kind: 'fax', linkId: '1');
	}//end testUnseedRefusesAnUnknownKind()

	public function testAnEmailLinkIsNotRemovedByAPair(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('An "email" link is removed by its row id');
		$this->seeds->unseed(kind: 'email', linkId: 'obj-1/3');
	}//end testAnEmailLinkIsNotRemovedByAPair()

	public function testADeckLinkIsRemovedByRowId(): void {
		$link = $this->createMock(DeckLink::class);
		$this->decks->method('find')->with(8)->willReturn($link);
		$this->decks->expects($this->once())->method('delete')->with($link);

		$this->assertTrue($this->seeds->unseed(kind: 'deck', linkId: '8'));
	}//end testADeckLinkIsRemovedByRowId()

	public function testATalkKeyWithoutASlashIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Not an object/target link key: "tok-1"');
		$this->seeds->isSeeded(kind: 'talk', linkId: 'tok-1');
	}//end testATalkKeyWithoutASlashIsRefused()
}//end class
