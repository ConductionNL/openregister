<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\DraftCreatedEvent;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\QuietEvent;
use OCA\OpenRegister\Service\Object\QuietWriteScope;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The quiet write scope: active inside run(), nested, and closed after a failure.
 *
 * @spec openspec/changes/flow-runs-can-suppress-events/specs/flow-engine/spec.md#requirement-a-flow-run-can-declare-that-its-writes-suppress-events
 */
class QuietWriteScopeTest extends TestCase {
	/**
	 * The scope is active inside run() only, returns the work's result, and nests.
	 *
	 * @return void
	 */
	public function testTheScopeIsActiveOnlyInsideRunAndNests(): void {
		$scope = new QuietWriteScope();
		$this->assertFalse($scope->isActive());

		$seen = $scope->run(
			function () use ($scope): array {
				$inner = (new QuietWriteScope())->run(fn (): bool => $scope->isActive());

				return [$inner, $scope->isActive()];
			}
		);

		$this->assertSame(expected: [true, true], actual: $seen);
		$this->assertFalse($scope->isActive());
	}//end testTheScopeIsActiveOnlyInsideRunAndNests()

	/**
	 * Work that throws still closes the scope, so later writes are not quiet.
	 *
	 * @return void
	 */
	public function testAFailureClosesTheScope(): void {
		$scope = new QuietWriteScope();
		try {
			$scope->run(fn () => throw new RuntimeException('step failed'));
			$this->fail('The failure should reach the caller.');
		} catch (RuntimeException $e) {
			$this->assertSame('step failed', $e->getMessage());
		}

		$this->assertFalse($scope->isActive());
	}//end testAFailureClosesTheScope()

	/**
	 * An event is not quiet by default; asQuiet() returns a quiet copy and leaves the original as it was.
	 *
	 * @return void
	 */
	public function testAsQuietCopiesTheEvent(): void {
		$event = new ObjectCreatedEvent(object: new ObjectEntity());
		$quiet = $event->asQuiet();

		$this->assertFalse($event->isQuiet());
		$this->assertTrue($quiet->isQuiet());
		$this->assertSame($event->getObject(), $quiet->getObject());
	}//end testAsQuietCopiesTheEvent()

	/**
	 * QuietEvent answers true only for a quiet object event, subclasses included, and false for any other event.
	 *
	 * @return void
	 */
	public function testQuietEventKnowsOnlyQuietObjectEvents(): void {
		$object = new ObjectEntity();

		$this->assertTrue((new QuietEvent())->isQuiet(event: (new DraftCreatedEvent(object: $object))->asQuiet()));
		$this->assertFalse((new QuietEvent())->isQuiet(event: new ObjectCreatedEvent(object: $object)));
		$this->assertFalse((new QuietEvent())->isQuiet(event: new Event()));
	}//end testQuietEventKnowsOnlyQuietObjectEvents()
}//end class
