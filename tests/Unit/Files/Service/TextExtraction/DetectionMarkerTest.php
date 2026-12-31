<?php

/**
 * DetectionMarkerTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction;

use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Files\Service\TextExtraction\DetectionMarker;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Tests how a detection presets the relation built from it.
 */
class DetectionMarkerTest extends TestCase {

	/**
	 * The person match source and the uncertain flag land on the relation.
	 *
	 * @return void
	 */
	public function testPersonMatchAndUncertaintyAreCopied(): void {
		$relation = new EntityRelation();

		(new DetectionMarker(logger: new NullLogger()))->mark(
			relation: $relation,
			detected: ['personMatch' => ['source' => 'register'], 'uncertain' => true]
		);

		$this->assertSame('register', $relation->getPersonMatch());
		$this->assertTrue($relation->getUncertain());
	}//end testPersonMatchAndUncertaintyAreCopied()

	/**
	 * A release rule presets the decision, skips anonymisation and brings its grounds.
	 *
	 * @return void
	 */
	public function testReleaseRulePresetsTheDecisionAndGrounds(): void {
		$relation = new EntityRelation();

		(new DetectionMarker(logger: new NullLogger()))->mark(
			relation: $relation,
			detected: ['policyMatch' => ['rule' => 'rule-1', 'decision' => EntityRelation::DECISION_RELEASE, 'bases' => ['5.1.2e']]]
		);

		$this->assertSame(EntityRelation::DECISION_RELEASE, $relation->getRedactionDecision());
		$this->assertTrue($relation->getSkipAnonymization());
		$this->assertSame('rule-1', $relation->getPolicyMatch());
		$this->assertSame(['5.1.2e'], $relation->getBases());
	}//end testReleaseRulePresetsTheDecisionAndGrounds()

	/**
	 * Any other decision redacts, and grounds already on the relation are kept.
	 *
	 * @return void
	 */
	public function testOtherDecisionRedactsAndKeepsExistingGrounds(): void {
		$relation = new EntityRelation();
		$relation->setBases(['5.1.1d']);

		(new DetectionMarker(logger: new NullLogger()))->mark(
			relation: $relation,
			detected: ['policyMatch' => ['rule' => 'rule-2', 'bases' => ['5.1.2e']], 'bases' => ['5.2.1']]
		);

		$this->assertSame(EntityRelation::DECISION_REDACT, $relation->getRedactionDecision());
		$this->assertFalse($relation->getSkipAnonymization());
		$this->assertSame(['5.1.1d'], $relation->getBases());
	}//end testOtherDecisionRedactsAndKeepsExistingGrounds()

	/**
	 * A pattern's grounds fill an empty relation, and a detection without a rule leaves the decision alone.
	 *
	 * @return void
	 */
	public function testPatternGroundsFillAnEmptyRelationWithoutARule(): void {
		$relation = new EntityRelation();

		(new DetectionMarker(logger: new NullLogger()))->mark(relation: $relation, detected: ['bases' => ['5.2.1']]);

		$this->assertSame(['5.2.1'], $relation->getBases());
		$this->assertNull($relation->getPolicyMatch());
		$this->assertSame(EntityRelation::DECISION_UNDECIDED, $relation->getRedactionDecision());
	}//end testPatternGroundsFillAnEmptyRelationWithoutARule()

}//end class
