<?php

/**
 * Unit tests for LifecycleGraphCandidates.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Lifecycle
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Lifecycle\LifecycleGraphBlock;
use OCA\OpenRegister\Service\Lifecycle\LifecycleGraphCandidates;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * The moves a graph-mode lifecycle offers from the current sibling.
 */
class LifecycleGraphCandidatesTest extends TestCase {

	/**
	 * A forward-only graph over step siblings under the object's case.
	 *
	 * @var array<string, string>
	 */
	private const GRAPH = [
		'schema' => 'step',
		'parentField' => 'case',
		'orderField' => 'pos',
		'parentFrom' => 'case',
		'allowedMoves' => 'forward',
	];

	/**
	 * Candidates over a sibling read that answers $rows.
	 *
	 * @param array $rows The siblings.
	 *
	 * @return LifecycleGraphCandidates The candidates.
	 */
	private function candidates(array $rows): LifecycleGraphCandidates {
		$objects = $this->createMock(originalClassName: ObjectOperationsInterface::class);
		$objects->method('findAll')->willReturn($rows);

		return new LifecycleGraphCandidates(
			objectService: $objects,
			schemaMapper: $this->createMock(originalClassName: SchemaMapperInterface::class),
			permissionHandler: $this->createMock(originalClassName: ObjectAccessInterface::class),
			userSession: $this->createMock(originalClassName: IUserSession::class)
		);
	}//end candidates()

	/**
	 * A step sibling.
	 *
	 * @param string $uuid  The uuid.
	 * @param int    $pos   Its order.
	 * @param string $title Its title.
	 *
	 * @return ObjectEntity The step.
	 */
	private static function step(string $uuid, int $pos, string $title): ObjectEntity {
		$step = new ObjectEntity();
		$step->setUuid($uuid);
		$step->setObject(['pos' => $pos, 'title' => $title]);

		return $step;
	}//end step()

	/**
	 * The object under case p-1, at the given step.
	 *
	 * @param string $at The current step's uuid.
	 *
	 * @return ObjectEntity The object.
	 */
	private static function at(string $at): ObjectEntity {
		$object = new ObjectEntity();
		$object->setObject(['case' => 'p-1', 'step' => $at]);

		return $object;
	}//end at()

	/**
	 * The actions a forward graph offers from the current step.
	 *
	 * @param string $current The current step's uuid.
	 *
	 * @return list<string> The offered actions.
	 */
	private function offered(string $current): array {
		$candidates = $this->candidates(rows: [self::step(uuid: 's2', pos: 2, title: 'Check'), self::step(uuid: 's1', pos: 1, title: 'Intake')]);
		$actions    = $candidates->deriveGraphActions(object: self::at(at: $current), graph: new LifecycleGraphBlock(block: self::GRAPH, field: 'step'));

		return array_map(static fn (array $action): string => $action['action'].' '.$action['label'], $actions);
	}//end offered()

	/**
	 * A forward graph offers the next sibling, labelled by its title.
	 *
	 * @return void
	 */
	public function testForwardGraphOffersTheNextSibling(): void {
		$this->assertSame(expected: ['move-to-s2 Check'], actual: $this->offered(current: 's1'));
	}//end testForwardGraphOffersTheNextSibling()

	/**
	 * An unknown current value recovers to the first sibling only.
	 *
	 * @return void
	 */
	public function testUnknownCurrentRecoversToTheFirstSibling(): void {
		$this->assertSame(expected: ['move-to-s1 Intake'], actual: $this->offered(current: 'gone'));
	}//end testUnknownCurrentRecoversToTheFirstSibling()

	/**
	 * Without siblings there is nothing to offer, and a graph without forms declares none.
	 *
	 * @return void
	 */
	public function testNoSiblingsOffersNothing(): void {
		$candidates = $this->candidates(rows: []);

		$graph      = new LifecycleGraphBlock(block: self::GRAPH, field: 'step');

		$this->assertSame(expected: [], actual: $candidates->graphCandidates(object: self::at(at: 's1'), graph: $graph));
		$this->assertFalse(condition: $candidates->declaresForms(graph: self::GRAPH));
	}//end testNoSiblingsOffersNothing()
}//end class
