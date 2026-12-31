<?php

/**
 * JourneyRunStore: the journey read and its access checks, and the commits
 * and drafts handed to the form submit service.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-saved-journey-must-be-its-draft-objects-and-must-commit-a-step-all-or-none
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Form;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\FormSubmitRefusedException;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Form\FormSubmission;
use OCA\OpenRegister\Service\Form\FormSubmitServiceInterface;
use OCA\OpenRegister\Service\Form\FormSubmitter;
use OCA\OpenRegister\Service\Form\JourneyRunStore;
use OCA\OpenRegister\Service\Form\JourneyStepCommit;
use OCA\OpenRegister\Service\Form\JourneyStepInput;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Form\JourneyRunStore::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Exception\FormSubmitRefusedException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormSubmission::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormSubmitter::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\JourneyDefinition::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\JourneyRepeatingCommit::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\JourneyStepCommit::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\JourneyStepInput::class)]
final class JourneyRunStoreTest extends TestCase {

	private ObjectOperationsInterface&MockObject $objects;

	private FormSubmitServiceInterface&MockObject $submits;

	protected function setUp(): void {
		parent::setUp();
		$this->objects = $this->createMock(ObjectOperationsInterface::class);
		$this->submits = $this->createMock(FormSubmitServiceInterface::class);
	}//end setUp()

	private function store(): JourneyRunStore {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return new JourneyRunStore(objects: $this->objects, submits: $this->submits, l10n: $l10n);
	}//end store()

	private function journey(array $body): void {
		$entity = new ObjectEntity();
		$entity->setObject($body);
		$this->objects->method('find')->willReturn($entity);
	}//end journey()

	private static function body(string $access): array {
		return ['status' => 'published', 'access' => $access, 'steps' => [['id' => 'about', 'type' => 'form', 'fields' => ['kind']]]];
	}//end body()

	private function refusal(callable $call): FormSubmitRefusedException {
		try {
			$call();
		} catch (FormSubmitRefusedException $refusal) {
			return $refusal;
		}

		$this->fail('The call was not refused.');
	}//end refusal()

	/**
	 * A published journey with steps is read without an audit row and bypassing RBAC, and answered.
	 *
	 * @return void
	 */
	public function testAPublishedJourneyIsResolved(): void {
		$entity = new ObjectEntity();
		$entity->setObject(self::body('anonymous'));
		$this->objects->expects($this->once())->method('find')
			->with('journey-1', $this->callback(static fn ($options): bool => $options->audit === false), false, false)
			->willReturn($entity);

		$journey = $this->store()->resolve(journeyId: 'journey-1', signedIn: false);

		$this->assertSame('journey-1', $journey->id);
		$this->assertSame(['about'], $journey->stepIds());
	}//end testAPublishedJourneyIsResolved()

	/**
	 * A journey that cannot be read, or is unpublished, answers the same 404.
	 *
	 * @return void
	 */
	public function testAnUnreadableOrUnpublishedJourneyIsA404(): void {
		$this->objects->method('find')->willThrowException(new RuntimeException('gone'));
		$this->assertSame(404, $this->refusal(fn () => $this->store()->resolve(journeyId: 'x', signedIn: true))->getStatus());

		$this->setUp();
		$this->journey(['status' => 'draft'] + self::body('anonymous'));
		$this->assertSame(404, $this->refusal(fn () => $this->store()->resolve(journeyId: 'x', signedIn: true))->getStatus());
	}//end testAnUnreadableOrUnpublishedJourneyIsA404()

	/**
	 * An authenticated journey lets a signed-in submitter in and refuses an anonymous one with 401.
	 *
	 * @return void
	 */
	public function testAnAuthenticatedJourneyNeedsASignedInSubmitter(): void {
		$this->journey(self::body('authenticated'));

		$this->assertSame('j', $this->store()->resolve(journeyId: 'j', signedIn: true)->id);
		$this->assertSame(401, $this->refusal(fn () => $this->store()->resolve(journeyId: 'j', signedIn: false))->getStatus());
	}//end testAnAuthenticatedJourneyNeedsASignedInSubmitter()

	/**
	 * A minTrust journey is refused with 403, signed in or not.
	 *
	 * @return void
	 */
	public function testAMinTrustJourneyIsRefused(): void {
		$this->journey(self::body('minTrust'));

		$this->assertSame(403, $this->refusal(fn () => $this->store()->resolve(journeyId: 'j', signedIn: true))->getStatus());
	}//end testAMinTrustJourneyIsRefused()

	/**
	 * Only a write with a non-empty forEach repeats.
	 *
	 * @return void
	 */
	public function testOnlyAForEachWriteRepeats(): void {
		$store = $this->store();

		$this->assertFalse($store->anyRepeats(writes: [['register' => 'r', 'schema' => 's'], ['forEach' => ' ']]));
		$this->assertTrue($store->anyRepeats(writes: [['register' => 'r', 'schema' => 's', 'forEach' => 'children']]));
	}//end testOnlyAForEachWriteRepeats()

	/**
	 * A commit hands the submission (writes, answers, the submitter's scope) to submit(), with the Idempotency-Key.
	 *
	 * @return void
	 */
	public function testACommitIsOneSubmitWithTheIdempotencyKey(): void {
		$writes = [['register' => 'r', 'schema' => 's']];
		$this->submits->expects($this->once())->method('submit')
			->with(
				$this->callback(static fn (FormSubmission $s): bool => $s->writes === $writes && $s->payload === ['kind' => 'a'] && $s->scope === 'journey-1'),
				'key-1'
			)
			->willReturn(['committed' => true]);

		$out = $this->store()->commit(submission: new FormSubmission(writes: $writes, payload: ['kind' => 'a'], submitter: new FormSubmitter(scope: 'journey-1')), idempotencyKey: 'key-1');

		$this->assertSame(['committed' => true], $out);
	}//end testACommitIsOneSubmitWithTheIdempotencyKey()

	/**
	 * A saved draft is the destination write alone, with the answers so far.
	 *
	 * @return void
	 */
	public function testADraftIsSavedIntoTheDestination(): void {
		$destination = ['register' => 'r', 'schema' => 's'];
		$this->submits->expects($this->once())->method('saveDraft')
			->with($this->callback(static fn (FormSubmission $s): bool => $s->writes === [$destination] && $s->payload === ['kind' => 'a'] && $s->draftId === 'd-1'))
			->willReturn(['id' => 'd-1', 'status' => 'draft']);

		$out = $this->store()->saveDraft(submission: new FormSubmission(writes: [$destination], payload: ['kind' => 'a'], submitter: new FormSubmitter(draftId: 'd-1')));

		$this->assertSame(['id' => 'd-1', 'status' => 'draft'], $out);
	}//end testADraftIsSavedIntoTheDestination()

	/**
	 * A step that writes nothing commits nothing and answers null.
	 *
	 * @return void
	 */
	public function testAStepWithoutWritesCommitsNothing(): void {
		$this->submits->expects($this->never())->method('submit');

		$out = $this->store()->commitStep(step: new JourneyStepCommit(input: new JourneyStepInput(journeyId: 'journey-1', stepId: 'about', answers: ['kind' => 'a']), writes: [], submitter: new FormSubmitter()));

		$this->assertNull($out);
	}//end testAStepWithoutWritesCommitsNothing()

	/**
	 * A step's writes are one submit, scoped to the journey, keeping the draft id, with the step's Idempotency-Key.
	 *
	 * @return void
	 */
	public function testAStepCommitIsScopedToTheJourney(): void {
		$writes = [['register' => 'r', 'schema' => 's']];
		$this->submits->expects($this->once())->method('submit')
			->with(
				$this->callback(static fn (FormSubmission $s): bool => $s->writes === $writes && $s->payload === ['kind' => 'a'] && $s->scope === 'journey-1' && $s->draftId === 'd-1'),
				'key-1'
			)
			->willReturn(['committed' => true]);

		$out = $this->store()->commitStep(
			step: new JourneyStepCommit(
				input: new JourneyStepInput(journeyId: 'journey-1', stepId: 'about', answers: ['kind' => 'a'], reference: 'key-1'),
				writes: $writes,
				submitter: new FormSubmitter(scope: 'elsewhere', draftId: 'd-1')
			)
		);

		$this->assertSame(['committed' => true], $out);
	}//end testAStepCommitIsScopedToTheJourney()

	/**
	 * A repeating step commits each item scoped to the journey and without a draft.
	 *
	 * @return void
	 */
	public function testARepeatingStepCommitsEachItemWithoutADraft(): void {
		$writes = [['register' => 'r', 'schema' => 's', 'forEach' => 'children']];
		$this->submits->expects($this->atLeastOnce())->method('submit')
			->with($this->callback(static fn (FormSubmission $s): bool => $s->scope === 'journey-1' && $s->draftId === null))
			->willReturn(['id' => 'o-1', 'reference' => 'o-1']);

		$out = $this->store()->commitStep(
			step: new JourneyStepCommit(
				input: new JourneyStepInput(journeyId: 'journey-1', stepId: 'kids', answers: ['children' => [['name' => 'A']]]),
				writes: $writes,
				submitter: new FormSubmitter(scope: 'elsewhere')
			)
		);

		$this->assertTrue($out['complete']);
		$this->assertCount(1, $out['items']);
		$this->assertNull($out['reference']);
	}//end testARepeatingStepCommitsEachItemWithoutADraft()

	/**
	 * A run's draft is the destination write alone, with the answers so far, owned by the given submitter.
	 *
	 * @return void
	 */
	public function testARunDraftIsSavedIntoTheDestination(): void {
		$destination = ['register' => 'r', 'schema' => 's'];
		$this->submits->expects($this->once())->method('saveDraft')
			->with($this->callback(static fn (FormSubmission $s): bool => $s->writes === [$destination] && $s->payload === ['kind' => 'a'] && $s->scope === 'journey-1'))
			->willReturn(['id' => 'd-2', 'status' => 'draft']);

		$out = $this->store()->saveRunDraft(
			draft: new JourneyStepCommit(input: new JourneyStepInput(journeyId: 'journey-1', stepId: 'about', answers: ['kind' => 'a']), writes: [$destination], submitter: new FormSubmitter(scope: 'journey-1'))
		);

		$this->assertSame(['id' => 'd-2', 'status' => 'draft'], $out);
	}//end testARunDraftIsSavedIntoTheDestination()
}//end class
