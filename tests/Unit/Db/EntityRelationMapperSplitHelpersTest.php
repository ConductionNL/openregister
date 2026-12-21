<?php

declare(strict_types=1);

/**
 * Characterisation tests for the pure helpers split out of EntityRelationMapper.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Db\EntityRelation\DecisionFieldEdits;
use OCA\OpenRegister\Db\EntityRelationMapper;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The value map and the explicit decision.
 */
class EntityRelationMapperSplitHelpersTest extends TestCase
{
	/**
	 * Call a private static helper of the mapper.
	 *
	 * @param string $name The method.
	 * @param array  $args The named arguments.
	 *
	 * @return mixed The result.
	 */
	private static function call(string $name, array $args): mixed {
		if ($name === 'applyExplicitDecision') {
			$method = new ReflectionMethod(DecisionFieldEdits::class, $name);
			return $method->invoke(new DecisionFieldEdits(), ...$args);
		}

		if ($name === 'entityIdsByValue') {
			$method = new ReflectionMethod(\OCA\OpenRegister\Db\EntityRelation\EntityRelationRows::class, $name);
			return $method->invoke(new \OCA\OpenRegister\Db\EntityRelation\EntityRelationRows(), ...$args);
		}

		$method = new ReflectionMethod(EntityRelationMapper::class, $name);
		return $method->invoke(null, ...$args);
	}//end call()

	/**
	 * The first row of a value wins; rows without a value are left out.
	 *
	 * @return void
	 */
	public function testEntityIdsByValueKeepsTheFirstRowOfEachValue(): void {
		$rows = [
			['id' => '7', 'type' => 'PERSON', 'value' => 'Jan'],
			['id' => '8', 'type' => 'ORG', 'value' => 'Jan'],
			['id' => '9', 'type' => 'PERSON', 'value' => ''],
			['id' => '10', 'value' => 'Piet'],
		];

		$this->assertSame(
			['Jan' => ['id' => 7, 'type' => 'PERSON'], 'Piet' => ['id' => 10, 'type' => '']],
			self::call('entityIdsByValue', ['rows' => $rows])
		);
	}//end testEntityIdsByValueKeepsTheFirstRowOfEachValue()

	/**
	 * A release decision on an undecided, unskipped relation flips the skip flag and records the decision.
	 *
	 * @return void
	 */
	public function testExplicitReleaseFlipsSkipAndDecision(): void {
		$relation = new EntityRelation();
		$relation->setSkipAnonymization(false);

		$changed = self::call('applyExplicitDecision', ['relation' => $relation, 'decision' => EntityRelation::DECISION_RELEASE]);

		$this->assertSame(['skipAnonymization', 'decision'], array_keys($changed));
		$this->assertTrue($relation->getSkipAnonymization());
		$this->assertSame(EntityRelation::DECISION_RELEASE, $relation->getRedactionDecision());
	}//end testExplicitReleaseFlipsSkipAndDecision()

	/**
	 * The decision the relation already carries changes nothing.
	 *
	 * @return void
	 */
	public function testExplicitSameDecisionChangesNothing(): void {
		$relation = new EntityRelation();
		$relation->setSkipAnonymization(false);

		$this->assertSame(
			[],
			self::call('applyExplicitDecision', ['relation' => $relation, 'decision' => EntityRelation::DECISION_UNDECIDED])
		);
	}//end testExplicitSameDecisionChangesNothing()
}//end class
