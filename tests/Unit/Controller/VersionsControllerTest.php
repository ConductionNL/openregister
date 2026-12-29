<?php

/**
 * Unit tests for VersionsController (records-draft-versions task 2.2).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-11-30-records-draft-versions
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use DateTime;
use InvalidArgumentException;
use OCA\OpenRegister\Controller\Support\VersionsControllerServices;
use OCA\OpenRegister\Controller\Support\VersionsObjectLookup;
use OCA\OpenRegister\Controller\VersionsController;
use OCA\OpenRegister\Db\DraftVersion;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Exception\DraftConflictException;
use OCA\OpenRegister\Exception\HookStoppedException;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Exception\CustomValidationException;
use OCA\OpenRegister\Exception\ValidationException;
use OCA\OpenRegister\Service\Object\DraftPromoter;
use OCA\OpenRegister\Service\Object\DraftAccess;
use OCA\OpenRegister\Service\Object\DraftService;
use OCA\OpenRegister\Kernel\Contracts\Value\NewDraft;
use OCA\OpenRegister\Service\Sharing\AccessLinkServiceInterface;
use OCA\OpenRegister\Service\Sharing\LinkMintRequest;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The routes sign in, read the object under RBAC and hand every draft
 * decision to DraftService; a hidden object or draft answers 404.
#[CoversClass(\OCA\OpenRegister\Controller\VersionsController::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\BulkBatchDefaults::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\BulkSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Db\DraftVersion::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindOptions::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\PreviewUrlTemplate::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sharing\AccessLinkTerms::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sharing\LinkMintRequest::class)]
#[UsesClass(\OCA\OpenRegister\Exception\DraftConflictException::class)]
#[UsesClass(\OCA\OpenRegister\Exception\HookStoppedException::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\DraftTarget::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\VersionsControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\VersionsObjectLookup::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\VersionsTarget::class)]
#[UsesClass(\OCA\OpenRegister\Exception\ValidationException::class)]
#[UsesClass(\OCA\OpenRegister\Exception\CustomValidationException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftAccess::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\NewDraft::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
 */
#[CoversClass(\OCA\OpenRegister\Controller\VersionsController::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\BulkBatchDefaults::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\BulkSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Db\DraftVersion::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindOptions::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\PreviewUrlTemplate::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sharing\AccessLinkTerms::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sharing\LinkMintRequest::class)]
#[UsesClass(\OCA\OpenRegister\Exception\DraftConflictException::class)]
#[UsesClass(\OCA\OpenRegister\Exception\HookStoppedException::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\DraftTarget::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\VersionsControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\VersionsObjectLookup::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\VersionsTarget::class)]
#[UsesClass(\OCA\OpenRegister\Exception\ValidationException::class)]
#[UsesClass(\OCA\OpenRegister\Exception\CustomValidationException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftAccess::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\NewDraft::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Exception\NotAuthorizedException::class)]
class VersionsControllerTest extends TestCase {

	private DraftService&MockObject $drafts;

	private DraftPromoter&MockObject $promoter;

	private AccessLinkServiceInterface&MockObject $links;

	private ObjectOperationsInterface&MockObject $objects;

	private Schema $schema;

	private ObjectEntity $object;

	/**
	 * A controller for a caller (or nobody), over an object the caller can read (or not).
	 *
	 * @param array<string, mixed> $params   Request parameters.
	 * @param string|null          $caller   The signed-in user.
	 * @param bool                 $readable Whether the object is readable.
	 *
	 * @return VersionsController
	 */
	private function controller(array $params = [], ?string $caller = 'medewerker-1', bool $readable = true): VersionsController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default));
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('find')->willReturn(new Register());
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$this->schema = new Schema();
		$schemas->method('find')->willReturn($this->schema);
		$this->object = new ObjectEntity();
		$this->object->setUuid('melding-1');
		$this->object->setObject(['titel' => 'Kapotte lamp', 'status' => 'open']);
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$this->objects = $objects;
		$objects->method('find')->willReturn($readable === true ? $this->object : null);
		$session = $this->createMock(IUserSession::class);
		$user = null;
		if ($caller !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($caller);
		}

		$session->method('getUser')->willReturn($user);
		$this->drafts = $this->createMock(DraftService::class);
		$this->promoter = $this->createMock(DraftPromoter::class);
		$this->links = $this->createMock(AccessLinkServiceInterface::class);

		return new VersionsController(
			$request,
			new VersionsObjectLookup(registers: $registers, schemas: $schemas, objects: $objects, userSession: $session),
			new VersionsControllerServices(drafts: $this->drafts, promoter: $this->promoter, links: $this->links)
		);
	}//end controller()

	/**
	 * A stored draft.
	 *
	 * @param string $key The key.
	 *
	 * @return DraftVersion
	 */
	private static function draft(string $key): DraftVersion {
		$draft = new DraftVersion();
		$draft->setDraftKey($key);
		$draft->setName('Update 1');
		$draft->setCreatedBy('medewerker-1');
		$draft->setBaseVersion('3');
		$draft->setCreated(new DateTime('2026-11-13T10:00:00+00:00'));
		$draft->setUpdated(new DateTime('2026-11-13T11:00:00+00:00'));
		$draft->setDelta(['status' => 'in_behandeling', 'title' => 'Nieuw']);
		return $draft;
	}//end draft()

	/**
	 * Nobody signed in is 401; an object the caller cannot read is 404, before any draft is touched.
	 *
	 * @return void
	 */
	public function testSignInAndReadAccessComeFirst(): void {
		$anonymous = $this->controller(caller: null);
		$this->drafts->expects($this->never())->method('visibleDrafts');
		$this->assertSame(401, $anonymous->index('r', 's', 'melding-1')->getStatus());

		$unreadable = $this->controller(readable: false);
		$this->drafts->expects($this->never())->method('find');
		$this->drafts->expects($this->never())->method('create');
		$this->assertSame(404, $unreadable->index('r', 's', 'melding-1')->getStatus());
		$this->assertSame(404, $unreadable->create('r', 's', 'melding-1')->getStatus());
		$this->assertSame(404, $unreadable->show('r', 's', 'melding-1', 'update-1')->getStatus());
	}//end testSignInAndReadAccessComeFirst()

	/**
	 * The list holds the drafts DraftService says the caller may see, with the names of the fields they change but not their values.
	 *
	 * @return void
	 */
	public function testIndexListsTheVisibleDrafts(): void {
		$controller = $this->controller();
		$this->drafts->expects($this->once())->method('visibleDrafts')
			->with($this->accessBy('medewerker-1'))
			->willReturn([self::draft('update-1')]);

		$response = $controller->index('r', 's', 'melding-1');

		$this->assertSame(
			['results' => [['key' => 'update-1', 'name' => 'Update 1', 'createdBy' => 'medewerker-1', 'baseVersion' => '3', 'created' => '2026-11-13T10:00:00+00:00', 'updated' => '2026-11-13T11:00:00+00:00', 'changedFields' => ['status', 'title']]]],
			$response->getData()
		);
	}//end testIndexListsTheVisibleDrafts()

	/**
	 * Creating needs the right to change the object: 403 without it.
	 *
	 * @return void
	 */
	public function testCreateWithoutWriteRightIsForbidden(): void {
		$controller = $this->controller(['key' => 'update-1']);
		$this->drafts->method('mayCreate')->willReturn(false);
		$this->drafts->expects($this->never())->method('create');

		$response = $controller->create('r', 's', 'melding-1');

		$this->assertSame(403, $response->getStatus());
	}//end testCreateWithoutWriteRightIsForbidden()

	/**
	 * A refused key (such as `main`) is 422 with DraftService's message; a good one is 201.
	 *
	 * @return void
	 */
	public function testCreateAnswers422ForARefusedKeyAnd201Otherwise(): void {
		$controller = $this->controller(['key' => 'main', 'name' => '', 'object' => ['status' => 'gesloten']]);
		$this->drafts->method('mayCreate')->willReturn(true);
		$this->drafts->expects($this->exactly(2))->method('create')
			->with($this->object, new NewDraft('main', '', ['status' => 'gesloten'], 'medewerker-1'))
			->willReturnOnConsecutiveCalls(
				$this->throwException(new InvalidArgumentException('The key "main" is reserved for the published version.')),
				self::draft('main')
			);

		$refused = $controller->create('r', 's', 'melding-1');
		$this->assertSame([422, ['error' => 'The key "main" is reserved for the published version.']], [$refused->getStatus(), $refused->getData()]);

		$this->assertSame(201, $controller->create('r', 's', 'melding-1')->getStatus());
	}//end testCreateAnswers422ForARefusedKeyAnd201Otherwise()

	/**
	 * A draft the caller may not see is 404 on read, update and discard.
	 *
	 * @return void
	 */
	public function testAHiddenDraftIs404(): void {
		$controller = $this->controller();
		$this->drafts->method('find')->willReturn(null);
		$this->drafts->expects($this->never())->method('update');
		$this->drafts->expects($this->never())->method('discard');

		$this->assertSame(404, $controller->show('r', 's', 'melding-1', 'update-1')->getStatus());
		$this->assertSame(404, $controller->update('r', 's', 'melding-1', 'update-1')->getStatus());
		$this->assertSame(404, $controller->destroy('r', 's', 'melding-1', 'update-1')->getStatus());
	}//end testAHiddenDraftIs404()

	/**
	 * Reading a draft answers the merged object marked with the key; update and discard go through DraftService.
	 *
	 * @return void
	 */
	public function testReadUpdateAndDiscardAVisibleDraft(): void {
		$controller = $this->controller(['object' => ['status' => 'gesloten']]);
		$draft = self::draft('update-1');
		$this->drafts->method('find')->with($this->accessBy('medewerker-1'), 'update-1')->willReturn($draft);
		$this->drafts->method('merged')->with($this->object, $draft)->willReturn(['titel' => 'Kapotte lamp', 'status' => 'gesloten']);
		$this->drafts->expects($this->once())->method('update')
			->with($draft, $this->accessBy('medewerker-1'), ['status' => 'gesloten'])
			->willReturn($draft);
		$this->drafts->expects($this->once())->method('discard')->with($draft, $this->accessBy('medewerker-1'));

		$this->assertSame(
			['titel' => 'Kapotte lamp', 'status' => 'gesloten', '@self' => ['id' => 'melding-1', '_version' => 'update-1']],
			$controller->show('r', 's', 'melding-1', 'update-1')->getData()
		);
		$this->assertSame('update-1', $controller->update('r', 's', 'melding-1', 'update-1')->getData()['key']);
		$this->assertSame(204, $controller->destroy('r', 's', 'melding-1', 'update-1')->getStatus());
	}//end testReadUpdateAndDiscardAVisibleDraft()

	/**
	 * Promoting answers the saved object, and passes `force` through as a boolean.
	 *
	 * @return void
	 */
	public function testPromoteAnswersTheSavedObject(): void {
		$controller = $this->controller(['force' => 'true']);
		$draft = self::draft('update-1');
		$this->drafts->method('find')->willReturn($draft);
		$saved = new ObjectEntity();
		$saved->setUuid('melding-1');
		$saved->setObject(['titel' => 'Kapotte lamp', 'status' => 'gesloten']);
		$this->promoter->expects($this->once())->method('promote')
			->with(
				$draft,
				$this->callback(
					fn (DraftAccess $access): bool => $access->object === $this->object
						&& $access->schema instanceof Schema
						&& $access->caller === 'medewerker-1'
				),
				true
			)
			->willReturn($saved);

		$response = $controller->promote('r', 's', 'melding-1', 'update-1');

		$this->assertSame(200, $response->getStatus());
		$this->assertSame('gesloten', $response->getData()['status']);
	}//end testPromoteAnswersTheSavedObject()

	/**
	 * A conflict is 409 with the fields; a refusal is 403; a hook refusal is 422; a hidden draft is 404 before promotion.
	 *
	 * @return void
	 */
	public function testPromoteRefusalsKeepTheirStatus(): void {
		$controller = $this->controller();
		$this->drafts->method('find')->willReturnOnConsecutiveCalls(self::draft('a'), self::draft('a'), self::draft('a'), null);
		$conflicts = [['field' => 'status', 'draft' => 'gesloten', 'live' => 'in_behandeling']];
		$this->promoter->expects($this->exactly(3))->method('promote')->willReturnOnConsecutiveCalls(
			$this->throwException(new DraftConflictException(conflicts: $conflicts)),
			$this->throwException(new NotAuthorizedException(message: 'Nee.')),
			$this->throwException(new HookStoppedException(message: 'Gestopt.', errors: ['code' => 'other']))
		);

		$conflict = $controller->promote('r', 's', 'melding-1', 'a');
		$this->assertSame(409, $conflict->getStatus());
		$this->assertSame($conflicts, $conflict->getData()['conflicts']);
		$this->assertSame(403, $controller->promote('r', 's', 'melding-1', 'a')->getStatus());
		$this->assertSame(422, $controller->promote('r', 's', 'melding-1', 'a')->getStatus());
		$this->assertSame(404, $controller->promote('r', 's', 'melding-1', 'a')->getStatus());
	}//end testPromoteRefusalsKeepTheirStatus()

	/**
	 * A promotion a change gate holds for approval is a 202 naming the pending change, not a refusal.
	 *
	 * @return void
	 */
	public function testAPromotionHeldForApprovalIsAccepted(): void {
		$controller = $this->controller();
		$this->drafts->method('find')->willReturn(self::draft('a'));
		$this->promoter->method('promote')->willThrowException(
			new HookStoppedException(
				message: 'Wacht op goedkeuring.',
				errors: ['code' => \OCA\OpenRegister\Kernel\Contracts\Core\HeldChangeCodes::PENDING, 'pendingChange' => 'pc-7']
			)
		);

		$response = $controller->promote('r', 's', 'melding-1', 'a');

		$this->assertSame(202, $response->getStatus());
		$this->assertSame(['message' => 'Wacht op goedkeuring.', 'pendingChange' => 'pc-7'], $response->getData());
	}//end testAPromotionHeldForApprovalIsAccepted()

	/**
	 * A preview link is read-only over this draft, expires in 24 hours by default, and fills the schema's template.
	 *
	 * @return void
	 */
	public function testPreviewMintsAReadOnlyExpiringLinkAndFillsTheTemplate(): void {
		$controller = $this->controller();
		$this->schema->setConfiguration(['previewUrl' => 'https://www.voorbeeld.nl/preview/{uuid}?versie={version}&token={token}']);
		$draft = self::draft('herziening');
		$draft->setUuid('draft-uuid');
		$this->drafts->method('find')->willReturn($draft);
		$minted = null;
		$this->links->expects($this->once())->method('mint')->willReturnCallback(
			function (LinkMintRequest $request) use (&$minted): array {
				$minted = $request;
				return ['anchor' => 'Tok3n', 'subjectType' => $request->subjectType];
			}
		);

		$response = $controller->preview('r', 's', 'melding-1', 'herziening');

		$this->assertSame(201, $response->getStatus());
		$this->assertSame('https://www.voorbeeld.nl/preview/melding-1?versie=herziening&token=Tok3n', $response->getData()['previewUrl']);
		$this->assertSame('medewerker-1', $minted->minter);
		$this->assertSame('object-draft', $minted->subjectType);
		$this->assertSame('draft-uuid', $minted->subjectId);
		$this->assertSame(['read'], $minted->terms->capabilities);
		$hours = ((new DateTime($minted->terms->expiresAt))->getTimestamp() - time()) / 3600;
		$this->assertEqualsWithDelta(24, $hours, 0.1);
	}//end testPreviewMintsAReadOnlyExpiringLinkAndFillsTheTemplate()

	/**
	 * Without a template the preview URL is null; a refused expiry is 400; a hidden draft is 404 before any link.
	 *
	 * @return void
	 */
	public function testPreviewWithoutTemplateRefusalAndHiddenDraft(): void {
		$controller = $this->controller(['expiresAt' => '2020-01-01']);
		$this->drafts->method('find')->willReturnOnConsecutiveCalls(self::draft('a'), self::draft('a'), null);
		$this->links->expects($this->exactly(2))->method('mint')->willReturnOnConsecutiveCalls(
			['anchor' => 'x'],
			$this->throwException(new InvalidArgumentException('An access link must expire in the future.'))
		);

		$this->assertNull($controller->preview('r', 's', 'melding-1', 'a')->getData()['previewUrl']);
		$refused = $controller->preview('r', 's', 'melding-1', 'a');
		$this->assertSame(400, $refused->getStatus());
		$this->assertSame(['error' => 'An access link must expire in the future.'], $refused->getData());
		$this->assertSame(404, $controller->preview('r', 's', 'melding-1', 'a')->getStatus());
	}//end testPreviewWithoutTemplateRefusalAndHiddenDraft()

	/**
	 * A validation refusal of the promoted object is answered the way object saves answer one.
	 *
	 * @return void
	 */
	public function testAPromotionTheSaveRefusesAnswersLikeAnObjectSave(): void {
		$controller = $this->controller();
		$this->drafts->method('find')->willReturn(self::draft('a'));
		$refusal = new ValidationException('Ongeldig.');
		$this->promoter->method('promote')->willThrowException($refusal);
		$this->objects->expects($this->once())->method('handleValidationException')->with($refusal)
			->willReturn(new JSONResponse(['message' => 'Ongeldig.'], 400));

		$response = $controller->promote('r', 's', 'melding-1', 'a');

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['message' => 'Ongeldig.'], $response->getData());
	}//end testAPromotionTheSaveRefusesAnswersLikeAnObjectSave()

	/**
	 * An explicit expiry is passed through as given, and the link is labelled with the draft key.
	 *
	 * @return void
	 */
	public function testPreviewPassesTheGivenExpiryAndLabelsTheLink(): void {
		$controller = $this->controller(['expiresAt' => ' 2030-01-01T00:00:00+00:00 ']);
		$this->drafts->method('find')->willReturn(self::draft('herziening'));
		$minted = null;
		$this->links->method('mint')->willReturnCallback(
			function (LinkMintRequest $request) use (&$minted): array {
				$minted = $request;
				return [];
			}
		);

		$response = $controller->preview('r', 's', 'melding-1', 'herziening');

		$this->assertSame(['previewUrl' => null], $response->getData());
		$this->assertSame('2030-01-01T00:00:00+00:00', $minted->terms->expiresAt);
		$this->assertSame('Preview herziening', $minted->terms->label);
	}//end testPreviewPassesTheGivenExpiryAndLabelsTheLink()

	/**
	 * A promotion the save refuses on validation answers whatever the object
	 * layer makes of that refusal, for both validation exception kinds.
	 *
	 * @return void
	 */
	public function testAPromotionRefusedOnValidationAnswersTheValidationResponse(): void {
		$controller = $this->controller();
		$this->drafts->method('find')->willReturn(self::draft('a'));
		$schemaRefusal = new ValidationException(message: 'titel is verplicht');
		$customRefusal = new CustomValidationException(message: 'status ongeldig', errors: ['status' => 'ongeldig']);
		$this->promoter->method('promote')->willReturnOnConsecutiveCalls(
			$this->throwException($schemaRefusal),
			$this->throwException($customRefusal)
		);
		$this->objects->expects($this->exactly(2))->method('handleValidationException')
			->willReturnCallback(
				static fn (ValidationException|CustomValidationException $refusal): JSONResponse => new JSONResponse(['message' => $refusal->getMessage()], 400)
			);

		$first = $controller->promote('r', 's', 'melding-1', 'a');
		$this->assertSame(400, $first->getStatus());
		$this->assertSame(['message' => 'titel is verplicht'], $first->getData());
		$second = $controller->promote('r', 's', 'melding-1', 'a');
		$this->assertSame(['message' => 'status ongeldig'], $second->getData());
	}//end testAPromotionRefusedOnValidationAnswersTheValidationResponse()

	/**
	 * Matches the DraftAccess the controller hands the drafts: the found object, a schema, and the caller.
	 *
	 * @param string $caller The calling user.
	 */
	private function accessBy(string $caller): \PHPUnit\Framework\Constraint\Callback {
		return $this->callback(
			fn (DraftAccess $access): bool => $access->object === $this->object && $access->schema instanceof Schema && $access->caller === $caller
		);
	}
}//end class
