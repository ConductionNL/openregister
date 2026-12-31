<?php

/**
 * The forms API: validate a mapping while authoring, submit into the destination, upload a file first.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/form-destination/spec.md#requirement-a-submit-must-create-the-destination-in-one-request-and-return-its-reference
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Tests\Unit\Support\DeclaredRoutes;
use OCA\OpenRegister\Service\Form\FormDestination;
use OCA\OpenRegister\Tests\Unit\Controller\Support\FormsControllerFactory;
use OCA\OpenRegister\Controller\FormsController;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Exception\FormSubmitRefusedException;
use OCA\OpenRegister\Service\Form\FormDefinitionResolver;
use OCA\OpenRegister\Service\Form\FormDestinationValidator;
use OCA\OpenRegister\Service\Form\FormSubmission;
use OCA\OpenRegister\Service\Form\FormSubmitService;
use OCA\OpenRegister\Service\Form\FormSubmitter;
use OCA\OpenRegister\Service\Form\FormUploadStore;
use OCA\OpenRegister\Service\Hardening\ThrottledSurfaces;
use OCA\OpenRegister\Service\Object\DraftOwner;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\BruteForceProtection;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use OCP\Security\Bruteforce\IThrottler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use OCA\OpenRegister\Tests\Unit\Architecture\ControllerSources;

/**
 * Status codes, bodies and the auth posture of each route.
 */
#[CoversClass(\OCA\OpenRegister\Controller\FormsController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FlowNodeRunMappers::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FormsDomain::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FormsPlatform::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FormsControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Exception\FormSubmitRefusedException::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormSubmission::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormSubmitter::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormDestination::class)]
#[UsesClass(\OCA\OpenRegister\Middleware\Support\ApiPathAliases::class)]
#[UsesClass(\OCA\OpenRegister\Middleware\Support\StandardProtocolPaths::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class FormsControllerTest extends TestCase {

	private IRequest&MockObject $request;

	private FormDefinitionResolver&MockObject $resolver;

	private FormSubmitService&MockObject $submitter;

	private FormDestinationValidator&MockObject $validator;

	private FormUploadStore&MockObject $uploads;

	private SchemaMapper&MockObject $schemas;

	private IUserSession&MockObject $session;

	private IThrottler&MockObject $throttler;

	private FormsController $controller;

	/**
	 * @var array<string, mixed>
	 */
	private array $params = [];

	/**
	 * @var array<string, string>
	 */
	private array $headers = [];

	protected function setUp(): void {
		$this->request = $this->createMock(IRequest::class);
		$this->request->method('getParams')->willReturnCallback(fn (): array => $this->params);
		$this->request->method('getParam')->willReturnCallback(fn (string $key, mixed $default = null): mixed => ($this->params[$key] ?? $default));
		$this->request->method('getHeader')->willReturnCallback(fn (string $name): string => ($this->headers[$name] ?? ''));
		$this->request->method('getRemoteAddress')->willReturn('192.0.2.7');

		$this->resolver = $this->createMock(FormDefinitionResolver::class);
		$this->submitter = $this->createMock(FormSubmitService::class);
		$this->validator = $this->createMock(FormDestinationValidator::class);
		$this->uploads = $this->createMock(FormUploadStore::class);
		$this->schemas = $this->createMock(SchemaMapper::class);
		$this->session = $this->createMock(IUserSession::class);
		$this->throttler = $this->createMock(IThrottler::class);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		$this->controller = FormsControllerFactory::create(
			request: $this->request,
			resolver: $this->resolver,
			submitter: $this->submitter,
			validator: $this->validator,
			uploads: $this->uploads,
			schemas: $this->schemas,
			userSession: $this->session,
			throttler: $this->throttler,
			l10n: $l10n,
			logger: $this->createMock(LoggerInterface::class)
		);
	}//end setUp()

	/**
	 * A published public form.
	 *
	 * @return array<string, mixed>
	 */
	private function form(string $audience = 'public'): array {
		return [
			'id' => 'form-1',
			'writes' => [['as' => 'destination', 'register' => 'dossiq', 'schema' => 'case', 'mapping' => null]],
			'audience' => $audience,
		];
	}//end form()

	/**
	 * The attribute names on a controller method.
	 *
	 * @return array<int, string>
	 */
	private function attributes(string $method): array {
		return array_map(
			static fn (\ReflectionAttribute $attribute): string => $attribute->getName(),
			(new ReflectionMethod(FormsController::class, $method))->getAttributes()
		);
	}//end attributes()

	/**
	 * Submit and upload are public, throttled per ADR-082, and brute-force protected; validate is for signed-in authors.
	 */
	public function testEachRouteDeclaresItsPosture(): void {
		foreach (['submit', 'upload'] as $method) {
			$attributes = $this->attributes(method: $method);
			$this->assertContains(PublicPage::class, $attributes, $method);
			$this->assertContains(AnonRateLimit::class, $attributes, $method);
			$this->assertContains(UserRateLimit::class, $attributes, $method);
			$this->assertContains(BruteForceProtection::class, $attributes, $method);
		}

		$this->assertContains(NoAdminRequired::class, $this->attributes(method: 'validate'));
		$this->assertNotContains(PublicPage::class, $this->attributes(method: 'validate'));
		$this->assertContains(ThrottledSurfaces::FORM_SUBMIT, ThrottledSurfaces::ALL);
	}//end testEachRouteDeclaresItsPosture()

	/**
	 * A valid submit answers 201 with the service's answer; control keys and the route id never reach the payload.
	 */
	public function testASubmitAnswers201(): void {
		$this->params = ['formId' => 'form-1', 'onderwerp' => 'Kapvergunning', '_route' => 'x'];
		$this->headers = ['Idempotency-Key' => 'k1'];
		$this->resolver->method('resolve')->with('form-1')->willReturn($this->form());
		$answer = ['reference' => '2026-0412', 'id' => 'u', 'receivedAt' => null, 'confirmation' => [], 'objects' => []];
		$this->submitter->expects($this->once())->method('submit')
			->with(new FormSubmission(writes: [['register' => 'dossiq', 'schema' => 'case', 'mapping' => null]], payload: ['onderwerp' => 'Kapvergunning'], submitter: new FormSubmitter(subject: null, scope: 'form-1')), 'k1')
			->willReturn($answer);

		$response = $this->controller->submit(formId: 'form-1');

		$this->assertSame(201, $response->getStatus());
		$this->assertSame($answer, $response->getData());
	}//end testASubmitAnswers201()

	/**
	 * A journey form with several writes goes through submit() with every write as it is, all or none.
	 */
	public function testAJourneyFormGoesThroughSubmitAll(): void {
		$writes = [['as' => 'org', 'register' => 'crm', 'schema' => 'organisation'], ['as' => 'contact', 'register' => 'crm', 'schema' => 'contact']];
		$this->params = ['formId' => 'form-2', 'naam' => 'De Korst'];
		$this->resolver->method('resolve')->willReturn(['id' => 'form-2', 'writes' => $writes, 'audience' => 'public']);
		$this->submitter->expects($this->once())->method('submit')->with(new FormSubmission(writes: $writes, payload: ['naam' => 'De Korst'], submitter: new FormSubmitter(subject: null, scope: 'form-2')), null)
			->willReturn(['reference' => 'r', 'id' => 'i', 'receivedAt' => null, 'confirmation' => [], 'objects' => []]);

		$this->assertSame(201, $this->controller->submit(formId: 'form-2')->getStatus());
	}//end testAJourneyFormGoesThroughSubmitAll()

	/**
	 * A refusal answers with its own status and findings.
	 */
	public function testARefusalAnswersWithItsStatusAndFindings(): void {
		$this->params = ['formId' => 'form-1'];
		$this->resolver->method('resolve')->willReturn($this->form());
		$findings = [['property' => 'caseType', 'code' => 'required', 'message' => 'm']];
		$this->submitter->method('submit')->willThrowException(new FormSubmitRefusedException(message: 'Not accepted', status: 422, findings: $findings));

		$response = $this->controller->submit(formId: 'form-1');

		$this->assertSame(422, $response->getStatus());
		$this->assertSame(['message' => 'Not accepted', 'findings' => $findings], $response->getData());
	}//end testARefusalAnswersWithItsStatusAndFindings()

	/**
	 * An unknown form is a 404 and a registered brute-force attempt.
	 */
	public function testAnUnknownFormIsA404AndAnAttempt(): void {
		$this->resolver->method('resolve')->willThrowException(new FormSubmitRefusedException(message: 'This form does not exist.', status: 404));
		$this->throttler->expects($this->once())->method('registerAttempt')->with(ThrottledSurfaces::FORM_SUBMIT, '192.0.2.7');
		$this->submitter->expects($this->never())->method('submit');

		$this->assertSame(404, $this->controller->submit(formId: 'nope')->getStatus());
	}//end testAnUnknownFormIsA404AndAnAttempt()

	/**
	 * A filled honeypot answers 202 with no reference and stores nothing.
	 *
	 * @spec openspec/specs/form-destination/spec.md#requirement-a-form-stored-in-openregister-must-be-submittable-over-a-public-route
	 */
	public function testAFilledHoneypotStoresNothing(): void {
		$this->params = ['formId' => 'form-1', '_hp' => 'http://spam.example'];
		$this->submitter->expects($this->never())->method('submit');
		$this->resolver->expects($this->never())->method('resolve');

		$response = $this->controller->submit(formId: 'form-1');

		$this->assertSame(202, $response->getStatus());
		$this->assertSame([], $response->getData());
	}//end testAFilledHoneypotStoresNothing()

	/**
	 * An anonymous visitor cannot submit a form for signed-in people; a signed-in one passes as the subject.
	 */
	public function testTheAudienceIsHonoured(): void {
		$this->params = ['formId' => 'form-1'];
		$this->resolver->method('resolve')->willReturn($this->form(audience: 'authenticated'));
		$this->submitter->expects($this->once())->method('submit')->willReturn(['reference' => 'r', 'id' => 'i', 'receivedAt' => null, 'confirmation' => [], 'objects' => []]);

		$this->assertSame(401, $this->controller->submit(formId: 'form-1')->getStatus());

		$this->session->method('getUser')->willReturn($this->createMock(IUser::class));
		$this->assertSame(201, $this->controller->submit(formId: 'form-1')->getStatus());
	}//end testTheAudienceIsHonoured()

	/**
	 * Q9 (Ruben): refuse from day one. A mapping with findings is not accepted; one without is.
	 */
	public function testValidateRefusesAMappingWithFindings(): void {
		$schema = new Schema();
		$this->params = ['mapping' => ['fields' => []], 'destination' => ['register' => 'dossiq', 'schema' => 'case'], 'audience' => 'public'];
		$this->schemas->method('find')->with('case')->willReturn($schema);
		$findings = [['property' => 'caseType', 'code' => 'required-unmapped', 'message' => 'm']];
		$this->validator->expects($this->exactly(2))->method('validate')->with(['fields' => []], new FormDestination(schema: $schema, audience: 'public'))
			->willReturnOnConsecutiveCalls($findings, []);

		$refused = $this->controller->validate();
		$this->assertSame(200, $refused->getStatus());
		$this->assertSame(['accepted' => false, 'findings' => $findings], $refused->getData());
		$this->assertSame(['accepted' => true, 'findings' => []], $this->controller->validate()->getData());
	}//end testValidateRefusesAMappingWithFindings()

	/**
	 * Validate against a schema that does not exist is a 404.
	 */
	public function testValidateAgainstAnUnknownSchemaIsA404(): void {
		$this->params = ['mapping' => [], 'destination' => ['schema' => 'nope']];
		$this->schemas->method('find')->willThrowException(new DoesNotExistException('nope'));

		$this->assertSame(404, $this->controller->validate()->getStatus());
	}//end testValidateAgainstAnUnknownSchemaIsA404()

	/**
	 * Validate looks the destination up within the author's organisation and RBAC,
	 * so a schema of another organisation answers as an unknown one.
	 */
	public function testValidateLooksTheSchemaUpWithinTheAuthorsOrganisation(): void {
		$this->params = ['mapping' => [], 'destination' => ['schema' => 'elsewhere']];
		$asked = [];
		$this->schemas->method('find')->willReturnCallback(
			static function (string|int $id, ?array $_extend = [], bool $_rbac = true, bool $_multitenancy = true) use (&$asked): Schema {
				$asked = ['rbac' => $_rbac, 'multitenancy' => $_multitenancy];
				if ($_multitenancy === true) {
					throw new DoesNotExistException('not in this organisation');
				}

				return new Schema();
			}
		);
		$this->validator->expects($this->never())->method('validate');

		$this->assertSame(404, $this->controller->validate()->getStatus());
		$this->assertSame(['rbac' => true, 'multitenancy' => true], $asked);
	}//end testValidateLooksTheSchemaUpWithinTheAuthorsOrganisation()

	/**
	 * An upload is checked against the property of the form's destination and answers a token.
	 */
	public function testAnUploadAnswersAToken(): void {
		$schema = new Schema();
		$schema->setProperties(['bijlage' => ['type' => 'file', 'maxSize' => 10]]);
		$this->params = ['property' => 'bijlage'];
		$file = ['name' => 'a.pdf', 'type' => 'application/pdf', 'tmp_name' => '/tmp/x', 'error' => 0, 'size' => 5];
		$this->request->method('getUploadedFile')->with('file')->willReturn($file);
		$this->resolver->method('resolve')->willReturn($this->form());
		$this->schemas->method('find')->willReturn($schema);
		$this->uploads->expects($this->once())->method('issue')
			->with('form-1', 'bijlage', ['type' => 'file', 'maxSize' => 10], $file)
			->willReturn(['token' => 'abc', 'expiresAt' => 1]);

		$response = $this->controller->upload(formId: 'form-1');

		$this->assertSame(201, $response->getStatus());
		$this->assertSame(['token' => 'abc', 'expiresAt' => 1], $response->getData());
	}//end testAnUploadAnswersAToken()

	/**
	 * A request without a multipart `file` hands the upload store an empty file, which it then refuses.
	 */
	public function testAnUploadWithoutAFileHandsTheStoreAnEmptyFile(): void {
		$schema = new Schema();
		$schema->setProperties(['bijlage' => ['type' => 'file']]);
		$this->params = ['property' => 'bijlage'];
		$this->request->method('getUploadedFile')->with('file')->willReturn(null);
		$this->resolver->method('resolve')->willReturn($this->form());
		$this->schemas->method('find')->willReturn($schema);
		$this->uploads->expects($this->once())->method('issue')
			->with('form-1', 'bijlage', ['type' => 'file'], [])
			->willThrowException(new FormSubmitRefusedException(message: 'No file was uploaded.', status: 422));

		$this->assertSame(422, $this->controller->upload(formId: 'form-1')->getStatus());
	}//end testAnUploadWithoutAFileHandsTheStoreAnEmptyFile()

	/**
	 * An anonymous visitor of a sign-in-only form gets a 401 and no token; a signed-in one gets through.
	 */
	public function testAnAnonymousUploadToASignInOnlyFormIs401(): void {
		$this->params = ['property' => 'bijlage'];
		$this->request->method('getUploadedFile')->willReturn(['name' => 'a.pdf', 'tmp_name' => '/tmp/x', 'error' => 0, 'size' => 5]);
		$this->resolver->method('resolve')->willReturn($this->form(audience: 'authenticated'));
		$schema = new Schema();
		$schema->setProperties(['bijlage' => ['type' => 'file']]);
		$this->schemas->method('find')->willReturn($schema);
		$this->uploads->expects($this->once())->method('issue')->willReturn(['token' => 'abc', 'expiresAt' => 1]);

		$this->assertSame(401, $this->controller->upload(formId: 'form-1')->getStatus());

		$this->session->method('getUser')->willReturn($this->createMock(IUser::class));
		$this->assertSame(201, $this->controller->upload(formId: 'form-1')->getStatus());
	}//end testAnAnonymousUploadToASignInOnlyFormIs401()

	/**
	 * An upload for a property no destination of the form has is a 422, and no token.
	 */
	public function testAnUploadForAnUnknownPropertyIs422(): void {
		$this->params = ['property' => 'nope'];
		$this->request->method('getUploadedFile')->willReturn(['tmp_name' => '/tmp/x', 'error' => 0]);
		$this->resolver->method('resolve')->willReturn($this->form());
		$this->schemas->method('find')->willReturn(new Schema());
		$this->uploads->expects($this->never())->method('issue');

		$this->assertSame(422, $this->controller->upload(formId: 'form-1')->getStatus());
	}//end testAnUploadForAnUnknownPropertyIs422()
	/**
	 * The three routes exist, with their verbs, and point at methods that exist.
	 */
	public function testTheRoutesAreRegistered(): void {
		$found = [];
		foreach (DeclaredRoutes::unversioned() as $route) {
			if (str_starts_with((string)$route['name'], 'forms#') === true) {
				$found[$route['name']] = [$route['url'], $route['verb']];
				$this->assertTrue(method_exists(FormsController::class, substr((string)$route['name'], 6)), (string)$route['name']);
			}
		}

		$this->assertSame(
			[
				'forms#validate' => ['/api/forms/validate', 'POST'],
				'forms#submit' => ['/api/forms/{formId}/submit', 'POST'],
				'forms#upload' => ['/api/forms/{formId}/uploads', 'POST'],
				'forms#draft' => ['/api/forms/{formId}/draft', 'POST'],
			],
			$found
		);
	}//end testTheRoutesAreRegistered()
	/**
	 * Decision 180: a signed-in subject saves a draft; submit with `_draft` leaves it.
	 */
	public function testADraftIsSavedAndSubmittedByItsId(): void {
		$user = $this->createMock(IUser::class);
		$this->session->method('getUser')->willReturn($user);
		$this->resolver->method('resolve')->willReturn($this->form());
		$this->params = ['formId' => 'form-1', 'onderwerp' => 'Half af', '_draft' => 'd-1'];
		$submitter = new FormSubmitter(subject: $user, scope: 'form-1', draftId: 'd-1');
		$writes = [['register' => 'dossiq', 'schema' => 'case', 'mapping' => null]];
		$this->submitter->method('isOwnerOfDraft')->with(['register' => 'dossiq', 'schema' => 'case'], $submitter)->willReturn(true);
		$this->submitter->expects($this->once())->method('saveDraft')
			->with(new FormSubmission(writes: $writes, payload: ['onderwerp' => 'Half af'], submitter: $submitter))
			->willReturn(['id' => 'd-1', 'status' => 'draft']);
		$this->submitter->expects($this->once())->method('submit')
			->with(new FormSubmission(writes: $writes, payload: ['onderwerp' => 'Half af'], submitter: $submitter), null)
			->willReturn(['reference' => 'r', 'id' => 'd-1', 'receivedAt' => 'now', 'confirmation' => [], 'objects' => []]);

		$saved = $this->controller->draft(formId: 'form-1');
		$this->assertSame(200, $saved->getStatus());
		$this->assertSame(['id' => 'd-1', 'status' => 'draft'], $saved->getData());

		$this->assertSame(201, $this->controller->submit(formId: 'form-1')->getStatus());
	}//end testADraftIsSavedAndSubmittedByItsId()

	/**
	 * A request cannot name a draft's owner: only an in-process caller may (decision 195).
	 *
	 * The controller hands the service the session user and nothing else, so
	 * `_owner`, `owner` and `@self.owner` in a request never become the owner
	 * assertion that authorises a draft without the public create rule.
	 *
	 * @spec openspec/specs/form-destination/spec.md#requirement-a-draft-must-be-able-to-be-owned-by-a-scope-value
	 */
	public function testARequestCannotNameADraftsOwner(): void {
		$user = $this->createMock(IUser::class);
		$this->session->method('getUser')->willReturn($user);
		$this->resolver->method('resolve')->willReturn($this->form());
		$this->params = ['formId' => 'form-1', 'onderwerp' => 'Half af', '_owner' => 'portal:subject-1', '_draft' => 'd-1', '@self' => ['owner' => 'portal:subject-1']];
		$calls = [];
		$record = static function (string $method, array $answer) use (&$calls): callable {
			return static function (mixed ...$arguments) use (&$calls, $method, $answer): array {
				$calls[$method] = $arguments;

				return $answer;
			};
		};
		$this->submitter->method('isOwnerOfDraft')->willReturnCallback(
			static function (mixed ...$arguments) use (&$calls): bool {
				$calls['isOwnerOfDraft'] = $arguments;

				return true;
			}
		);
		$this->submitter->method('saveDraft')->willReturnCallback($record('saveDraft', ['id' => 'd-1', 'status' => 'draft']));
		$this->submitter->method('submit')->willReturnCallback(
			$record('submit', ['reference' => 'r', 'id' => 'd-1', 'receivedAt' => 'now', 'confirmation' => [], 'objects' => []])
		);

		$this->assertSame(200, $this->controller->draft(formId: 'form-1')->getStatus());
		$this->assertSame(201, $this->controller->submit(formId: 'form-1')->getStatus());

		$this->assertSame(['isOwnerOfDraft', 'saveDraft', 'submit'], array_keys($calls));
		foreach ($calls as $method => $arguments) {
			foreach ($arguments as $argument) {
				$this->assertNotInstanceOf(DraftOwner::class, $argument, $method . ' was handed an owner assertion from a request.');
				if ($argument instanceof FormSubmission || $argument instanceof FormSubmitter) {
					$this->assertNull($argument->owner, $method . ' was handed an owner assertion from a request.');
				}
			}

			$this->assertNotContains('portal:subject-1', $arguments, $method);
		}

		$this->assertSame(['onderwerp' => 'Half af'], $calls['saveDraft'][0]->payload, 'Metadata and control keys stay out of the payload.');
	}//end testARequestCannotNameADraftsOwner()

	/**
	 * No controller builds an owner assertion or forwards an explicit owner to a save.
	 *
	 * `DraftOwner` and the save's `_owner` argument are service-level: an app
	 * that knows its subject in process asserts the owner. A controller that
	 * did would let a request authorise its own draft.
	 *
	 * @spec openspec/specs/form-destination/spec.md#requirement-a-draft-must-be-able-to-be-owned-by-a-scope-value
	 */
	public function testNoControllerAssertsADraftOwner(): void {
		$read = 0;
		$offenders = [];
		foreach (ControllerSources::files() as $file) {
			$read++;
			if (preg_match('/\bDraftOwner\b|\b_owner\s*:/', (string)file_get_contents($file)) === 1) {
				$offenders[] = $file;
			}
		}

		$this->assertGreaterThan(50, $read, 'The sweep read the controllers; an empty sweep proves nothing.');
		$this->assertSame([], $offenders);
	}//end testNoControllerAssertsADraftOwner()

	/**
	 * Another person's draft id answers 404 and nothing is saved.
	 */
	public function testSomebodyElsesDraftIdIsA404(): void {
		$this->session->method('getUser')->willReturn($this->createMock(IUser::class));
		$this->resolver->method('resolve')->willReturn($this->form());
		$this->params = ['formId' => 'form-1', '_draft' => 'not-mine'];
		$this->submitter->method('isOwnerOfDraft')->willReturn(false);
		$this->submitter->expects($this->never())->method('saveDraft');

		$this->assertSame(404, $this->controller->draft(formId: 'form-1')->getStatus());
	}//end testSomebodyElsesDraftIdIsA404()

	/**
	 * The draft route is for signed-in people and is not public.
	 */
	public function testTheDraftRouteIsNotPublic(): void {
		$this->assertContains(NoAdminRequired::class, $this->attributes(method: 'draft'));
		$this->assertNotContains(PublicPage::class, $this->attributes(method: 'draft'));
	}//end testTheDraftRouteIsNotPublic()

	/**
	 * A throttler that fails to record the attempt does not turn the unknown form into another answer.
	 */
	public function testAFailingThrottlerStillAnswersTheUnknownForm(): void {
		$this->resolver->method('resolve')->willThrowException(new FormSubmitRefusedException(message: 'This form does not exist.', status: 404));
		$this->throttler->method('registerAttempt')->willThrowException(new \RuntimeException('cache down'));

		$this->assertSame(404, $this->controller->submit(formId: 'nope')->getStatus());
	}//end testAFailingThrottlerStillAnswersTheUnknownForm()

	/**
	 * A form that writes several objects cannot be saved as a draft.
	 */
	public function testADraftOfAFormWithSeveralWritesIs422(): void {
		$this->session->method('getUser')->willReturn($this->createMock(IUser::class));
		$form = $this->form();
		$form['writes'][] = ['as' => 'second', 'register' => 'dossiq', 'schema' => 'task', 'mapping' => null];
		$this->resolver->method('resolve')->willReturn($form);
		$this->submitter->expects($this->never())->method('saveDraft');

		$response = $this->controller->draft(formId: 'form-1');

		$this->assertSame(422, $response->getStatus());
	}//end testADraftOfAFormWithSeveralWritesIs422()

	/**
	 * A one-write form's own mapping is passed on with the draft.
	 */
	public function testADraftCarriesTheFormsMapping(): void {
		$user = $this->createMock(IUser::class);
		$this->session->method('getUser')->willReturn($user);
		$form = $this->form();
		$form['writes'][0]['mapping'] = ['fields' => ['title' => 'onderwerp']];
		$this->resolver->method('resolve')->willReturn($form);
		$this->params = ['formId' => 'form-1', 'onderwerp' => 'Half af'];
		$seen = null;
		$this->submitter->method('saveDraft')->willReturnCallback(
			function (FormSubmission $submission) use (&$seen): array {
				$seen = $submission;
				return ['id' => 'd-2', 'status' => 'draft'];
			}
		);

		$this->assertSame(200, $this->controller->draft(formId: 'form-1')->getStatus());
		$this->assertSame([['register' => 'dossiq', 'schema' => 'case', 'mapping' => ['fields' => ['title' => 'onderwerp']]]], $seen->writes);
	}//end testADraftCarriesTheFormsMapping()

	/**
	 * A mapping that is not an object is validated as an empty one.
	 */
	public function testValidateTreatsANonObjectMappingAsEmpty(): void {
		$schema = new Schema();
		$this->params = ['mapping' => 'fields=title', 'destination' => ['register' => 'dossiq', 'schema' => 'case']];
		$this->schemas->method('find')->willReturn($schema);
		$this->validator->expects($this->once())->method('validate')->with([], $this->anything())->willReturn([]);

		$this->assertSame(['accepted' => true, 'findings' => []], $this->controller->validate()->getData());
	}//end testValidateTreatsANonObjectMappingAsEmpty()

	/**
	 * Without a file and with a destination schema that cannot be read, the upload is the unknown-property 422.
	 */
	public function testAnUploadWhoseSchemaCannotBeReadIs422(): void {
		$this->params = ['property' => 'bijlage'];
		$this->request->method('getUploadedFile')->willReturn(null);
		$this->resolver->method('resolve')->willReturn($this->form());
		$this->schemas->method('find')->willThrowException(new \RuntimeException('schema table gone'));
		$this->uploads->expects($this->never())->method('issue');

		$response = $this->controller->upload(formId: 'form-1');

		$this->assertSame(422, $response->getStatus());
	}//end testAnUploadWhoseSchemaCannotBeReadIs422()
}//end class
