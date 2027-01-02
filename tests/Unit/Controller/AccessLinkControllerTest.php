<?php

/**
 * Contract tests for AccessLinkController.
 *
 * Every endpoint this change adds is network-facing and three of them carry no
 * session at all, so the contract under test is the status code. A 404 that
 * became a 403 would tell a holder that a revoked record exists; a 403 that
 * became a 200 would hand out a capability nobody declared. Those are the two
 * failures these tests exist to catch, and neither is visible from the happy
 * path alone.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.WrongStyle -- the section banners above tests are banners, not doc comments.
// phpcs:disable PEAR.Commenting.FunctionComment.MissingReturn -- PHPUnit fixtures and tests; the signature IS the contract.
// phpcs:disable Squiz.Commenting.VariableComment.Missing -- typed mock fixtures; the declaration IS the description.

use DateTime;
use InvalidArgumentException;
use OCA\OpenRegister\Controller\AccessLinkController;
use OCA\OpenRegister\Db\AccessLink;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Files\Service\Sharing\AccessLinkReader;
use OCA\OpenRegister\Service\Sharing\AccessLinkActs;
use OCA\OpenRegister\Service\Sharing\AccessLinkMintGuard;
use OCA\OpenRegister\Service\Sharing\AccessLinkSubjectLinks;
use OCA\OpenRegister\Service\Sharing\AccessLinkService;
use OCA\OpenRegister\Service\Sharing\AccessLinkTerms;
use OCA\OpenRegister\Service\Sharing\LinkMintRequest;
use OCA\OpenRegister\Service\Sharing\AccessLinkUse;
use OCA\OpenRegister\Service\Sharing\LinkFile;
use OCA\OpenRegister\Tests\Unit\Controller\Support\AccessLinkControllerFactory;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use OCP\Security\Bruteforce\IThrottler;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 */
class AccessLinkControllerTest extends TestCase {

	private IRequest&MockObject $request;
	private AccessLinkService&MockObject $links;
	private AccessLinkReader&MockObject $reader;
	private AccessLinkMintGuard&MockObject $mintGuard;
	private AccessLinkActs&MockObject $acts;
	private AccessLinkSubjectLinks&MockObject $subjectLinks;
	private IUserSession&MockObject $userSession;
	private IThrottler&MockObject $throttler;
	private LoggerInterface&MockObject $logger;
	private AccessLinkController $controller;

	/** @var array<string, mixed> */
	private array $params = [];

	protected function setUp(): void {
		parent::setUp();

		$this->request = $this->createMock(IRequest::class);
		$this->links = $this->createMock(AccessLinkService::class);
		$this->reader = $this->createMock(AccessLinkReader::class);
		$this->mintGuard = $this->createMock(AccessLinkMintGuard::class);
		$this->acts = $this->createMock(AccessLinkActs::class);
		$this->subjectLinks = $this->createMock(AccessLinkSubjectLinks::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->throttler = $this->createMock(IThrottler::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$this->request->method('getRemoteAddress')->willReturn('198.51.100.7');
		$this->request->method('getHeader')->willReturn('');
		$this->request->method('getParam')->willReturnCallback(
			fn (string $name, mixed $default = null): mixed => ($this->params[$name] ?? $default)
		);

		$this->controller = AccessLinkControllerFactory::create(
			appName: 'openregister',
			request: $this->request,
			links: $this->links,
			reader: $this->reader,
			mintGuard: $this->mintGuard,
			acts: $this->acts,
			userSession: $this->userSession,
			throttler: $this->throttler,
			logger: $this->logger,
			subjectLinks: $this->subjectLinks
		);
	}

	private function link(string $capabilities = 'read', bool $withPassword = false): AccessLink {
		$link = new AccessLink();
		$link->setUuid('7a1f0f2e-0000-4000-8000-000000000001');
		$link->setAnchor('AnchorValueThatIsOpaque');
		$link->setSubjectType(AccessLink::SUBJECT_OBJECT);
		$link->setSubjectId('object-uuid');
		$link->setCapabilities($capabilities);
		$link->setCreatedBy('owner');
		$link->setExpiresAt(new DateTime('+1 day'));
		if ($withPassword === true) {
			$link->setPasswordHash('1|hashed');
		}

		return $link;
	}

	private function signIn(string $uid = 'owner'): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$this->userSession->method('getUser')->willReturn($user);
	}

	private function object(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('object-uuid');

		return $object;
	}

	// ---- open(): 404, 401 and 200. -----------------------------------------

	public function testAnUnknownRevokedOrExpiredAnchorAnswersTheSame404(): void {
		$this->links->method('resolve')->willReturn(null);
		$this->throttler->expects($this->once())->method('registerAttempt');

		$response = $this->controller->open(anchor: 'whatever');

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame(['message' => 'Not Found'], $response->getData());
	}

	public function testThe404RevealsNothingAboutTheRecord(): void {
		$this->links->method('resolve')->willReturn(null);

		$body = json_encode($this->controller->open(anchor: 'whatever')->getData());

		$this->assertIsString($body);
		$this->assertStringNotContainsString('object-uuid', $body);
		$this->assertStringNotContainsString('Bezwaar', $body);
	}

	public function testALiveLinkServesItsSubject(): void {
		$this->links->method('resolve')->willReturn($this->link());
		$this->links->method('passwordAccepted')->willReturn(true);
		$this->reader->method('read')->willReturn(['subject' => ['onderwerp' => 'Bezwaar'], 'timeline' => []]);
		$this->reader->method('subjectObject')->willReturn($this->object());
		$this->links->expects($this->once())
			->method('recordUse')
			->with(
				$this->anything(),
				$this->callback(
					static fn (AccessLinkUse $use): bool => $use->act === AccessLinkService::ACT_READ
						&& $use->ipAddress === '198.51.100.7'
						&& $use->context === []
				)
			);

		$response = $this->controller->open(anchor: 'AnchorValueThatIsOpaque');
		$data = $response->getData();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['read'], $data['link']['capabilities']);
		$this->assertSame('Bezwaar', $data['subject']['onderwerp']);
		$this->assertArrayNotHasKey('anchor', $data['link']);
	}

	public function testALinkWhoseSubjectIsGoneAnswers404(): void {
		$this->links->method('resolve')->willReturn($this->link());
		$this->links->method('passwordAccepted')->willReturn(true);
		$this->reader->method('subjectObject')->willReturn(null);
		$this->reader->method('read')->willReturn(null);

		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller->open(anchor: 'a')->getStatus());
	}

	/**
	 * The subject is fetched once and threaded through, so the public read path
	 * is one database fetch and the audit entry names the object the holder
	 * actually got rather than a second, later read of it.
	 */
	public function testTheSubjectIsResolvedOnceAndHandedToBothTheReaderAndTheAudit(): void {
		$object = $this->object();
		$this->links->method('resolve')->willReturn($this->link());
		$this->links->method('passwordAccepted')->willReturn(true);
		$this->reader->expects($this->once())->method('subjectObject')->willReturn($object);
		$this->reader->expects($this->once())
			->method('read')
			->with($this->anything(), $object)
			->willReturn(['subject' => [], 'timeline' => []]);
		$this->links->expects($this->once())
			->method('recordUse')
			->with(
				$this->anything(),
				$this->callback(
					static fn (AccessLinkUse $use): bool => $use->act === AccessLinkService::ACT_READ
						&& $use->object === $object
						&& $use->ipAddress === '198.51.100.7'
				)
			);

		$this->assertSame(Http::STATUS_OK, $this->controller->open(anchor: 'a')->getStatus());
	}

	public function testAForwardedLinkStillAsksForItsPassword(): void {
		$this->links->method('resolve')->willReturn($this->link(withPassword: true));
		$this->links->method('passwordAccepted')->willReturn(false);
		$this->reader->expects($this->never())->method('read');

		$response = $this->controller->open(anchor: 'AnchorValueThatIsOpaque');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertTrue($response->getData()['passwordRequired']);
	}

	public function testAWrongPasswordIsCountedAgainstTheThrottler(): void {
		$this->links->method('resolve')->willReturn($this->link(withPassword: true));
		$this->links->method('passwordAccepted')->willReturn(false);
		$this->throttler->expects($this->once())->method('registerAttempt');

		$this->controller->open(anchor: 'AnchorValueThatIsOpaque');
	}

	// ---- comment(): 403 on an undeclared capability. -----------------------

	public function testAnAdviserMayReadAndCommentWhenTheLinkSaysSo(): void {
		$this->links->method('resolve')->willReturn($this->link(capabilities: 'read,comment'));
		$this->links->method('passwordAccepted')->willReturn(true);
		$this->reader->method('subjectObject')->willReturn($this->object());
		$this->params['message'] = 'Advies: akkoord.';
		$this->acts->expects($this->once())
			->method('comment')
			->with($this->anything(), 'Advies: akkoord.')
			->willReturn(['id' => 4, 'message' => 'Advies: akkoord.']);
		$this->links->expects($this->once())
			->method('recordUse')
			->with(
				$this->anything(),
				$this->callback(
					static fn (AccessLinkUse $use): bool => $use->act === AccessLinkService::ACT_COMMENT
						&& $use->object !== null
						&& $use->ipAddress === '198.51.100.7'
						&& $use->context === []
				)
			);

		$response = $this->controller->comment(anchor: 'AnchorValueThatIsOpaque');

		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
	}

	public function testACommentThroughAReadOnlyLinkIsRefused(): void {
		$this->links->method('resolve')->willReturn($this->link(capabilities: 'read'));
		$this->links->method('passwordAccepted')->willReturn(true);
		$this->acts->expects($this->never())->method('comment');

		$response = $this->controller->comment(anchor: 'AnchorValueThatIsOpaque');

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		$this->assertSame(['read'], $response->getData()['capabilities']);
	}

	public function testAnEmptyCommentIsRefusedAsABadRequest(): void {
		$this->links->method('resolve')->willReturn($this->link(capabilities: 'read,comment'));
		$this->links->method('passwordAccepted')->willReturn(true);
		$this->reader->method('subjectObject')->willReturn($this->object());
		$this->params['message'] = '   ';

		$this->assertSame(Http::STATUS_BAD_REQUEST, $this->controller->comment(anchor: 'a')->getStatus());
	}

	// ---- upload(): the refusal the spec names. -----------------------------

	/**
	 * @spec openspec/specs/public-access-links/spec.md#requirement-a-link-declares-its-capabilities-carries-an-expiry-and-may-carry-a-password-req-abl-002
	 */
	public function testAnAdviserWhoMayReadAndCommentMayNotUpload(): void {
		$this->links->method('resolve')->willReturn($this->link(capabilities: 'read,comment'));
		$this->links->method('passwordAccepted')->willReturn(true);
		$this->acts->expects($this->never())->method('upload');

		$response = $this->controller->upload(anchor: 'AnchorValueThatIsOpaque');

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		$this->assertSame(['read', 'comment'], $response->getData()['capabilities']);
	}

	public function testAnUploadThroughALinkThatDeclaresItIsRefusedWithoutAName(): void {
		$this->links->method('resolve')->willReturn($this->link(capabilities: 'read,upload'));
		$this->links->method('passwordAccepted')->willReturn(true);
		$this->reader->method('subjectObject')->willReturn($this->object());
		$this->params['content'] = 'bytes';

		$this->assertSame(Http::STATUS_BAD_REQUEST, $this->controller->upload(anchor: 'a')->getStatus());
	}

	public function testAnUploadSentAsBase64IsStoredAsItsBytes(): void {
		$this->links->method('resolve')->willReturn($this->link(capabilities: 'read,upload'));
		$this->links->method('passwordAccepted')->willReturn(true);
		$this->reader->method('subjectObject')->willReturn($this->object());
		$this->params['name'] = 'scan.png';
		$this->params['content'] = base64_encode("\x89PNG\r\n");
		$this->params['encoding'] = 'base64';
		$this->acts->expects($this->once())
			->method('upload')
			->with($this->anything(), new LinkFile(fileName: 'scan.png', content: "\x89PNG\r\n"))
			->willReturn(['id' => 1]);

		$this->assertSame(Http::STATUS_CREATED, $this->controller->upload(anchor: 'a')->getStatus());
	}

	public function testAnUploadWithUnreadableBase64IsRefused(): void {
		$this->links->method('resolve')->willReturn($this->link(capabilities: 'read,upload'));
		$this->links->method('passwordAccepted')->willReturn(true);
		$this->reader->method('subjectObject')->willReturn($this->object());
		$this->params['name'] = 'scan.png';
		$this->params['content'] = '***not base64***';
		$this->params['encoding'] = 'base64';
		$this->acts->expects($this->never())->method('upload');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $this->controller->upload(anchor: 'a')->getStatus());
	}

	public function testAnUploadWithoutAnEncodingIsStoredAsSent(): void {
		$this->links->method('resolve')->willReturn($this->link(capabilities: 'read,upload'));
		$this->links->method('passwordAccepted')->willReturn(true);
		$this->reader->method('subjectObject')->willReturn($this->object());
		$this->params['name'] = 'advies.txt';
		$this->params['content'] = 'akkoord';
		$this->acts->expects($this->once())
			->method('upload')
			->with($this->anything(), new LinkFile(fileName: 'advies.txt', content: 'akkoord'))
			->willReturn(['id' => 2]);
		$this->links->expects($this->once())
			->method('recordUse')
			->with(
				$this->anything(),
				$this->callback(
					static fn (AccessLinkUse $use): bool => $use->act === AccessLinkService::ACT_UPLOAD
						&& $use->object !== null
						&& $use->ipAddress === '198.51.100.7'
						&& $use->context === ['fileName' => 'advies.txt']
				)
			);

		$this->assertSame(Http::STATUS_CREATED, $this->controller->upload(anchor: 'a')->getStatus());
	}

	public function testAnUploadThroughADeadLinkAnswers404(): void {
		$this->links->method('resolve')->willReturn(null);

		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller->upload(anchor: 'a')->getStatus());
	}

	// ---- mint(). -----------------------------------------------------------

	public function testMintingRefusesAndNamesTheRequirementItRefusedOn(): void {
		$this->signIn();
		$this->mintGuard->method('mayMint')->willReturn(true);
		$this->links->method('mint')->willThrowException(
			new InvalidArgumentException('An access link must carry an expiry: pass expiresAt as a date this instance can read.')
		);

		$response = $this->controller->mint();

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertStringContainsString('expiry', (string)$response->getData()['message']);
	}

	public function testMintingReturnsTheLinkAndItsUrl(): void {
		$this->signIn();
		$this->mintGuard->method('mayMint')->willReturn(true);
		$this->params['subjectType'] = 'object';
		$this->params['subjectId'] = 'object-uuid';
		$this->params['capabilities'] = ['read', 'comment'];
		$this->params['expiresAt'] = '2026-12-31T00:00:00+00:00';
		$this->links->expects($this->once())
			->method('mint')
			->with($this->equalTo(new LinkMintRequest('owner', 'object', 'object-uuid', new AccessLinkTerms(['read', 'comment'], '2026-12-31T00:00:00+00:00', null, null))))
			->willReturn(['anchor' => 'AnchorValueThatIsOpaque', 'url' => 'https://nc.example.org/x']);

		$response = $this->controller->mint();

		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
	}

	public function testMintingAcceptsACommaSeparatedCapabilityList(): void {
		$this->signIn();
		$this->mintGuard->method('mayMint')->willReturn(true);
		$this->params['capabilities'] = 'read, upload';
		$this->params['expiresAt'] = '2026-12-31T00:00:00+00:00';
		$this->links->expects($this->once())
			->method('mint')
			->with($this->equalTo(new LinkMintRequest('owner', '', '', new AccessLinkTerms(['read', ' upload'], '2026-12-31T00:00:00+00:00', null, null))))
			->willReturn([]);

		$this->controller->mint();
	}

	public function testAnAnonymousMintAnswers404(): void {
		$this->userSession->method('getUser')->willReturn(null);

		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller->mint()->getStatus());
	}

	/**
	 * The guard that carries the whole capability. Every read through a link
	 * runs with the group rules off, so if a mint could name any uuid, any
	 * signed-in user could publish any record and the link would keep serving
	 * it correctly for as long as it lived.
	 */
	public function testAUserCannotPublishASubjectTheyMayNotReadThemselves(): void {
		$this->signIn(uid: 'nieuwsgierige-collega');
		$this->params['subjectType'] = 'object';
		$this->params['subjectId'] = 'somebody-elses-object';
		$this->mintGuard->expects($this->once())
			->method('mayMint')
			->with('object', 'somebody-elses-object')
			->willReturn(false);
		$this->links->expects($this->never())->method('mint');

		$response = $this->controller->mint();

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame(['message' => 'Not Found'], $response->getData());
	}

	// ---- index(), update() and revoke(). -----------------------------------

	public function testTheListingIsScopedToTheCallingPrincipal(): void {
		$this->signIn(uid: 'behandelaar');
		$this->links->expects($this->once())
			->method('listForUser')
			->with('behandelaar')
			->willReturn([['id' => 1]]);

		$response = $this->controller->index();

		$this->assertSame([['id' => 1]], $response->getData()['results']);
	}

	public function testAnAnonymousListingIsEmptyRatherThanEverybodysLinks(): void {
		$this->userSession->method('getUser')->willReturn(null);

		$this->assertSame(['results' => []], $this->controller->index()->getData());
	}

	public function testSwitchingOffALinkSomebodyElseMintedAnswers404(): void {
		$this->signIn(uid: 'somebody-else');
		$this->links->method('setDisabled')->willReturn(null);

		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller->update(id: 1)->getStatus());
	}

	public function testSwitchingOffOwnLinkReturnsTheUpdatedRow(): void {
		$this->signIn();
		$this->params['disabled'] = true;
		$this->links->expects($this->once())
			->method('setDisabled')
			->with(1, 'owner', true)
			->willReturn(['id' => 1, 'disabled' => true]);

		$response = $this->controller->update(id: 1);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertTrue($response->getData()['disabled']);
	}

	public function testRevokingALinkSomebodyElseMintedAnswers404(): void {
		$this->signIn(uid: 'somebody-else');
		$this->links->method('revoke')->willReturn(false);

		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller->revoke(id: 1)->getStatus());
	}

	public function testRevokingOwnLinkSucceeds(): void {
		$this->signIn();
		$this->links->expects($this->once())->method('revoke')->with(1, 'owner')->willReturn(true);

		$this->assertSame(Http::STATUS_OK, $this->controller->revoke(id: 1)->getStatus());
	}

	public function testAnAnonymousRevokeAnswers404(): void {
		$this->userSession->method('getUser')->willReturn(null);

		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller->revoke(id: 1)->getStatus());
	}

	// ---- access-links-managed-per-subject (REQ-ABL-005). -------------------

	public function testAPublisherListsEveryLinkOnTheNamedSubject(): void {
		$this->signIn(uid: 'manager');
		$this->params = ['subjectType' => 'view', 'subjectId' => 'view-uuid'];
		$this->links->expects($this->never())->method('listForUser');
		$this->subjectLinks->expects($this->once())
			->method('listOn')
			->with('view', 'view-uuid', 'manager')
			->willReturn([['id' => 4, 'createdBy' => 'member']]);

		$response = $this->controller->index();

		$this->assertSame([['id' => 4, 'createdBy' => 'member']], $response->getData()['results']);
	}

	public function testACallerWhoMayNotPublishTheSubjectGets404ForItsListing(): void {
		$this->signIn(uid: 'outsider');
		$this->params = ['subjectType' => 'view', 'subjectId' => 'view-uuid'];
		$this->subjectLinks->method('listOn')->willReturn(null);

		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller->index()->getStatus());
	}

	public function testHalfASubjectListsTheCallersOwnLinks(): void {
		$this->signIn(uid: 'manager');
		$this->params = ['subjectType' => 'view'];
		$this->subjectLinks->expects($this->never())->method('listOn');
		$this->links->expects($this->once())->method('listForUser')->with('manager')->willReturn([]);

		$this->assertSame(['results' => []], $this->controller->index()->getData());
	}

	public function testAPublisherRevokesALinkSomebodyElseMintedOnTheNamedSubject(): void {
		$this->signIn(uid: 'manager');
		$this->params = ['subjectType' => 'view', 'subjectId' => 'view-uuid'];
		$this->links->method('revoke')->willReturn(false);
		$this->subjectLinks->expects($this->once())->method('revokeOn')->with(4, 'view', 'view-uuid')->willReturn(true);

		$this->assertSame(Http::STATUS_OK, $this->controller->revoke(id: 4)->getStatus());
	}

	public function testARevokeTheSubjectRefusesAnswers404(): void {
		$this->signIn(uid: 'outsider');
		$this->params = ['subjectType' => 'view', 'subjectId' => 'view-uuid'];
		$this->links->method('revoke')->willReturn(false);
		$this->subjectLinks->method('revokeOn')->willReturn(false);

		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller->revoke(id: 4)->getStatus());
	}

	public function testOwnLinkIsRevokedWithoutAskingAboutTheSubject(): void {
		$this->signIn();
		$this->params = ['subjectType' => 'view', 'subjectId' => 'view-uuid'];
		$this->links->method('revoke')->willReturn(true);
		$this->subjectLinks->expects($this->never())->method('revokeOn');

		$this->assertSame(Http::STATUS_OK, $this->controller->revoke(id: 1)->getStatus());
	}
	// ---- characterisation: exact upload/comment refusals and the throttle log. ----

	private function uploadable(): void {
		$this->links->method('resolve')->willReturn($this->link(capabilities: 'read,comment,upload'));
		$this->links->method('passwordAccepted')->willReturn(true);
		$this->reader->method('subjectObject')->willReturn($this->object());
	}

	public function testUploadRefusalsAnswerTheirExactBodies(): void {
		$this->uploadable();
		$this->acts->expects($this->never())->method('upload');
		$this->links->expects($this->never())->method('recordUse');

		$this->params = ['name' => 'a.txt', 'content' => ['not', 'text']];
		$response = $this->controller->upload(anchor: 'a');
		$this->assertSame([Http::STATUS_BAD_REQUEST, ['message' => 'An upload needs a name and content.']], [$response->getStatus(), $response->getData()]);

		$this->params = ['name' => '   ', 'content' => 'x'];
		$response = $this->controller->upload(anchor: 'a');
		$this->assertSame([Http::STATUS_BAD_REQUEST, ['message' => 'An upload needs a name and content.']], [$response->getStatus(), $response->getData()]);

		$this->params = ['name' => 'a.txt', 'content' => '%%%', 'encoding' => 'base64'];
		$response = $this->controller->upload(anchor: 'a');
		$this->assertSame([Http::STATUS_BAD_REQUEST, ['message' => 'The upload content is not valid base64.']], [$response->getStatus(), $response->getData()]);
	}

	public function testAFailedUploadIsLoggedAndRefusedWithoutRecordingUse(): void {
		$this->uploadable();
		$this->params = ['name' => ' a.txt ', 'content' => 'x'];
		$this->acts->method('upload')->willThrowException(new \RuntimeException('disk full'));
		$this->links->expects($this->never())->method('recordUse');
		$this->logger->expects($this->once())->method('warning')->with('[AccessLinkController] A link upload failed: disk full');

		$response = $this->controller->upload(anchor: 'a');

		$this->assertSame([Http::STATUS_BAD_REQUEST, ['message' => 'The file could not be stored.']], [$response->getStatus(), $response->getData()]);
	}

	public function testAnUploadTheMalwareScanRefusesAnswersWithItsStatusAndRecordsNoUse(): void {
		$this->uploadable();
		$this->params = ['name' => 'eicar.com', 'content' => 'x'];
		$this->acts->method('upload')->willThrowException(new \OCA\OpenRegister\Service\File\MalwareScanRefusal(status: 422, body: ['error' => 'malware-found', 'file' => 'eicar.com']));
		$this->links->expects($this->never())->method('recordUse');

		$response = $this->controller->upload(anchor: 'a');

		$this->assertSame([422, ['error' => 'malware-found', 'file' => 'eicar.com']], [$response->getStatus(), $response->getData()]);
	}

	public function testAStoredUploadAnswersTheStoredFileAndRecordsTheTrimmedName(): void {
		$this->uploadable();
		$this->params = ['name' => ' a.txt ', 'content' => 'x', 'encoding' => 'plain'];
		$this->acts->expects($this->once())->method('upload')
			->with($this->anything(), new LinkFile(fileName: 'a.txt', content: 'x'))
			->willReturn(['id' => 9]);
		$this->links->expects($this->once())->method('recordUse')->with(
			$this->anything(),
			$this->callback(static fn (AccessLinkUse $use): bool => $use->context === ['fileName' => 'a.txt'])
		);

		$response = $this->controller->upload(anchor: 'a');

		$this->assertSame([Http::STATUS_CREATED, ['id' => 9]], [$response->getStatus(), $response->getData()]);
	}

	public function testAnUploadForAGoneSubjectIsCountedAndAnswers404(): void {
		$this->links->method('resolve')->willReturn($this->link(capabilities: 'read,upload'));
		$this->links->method('passwordAccepted')->willReturn(true);
		$this->reader->method('subjectObject')->willReturn(null);
		$this->throttler->expects($this->once())->method('registerAttempt')
			->with(AccessLinkController::THROTTLE_ACTION, '198.51.100.7');
		$this->acts->expects($this->never())->method('upload');

		$response = $this->controller->upload(anchor: 'a');

		$this->assertSame([Http::STATUS_NOT_FOUND, ['message' => 'Not Found']], [$response->getStatus(), $response->getData()]);
	}

	public function testAFailingThrottlerIsLoggedAndTheRefusalStands(): void {
		$this->links->method('resolve')->willReturn(null);
		$this->throttler->method('registerAttempt')->willThrowException(new \RuntimeException('cache down'));
		$this->logger->expects($this->once())->method('warning')
			->with('AccessLinkController: registerAttempt failed: cache down');

		$response = $this->controller->open(anchor: 'a');

		$this->assertSame([Http::STATUS_NOT_FOUND, ['message' => 'Not Found']], [$response->getStatus(), $response->getData()]);
	}

	public function testAFailedCommentIsLoggedAndRefused(): void {
		$this->uploadable();
		$this->params = ['message' => 'hi'];
		$this->acts->method('comment')->willThrowException(new \RuntimeException('locked'));
		$this->links->expects($this->never())->method('recordUse');
		$this->logger->expects($this->once())->method('warning')->with('[AccessLinkController] A link comment failed: locked');

		$response = $this->controller->comment(anchor: 'a');

		$this->assertSame([Http::STATUS_BAD_REQUEST, ['message' => 'The comment could not be saved.']], [$response->getStatus(), $response->getData()]);
	}
}
