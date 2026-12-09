<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Service\Flow\FlowRunMarkingStore;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Workflow\Marking;

/**
 * FlowRunMarkingStore keeps a run's workflow marking on the run. Lived as a
 * second class in FlowRunServiceTest.php, where PHPUnit never discovered it.
 */
class FlowRunMarkingStoreTest extends TestCase {
	public function testTheMarkingRoundTripsThroughTheRun(): void {
		$run = new FlowRun();
		$store = new FlowRunMarkingStore($run);

		$store->setMarking(new \stdClass(), new Marking(['a' => 1, 'b' => 1]));

		$this->assertSame(['a' => 1, 'b' => 1], $run->getMarking());
		$this->assertSame(['a' => 1, 'b' => 1], $store->getMarking(new \stdClass())->getPlaces());
	}

	public function testAnEmptyRunStartsWithAnEmptyMarking(): void {
		$store = new FlowRunMarkingStore(new FlowRun());

		$this->assertSame([], $store->getMarking(new \stdClass())->getPlaces());
	}

	/**
	 * A hand-authored fixture tends to be a list of place names rather than a
	 * place => tokens map; accept it rather than silently marking nothing.
	 */
	public function testAListOfPlaceNamesIsAccepted(): void {
		$run = new FlowRun();
		$run->setMarking(['a', 'b']);

		$this->assertSame(['a' => 1, 'b' => 1], (new FlowRunMarkingStore($run))->getMarking(new \stdClass())->getPlaces());
	}
}
