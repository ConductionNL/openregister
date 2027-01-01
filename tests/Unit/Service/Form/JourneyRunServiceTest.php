<?php

/**
 * A journey run commits only at a writing step, through the submit path, and scopes its answers.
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
use OCA\OpenRegister\Service\Form\FormSubmission;
use OCA\OpenRegister\Service\Form\FormSubmitServiceInterface;
use OCA\OpenRegister\Service\Form\FormSubmitter;
use OCA\OpenRegister\Service\Form\JourneyRunLookup;
use OCA\OpenRegister\Service\Form\JourneyRunService;
use OCA\OpenRegister\Service\Form\JourneyStepInput;
use OCA\OpenRegister\Service\Form\LocalConditionEvaluator;
use OCA\OpenRegister\Service\Object\DraftOwner;
use OCA\OpenRegister\Service\ObjectService;
use OCP\IL10N;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Start, answer and save a run over a stored journey with a mocked submit path.
 *
 * The all-or-none deletion of a step's earlier writes is FormSubmitService's
 * own and is covered by FormSubmitServiceTest::testARefusedSecondWriteDeletesTheFirst;
 * this test pins that a run reaches it only at a writing step, with the
 * step's writes in declared order, and passes its refusal on unchanged.
 */
#[CoversClass(\OCA\OpenRegister\Service\Form\JourneyRunService::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\JourneyDefinition::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\JourneyRepeatingCommit::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\JourneyRunStore::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\JourneyStepCommit::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\JourneyListItem::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\LocalConditionEvaluator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormSubmission::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormSubmitter::class)]
#[UsesClass(\OCA\OpenRegister\Exception\FormSubmitRefusedException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftOwner::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\BulkBatchDefaults::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\BulkSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\JourneyRunLookup::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\JourneyStepInput::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\JourneyRepeatItem::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Form\ConditionOperatorComparer::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Form\JourneyFieldNames::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Form\JourneyItemStamps::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Form\JourneyRepeatItemTarget::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Form\JourneyRunResume::class)]
class JourneyRunServiceTest extends TestCase {

	/**
	 * The organisation write of the registration step.
	 *
	 * @var array<string, mixed>
	 */
	private const ORGANISATION_WRITE = [
		'register' => 'crm',
		'schema' => 'organisation',
		'mapping' => ['fields' => [['field' => 'orgName', 'property' => 'name']]],
		'as' => 'organisation',
	];

	/**
	 * The contact write, referencing the organisation's id.
	 *
	 * @var array<string, mixed>
	 */
	private const CONTACT_WRITE = [
		'register' => 'crm',
		'schema' => 'contact',
		'mapping' => [
			'fields' => [['field' => 'email', 'property' => 'email']],
			'fixed' => ['organisation' => ['$write' => 'organisation']],
		],
		'as' => 'contact',
	];

	/**
	 * The submit path.
	 *
	 * @var FormSubmitServiceInterface&MockObject
	 */
	private FormSubmitServiceInterface&MockObject $submits;

	/**
	 * Mock the submit path.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->submits = $this->createMock(FormSubmitServiceInterface::class);
	}//end setUp()

	/**
	 * A three-step registration journey: about, organisation (writes), confirmation.
	 *
	 * @param string $access The declared access.
	 *
	 * @return array<string, mixed> The journey body.
	 */
	private function registration(string $access='anonymous'): array {
		return [
			'status' => 'published',
			'access' => $access,
			'steps' => [
				[
					'id' => 'about',
					'type' => 'form',
					'fields' => ['kind', ['key' => 'reason']],
					'next' => [['when' => ['field' => 'kind', 'value' => 'none'], 'step' => 'done']],
				],
				['id' => 'organisation', 'type' => 'form', 'fields' => ['email'], 'writes' => [self::ORGANISATION_WRITE, self::CONTACT_WRITE]],
				['id' => 'done', 'type' => 'confirmation'],
			],
		];
	}//end registration()

	/**
	 * A service over one stored journey body (null: no object).
	 *
	 * @param array<string, mixed>|null $body The stored journey body.
	 *
	 * @return JourneyRunService The service.
	 */
	private function service(?array $body): JourneyRunService {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('find')->willReturnCallback(
			static function () use ($body): ?ObjectEntity {
				if ($body === null) {
					return null;
				}

				$entity = new ObjectEntity();
				$entity->setUuid('journey-1');
				$entity->setObject($body);

				return $entity;
			}
		);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters=[]): string => vsprintf(str_replace(['%1$s', '%2$s'], '%s', $text), $parameters)
		);

		return new JourneyRunService(objects: $objects, submits: $this->submits, conditions: new LocalConditionEvaluator(), l10n: $l10n);
	}//end service()

	/**
	 * The refusal a call throws.
	 *
	 * @param callable $call The call.
	 *
	 * @return FormSubmitRefusedException The refusal.
	 */
	private function refusal(callable $call): FormSubmitRefusedException {
		try {
			$call();
		} catch (FormSubmitRefusedException $refusal) {
			return $refusal;
		}

		$this->fail('Expected a refusal.');
	}//end refusal()

	/**
	 * Starting names the first step and its fields.
	 *
	 * @return void
	 */
	public function testStartNamesTheFirstStepAndItsFields(): void {
		$started = $this->service(body: $this->registration())->start(journeyId: 'journey-1', submitter: new FormSubmitter());

		$this->assertSame(['journey' => 'journey-1', 'step' => 'about', 'fields' => ['kind', 'reason']], $started);
	}//end testStartNamesTheFirstStepAndItsFields()

	/**
	 * Advancing past a step without writes reaches neither submit nor draft.
	 *
	 * @return void
	 */
	public function testAStepWithoutWritesWritesNothing(): void {
		$this->submits->expects($this->never())->method('submit');
		$this->submits->expects($this->never())->method('saveDraft');

		$outcome = $this->service(body: $this->registration())->answer(
			input: new JourneyStepInput(journeyId: 'journey-1', stepId: 'about', answers: ['kind' => 'company', 'reason' => 'trade']),
			submitter: new FormSubmitter()
		);

		$this->assertNull($outcome['committed']);
		$this->assertSame('organisation', $outcome['next']);
		$this->assertSame(['email', 'orgName'], $outcome['fields']);
	}//end testAStepWithoutWritesWritesNothing()

	/**
	 * A next rule whose condition holds jumps to its step.
	 *
	 * @return void
	 */
	public function testANextRuleBranches(): void {
		$outcome = $this->service(body: $this->registration())->answer(
			input: new JourneyStepInput(journeyId: 'journey-1', stepId: 'about', answers: ['kind' => 'none']),
			submitter: new FormSubmitter()
		);

		$this->assertSame('done', $outcome['next']);
		$this->assertSame([], $outcome['fields']);
	}//end testANextRuleBranches()

	/**
	 * The writing step hands its writes, in declared order, to the submit path, scoped to the journey.
	 *
	 * @return void
	 */
	public function testAWritingStepCommitsItsWritesInDeclaredOrder(): void {
		$subject   = $this->createMock(IUser::class);
		$submitted = null;
		$this->submits->expects($this->once())->method('submit')->willReturnCallback(
			static function (FormSubmission $submission, ?string $idempotencyKey=null) use (&$submitted): array {
				$submitted = [$submission, $idempotencyKey];

				return ['id' => 'org-1', 'objects' => [['as' => 'organisation', 'id' => 'org-1'], ['as' => 'contact', 'id' => 'contact-1']]];
			}
		);

		$answers = ['kind' => 'company', 'orgName' => 'Acme', 'email' => 'a@acme.nl'];
		$outcome = $this->service(body: $this->registration(access: 'authenticated'))->answer(
			input: new JourneyStepInput(journeyId: 'journey-1', stepId: 'organisation', answers: $answers, reference: 'key-1'),
			submitter: new FormSubmitter(subject: $subject, scope: 'ignored', draftId: 'draft-9')
		);

		[$submission, $key] = $submitted;
		$this->assertSame([self::ORGANISATION_WRITE, self::CONTACT_WRITE], $submission->writes);
		$this->assertSame($answers, $submission->payload);
		$this->assertSame('journey-1', $submission->scope);
		$this->assertSame('draft-9', $submission->draftId);
		$this->assertSame($subject, $submission->subject);
		$this->assertSame('key-1', $key);
		$this->assertSame('org-1', $outcome['committed']['id']);
		$this->assertSame('done', $outcome['next']);
	}//end testAWritingStepCommitsItsWritesInDeclaredOrder()

	/**
	 * A refused write reaches the caller with its findings; the run claims no commit.
	 *
	 * @return void
	 */
	public function testARefusedWriteReachesTheCallerWithItsFindings(): void {
		$findings = [['field' => 'email', 'code' => 'format', 'message' => 'Not an e-mail address.']];
		$this->submits->method('submit')->willThrowException(new FormSubmitRefusedException(message: 'Refused.', status: 422, findings: $findings));

		$refusal = $this->refusal(
			fn () => $this->service(body: $this->registration())->answer(
				input: new JourneyStepInput(journeyId: 'journey-1', stepId: 'organisation', answers: ['orgName' => 'Acme', 'email' => 'nope']),
				submitter: new FormSubmitter()
			)
		);

		$this->assertSame(422, $refusal->getStatus());
		$this->assertSame($findings, $refusal->getFindings());
	}//end testARefusedWriteReachesTheCallerWithItsFindings()

	/**
	 * An answer for a later step's field is refused before anything is written.
	 *
	 * @return void
	 */
	public function testAnAnswerForALaterStepsFieldIsRefused(): void {
		$this->submits->expects($this->never())->method('submit');

		$refusal = $this->refusal(
			fn () => $this->service(body: $this->registration())->answer(
				input: new JourneyStepInput(journeyId: 'journey-1', stepId: 'about', answers: ['kind' => 'company', 'email' => 'a@acme.nl']),
				submitter: new FormSubmitter()
			)
		);

		$this->assertSame(422, $refusal->getStatus());
		$this->assertSame('email', $refusal->getFindings()[0]['field']);
		$this->assertSame('out-of-step', $refusal->getFindings()[0]['code']);
		$this->assertCount(1, $refusal->getFindings());
	}//end testAnAnswerForALaterStepsFieldIsRefused()

	/**
	 * Every out-of-step field gets its own finding, in the order answered, naming the field and the step.
	 *
	 * @return void
	 */
	public function testEachOutOfStepFieldIsItsOwnFindingInAnswerOrder(): void {
		$refusal = $this->refusal(
			fn () => $this->service(body: $this->registration())->save(
				input: new JourneyStepInput(journeyId: 'journey-1', stepId: 'about', answers: ['zip' => '1234', 'kind' => 'company', 'email' => 'a@acme.nl']),
				submitter: new FormSubmitter()
			)
		);

		$this->assertSame(422, $refusal->getStatus());
		$this->assertSame(['zip', 'email'], array_column($refusal->getFindings(), 'field'));
		$this->assertSame('The field email is not asked for at step about.', $refusal->getFindings()[1]['message']);
	}//end testEachOutOfStepFieldIsItsOwnFindingInAnswerOrder()

	/**
	 * Saving part-way saves a draft of the first destination and activates nothing.
	 *
	 * @return void
	 */
	public function testSavingPartWaySavesADraftOfTheFirstDestination(): void {
		$subject = $this->createMock(IUser::class);
		$this->submits->expects($this->never())->method('submit');
		$this->submits->expects($this->once())->method('saveDraft')->with(
			$this->callback(
				static fn (FormSubmission $submission): bool => $submission->writes === [self::ORGANISATION_WRITE]
					&& $submission->payload === ['kind' => 'company']
					&& $submission->scope === 'journey-1'
			)
		)->willReturn(['id' => 'draft-1', 'status' => 'draft']);

		$draft = $this->service(body: $this->registration(access: 'authenticated'))->save(
			input: new JourneyStepInput(journeyId: 'journey-1', stepId: 'about', answers: ['kind' => 'company']),
			submitter: new FormSubmitter(subject: $subject)
		);

		$this->assertSame(['id' => 'draft-1', 'status' => 'draft'], $draft);
	}//end testSavingPartWaySavesADraftOfTheFirstDestination()

	/**
	 * A journey that writes nothing has nothing to save.
	 *
	 * @return void
	 */
	public function testAJourneyWithoutWritesHasNothingToSave(): void {
		$body = $this->registration();
		unset($body['steps'][1]['writes']);

		$refusal = $this->refusal(
			fn () => $this->service(body: $body)->save(input: new JourneyStepInput(journeyId: 'journey-1', stepId: 'about', answers: []), submitter: new FormSubmitter())
		);

		$this->assertSame(422, $refusal->getStatus());
	}//end testAJourneyWithoutWritesHasNothingToSave()

	/**
	 * Unknown, unpublished and access-less journeys answer the same 404.
	 *
	 * @return void
	 */
	public function testMissingUnpublishedAndAccessLessJourneysLookAlike(): void {
		$unpublished = $this->registration();
		unset($unpublished['status']);
		$accessLess = $this->registration();
		unset($accessLess['access']);
		$unknownAccess = $this->registration(access: 'everyone');

		$answers = [];
		foreach ([null, $unpublished, $accessLess, $unknownAccess] as $body) {
			$refusal   = $this->refusal(fn () => $this->service(body: $body)->start(journeyId: 'journey-1', submitter: new FormSubmitter()));
			$answers[] = [$refusal->getStatus(), $refusal->getMessage(), $refusal->getFindings()];
		}

		$this->assertSame([404, 'This journey does not exist.', []], $answers[0]);
		$this->assertSame([$answers[0], $answers[0], $answers[0]], array_slice($answers, 1));
	}//end testMissingUnpublishedAndAccessLessJourneysLookAlike()

	/**
	 * An authenticated journey refuses an anonymous submitter; minTrust fails closed.
	 *
	 * @return void
	 */
	public function testAccessIsEnforced(): void {
		$anonymous = $this->refusal(
			fn () => $this->service(body: $this->registration(access: 'authenticated'))->start(journeyId: 'journey-1', submitter: new FormSubmitter())
		);
		$trust     = $this->refusal(
			fn () => $this->service(body: $this->registration(access: 'minTrust'))->start(
				journeyId: 'journey-1',
				submitter: new FormSubmitter(subject: $this->createMock(IUser::class))
			)
		);

		$this->assertSame(401, $anonymous->getStatus());
		$this->assertSame(403, $trust->getStatus());
	}//end testAccessIsEnforced()

	/**
	 * An unknown step is a 404.
	 *
	 * @return void
	 */
	public function testAnUnknownStepIsA404(): void {
		$refusal = $this->refusal(
			fn () => $this->service(body: $this->registration())->answer(input: new JourneyStepInput(journeyId: 'journey-1', stepId: 'nope', answers: []), submitter: new FormSubmitter())
		);

		$this->assertSame(404, $refusal->getStatus());
	}//end testAnUnknownStepIsA404()
	/**
	 * Resuming reads the draft's properties back to the fields that wrote them.
	 *
	 * @return void
	 */
	public function testResumeReadsTheAnswersBackThroughTheMapping(): void {
		$owner = JourneyRunService::tokenOwner(token: 'tok');
		$this->submits->expects($this->once())->method('findDraft')->willReturnCallback(
			function (array $destination, FormSubmitter $submitter) use ($owner): array {
				$this->assertSame(self::ORGANISATION_WRITE, $destination);
				$this->assertSame($owner, $submitter->owner?->value());
				$this->assertSame('journey-1', $submitter->scope);

				return ['id' => 'run-1', 'status' => 'draft', 'data' => ['name' => 'Acme', 'website' => 'x'], 'updatedAt' => 'now'];
			}
		);

		$run = $this->service(body: $this->registration())->resume(run: new JourneyRunLookup(journeyId: 'journey-1', runId: null, token: 'tok'), submitter: new FormSubmitter());

		$this->assertSame(['orgName' => 'Acme'], $run['answers']);
		$this->assertSame('about', $run['step']);
		$this->assertSame(['kind', 'reason'], $run['fields']);
		$this->assertSame('run-1', $run['run']);
	}//end testResumeReadsTheAnswersBackThroughTheMapping()

	/**
	 * The reached step follows the `next` rules over the recorded answers.
	 *
	 * @return void
	 */
	public function testResumeFollowsTheNextRulesToTheReachedStep(): void {
		$body = $this->registration();
		$body['steps'][1]['writes'] = [['register' => 'crm', 'schema' => 'lead', 'mapping' => null]];
		$this->submits->method('findDraft')->willReturn(
			['id' => 'run-2', 'status' => 'draft', 'data' => ['kind' => 'none', 'reason' => 'just looking', '_owner' => 'x', 'id' => 'run-2'], 'updatedAt' => 'now']
		);

		$branched = $this->service(body: $body)->resume(run: new JourneyRunLookup(journeyId: 'journey-1', runId: null, token: 'tok'), submitter: new FormSubmitter());

		$this->assertSame(['kind' => 'none', 'reason' => 'just looking'], $branched['answers']);
		$this->assertSame('done', $branched['step']);
		$this->assertSame([], $branched['fields']);
	}//end testResumeFollowsTheNextRulesToTheReachedStep()

	/**
	 * A draft saved part-way holds the later step's property as null; the run
	 * resumes at that step instead of skipping it to the end.
	 *
	 * @return void
	 */
	public function testResumeStopsAtAStepWhoseFieldReadsBackAsNull(): void {
		$body = $this->registration();
		$body['steps'][1]['writes'] = [['register' => 'crm', 'schema' => 'lead', 'mapping' => null]];
		$this->submits->method('findDraft')->willReturn(
			['id' => 'run-3', 'status' => 'draft', 'data' => ['kind' => 'company', 'reason' => 'growing', 'email' => null], 'updatedAt' => 'now']
		);

		$run = $this->service(body: $body)->resume(run: new JourneyRunLookup(journeyId: 'journey-1', runId: null, token: 'tok'), submitter: new FormSubmitter());

		$this->assertSame('organisation', $run['step']);
		$this->assertSame(['email'], $run['fields']);
	}//end testResumeStopsAtAStepWhoseFieldReadsBackAsNull()

	/**
	 * An authenticated journey still asks an anonymous caller to sign in; only not-found is folded into one 404.
	 *
	 * @return void
	 */
	public function testResumeKeepsTheSignInRefusal(): void {
		$this->submits->expects($this->never())->method('findDraft');

		$refusal = $this->refusal(
			fn () => $this->service(body: $this->registration(access: 'authenticated'))->resume(run: new JourneyRunLookup(journeyId: 'journey-1', runId: null, token: 'tok'), submitter: new FormSubmitter())
		);
		$unknown = $this->refusal(
			fn () => $this->service(body: null)->resume(run: new JourneyRunLookup(journeyId: 'journey-1', runId: null, token: 'tok'), submitter: new FormSubmitter())
		);

		$this->assertSame(401, $refusal->getStatus());
		$this->assertSame(404, $unknown->getStatus());
		$this->assertSame('This run does not exist.', $unknown->getMessage());
	}//end testResumeKeepsTheSignInRefusal()

	/**
	 * The token owner is a hash of the token that fits the owner column, never the token.
	 *
	 * @return void
	 */
	public function testTheTokenOwnerIsAHashOfTheToken(): void {
		$token = str_repeat('a', 43);
		$owner = JourneyRunService::tokenOwner(token: $token);

		$this->assertStringStartsWith('journey-run:', $owner);
		$this->assertStringNotContainsString($token, $owner);
		$this->assertLessThanOrEqual(64, strlen($owner));
		$this->assertSame($owner, JourneyRunService::tokenOwner(token: $token));
		$this->assertNotSame($owner, JourneyRunService::tokenOwner(token: str_repeat('b', 43)));
	}//end testTheTokenOwnerIsAHashOfTheToken()

	/**
	 * An anonymous save of an anonymous journey is owned by its new token's hash; the token is answered once.
	 *
	 * @return void
	 */
	public function testAnAnonymousSaveIsOwnedByItsTokensHash(): void {
		$seen = null;
		$this->submits->method('saveDraft')->willReturnCallback(
			function (FormSubmission $submission) use (&$seen): array {
				$seen = $submission->owner?->value();

				return ['id' => 'run-3', 'status' => 'draft'];
			}
		);
		$service = $this->service(body: $this->registration());

		$first  = $service->save(input: new JourneyStepInput(journeyId: 'journey-1', stepId: 'about', answers: ['kind' => 'company']), submitter: new FormSubmitter());
		$second = $service->save(input: new JourneyStepInput(journeyId: 'journey-1', stepId: 'about', answers: ['kind' => 'company'], reference: $first['token']), submitter: new FormSubmitter(draftId: 'run-3'));

		$this->assertSame(JourneyRunService::tokenOwner(token: $first['token']), $seen);
		$this->assertSame(['id' => 'run-3', 'status' => 'draft'], $second);
	}//end testAnAnonymousSaveIsOwnedByItsTokensHash()

	/**
	 * An owner an in-process caller asserts runs an authenticated journey as signed in;
	 * its save is that owner's and mints no token.
	 *
	 * @return void
	 */
	public function testAnAssertedOwnerSavesAsSignedInWithoutAToken(): void {
		$seen = null;
		$this->submits->expects($this->once())->method('saveDraft')->willReturnCallback(
			function (FormSubmission $submission) use (&$seen): array {
				$seen = $submission->owner?->value();

				return ['id' => 'run-4', 'status' => 'draft'];
			}
		);
		$owner = DraftOwner::portalSubject(subjectRef: 'bsn:999993653');

		$draft = $this->service(body: $this->registration(access: 'authenticated'))->save(
			input: new JourneyStepInput(journeyId: 'journey-1', stepId: 'about', answers: ['kind' => 'company']),
			submitter: new FormSubmitter(owner: $owner)
		);

		$this->assertSame(['id' => 'run-4', 'status' => 'draft'], $draft);
		$this->assertSame($owner->value(), $seen);
	}//end testAnAssertedOwnerSavesAsSignedInWithoutAToken()

	/**
	 * Without a token, an asserted owner resumes its own newest run.
	 *
	 * @return void
	 */
	public function testAnAssertedOwnerResumesItsOwnRun(): void {
		$owner = DraftOwner::portalSubject(subjectRef: 'bsn:999993653');
		$this->submits->expects($this->once())->method('findDraft')->willReturnCallback(
			function (array $destination, FormSubmitter $submitter) use ($owner): array {
				$this->assertSame($owner->value(), $submitter->owner?->value());
				$this->assertSame('journey-1', $submitter->scope);

				return ['id' => 'run-4', 'status' => 'draft', 'data' => ['name' => 'Acme'], 'updatedAt' => 'now'];
			}
		);

		$run = $this->service(body: $this->registration(access: 'authenticated'))->resume(
			run: new JourneyRunLookup(journeyId: 'journey-1', runId: null, token: null),
			submitter: new FormSubmitter(owner: $owner)
		);

		$this->assertSame('run-4', $run['run']);
		$this->assertSame(['orgName' => 'Acme'], $run['answers']);
	}//end testAnAssertedOwnerResumesItsOwnRun()

	/**
	 * A minTrust journey still refuses an asserted owner: no trust level reaches the run.
	 *
	 * @return void
	 */
	public function testAMinTrustJourneyStillRefusesAnAssertedOwner(): void {
		$refusal = $this->refusal(
			fn () => $this->service(body: $this->registration(access: 'minTrust'))->start(
				journeyId: 'journey-1',
				submitter: new FormSubmitter(owner: DraftOwner::portalSubject(subjectRef: 'bsn:999993653'))
			)
		);

		$this->assertSame(403, $refusal->getStatus());
	}//end testAMinTrustJourneyStillRefusesAnAssertedOwner()

	/**
	 * A one-step journey: who applies and a product list, a bundle and one write repeating per product.
	 *
	 * @return array<string, mixed> The journey body.
	 */
	private function productRequest(): array {
		return [
			'status' => 'published',
			'access' => 'anonymous',
			'steps' => [
				[
					'id' => 'aanvraag',
					'type' => 'form',
					'fields' => ['aanvrager', ['key' => 'producten', 'type' => 'array']],
					'writes' => [
						[
							'register' => 'aanvragen',
							'schema' => 'aanvraagbundel',
							'mapping' => ['fields' => [['field' => 'aanvrager', 'property' => 'aanvrager']]],
							'as' => 'bundel',
							'bundle' => true,
						],
						[
							'forEach' => 'producten',
							'targetBy' => 'product',
							'typeProperty' => 'zaaktype',
							'targets' => [
								'parkeervergunning' => ['register' => 'zaken', 'schema' => 'zaak', 'typeValue' => 'PV'],
								'afvalcontainer' => ['register' => 'zaken', 'schema' => 'zaak', 'typeValue' => 'AC'],
							],
							'mapping' => [
								'fields' => [
									['field' => 'item.product', 'property' => 'product'],
									['field' => 'item.kenteken', 'property' => 'kenteken'],
								],
								'fixed' => ['bundel' => ['$write' => 'bundel']],
							],
							'as' => 'zaak',
						],
					],
				],
				['id' => 'klaar', 'type' => 'confirmation'],
			],
		];
	}//end productRequest()

	/**
	 * A service over the product request with an in-memory submit path; a kenteken `FOUT` is refused.
	 *
	 * The store keeps every written object by uuid with its register and
	 * schema; a submit writes its writes in order, resolves `{ "$write" }` to
	 * an earlier write of the same submit, honours a stamped uuid, and deletes
	 * its earlier writes when a later one is refused, as FormSubmitService does.
	 *
	 * @param \ArrayObject<string, array<string, mixed>> $store The written objects by uuid.
	 *
	 * @return JourneyRunService The service.
	 */
	private function storeService(\ArrayObject $store): JourneyRunService {
		$body    = $this->productRequest();
		$objects = $this->createMock(ObjectService::class);
		$objects->method('find')->willReturnCallback(
			static function (string|int $id) use ($body, $store): ?ObjectEntity {
				$entity = new ObjectEntity();
				$entity->setUuid((string)$id);
				if ($id === 'journey-1') {
					$entity->setObject($body);
					return $entity;
				}

				if (isset($store[(string)$id]) === false) {
					return null;
				}

				$entity->setObject($store[(string)$id]['object']);
				return $entity;
			}
		);
		$this->submits->method('submit')->willReturnCallback(
			static function (FormSubmission $submission) use ($store): array {
				$made = [];
				foreach ($submission->writes as $index => $write) {
					$as     = (string)($write['as'] ?? 'write' . $index);
					$object = [];
					foreach ($write['mapping']['fields'] ?? [] as $field) {
						if (array_key_exists($field['field'], $submission->payload) === true) {
							$object[$field['property']] = $submission->payload[$field['field']];
						}
					}

					foreach ($write['mapping']['fixed'] ?? [] as $property => $value) {
						if (is_array($value) === true && isset($value['$write']) === true) {
							$value = $made[$value['$write']] ?? throw new FormSubmitRefusedException(message: 'Unknown write.', status: 422);
						}

						$object[$property] = $value;
					}

					if (($object['kenteken'] ?? null) === 'FOUT') {
						foreach ($made as $uuid) {
							unset($store[$uuid]);
						}

						throw new FormSubmitRefusedException(
							message: 'Refused.',
							status: 422,
							findings: [['property' => 'kenteken', 'code' => 'pattern', 'message' => 'Not a licence plate.']]
						);
					}

					$uuid = ($submission->uuids[$as] ?? 'uuid-' . count($store));
					$store[$uuid] = ['register' => $write['register'], 'schema' => $write['schema'], 'object' => $object];
					$made[$as]    = $uuid;
				}

				$objectsOut = [];
				foreach ($made as $as => $uuid) {
					$objectsOut[] = ['as' => $as, 'id' => $uuid, 'reference' => $uuid];
				}

				return ['reference' => $objectsOut[0]['id'], 'id' => $objectsOut[0]['id'], 'objects' => $objectsOut];
			}
		);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters=[]): string => vsprintf(str_replace(['%1$s', '%2$s'], '%s', $text), $parameters)
		);

		return new JourneyRunService(objects: $objects, submits: $this->submits, conditions: new LocalConditionEvaluator(), l10n: $l10n);
	}//end storeService()

	/**
	 * The objects of one schema in the store.
	 *
	 * @param \ArrayObject<string, array<string, mixed>> $store  The store.
	 * @param string                                     $schema The schema.
	 *
	 * @return list<array<string, mixed>> The objects.
	 */
	private static function objectsOf(\ArrayObject $store, string $schema): array {
		$found = [];
		foreach ($store as $stored) {
			if ($stored['schema'] === $schema) {
				$found[] = $stored['object'];
			}
		}

		return $found;
	}//end objectsOf()

	/**
	 * Two products land on their own targets, each under the bundle, and are reported by index.
	 *
	 * @return void
	 */
	public function testEachProductIsWrittenToItsOwnTargetUnderTheBundle(): void {
		$store   = new \ArrayObject();
		$outcome = $this->storeService(store: $store)->answer(
			input: new JourneyStepInput(journeyId: 'journey-1', stepId: 'aanvraag', answers: [
				'aanvrager' => 'J. Jansen',
				'producten' => [['product' => 'parkeervergunning', 'kenteken' => 'AB-12-CD'], ['product' => 'afvalcontainer']],
			]),
			submitter: new FormSubmitter(draftId: 'draft-7')
		);

		$bundles = self::objectsOf(store: $store, schema: 'aanvraagbundel');
		$zaken   = self::objectsOf(store: $store, schema: 'zaak');
		$this->assertSame([['aanvrager' => 'J. Jansen']], $bundles);
		$this->assertCount(2, $zaken);
		$bundleId = $outcome['committed']['id'];
		$this->assertSame(['product' => 'parkeervergunning', 'kenteken' => 'AB-12-CD', 'bundel' => $bundleId, 'zaaktype' => 'PV'], $zaken[0]);
		$this->assertSame(['product' => 'afvalcontainer', 'bundel' => $bundleId, 'zaaktype' => 'AC'], $zaken[1]);

		$items = $outcome['committed']['items'];
		$this->assertSame([0, 1], array_column($items, 'index'));
		$this->assertSame(['written', 'written'], array_column($items, 'status'));
		$this->assertSame(['zaak', 'zaak'], array_column($items, 'write'));
		$this->assertSame('PV', $store[$items[0]['id']]['object']['zaaktype']);
		$this->assertSame('AC', $store[$items[1]['id']]['object']['zaaktype']);
		$this->assertSame('klaar', $outcome['next']);
	}//end testEachProductIsWrittenToItsOwnTargetUnderTheBundle()

	/**
	 * A refused second item leaves the bundle and the first item in place and keeps the run at its step.
	 *
	 * @return void
	 */
	public function testARefusedItemKeepsTheEarlierItems(): void {
		$store   = new \ArrayObject();
		$outcome = $this->storeService(store: $store)->answer(
			input: new JourneyStepInput(journeyId: 'journey-1', stepId: 'aanvraag', answers: [
				'aanvrager' => 'J. Jansen',
				'producten' => [['product' => 'parkeervergunning', 'kenteken' => 'AB-12-CD'], ['product' => 'parkeervergunning', 'kenteken' => 'FOUT']],
			]),
			submitter: new FormSubmitter(draftId: 'draft-7')
		);

		$this->assertCount(1, self::objectsOf(store: $store, schema: 'aanvraagbundel'));
		$this->assertCount(1, self::objectsOf(store: $store, schema: 'zaak'));

		$items = $outcome['committed']['items'];
		$this->assertSame(['written', 'refused'], array_column($items, 'status'));
		$this->assertSame(1, $items[1]['index']);
		$this->assertSame(422, $items[1]['code']);
		$this->assertSame('kenteken', $items[1]['findings'][0]['property']);
		$this->assertArrayNotHasKey('id', $items[1]);
		$this->assertSame('aanvraag', $outcome['next']);
	}//end testARefusedItemKeepsTheEarlierItems()

	/**
	 * A resubmit after a refused item writes only that item: one bundle and two items in all.
	 *
	 * @return void
	 */
	public function testAResubmitWritesOnlyTheRefusedItem(): void {
		$store   = new \ArrayObject();
		$service = $this->storeService(store: $store);
		$first   = ['product' => 'parkeervergunning', 'kenteken' => 'AB-12-CD'];
		$service->answer(
			input: new JourneyStepInput(journeyId: 'journey-1', stepId: 'aanvraag', answers: ['aanvrager' => 'J. Jansen', 'producten' => [$first, ['product' => 'afvalcontainer', 'kenteken' => 'FOUT']]]),
			submitter: new FormSubmitter(draftId: 'draft-7')
		);
		$this->assertCount(1, self::objectsOf(store: $store, schema: 'zaak'));

		$outcome = $service->answer(
			input: new JourneyStepInput(journeyId: 'journey-1', stepId: 'aanvraag', answers: ['aanvrager' => 'J. Jansen', 'producten' => [$first, ['product' => 'afvalcontainer']]]),
			submitter: new FormSubmitter(draftId: 'draft-7')
		);

		$this->assertCount(1, self::objectsOf(store: $store, schema: 'aanvraagbundel'));
		$this->assertCount(2, self::objectsOf(store: $store, schema: 'zaak'));
		$this->assertSame(['kept', 'written'], array_column($outcome['committed']['items'], 'status'));
		$this->assertSame('klaar', $outcome['next']);
	}//end testAResubmitWritesOnlyTheRefusedItem()

	/**
	 * Another run's resubmit is not taken for this one's: a different draft writes its own objects.
	 *
	 * @return void
	 */
	public function testAnotherRunWritesItsOwnObjects(): void {
		$store   = new \ArrayObject();
		$service = $this->storeService(store: $store);
		$answers = ['aanvrager' => 'J. Jansen', 'producten' => [['product' => 'afvalcontainer']]];
		$service->answer(input: new JourneyStepInput(journeyId: 'journey-1', stepId: 'aanvraag', answers: $answers), submitter: new FormSubmitter(draftId: 'draft-7'));
		$service->answer(input: new JourneyStepInput(journeyId: 'journey-1', stepId: 'aanvraag', answers: $answers), submitter: new FormSubmitter(draftId: 'draft-8'));

		$this->assertCount(2, self::objectsOf(store: $store, schema: 'aanvraagbundel'));
		$this->assertCount(2, self::objectsOf(store: $store, schema: 'zaak'));
	}//end testAnotherRunWritesItsOwnObjects()

	/**
	 * An item field is not an answer: it is not asked, and an answer carrying one is refused.
	 *
	 * @return void
	 */
	public function testItemFieldsAreNotAnswers(): void {
		$store   = new \ArrayObject();
		$service = $this->storeService(store: $store);

		$this->assertSame(['aanvrager', 'producten'], $service->start(journeyId: 'journey-1', submitter: new FormSubmitter())['fields']);

		$refusal = $this->refusal(
			fn () => $service->answer(
				input: new JourneyStepInput(journeyId: 'journey-1', stepId: 'aanvraag', answers: ['aanvrager' => 'J. Jansen', 'producten' => [], 'item.kenteken' => 'AB-12-CD']),
				submitter: new FormSubmitter()
			)
		);
		$this->assertSame('item.kenteken', $refusal->getFindings()[0]['field']);
		$this->assertCount(0, $store);
	}//end testItemFieldsAreNotAnswers()

	/**
	 * A product list that is not a list of items is refused before anything is written.
	 *
	 * @return void
	 */
	public function testAListAnswerThatIsNoListIsRefused(): void {
		$store   = new \ArrayObject();
		$refusal = $this->refusal(
			fn () => $this->storeService(store: $store)->answer(
				input: new JourneyStepInput(journeyId: 'journey-1', stepId: 'aanvraag', answers: ['aanvrager' => 'J. Jansen', 'producten' => 'parkeervergunning']),
				submitter: new FormSubmitter()
			)
		);

		$this->assertSame(422, $refusal->getStatus());
		$this->assertSame('producten', $refusal->getFindings()[0]['field']);
		$this->assertCount(0, $store);
	}//end testAListAnswerThatIsNoListIsRefused()

	/**
	 * An item whose product has no target is refused on its own; the bundle and other items stand.
	 *
	 * @return void
	 */
	public function testAnItemWithoutATargetIsRefusedOnItsOwn(): void {
		$store   = new \ArrayObject();
		$outcome = $this->storeService(store: $store)->answer(
			input: new JourneyStepInput(journeyId: 'journey-1', stepId: 'aanvraag', answers: ['aanvrager' => 'J. Jansen', 'producten' => [['product' => 'hondenbelasting'], ['product' => 'afvalcontainer']]]),
			submitter: new FormSubmitter()
		);

		$items = $outcome['committed']['items'];
		$this->assertSame(['refused', 'written'], array_column($items, 'status'));
		$this->assertSame('item-target-missing', $items[0]['findings'][0]['code']);
		$this->assertCount(1, self::objectsOf(store: $store, schema: 'zaak'));
	}//end testAnItemWithoutATargetIsRefusedOnItsOwn()

	/**
	 * A named run is read by its id under the token's owner, not looked up as the newest.
	 *
	 * @return void
	 */
	public function testResumingANamedRunReadsThatDraft(): void {
		$owner = JourneyRunService::tokenOwner(token: 'tok');
		$this->submits->expects($this->never())->method('findDraft');
		$this->submits->expects($this->once())->method('readDraft')->willReturnCallback(
			function (array $destination, FormSubmitter $submitter) use ($owner): array {
				$this->assertSame(self::ORGANISATION_WRITE, $destination);
				$this->assertSame('run-7', $submitter->draftId);
				$this->assertSame($owner, $submitter->owner?->value());

				return ['id' => 'run-7', 'status' => 'draft', 'data' => ['name' => 'Acme'], 'updatedAt' => 'then'];
			}
		);

		$run = $this->service(body: $this->registration())->resume(run: new JourneyRunLookup(journeyId: 'journey-1', runId: 'run-7', token: 'tok'), submitter: new FormSubmitter());

		$this->assertSame('run-7', $run['run']);
		$this->assertSame('then', $run['updatedAt']);
		$this->assertSame(['orgName' => 'Acme'], $run['answers']);
	}//end testResumingANamedRunReadsThatDraft()

	/**
	 * A named run the store cannot find, and an owner without any draft, answer the one 404.
	 *
	 * @return void
	 */
	public function testAMissingRunIsTheOne404WhetherNamedOrNot(): void {
		$this->submits->method('readDraft')->willThrowException(new FormSubmitRefusedException('Draft run-9 not found in crm/organisation.', 404));
		$this->submits->method('findDraft')->willReturn(null);
		$service = $this->service(body: $this->registration());

		$named  = $this->refusal(fn () => $service->resume(run: new JourneyRunLookup(journeyId: 'journey-1', runId: 'run-9', token: 'tok'), submitter: new FormSubmitter()));
		$newest = $this->refusal(fn () => $service->resume(run: new JourneyRunLookup(journeyId: 'journey-1', runId: null, token: 'tok'), submitter: new FormSubmitter()));

		foreach ([$named, $newest] as $refusal) {
			$this->assertSame(404, $refusal->getStatus());
			$this->assertSame('This run does not exist.', $refusal->getMessage(), 'the store\'s own wording would tell runs apart');
		}
	}//end testAMissingRunIsTheOne404WhetherNamedOrNot()

	/**
	 * Any other refusal of a named run reaches the caller as it is.
	 *
	 * @return void
	 */
	public function testANamedRunsOtherRefusalPassesThrough(): void {
		$this->submits->method('readDraft')->willThrowException(new FormSubmitRefusedException('Not yours.', 403));

		$refusal = $this->refusal(
			fn () => $this->service(body: $this->registration())->resume(run: new JourneyRunLookup(journeyId: 'journey-1', runId: 'run-9', token: 'tok'), submitter: new FormSubmitter())
		);

		$this->assertSame(403, $refusal->getStatus());
		$this->assertSame('Not yours.', $refusal->getMessage());
	}//end testANamedRunsOtherRefusalPassesThrough()

	/**
	 * Without a token an anonymous caller has no run, and a journey without writes has none to resume.
	 *
	 * @return void
	 */
	public function testNoTokenAnonymouslyOrNoWritesIsNoRun(): void {
		$this->submits->expects($this->never())->method('findDraft');
		$this->submits->expects($this->never())->method('readDraft');
		$writeless = $this->registration();
		unset($writeless['steps'][1]['writes']);

		$anonymous = $this->refusal(
			fn () => $this->service(body: $this->registration())->resume(run: new JourneyRunLookup(journeyId: 'journey-1', runId: null, token: null), submitter: new FormSubmitter())
		);
		$nothing = $this->refusal(
			fn () => $this->service(body: $writeless)->resume(run: new JourneyRunLookup(journeyId: 'journey-1', runId: null, token: 'tok'), submitter: new FormSubmitter())
		);

		$this->assertSame([404, 404], [$anonymous->getStatus(), $nothing->getStatus()]);
	}//end testNoTokenAnonymouslyOrNoWritesIsNoRun()

	/**
	 * A `next` rule pointing back to an answered step ends the walk where the cycle closes.
	 *
	 * @return void
	 */
	public function testACycleOfAnsweredStepsResumesWhereItCloses(): void {
		$body = [
			'status' => 'published',
			'access' => 'anonymous',
			'steps' => [
				['id' => 'a', 'type' => 'form', 'fields' => ['x'], 'next' => [['step' => 'b']]],
				['id' => 'b', 'type' => 'form', 'fields' => ['y'], 'next' => [['step' => 'a']], 'writes' => [['register' => 'crm', 'schema' => 'lead', 'mapping' => null]]],
			],
		];
		$this->submits->method('findDraft')->willReturn(['id' => 'run-3', 'status' => 'draft', 'data' => ['x' => 1, 'y' => 2], 'updatedAt' => 'now']);

		$run = $this->service(body: $body)->resume(run: new JourneyRunLookup(journeyId: 'journey-1', runId: null, token: 'tok'), submitter: new FormSubmitter());

		$this->assertSame('a', $run['step']);
		$this->assertSame(['x'], $run['fields']);
	}//end testACycleOfAnsweredStepsResumesWhereItCloses()
}//end class
