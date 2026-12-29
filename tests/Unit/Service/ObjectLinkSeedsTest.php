<?php

/**
 * ObjectLinkSeedsTest
 *
 * The object link seeds port: links are built from fields and stored, a Talk link
 * joining the same object and room is reused, and links are checked and removed by
 * row id or by their object/target pair.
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
use OCA\OpenRegister\Db\EmailLink;
use OCA\OpenRegister\Db\EmailLinkMapperInterface;
use OCA\OpenRegister\Db\TalkLink;
use OCA\OpenRegister\Db\TalkLinkMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\ObjectLinkSeedsInterface;
use OCA\OpenRegister\Service\Integration\IntegrationWiring;
use OCA\OpenRegister\Service\ObjectLinkSeeds;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * ObjectLinkSeeds over mocked link mappers.
 */
final class ObjectLinkSeedsTest extends TestCase {

	/** @var EmailLinkMapperInterface&MockObject */
	private EmailLinkMapperInterface $emails;

	/** @var DeckLinkMapperInterface&MockObject */
	private DeckLinkMapperInterface $decks;

	/** @var TalkLinkMapperInterface&MockObject */
	private TalkLinkMapperInterface $talks;

	/** @var CalendarLinkMapperInterface&MockObject */
	private CalendarLinkMapperInterface $calendars;

	private ObjectLinkSeeds $seeds;

	protected function setUp(): void {
		parent::setUp();
		$this->emails    = $this->createMock(EmailLinkMapperInterface::class);
		$this->decks     = $this->createMock(DeckLinkMapperInterface::class);
		$this->talks     = $this->createMock(TalkLinkMapperInterface::class);
		$this->calendars = $this->createMock(CalendarLinkMapperInterface::class);
		$this->seeds     = new ObjectLinkSeeds($this->emails, $this->decks, $this->talks, $this->calendars);
	}//end setUp()

	public function testIntegrationsBindsThePort(): void {
		$this->assertSame(ObjectLinkSeeds::class, IntegrationWiring::bindings()[ObjectLinkSeedsInterface::class]);
		$this->assertSame(['email', 'deck', 'talk', 'calendar'], ObjectLinkSeedsInterface::KINDS);
	}//end testIntegrationsBindsThePort()

	public function testSeedBuildsTheLinkFromItsFields(): void {
		$this->emails->expects($this->once())->method('insert')->willReturnCallback(function (EmailLink $link): EmailLink {
			$this->assertSame('obj-1', $link->getObjectUuid());
			$this->assertSame('Aanvraag', $link->getSubject());
			$link->setId(9);
			return $link;
		});

		$this->assertSame('9', $this->seeds->seed(kind: 'email', fields: ['objectUuid' => 'obj-1', 'subject' => 'Aanvraag']));
	}//end testSeedBuildsTheLinkFromItsFields()

	public function testASeededTalkLinkIsReused(): void {
		$existing = new TalkLink();
		$existing->setId(7);
		$this->talks->method('findByObjectAndRoom')->with('obj-1', 'tok-1')->willReturn($existing);
		$this->talks->expects($this->never())->method('insert');

		$this->assertSame('7', $this->seeds->seed(kind: 'talk', fields: ['objectUuid' => 'obj-1', 'roomToken' => 'tok-1']));
	}//end testASeededTalkLinkIsReused()

	public function testIsSeededByRowIdAndByPair(): void {
		$this->emails->method('find')->willThrowException(new DoesNotExistException('gone'));
		$this->decks->method('find')->willReturn(new DeckLink());
		$this->talks->method('findByObjectAndRoom')->willReturn(null);

		$this->assertFalse($this->seeds->isSeeded(kind: 'email', linkId: '3'));
		$this->assertTrue($this->seeds->isSeeded(kind: 'deck', linkId: '4'));
		$this->assertFalse($this->seeds->isSeeded(kind: 'talk', linkId: 'obj-1/tok-1'));
	}//end testIsSeededByRowIdAndByPair()

	public function testUnseedByPairDeletesEveryLinkOfTheObjectToTheTarget(): void {
		$this->decks->expects($this->once())->method('deleteByObjectAndCard')->with('obj-1', 12)->willReturn(1);
		$this->talks->expects($this->once())->method('deleteByObjectAndRoom')->with('obj-1', 'tok-1')->willReturn(0);
		$this->calendars->expects($this->once())->method('deleteByObjectAndEvent')->with('obj-1', 'ABC')->willReturn(2);

		$this->assertTrue($this->seeds->unseed(kind: 'deck', linkId: 'obj-1/12'));
		$this->assertFalse($this->seeds->unseed(kind: 'talk', linkId: 'obj-1/tok-1'));
		$this->assertTrue($this->seeds->unseed(kind: 'calendar', linkId: 'obj-1/ABC'));
	}//end testUnseedByPairDeletesEveryLinkOfTheObjectToTheTarget()

	public function testUnseedByRowId(): void {
		$link = new EmailLink();
		$this->emails->method('find')->with(5)->willReturn($link);
		$this->emails->expects($this->once())->method('delete')->with($link);

		$this->assertTrue($this->seeds->unseed(kind: 'email', linkId: '5'));
	}//end testUnseedByRowId()

	public function testAnUnknownKindIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->seeds->seed(kind: 'fax', fields: []);
	}//end testAnUnknownKindIsRefused()
}//end class
