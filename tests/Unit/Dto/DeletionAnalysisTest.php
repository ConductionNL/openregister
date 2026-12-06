<?php

/**
 * DeletionAnalysis DTO Unit Tests
 *
 * Tests construction, default values, and the empty() factory method.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Dto
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md#task-1.1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Dto;

use OCA\OpenRegister\Dto\DeletionAnalysis;
use OCA\OpenRegister\Dto\DeletionEffects;
use PHPUnit\Framework\TestCase;

/**
 * Tests for DeletionAnalysis value object.
 */
class DeletionAnalysisTest extends TestCase {
	/**
	 * Full construction sets all properties.
	 *
	 * @return void
	 */
	public function testFullConstructionSetsAllProperties(): void {
		$analysis = new DeletionAnalysis(
			deletable: true,
			effects: new DeletionEffects(cascadeTargets: [['uuid' => 'a']], nullifyTargets: [['uuid' => 'b']], defaultTargets: [['uuid' => 'c']]),
			blockers: [],
			chainPaths: [['a' => 'b']]
		);

		$this->assertTrue($analysis->deletable);
		$this->assertSame([['uuid' => 'a']], $analysis->cascadeTargets);
		$this->assertSame([['uuid' => 'b']], $analysis->nullifyTargets);
		$this->assertSame([['uuid' => 'c']], $analysis->defaultTargets);
		$this->assertSame([], $analysis->blockers);
		$this->assertSame([['a' => 'b']], $analysis->chainPaths);

	}//end testFullConstructionSetsAllProperties()

	/**
	 * Blocked object is not deletable.
	 *
	 * @return void
	 */
	public function testBlockedObjectIsNotDeletable(): void {
		$analysis = new DeletionAnalysis(
			deletable: false,
			effects: new DeletionEffects(cascadeTargets: [], nullifyTargets: [], defaultTargets: []),
			blockers: [['objectUuid' => 'xyz', 'schema' => 'foo']]
		);

		$this->assertFalse($analysis->deletable);
		$this->assertCount(1, $analysis->blockers);

	}//end testBlockedObjectIsNotDeletable()

	/**
	 * Empty factory returns deletable analysis with no targets.
	 *
	 * @return void
	 */
	public function testEmptyFactoryReturnsDeletableWithNoTargets(): void {
		$empty = DeletionAnalysis::empty();

		$this->assertTrue($empty->deletable);
		$this->assertSame([], $empty->cascadeTargets);
		$this->assertSame([], $empty->nullifyTargets);
		$this->assertSame([], $empty->defaultTargets);
		$this->assertSame([], $empty->blockers);
		$this->assertSame([], $empty->chainPaths);

	}//end testEmptyFactoryReturnsDeletableWithNoTargets()

	/**
	 * Chain paths defaults to empty array when not provided.
	 *
	 * @return void
	 */
	public function testChainPathsDefaultsToEmptyArray(): void {
		$analysis = new DeletionAnalysis(
			deletable: true,
			effects: new DeletionEffects(cascadeTargets: [], nullifyTargets: [], defaultTargets: []),
			blockers: []
		);

		$this->assertSame([], $analysis->chainPaths);

	}//end testChainPathsDefaultsToEmptyArray()
}//end class
