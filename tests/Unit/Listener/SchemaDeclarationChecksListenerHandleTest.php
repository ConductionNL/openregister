<?php

/**
 * SchemaDeclarationChecksListenerHandleTest
 *
 * SchemaDeclarationChecksListener::handle and ::partyRule called directly:
 * pcov over every test naming lib/Listener showed no test ran them (the
 * schema mapper tests contribute their checks through a test dispatcher).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/schema-declaration-checks/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use OCA\OpenRegister\Db\SchemaMapper\SchemaDeclarationChecksEvent;
use OCA\OpenRegister\Db\SchemaMapper\SchemaDeclarationOrder;
use OCA\OpenRegister\Listener\SchemaDeclarationChecksListener;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * OpenRegister's own declaration checks join the event at their fixed positions.
 */
class SchemaDeclarationChecksListenerHandleTest extends TestCase {

	/**
	 * The listener.
	 *
	 * @return SchemaDeclarationChecksListener
	 */
	private function listener(): SchemaDeclarationChecksListener {
		return new SchemaDeclarationChecksListener(new NullLogger(), $this->createMock(ContainerInterface::class));
	}//end listener()

	/**
	 * Each of OpenRegister's eleven checks is added once, at its declared position.
	 *
	 * @return void
	 */
	public function testEveryOwnCheckJoinsAtItsPosition(): void {
		$event = new SchemaDeclarationChecksEvent();

		$this->listener()->handle($event);

		$this->assertSame(
			[
				SchemaDeclarationOrder::LIFECYCLE,
				SchemaDeclarationOrder::DECLARED_ACTIONS,
				SchemaDeclarationOrder::CALCULATIONS,
				SchemaDeclarationOrder::DEPENDENT_VALUES,
				SchemaDeclarationOrder::REFERENCE_LOOPS,
				SchemaDeclarationOrder::NAMED_CONDITIONS,
				SchemaDeclarationOrder::ADMINISTERED_VALIDATIONS,
				SchemaDeclarationOrder::RELATIVE_TIME_CALENDARS,
				SchemaDeclarationOrder::REVERSIBILITY,
				SchemaDeclarationOrder::REVIEW,
				SchemaDeclarationOrder::PARTY,
			],
			array_map(static fn ($check): int => $check->position(), $event->checks())
		);
	}//end testEveryOwnCheckJoinsAtItsPosition()

	/**
	 * Any other event is ignored without complaint.
	 *
	 * @return void
	 */
	public function testAnyOtherEventIsIgnored(): void {
		$this->listener()->handle(new Event());

		$this->addToAssertionCount(1);
	}//end testAnyOtherEventIsIgnored()

	/**
	 * The party rule names its annotation and what a bad one costs.
	 *
	 * @return void
	 */
	public function testThePartyRuleNamesItsAnnotationAndConsequence(): void {
		$rule = SchemaDeclarationChecksListener::partyRule();

		$this->assertSame('x-openregister-party', $rule->key);
		$this->assertSame('the schema is not treated as a party schema', $rule->consequence);
	}//end testThePartyRuleNamesItsAnnotationAndConsequence()
}//end class
