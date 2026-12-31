<?php

/**
 * ProcessingAttribution: the activity a read is logged against, or the flagged fallback.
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
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/avg-verwerkingsregister/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion and mock helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Verwerkingsactiviteit;
use OCA\OpenRegister\Db\VerwerkingsactiviteitMapperInterface;
use OCA\OpenRegister\Service\ProcessingAttribution;
use OCA\OpenRegister\Service\ProcessingLogService;
use OCA\OpenRegister\Kernel\Contracts\Compliance\ProcessingRead;
use OCA\OpenRegister\Service\ReadCaptureRun;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\ProcessingAttribution
 *
 * @spec openspec/specs/avg-verwerkingsregister/spec.md
 */
class ProcessingAttributionTest extends TestCase {

	/**
	 * A run for the given action and attribution value, anchored on an object of organisation org-1.
	 *
	 * @param string $action      The read's action.
	 * @param mixed  $attribution The configuration's attribution value.
	 *
	 * @return ReadCaptureRun The run.
	 */
	private static function runFor(string $action, mixed $attribution): ReadCaptureRun {
		$anchor = new ObjectEntity();
		$anchor->setOrganisation('org-1');

		return new ReadCaptureRun(
			read: new ProcessingRead(action: $action),
			anchor: $anchor,
			objects: [$anchor],
			config: ['attribution' => $attribution]
		);
	}//end runFor()

	/**
	 * An activity with the given uuid and status.
	 *
	 * @param string $uuid   The uuid.
	 * @param string $status The status.
	 *
	 * @return Verwerkingsactiviteit The activity.
	 */
	private static function activity(string $uuid, string $status='active'): Verwerkingsactiviteit {
		$activity = new Verwerkingsactiviteit();
		$activity->setUuid($uuid);
		$activity->setStatus($status);

		return $activity;
	}//end activity()

	/**
	 * The action's own reference wins over the default.
	 *
	 * @return void
	 */
	public function testTheActionsReferenceWinsOverTheDefault(): void {
		$mapper = $this->createMock(VerwerkingsactiviteitMapperInterface::class);
		$mapper->expects($this->once())->method('resolveReference')->with('act-export')->willReturn(self::activity(uuid: 'uuid-export'));
		$mapper->expects($this->never())->method('findByCode');

		$run = self::runFor(action: 'export', attribution: ['export' => 'act-export', 'default' => 'act-d']);

		$this->assertSame('uuid-export', (new ProcessingAttribution(vrwMapper: $mapper))->activityUuid($run));
	}//end testTheActionsReferenceWinsOverTheDefault()

	/**
	 * Without a reference for the action the default applies.
	 *
	 * @return void
	 */
	public function testTheDefaultAppliesWithoutAnActionReference(): void {
		$mapper = $this->createMock(VerwerkingsactiviteitMapperInterface::class);
		$mapper->expects($this->once())->method('resolveReference')->with('act-d')->willReturn(self::activity(uuid: 'uuid-d'));

		$run = self::runFor(action: 'read', attribution: ['default' => 'act-d']);

		$this->assertSame('uuid-d', (new ProcessingAttribution(vrwMapper: $mapper))->activityUuid($run));
	}//end testTheDefaultAppliesWithoutAnActionReference()

	/**
	 * A retired activity takes no new processing: the existing fallback activity is used.
	 *
	 * @return void
	 */
	public function testARetiredActivityFallsBackToTheExistingFallback(): void {
		$mapper = $this->createMock(VerwerkingsactiviteitMapperInterface::class);
		$mapper->method('resolveReference')->willReturn(self::activity(uuid: 'uuid-old', status: 'retired'));
		$mapper->method('findByCode')->with(ProcessingLogService::FALLBACK_CODE)->willReturn(self::activity(uuid: 'uuid-fallback'));
		$mapper->expects($this->never())->method('insert');

		$run = self::runFor(action: 'read', attribution: ['default' => 'act-d']);

		$this->assertSame('uuid-fallback', (new ProcessingAttribution(vrwMapper: $mapper))->activityUuid($run));
	}//end testARetiredActivityFallsBackToTheExistingFallback()

	/**
	 * An archived activity takes no new processing either: the existing fallback activity is used.
	 *
	 * @return void
	 */
	public function testAnArchivedActivityFallsBackToTheExistingFallback(): void {
		$mapper = $this->createMock(VerwerkingsactiviteitMapperInterface::class);
		$mapper->method('resolveReference')->willReturn(self::activity(uuid: 'uuid-old', status: 'archived'));
		$mapper->method('findByCode')->with(ProcessingLogService::FALLBACK_CODE)->willReturn(self::activity(uuid: 'uuid-fallback'));
		$mapper->expects($this->never())->method('insert');

		$run = self::runFor(action: 'read', attribution: ['read' => 'act-old']);

		$this->assertSame('uuid-fallback', (new ProcessingAttribution(vrwMapper: $mapper))->activityUuid($run));
	}//end testAnArchivedActivityFallsBackToTheExistingFallback()

	/**
	 * A retired activity with no fallback yet gets the fallback created, never the retired uuid.
	 *
	 * @return void
	 */
	public function testARetiredActivityCreatesTheFallbackWhenNoneExists(): void {
		$mapper = $this->createMock(VerwerkingsactiviteitMapperInterface::class);
		$mapper->method('resolveReference')->willReturn(self::activity(uuid: 'uuid-old', status: 'retired'));
		$mapper->method('findByCode')->willReturn(null);
		$mapper->expects($this->once())->method('insert')->willReturn(self::activity(uuid: 'uuid-new'));

		$run = self::runFor(action: 'read', attribution: ['default' => 'act-d']);

		$this->assertSame('uuid-new', (new ProcessingAttribution(vrwMapper: $mapper))->activityUuid($run));
	}//end testARetiredActivityCreatesTheFallbackWhenNoneExists()

	/**
	 * With no attribution map and no fallback yet, the fallback is created for the anchor's organisation.
	 *
	 * @return void
	 */
	public function testTheFallbackIsCreatedForTheOrganisationOnFirstUse(): void {
		$mapper = $this->createMock(VerwerkingsactiviteitMapperInterface::class);
		$mapper->expects($this->never())->method('resolveReference');
		$mapper->method('findByCode')->willReturn(null);
		$mapper->expects($this->once())->method('insert')->with(
			$this->callback(
				static fn (Verwerkingsactiviteit $activity): bool => $activity->getCode() === ProcessingLogService::FALLBACK_CODE
					&& $activity->getOrganisationId() === 'org-1'
					&& $activity->getLegalBasis() === 'public_task'
			)
		)->willReturn(self::activity(uuid: 'uuid-new'));

		$run = self::runFor(action: 'read', attribution: 'not-a-map');

		$this->assertSame('uuid-new', (new ProcessingAttribution(vrwMapper: $mapper))->activityUuid($run));
	}//end testTheFallbackIsCreatedForTheOrganisationOnFirstUse()
}//end class
