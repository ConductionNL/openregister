<?php

/**
 * Unit tests for CascadeShapes::buildCascadeContext().
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Dto\DeletionAnalysis;
use OCA\OpenRegister\Dto\DeletionEffects;
use OCA\OpenRegister\Service\Object\CascadeShapes;
use OCA\OpenRegister\Service\Object\DeletionRun;
use PHPUnit\Framework\TestCase;

/**
 * The audit context of a root delete: null without targets, the trigger and three counts otherwise.
 */
class CascadeShapesContextTest extends TestCase {

	/**
	 * A deletion without cascade, set-null or set-default targets has no cascade context.
	 *
	 * @return void
	 */
	public function testNoTargetsGivesNoContext(): void {
		$run = new DeletionRun(context: [], uuid: 'root-1');

		$this->assertNull((new CascadeShapes())->buildCascadeContext(run: $run, analysis: DeletionAnalysis::empty()));
	}//end testNoTargetsGivesNoContext()

	/**
	 * With targets, the context names the trigger and counts each kind of target, in a fixed key order.
	 *
	 * @return void
	 */
	public function testTargetsGiveTheTriggerAndTheirCounts(): void {
		$schema = new Schema();
		$schema->setSlug('case');
		$run      = new DeletionRun(context: ['schema' => $schema], uuid: 'root-2');
		$analysis = new DeletionAnalysis(
			deletable: true,
			effects: new DeletionEffects(cascadeTargets: ['a', 'b'], nullifyTargets: [], defaultTargets: ['c'])
		);

		$context = (new CascadeShapes())->buildCascadeContext(run: $run, analysis: $analysis);

		$this->assertSame(
			[
				'action_type' => 'referential_integrity.root_delete',
				'triggerObject' => 'root-2',
				'triggerSchema' => 'case',
				'cascadeDeleteCount' => 2,
				'setNullCount' => 0,
				'setDefaultCount' => 1,
			],
			$context
		);
	}//end testTargetsGiveTheTriggerAndTheirCounts()

	/**
	 * Set-null targets alone are enough for a context; a run without a schema has no trigger schema.
	 *
	 * @return void
	 */
	public function testSetNullTargetsAloneGiveAContext(): void {
		$run      = new DeletionRun(context: [], uuid: 'root-3');
		$analysis = new DeletionAnalysis(deletable: true, effects: new DeletionEffects(nullifyTargets: ['x']));

		$context = (new CascadeShapes())->buildCascadeContext(run: $run, analysis: $analysis);

		$this->assertNotNull($context);
		$this->assertNull($context['triggerSchema']);
		$this->assertSame(1, $context['setNullCount']);
		$this->assertSame(0, $context['cascadeDeleteCount']);
	}//end testSetNullTargetsAloneGiveAContext()
}//end class
