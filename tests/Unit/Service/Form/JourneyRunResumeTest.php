<?php

/**
 * JourneyRunResumeTest: a saved run reads back as its answers and the step it reached.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Form
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Form;

use OCA\OpenRegister\Exception\FormSubmitRefusedException;
use OCA\OpenRegister\Service\Form\FormSubmitServiceInterface;
use OCA\OpenRegister\Service\Form\FormSubmitter;
use OCA\OpenRegister\Service\Form\JourneyDefinition;
use OCA\OpenRegister\Service\Form\JourneyRunResume;
use OCA\OpenRegister\Service\Form\LocalConditionEvaluator;
use OCP\IL10N;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * JourneyRunResume on its own: which draft it reads, how answers come back, where the run stands.
 *
 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-run-must-be-resumable-without-becoming-an-oracle
 */
class JourneyRunResumeTest extends TestCase {

	/**
	 * A destination that maps the field orgName to the property name.
	 *
	 * @var array<string, mixed>
	 */
	private const MAPPED_WRITE = [
		'register' => 'crm',
		'schema' => 'organisation',
		'mapping' => ['fields' => [['field' => 'orgName', 'property' => 'name']]],
	];

	/**
	 * Finds and reads drafts.
	 *
	 * @var FormSubmitServiceInterface&MockObject
	 */
	private FormSubmitServiceInterface&MockObject $submits;

	/**
	 * A fresh draft store per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->submits = $this->createMock(type: FormSubmitServiceInterface::class);
	}//end setUp()

	/**
	 * The resume under test.
	 *
	 * @return JourneyRunResume The resume.
	 */
	private function resume(): JourneyRunResume {
		$l10n = $this->createMock(type: IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return new JourneyRunResume(submits: $this->submits, conditions: new LocalConditionEvaluator(), l10n: $l10n);
	}//end resume()

	/**
	 * A three-step journey: about (branches to done on kind none), organisation, done.
	 *
	 * @param array<string, mixed> $write The organisation step's write, the run's destination.
	 *
	 * @return JourneyDefinition The journey.
	 */
	private function journey(array $write=self::MAPPED_WRITE): JourneyDefinition {
		return new JourneyDefinition(
			id: 'journey-1',
			body: [
				'steps' => [
					[
						'id' => 'about',
						'fields' => ['kind', 'reason'],
						'next' => [['when' => ['field' => 'kind', 'value' => 'none'], 'step' => 'done']],
					],
					['id' => 'organisation', 'fields' => ['orgName'], 'writes' => [$write]],
					['id' => 'done'],
				],
			]
		);
	}//end journey()

	/**
	 * Without a run id the newest draft is read, and its answers come back through the mapping.
	 *
	 * @return void
	 */
	public function testTheNewestDraftReadsBackThroughTheMapping(): void {
		$runner = new FormSubmitter(scope: 'journey-1');
		$this->submits->expects($this->never())->method('readDraft');
		$this->submits->expects($this->once())->method('findDraft')
			->with(self::MAPPED_WRITE, $runner)
			->willReturn(['id' => 'run-1', 'status' => 'draft', 'data' => ['name' => 'Acme', 'website' => 'x'], 'updatedAt' => 'now']);

		$run = $this->resume()->run(journey: $this->journey(), runner: $runner);

		$this->assertSame(
			expected: ['journey' => 'journey-1', 'run' => 'run-1', 'step' => 'about', 'fields' => ['kind', 'reason'], 'answers' => ['orgName' => 'Acme'], 'updatedAt' => 'now'],
			actual: $run
		);
	}//end testTheNewestDraftReadsBackThroughTheMapping()

	/**
	 * Without a mapping every plain property is an answer; ids and underscore or at-sign keys are not.
	 *
	 * @return void
	 */
	public function testAnUnmappedDestinationKeepsOnlyAnswerKeys(): void {
		$answers = JourneyRunResume::answersFrom(
			write: ['register' => 'crm', 'schema' => 'lead'],
			data: ['kind' => 'none', 'id' => 'r', 'uuid' => 'u', '_owner' => 'x', '@self' => [], 'reason' => 'just looking']
		);

		$this->assertSame(expected: ['kind' => 'none', 'reason' => 'just looking'], actual: $answers);
	}//end testAnUnmappedDestinationKeepsOnlyAnswerKeys()

	/**
	 * A mapping entry that is not a map, or lacks a field or property, reads nothing back.
	 *
	 * @return void
	 */
	public function testAMalformedMappingEntryReadsNothingBack(): void {
		$answers = JourneyRunResume::answersFrom(
			write: ['mapping' => ['fields' => ['not-a-map', ['field' => '', 'property' => 'x'], ['field' => 'y', 'property' => ''], ['field' => 'email', 'property' => 'mail']]]],
			data: ['x' => 1, 'y' => 2, 'name' => 'Acme']
		);

		$this->assertSame(expected: [], actual: $answers);
	}//end testAMalformedMappingEntryReadsNothingBack()

	/**
	 * The step reached follows the next rules over the answers, past every fully answered step.
	 *
	 * @return void
	 */
	public function testTheReachedStepFollowsTheNextRules(): void {
		$this->submits->method('findDraft')->willReturn(
			['id' => 'run-2', 'status' => 'draft', 'data' => ['kind' => 'none', 'reason' => 'r'], 'updatedAt' => 'later']
		);

		$run = $this->resume()->run(journey: $this->journey(write: ['register' => 'crm']), runner: new FormSubmitter());

		$this->assertSame(expected: 'done', actual: $run['step']);
		$this->assertSame(expected: [], actual: $run['fields']);
	}//end testTheReachedStepFollowsTheNextRules()

	/**
	 * A field that reads back as null is still to be asked, so the run stays at its step.
	 *
	 * @return void
	 */
	public function testANullAnswerKeepsTheRunAtItsStep(): void {
		$this->submits->method('findDraft')->willReturn(
			['id' => 'run-3', 'status' => 'draft', 'data' => ['kind' => 'some', 'reason' => 'r', 'orgName' => null], 'updatedAt' => 'now']
		);

		$run = $this->resume()->run(journey: $this->journey(write: ['register' => 'crm']), runner: new FormSubmitter());

		$this->assertSame(expected: 'organisation', actual: $run['step']);
		$this->assertSame(expected: ['orgName'], actual: $run['fields']);
	}//end testANullAnswerKeepsTheRunAtItsStep()

	/**
	 * A named run is read by its id, not searched for.
	 *
	 * @return void
	 */
	public function testANamedRunReadsThatDraft(): void {
		$runner = new FormSubmitter(scope: 'journey-1', draftId: 'run-9');
		$this->submits->expects($this->never())->method('findDraft');
		$this->submits->expects($this->once())->method('readDraft')
			->with(self::MAPPED_WRITE, $runner)
			->willReturn(['id' => 'run-9', 'status' => 'draft', 'data' => [], 'updatedAt' => 'now']);

		$run = $this->resume()->run(journey: $this->journey(), runner: $runner);

		$this->assertSame(expected: 'run-9', actual: $run['run']);
		$this->assertSame(expected: 'about', actual: $run['step']);
	}//end testANamedRunReadsThatDraft()

	/**
	 * No newest draft is the one 404.
	 *
	 * @return void
	 */
	public function testNoDraftIsA404(): void {
		$this->submits->method('findDraft')->willReturn(null);

		$this->expectException(exception: FormSubmitRefusedException::class);
		$this->expectExceptionMessage(message: 'This run does not exist.');
		$this->resume()->run(journey: $this->journey(), runner: new FormSubmitter());
	}//end testNoDraftIsA404()

	/**
	 * A journey without a write has no runs: resuming it is the one 404, and no draft is looked up.
	 *
	 * @return void
	 */
	public function testAJourneyWithoutAWriteIsA404(): void {
		$this->submits->expects($this->never())->method('findDraft');
		$this->submits->expects($this->never())->method('readDraft');
		$journey = new JourneyDefinition(id: 'journey-2', body: ['steps' => [['id' => 'about', 'fields' => ['kind']]]]);

		$this->expectException(exception: FormSubmitRefusedException::class);
		$this->expectExceptionMessage(message: 'This run does not exist.');
		$this->resume()->run(journey: $journey, runner: new FormSubmitter());
	}//end testAJourneyWithoutAWriteIsA404()

	/**
	 * A named run that is not found answers the same 404; any other refusal passes through.
	 *
	 * @return void
	 */
	public function testANamedRunMissIsTheSame404AndOtherRefusalsPassThrough(): void {
		$runner = new FormSubmitter(draftId: 'run-x');
		$this->submits->method('readDraft')->willReturnOnConsecutiveCalls(
			$this->throwException(exception: new FormSubmitRefusedException(message: 'gone', status: 404)),
			$this->throwException(exception: new FormSubmitRefusedException(message: 'not yours', status: 403))
		);

		try {
			$this->resume()->run(journey: $this->journey(), runner: $runner);
			$this->fail(message: 'A missing named run must be refused.');
		} catch (FormSubmitRefusedException $refused) {
			$this->assertSame(expected: 404, actual: $refused->getStatus());
			$this->assertSame(expected: 'This run does not exist.', actual: $refused->getMessage());
		}

		try {
			$this->resume()->run(journey: $this->journey(), runner: $runner);
			$this->fail(message: 'A forbidden named run must be refused.');
		} catch (FormSubmitRefusedException $refused) {
			$this->assertSame(expected: 403, actual: $refused->getStatus());
			$this->assertSame(expected: 'not yours', actual: $refused->getMessage());
		}
	}//end testANamedRunMissIsTheSame404AndOtherRefusalsPassThrough()

	/**
	 * A lookup's value passes through, its 404 becomes the one "no such run" and any other refusal stays.
	 *
	 * @return void
	 */
	public function testALookupMissIsNoSuchRun(): void {
		$resume = $this->resume();
		$this->assertSame(expected: 'found', actual: $resume->missIsNoSuchRun(call: static fn (): string => 'found'));

		try {
			$resume->missIsNoSuchRun(call: static fn (): string => throw new FormSubmitRefusedException(message: 'no journey', status: 404));
			$this->fail(message: 'A 404 must be refused.');
		} catch (FormSubmitRefusedException $refused) {
			$this->assertSame(expected: 404, actual: $refused->getStatus());
			$this->assertSame(expected: 'This run does not exist.', actual: $refused->getMessage());
		}

		$this->expectException(exception: FormSubmitRefusedException::class);
		$this->expectExceptionMessage(message: 'not allowed');
		$resume->missIsNoSuchRun(call: static fn (): string => throw new FormSubmitRefusedException(message: 'not allowed', status: 403));
	}//end testALookupMissIsNoSuchRun()
}//end class
