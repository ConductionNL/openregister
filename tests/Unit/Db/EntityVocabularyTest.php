<?php

/**
 * The flow timer and case item vocabularies stay reachable on their entities.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\CaseItem;
use OCA\OpenRegister\Db\CaseItem\CaseItemVocabulary;
use OCA\OpenRegister\Db\FlowTimer;
use OCA\OpenRegister\Db\FlowTimer\FlowTimerVocabulary;
use OCA\OpenRegister\Db\Task;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
class EntityVocabularyTest extends TestCase {

	/**
	 * A flow timer still answers its states, purposes, legal effects, subjects and outcomes by their old names.
	 *
	 * @return void
	 */
	public function testFlowTimerKeepsItsVocabulary(): void {
		$this->assertTrue(is_subclass_of(FlowTimer::class, FlowTimerVocabulary::class));
		$this->assertSame(['armed', 'suspended', 'fired', 'cancelled', 'superseded'], FlowTimer::STATES);
		$this->assertSame(['fired', 'cancelled', 'superseded'], FlowTimer::TERMINAL_STATES);
		$this->assertSame(['due', 'expiry'], FlowTimer::PURPOSES);
		$this->assertSame(['none', 'servicenorm', 'wettelijk'], FlowTimer::LEGAL_EFFECTS);
		$this->assertSame(['task', 'object', 'run', 'case-item'], FlowTimer::SUBJECT_TYPES);
		$this->assertSame(['skip', 'error', 'dead_letter'], FlowTimer::RESERVED_OUTCOMES);
	}//end testFlowTimerKeepsItsVocabulary()

	/**
	 * The entity's own methods still read the moved constants.
	 *
	 * @return void
	 */
	public function testFlowTimerMethodsReadTheVocabulary(): void {
		$timer = new FlowTimer();
		$timer->setState(FlowTimer::STATE_ARMED);
		$this->assertTrue($timer->isOpen());
		$timer->setState(FlowTimer::STATE_FIRED);
		$this->assertFalse($timer->isOpen());
	}//end testFlowTimerMethodsReadTheVocabulary()

	/**
	 * A case item still answers its states, types, origins and realisation kinds by their old names.
	 *
	 * @return void
	 */
	public function testCaseItemKeepsItsVocabulary(): void {
		$this->assertTrue(is_subclass_of(CaseItem::class, CaseItemVocabulary::class));
		$this->assertSame(Task::STATES, CaseItem::STATES);
		$this->assertSame(Task::TERMINAL_STATES, CaseItem::TERMINAL_STATES);
		$this->assertSame(Task::STATE_ACTIVE, CaseItem::STATE_ACTIVE);
		$this->assertSame(['stage', 'humanTask', 'processTask', 'milestone'], CaseItem::TYPES);
		$this->assertSame(['defined', 'discretionary', 'adhoc'], CaseItem::ORIGINS);
		$this->assertSame(['task', 'run', 'none'], [CaseItem::REALISATION_TASK, CaseItem::REALISATION_RUN, CaseItem::REALISATION_NONE]);
	}//end testCaseItemKeepsItsVocabulary()
}//end class
