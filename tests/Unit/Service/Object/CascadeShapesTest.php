<?php

/**
 * Tests for the value shapes a delete cascade builds.
 *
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
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Dto\DeletionAnalysis;
use OCA\OpenRegister\Dto\DeletionEffects;
use OCA\OpenRegister\Service\Object\CascadeChild;
use OCA\OpenRegister\Service\Object\CascadeShapes;
use OCA\OpenRegister\Service\Object\DeletionRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Counts, cascade targets, blockers, audit context and reference parsing of a delete cascade.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
#[CoversClass(CascadeShapes::class)]
#[UsesClass(DeletionAnalysis::class)]
#[UsesClass(DeletionEffects::class)]
#[UsesClass(CascadeChild::class)]
#[UsesClass(DeletionRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class CascadeShapesTest extends TestCase {

	/**
	 * An analysis with this many cascade, nullify and default targets.
	 *
	 * @param array<int, array<string, mixed>> $cascade The cascade targets.
	 * @param int                              $nullify How many nullify targets.
	 * @param int                              $default How many default targets.
	 *
	 * @return DeletionAnalysis The analysis.
	 */
	private static function analysis(array $cascade=[], int $nullify=0, int $default=0): DeletionAnalysis {
		return new DeletionAnalysis(
			deletable: true,
			effects: new DeletionEffects(
				cascadeTargets: $cascade,
				nullifyTargets: array_fill(0, $nullify, ['objectUuid' => 'n']),
				defaultTargets: array_fill(0, $default, ['objectUuid' => 'd'])
			),
			chainPaths: [['root', 'child']]
		);
	}//end analysis()

	/**
	 * A cascade child with a uuid.
	 *
	 * @param string $uuid The uuid.
	 *
	 * @return CascadeChild The child.
	 */
	private static function child(string $uuid): CascadeChild {
		$entity = new ObjectEntity();
		$entity->setUuid($uuid);
		$entity->setRegister('5');
		$entity->setSchema('6');

		return new CascadeChild(entity: $entity, property: 'documents');
	}//end child()

	/**
	 * The count is cascade targets less the retained ones (never below zero), plus nullified and defaulted.
	 *
	 * @return void
	 */
	public function testCascadeCountSubtractsRetainedButNeverBelowZero(): void {
		$shapes   = new CascadeShapes();
		$analysis = self::analysis(cascade: [['objectUuid' => 'a'], ['objectUuid' => 'b'], ['objectUuid' => 'c']], nullify: 2, default: 1);

		self::assertSame(5, $shapes->cascadeCount($analysis, 1));
		self::assertSame(3, $shapes->cascadeCount($analysis, 9));
	}//end testCascadeCountSubtractsRetainedButNeverBelowZero()

	/**
	 * Children are added as cascade targets once; one already targeted is not added twice; the rest is kept.
	 *
	 * @return void
	 */
	public function testWithChildrenAddsEachChildOnce(): void {
		$analysis = self::analysis(cascade: [['objectUuid' => 'a', 'property' => 'onDelete']], nullify: 1, default: 1);

		$merged = (new CascadeShapes())->withChildren($analysis, ['a' => self::child('a'), 'b' => self::child('b')]);

		self::assertTrue($merged->deletable);
		self::assertSame(['a', 'b'], array_column($merged->cascadeTargets, 'objectUuid'));
		self::assertSame(
			['objectUuid' => 'b', 'register' => '5', 'schema' => '6', 'property' => 'documents', 'chain' => []],
			$merged->cascadeTargets[1]
		);
		self::assertSame($analysis->nullifyTargets, $merged->nullifyTargets);
		self::assertSame($analysis->defaultTargets, $merged->defaultTargets);
		self::assertSame([['root', 'child']], $merged->chainPaths);
	}//end testWithChildrenAddsEachChildOnce()

	/**
	 * The deleted children are all but the retained ones, as entities.
	 *
	 * @return void
	 */
	public function testWithoutRetainedDropsTheRetainedChildren(): void {
		$a = self::child('a');
		$b = self::child('b');
		$c = self::child('c');

		$deleted = (new CascadeShapes())->withoutRetained(['a' => $a, 'b' => $b, 'c' => $c], [['uuid' => 'b'], ['reason' => 'no uuid']]);

		self::assertSame([$a->entity, $c->entity], $deleted);
	}//end testWithoutRetainedDropsTheRetainedChildren()

	/**
	 * A blocked dependent refuses the root, naming the property and reason, not the referenced id.
	 *
	 * @return void
	 */
	public function testBlockedDependentNamesThePropertyNotTheId(): void {
		$object = new ObjectEntity();
		$object->setSchema('6');
		$run = new DeletionRun(context: ['object' => $object], uuid: 'root');

		$shapes  = new CascadeShapes();
		$blocked = $shapes->blockedDependent($run, 'documents');

		self::assertFalse($blocked->deletable);
		self::assertSame(
			[['objectUuid' => '', 'schema' => '6', 'property' => 'documents', 'action' => 'CASCADE', 'reason' => 'out_of_scope', 'chain' => []]],
			$blocked->blockers
		);
		self::assertSame('out_of_reach', $shapes->blockedDependent($run, 'documents', 'out_of_reach')->blockers[0]['reason']);
	}//end testBlockedDependentNamesThePropertyNotTheId()

	/**
	 * The audit context counts each effect and names the trigger; with no effects there is none.
	 *
	 * @return void
	 */
	public function testCascadeContextCountsEffectsOrIsNull(): void {
		$schema = new Schema();
		$schema->setSlug('cases');
		$run    = new DeletionRun(context: ['schema' => $schema], uuid: 'root');
		$shapes = new CascadeShapes();

		self::assertNull($shapes->buildCascadeContext($run, self::analysis()));
		self::assertSame(
			[
				'action_type' => 'referential_integrity.root_delete',
				'triggerObject' => 'root',
				'triggerSchema' => 'cases',
				'cascadeDeleteCount' => 1,
				'setNullCount' => 0,
				'setDefaultCount' => 2,
			],
			$shapes->buildCascadeContext($run, self::analysis(cascade: [['objectUuid' => 'a']], default: 2))
		);
		self::assertSame(1, $shapes->buildCascadeContext($run, self::analysis(nullify: 1))['setNullCount'] ?? null);
	}//end testCascadeContextCountsEffectsOrIsNull()

	/**
	 * Only a literal `cascade: true` makes a cascade property.
	 *
	 * @return void
	 */
	public function testOnlyALiteralTrueCascades(): void {
		$shapes = new CascadeShapes();

		self::assertTrue($shapes->isCascadeProperty(['cascade' => true]));
		self::assertFalse($shapes->isCascadeProperty(['cascade' => 'true']));
		self::assertFalse($shapes->isCascadeProperty(['cascade' => 1]));
		self::assertFalse($shapes->isCascadeProperty([]));
	}//end testOnlyALiteralTrueCascades()

	/**
	 * A value's candidates: none for null, the members of a list, or the single value; only scalar non-empty ones are ids.
	 *
	 * @return void
	 */
	public function testCandidatesAndUsableIds(): void {
		$shapes = new CascadeShapes();

		self::assertSame([], $shapes->cascadeCandidatesOf(null));
		self::assertSame(['a', 'b'], $shapes->cascadeCandidatesOf(['a', 'b']));
		self::assertSame(['a'], $shapes->cascadeCandidatesOf('a'));
		self::assertSame(['a', '7', '1'], $shapes->usableCascadeIds(['a', '', null, ['x'], 7, true, false]));
	}//end testCandidatesAndUsableIds()

	/**
	 * A numeric reference is an integer id; anything else is null.
	 *
	 * @return void
	 */
	public function testNumericIdOrNull(): void {
		$shapes = new CascadeShapes();

		self::assertSame(12, $shapes->numericIdOrNull('12'));
		self::assertSame(3, $shapes->numericIdOrNull(3));
		self::assertNull($shapes->numericIdOrNull('cases'));
		self::assertNull($shapes->numericIdOrNull(null));
	}//end testNumericIdOrNull()
}//end class
