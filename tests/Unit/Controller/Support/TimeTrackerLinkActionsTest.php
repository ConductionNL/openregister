<?php

/**
 * TimeTrackerLinkActions: the link, unlink, capture and client-list actions of the time-tracker link controller.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Exception;
use OCA\OpenRegister\Controller\Support\TimeTrackerLinkActions;
use OCA\OpenRegister\Controller\Support\TimeTrackerLinksControllerServices;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\TimeTrackerLink;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\LinkTarget;
use OCA\OpenRegister\Service\TimeTracker\TimeEntry;
use OCA\OpenRegister\Service\TimeTrackerLinkServiceInterface;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
 */
class TimeTrackerLinkActionsTest extends TestCase {

	/**
	 * The link service the actions call.
	 *
	 * @var TimeTrackerLinkServiceInterface&MockObject
	 */
	private TimeTrackerLinkServiceInterface&MockObject $links;

	/**
	 * The objects the link-target resolver was asked about.
	 *
	 * @var ObjectEntity[]
	 */
	private array $resolved = [];

	protected function setUp(): void {
		$this->links = $this->createMock(TimeTrackerLinkServiceInterface::class);
	}

	/**
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return TimeTrackerLinkActions
	 */
	private function actions(array $params): TimeTrackerLinkActions {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => $params[$key] ?? $default
		);
		$request->method('getParams')->willReturn($params);

		return new TimeTrackerLinkActions(
			$request,
			new TimeTrackerLinksControllerServices(
				linkService: $this->links,
				objectService: $this->createMock(ObjectOperationsInterface::class)
			)
		);
	}

	private function object(string $uuid): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		return $object;
	}

	private function targetOf(): \Closure {
		return function (ObjectEntity $object): LinkTarget {
			$this->resolved[] = $object;
			return new LinkTarget(objectUuid: $object->getUuid(), registerId: 3);
		};
	}

	public function testLinkLinksTheEntryNamedInTheBodyToTheObjectsTarget(): void {
		$stored = new TimeTrackerLink();
		$stored->setEntryType('task');
		$this->links->expects($this->once())->method('linkEntry')->willReturnCallback(
			function (LinkTarget $target, TimeEntry $entry) use ($stored): TimeTrackerLink {
				$this->assertSame('obj-1', $target->objectUuid);
				$this->assertSame(3, $target->registerId);
				$this->assertSame('task', $entry->type);
				$this->assertSame('42', $entry->id);
				return $stored;
			}
		);
		$object = $this->object('obj-1');

		$response = ($this->actions(['entryType' => 'task', 'id' => '42'])->link($this->targetOf()))($object);

		$this->assertSame(201, $response->getStatus());
		$this->assertSame($stored->jsonSerialize(), $response->getData());
		$this->assertSame([$object], $this->resolved);
	}

	public function testLinkWithoutAnEntryTypeIsRefusedAndLinksNothing(): void {
		$this->links->expects($this->never())->method('linkEntry');

		$response = ($this->actions(['id' => '42'])->link($this->targetOf()))($this->object('obj-1'));

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['error' => 'entryType is required'], $response->getData());
	}

	public function testLinkWithABlankIdIsRefused(): void {
		$this->links->expects($this->never())->method('linkEntry');

		$response = ($this->actions(['entryType' => 'client', 'id' => '  '])->link($this->targetOf()))($this->object('obj-1'));

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['error' => 'id is required'], $response->getData());
	}

	public function testUnlinkRemovesTheEntryFromTheObject(): void {
		$this->links->expects($this->once())->method('unlink')->with('obj-9', 'entry-5');

		$response = ($this->actions([])->unlink('entry-5'))($this->object('obj-9'));

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['success' => true], $response->getData());
	}

	public function testCaptureWithoutACaptureServiceFailsAsUnavailableAfterResolvingTheTarget(): void {
		$object = $this->object('obj-2');
		$capture = $this->actions(['durationMinutes' => 30])->capture($this->targetOf(), '1/2');

		try {
			$capture($object);
			$this->fail('Expected the capture to fail without a capture service.');
		} catch (Exception $e) {
			$this->assertSame(503, $e->getCode());
			$this->assertSame('Time capture is not available', $e->getMessage());
		}

		$this->assertSame([$object], $this->resolved);
	}

	public function testAvailableClientsPassesTheRequestsSearch(): void {
		$this->links->expects($this->once())->method('getAvailableClients')->with('acme')->willReturn([['id' => 'c1']]);

		$this->assertSame([['id' => 'c1']], $this->actions(['search' => 'acme'])->availableClients());
	}

	public function testAvailableClientsWithoutASearchAsksForAll(): void {
		$this->links->expects($this->once())->method('getAvailableClients')->with(null)->willReturn([]);

		$this->assertSame([], $this->actions([])->availableClients());
	}
}
