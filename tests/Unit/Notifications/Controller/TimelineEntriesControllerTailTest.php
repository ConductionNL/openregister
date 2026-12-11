<?php

/**
 * Tail tests for TimelineEntriesController: naming groups without the right to manage.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Notifications\Controller;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Notifications\Controller\Support\TimelineEntriesControllerServices;
use OCA\OpenRegister\Notifications\Controller\Support\TimelineEntriesDomain;
use OCA\OpenRegister\Notifications\Controller\Support\TimelineEntriesVisibility;
use OCA\OpenRegister\Notifications\Controller\TimelineEntriesController;
use OCA\OpenRegister\Notifications\Service\Timeline\ReferenceService;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineEntrySearchService;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineEntryService;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineWriteService;
use OCA\OpenRegister\Notifications\Service\TimelineVisibilityService;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Tests\Unit\Controller\Support\TimelineEntriesControllerFactory;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Restricting an entry to groups is managing it, so a reader is refused.
 */
#[CoversClass(TimelineEntriesController::class)]
#[UsesClass(ObjectEntity::class)]
#[UsesClass(TimelineEntriesControllerServices::class)]
#[UsesClass(TimelineEntriesDomain::class)]
#[UsesClass(TimelineEntriesVisibility::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Controller\Support\ReadableObject::class)]
final class TimelineEntriesControllerTailTest extends TestCase {

	/**
	 * A caller who may not manage the object gets a 403 and nothing is written.
	 *
	 * @return void
	 */
	public function testAudienceGroupsWithoutManageRightIsForbidden(): void {
		$object = new ObjectEntity();
		$object->setUuid('case-1');
		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturn(['message' => 'x', 'audienceGroups' => ['vertrouwenspersonen']]);
		$objects = $this->createMock(ObjectService::class);
		$objects->method('getObject')->willReturn($object);
		$writer = $this->createMock(TimelineWriteService::class);
		$writer->expects($this->never())->method($this->anything());
		$visibility = $this->createMock(TimelineVisibilityService::class);
		$visibility->expects($this->atLeastOnce())->method('mayManage')->willReturn(false);

		$controller = TimelineEntriesControllerFactory::create(
			$request,
			$objects,
			$this->createMock(TimelineEntryService::class),
			$writer,
			$this->createMock(TimelineEntrySearchService::class),
			$this->createMock(ReferenceService::class),
			$visibility,
			$this->createMock(LoggerInterface::class)
		);
		$response = $controller->create('zaken', 'zaak', 'case-1');

		$this->assertSame(403, $response->getStatus());
		$this->assertSame(['message' => 'Only someone who may manage this object can restrict an entry to groups'], $response->getData());
	}//end testAudienceGroupsWithoutManageRightIsForbidden()
}//end class
