<?php

/**
 * CalendarLinkService answers the object calendar event links port.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\CalendarLink;
use OCA\OpenRegister\Kernel\Contracts\Integrations\ObjectCalendarEventLinksInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Kernel\Contracts\Integrations\CalendarEventKey;
use OCA\OpenRegister\Service\CalendarLinkService;
use OCA\OpenRegister\Service\LinkTarget;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The ObjectRef calls are the LinkTarget calls, with the link serialised.
 */
#[CoversClass(\OCA\OpenRegister\Service\CalendarLinkService::class)]
#[UsesClass(\OCA\OpenRegister\Db\CalendarLink::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ObjectRef::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Integrations\CalendarEventKey::class)]
#[UsesClass(\OCA\OpenRegister\Service\LinkTarget::class)]
class CalendarLinkServiceObjectRefTest extends TestCase {

	public function testCreateLinkedEventOnTargetsTheObjectInItsSchema(): void {
		$link = new CalendarLink();
		$link->setId(3);
		$service = $this->getMockBuilder(CalendarLinkService::class)->disableOriginalConstructor()->onlyMethods(['createLinkedEvent'])->getMock();
		$service->expects($this->once())->method('createLinkedEvent')
			->with((new LinkTarget(objectUuid: 't-1', registerId: 4))->inSchema(schemaId: 9), ['summary' => 'Review'])
			->willReturn($link);

		$this->assertInstanceOf(ObjectCalendarEventLinksInterface::class, $service);
		$this->assertSame($link->jsonSerialize(), $service->createLinkedEventOn(new ObjectRef(register: 4, schema: 9, id: 't-1'), ['summary' => 'Review']));
	}

	public function testLinkLocatedEventOnNamesTheEventByCalendarAndUid(): void {
		$link = new CalendarLink();
		$link->setId(5);
		$service = $this->getMockBuilder(CalendarLinkService::class)->disableOriginalConstructor()->onlyMethods(['linkLocatedEvent'])->getMock();
		$service->expects($this->once())->method('linkLocatedEvent')
			->with((new LinkTarget(objectUuid: 't-1', registerId: 4))->inSchema(schemaId: 9), new CalendarEventKey(calendarUri: 'personal', eventUid: 'u-1'))
			->willReturn($link);

		$this->assertSame($link->jsonSerialize(), $service->linkLocatedEventOn(new ObjectRef(register: 4, schema: 9, id: 't-1'), 'personal', 'u-1'));
	}
}
