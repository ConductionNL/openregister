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
 * @spec openspec/specs/schema-validation-messages/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper\DiscardedAnnotations;
use OCA\OpenRegister\Db\SchemaMapper\PositionedDeclarationCheck;
use OCA\OpenRegister\Db\SchemaMapper\SchemaDeclarationChecksEvent;
use OCA\OpenRegister\Db\SchemaMapper\SchemaDeclarationOrder;
use OCA\OpenRegister\Listener\SchemaDeclarationChecksListener;
use OCA\OpenRegister\Service\Rules\AdministeredValidations;
use OCA\OpenRegister\Service\Rules\RelativeTimeCondition;
use OCA\OpenRegister\Service\Rules\RelativeTimeEvaluation;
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
	 * The calendar check a schema is saved through, over a container that
	 * resolves the `$age` evaluation or does not have it.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return PositionedDeclarationCheck The calendar check.
	 */
	private function calendarCheck(ContainerInterface $container): PositionedDeclarationCheck {
		$event = new SchemaDeclarationChecksEvent();
		(new SchemaDeclarationChecksListener(new NullLogger(), $container))->handle($event);
		$checks = array_values(
			array_filter(
				$event->checks(),
				static fn ($check): bool => $check->position() === SchemaDeclarationOrder::RELATIVE_TIME_CALENDARS
			)
		);

		return $checks[0];
	}//end calendarCheck()

	/**
	 * A schema declaring an `$age` condition over a named working calendar.
	 *
	 * @return Schema The schema.
	 */
	private function schemaCountingInWorkingHours(): Schema {
		$schema = new Schema();
		$schema->setSlug('zaak');
		$schema->setConfiguration(
			[
				AdministeredValidations::ANNOTATION => [
					'te-laat' => [
						'severity' => 'warn',
						'message' => 'Te laat',
						'condition' => [
							RelativeTimeCondition::KEY => [
								'property' => 'createdAt',
								RelativeTimeCondition::MORE_THAN => ['value' => 3, 'unit' => RelativeTimeCondition::UNIT_WORKING_HOURS],
								'calendar' => 'gemeente-x',
							],
						],
					],
				],
			]
		);

		return $schema;
	}//end schemaCountingInWorkingHours()

	/**
	 * With the `$age` evaluation in the container the calendar is checked at
	 * save, and an unresolvable one refuses the schema.
	 *
	 * @return void
	 */
	public function testTheCalendarIsCheckedWhenTheContainerResolvesTheEvaluation(): void {
		$time = $this->createMock(RelativeTimeEvaluation::class);
		$time->method('refusalAtSave')->willReturn('Unknown working calendar "gemeente-x".');
		$container = $this->createMock(ContainerInterface::class);
		$container->method('has')->with(RelativeTimeEvaluation::class)->willReturn(true);
		$container->method('get')->with(RelativeTimeEvaluation::class)->willReturn($time);

		$this->expectExceptionMessageMatches('/gemeente-x/');

		$this->calendarCheck($container)->check($this->schemaCountingInWorkingHours(), new DiscardedAnnotations());
	}//end testTheCalendarIsCheckedWhenTheContainerResolvesTheEvaluation()

	/**
	 * Without the evaluation the calendar check is skipped rather than failing:
	 * a schema is not refused because a service could not be built.
	 *
	 * @return void
	 */
	public function testWithoutTheEvaluationTheCalendarCheckIsSkipped(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('has')->with(RelativeTimeEvaluation::class)->willReturn(false);
		$container->expects($this->never())->method('get');

		$this->calendarCheck($container)->check($this->schemaCountingInWorkingHours(), new DiscardedAnnotations());

		$this->addToAssertionCount(1);
	}//end testWithoutTheEvaluationTheCalendarCheckIsSkipped()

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
