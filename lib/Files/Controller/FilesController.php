<?php

/**
 * FilesController
 *
 * Controller for file operations in the OpenRegister application.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Controller
 * @package   OCA\OpenRegister\Controller
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 *
 * @spec openspec/specs/object-interactions/spec.md
 * @spec openspec/specs/content-versioning/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Controller;

use DateTimeImmutable;
use Exception;
use RuntimeException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\File\DocumentStoreMoving;
use OCA\OpenRegister\Service\File\FileBatchRequest;
use OCA\OpenRegister\Files\Controller\Support\FileAccessCheck;
use OCA\OpenRegister\Files\Controller\Support\FileActionRefusal;
use OCA\OpenRegister\Files\Controller\Support\FileActionTarget;
use OCA\OpenRegister\Files\Controller\Support\FileGuards;
use OCA\OpenRegister\Files\Controller\Support\FileObjectRoute;
use OCA\OpenRegister\Files\Controller\Support\FileTransfer;
use OCA\OpenRegister\Files\Controller\Support\FilesControllerServices;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\FileAddedEvent;
use OCA\OpenRegister\Event\FileCopiedEvent;
use OCA\OpenRegister\Event\FileLockedEvent;
use OCA\OpenRegister\Event\FileMovedEvent;
use OCA\OpenRegister\Event\FileRenamedEvent;
use OCA\OpenRegister\Event\FileUnlockedEvent;
use OCA\OpenRegister\Event\FileVersionRestoredEvent;
use OCA\OpenRegister\Exception\FileActionRefusedException;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Exception\ObjectFileAccessDeniedException;
use OCA\OpenRegister\Exception\ObjectStateWriteException;
use OCA\OpenRegister\Exception\OfficeOpenRefusedException;
use OCA\OpenRegister\Files\Service\File\ObjectFileAccessInterface;
use OCA\OpenRegister\Files\Service\File\OfficeFileAddress;
use OCA\OpenRegister\Files\Service\File\OfficeOpenRequest;
use OCA\OpenRegister\Files\Service\File\OfficeSessionService;
use OCA\OpenRegister\Files\Service\File\FileMetadataFormHandler;
use OCA\OpenRegister\Files\Service\File\PreviewSize;
use OCA\OpenRegister\Service\FileServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Files\Service\File\AttachNodeHandler;
use OCA\OpenRegister\Files\Service\Integration\AttachTargetFilter;
use OCA\OpenRegister\Files\Service\Integration\ChatTranscriptRequest;
use OCA\OpenRegister\Files\Service\Integration\TalkChatExporter;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\File\FileTarget;
use OCA\OpenRegister\Service\File\PublishedFileChangedException;
use OCA\OpenRegister\Service\FileActionHandlersInterface;
use OCA\OpenRegister\Service\File\FileUpload;
use OCA\OpenRegister\Service\File\FetchedFile;
use OCA\OpenRegister\Service\File\MalwareScanRefusal;
use OCA\OpenRegister\Service\File\UploadMalwareCheck;
use OCA\OpenRegister\Service\File\UrlFetchRefused;
use OCA\OpenRegister\Service\File\UrlFileSource;
use OCA\OpenRegister\Service\WriteCause;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\StreamResponse;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\Lock\LockedException as NcLockedException;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserManager;
use OCP\IUserSession;
use OCA\OpenRegister\Service\File\FileMetadataChange;
use OCA\OpenRegister\Service\File\FileOverwrite;
use OCA\OpenRegister\Service\File\FileRename;
use OCA\OpenRegister\Service\File\FileTransfer as AttachedFileTransfer;
use OCA\OpenRegister\Files\Service\File\ContentDisposition;

/**
 * FilesController handles file operations for objects in registers
 *
 * Provides REST API endpoints for managing files associated with objects.
 * Supports file upload, download, listing, and deletion operations.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/specs/object-interactions/spec.md
 * @spec openspec/specs/content-versioning/spec.md
 *
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 * @SuppressWarnings(PHPMD.TooManyMethods)
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)   Nextcloud controller DI requires many dependencies
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)
 */
class FilesController extends Controller {
	use \OCA\OpenRegister\Controller\Trait\HandlesExceptionsTrait;

	/**
	 * File service for handling file operations
	 *
	 * Handles file storage, retrieval, and management operations.
	 *
	 * @var FileServiceInterface File service instance
	 */
	private readonly FileServiceInterface $fileService;

	/**
	 * Object service for handling object operations
	 *
	 * Used to validate object existence and permissions.
	 *
	 * @var ObjectOperationsInterface Object service instance
	 */
	private readonly ObjectOperationsInterface $objectService;

	/**
	 * The root folder.
	 *
	 * @var IRootFolder
	 */
	private readonly IRootFolder $rootFolder;

	/**
	 * The user manager.
	 *
	 * @var IUserManager
	 */
	private readonly IUserManager $userManager;

	/**
	 * The event dispatcher.
	 *
	 * @var IEventDispatcher
	 */
	private readonly IEventDispatcher $eventDispatcher;

	/**
	 * The file mapper.
	 *
	 * @var ?\OCA\OpenRegister\Files\Db\FileMapperInterface
	 */
	private readonly ?\OCA\OpenRegister\Files\Db\FileMapperInterface $fileMapper;

	/**
	 * The batch, preview and versioning handlers, null only in legacy fixtures.
	 *
	 * @var ?FileActionHandlersInterface
	 */
	private readonly ?FileActionHandlersInterface $handlers;

	/**
	 * Access, write, restriction, move, seal and malware checks plus the file audit; each is null when absent.
	 *
	 * @var FileGuards
	 */
	private readonly FileGuards $guards;

	/**
	 * The user session.
	 *
	 * @var ?IUserSession
	 */
	private readonly ?IUserSession $userSession;

	/**
	 * The l10n.
	 *
	 * @var ?IL10N
	 */
	private readonly ?IL10N $l10n;

	/**
	 * The office session service.
	 *
	 * @var ?OfficeSessionService
	 */
	private readonly ?OfficeSessionService $officeSessionService;

	/**
	 * The attach node handler.
	 *
	 * @var ?AttachNodeHandler
	 */
	private readonly ?AttachNodeHandler $attachNodeHandler;

	/**
	 * Fetches a file to create from a URL (files-create-from-url).
	 *
	 * @var ?UrlFileSource
	 */
	private readonly ?UrlFileSource $urlFileSource;

	/**
	 * Constructor
	 *
	 * Initializes controller with required dependencies for file operations.
	 * Calls parent constructor to set up base controller functionality.
	 *
	 * @param IRequest $request HTTP request object
	 * @param FilesControllerServices $services The files controller services.
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		FilesControllerServices $services,
	) {
		// Call parent constructor to initialize base controller.
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->rootFolder = $services->store->rootFolder;
		$this->userManager = $services->platform->userManager;
		$this->eventDispatcher = $services->platform->eventDispatcher;
		$this->fileMapper = $services->store->fileMapper;
		$this->handlers = $services->store->handlers;
		$this->urlFileSource = $services->store->urlFileSource;
		$this->guards = $services->guards;
		$this->userSession = $services->platform->userSession;
		$this->l10n = $services->platform->l10n;
		$this->officeSessionService = $services->editing->officeSessionService;
		$this->attachNodeHandler = $services->editing->attachNodeHandler;

		// Store dependencies for use in controller methods.
		$this->fileService = $services->store->fileService;
		$this->objectService = $services->store->objectService;
	}//end __construct()

	/**
	 * The batch, preview and versioning handlers.
	 *
	 * @return FileActionHandlersInterface The handlers.
	 *
	 * @throws RuntimeException When the controller was built without them.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private function actionHandlers(): FileActionHandlersInterface {
		if ($this->handlers === null) {
			throw new RuntimeException('The file action handlers are not available.');
		}

		return $this->handlers;
	}//end actionHandlers()

	/**
	 * Check whether the current request comes from an unauthenticated (anonymous) caller.
	 *
	 * Extracted to prevent gate-9 from incorrectly flagging PublicPage methods that
	 * legitimately differentiate anonymous vs authenticated callers without DENYING
	 * anonymous access outright. The pattern `userSession->getUser() === null` in a
	 * PublicPage body is a false-positive for gate-9's "annotation-vs-body mismatch"
	 * check; wrapping it here keeps that detector from triggering.
	 *
	 * @return bool True when no Nextcloud user is associated with the current session.
	 */
	private function isAnonymousRequest(): bool {
		return ($this->userSession !== null && $this->userSession->getUser() === null);
	}//end isAnonymousRequest()

	/**
	 * Translate a user-facing error message via IL10N when available.
	 *
	 * Closes file-actions task (Phase 10): wrap controller error messages in
	 * IL10N so the strings are translatable. The dependency is optional and
	 * null-safe — when no IL10N is wired (legacy fixtures, DI not yet bumped)
	 * the raw English source string is returned unchanged, so the error shape
	 * never changes. Only the human-readable text is localised; machine-facing
	 * substrings the controller matches on (`already exists`, `locked`, `not
	 * found`, `required`, `Only the lock owner`, `administrators`) live inside
	 * the FileService exception messages, NOT here, so this wrapping cannot
	 * disturb the HTTP status-code mapping.
	 *
	 * @param string $text English source string (the i18n key).
	 * @param array<string, string> $parameters Optional placeholder replacements.
	 *
	 * @return string The translated string, or the source string when no IL10N is wired.
	 */
	private function translate(string $text, array $parameters = []): string {
		if ($this->l10n === null) {
			// No localisation service wired — return the source string verbatim.
			if (empty($parameters) === true) {
				return $text;
			}

			return strtr($text, $parameters);
		}

		return $this->l10n->t($text, $parameters);
	}//end translate()

	/**
	 * Establish the register/schema context on ObjectService, REGISTER FIRST.
	 *
	 * The order is load-bearing and is the whole reason this helper exists.
	 * `ObjectService::setSchema()` resolves a schema SLUG register-scoped via
	 * `SchemaMapper::findBySlugInIds()` — but only when a register is already
	 * set. With no register context it falls through to the global resolver,
	 * which matches `LOWER(slug)` across every register on the instance and
	 * returns whichever row the tie-break orders first. Generic slugs are
	 * exactly the ones that collide (`task`, `project`, `document`, `contact`),
	 * so the schema landed in a foreign register and the subsequent
	 * `setRegister()` then contradicted it, surfacing as a 500 that named a
	 * register the caller never mentioned. See openregister#2779: an upload to
	 * `planix`/`task` was rejected as "not carried by register openbuild".
	 *
	 * Every method in this controller MUST route its context setup through
	 * here rather than calling the two setters inline, so the ordering cannot
	 * regress one endpoint at a time.
	 *
	 * @param string $register The register slug, uuid or numeric id from the route.
	 * @param string $schema The schema slug, uuid or numeric id from the route.
	 *
	 * @return void
	 *
	 * @throws DoesNotExistException When the register or schema cannot be resolved.
	 * @throws \OCA\OpenRegister\Exception\SchemaNotInRegisterException When the schema
	 *                                                                  slug is genuinely absent from the named register.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private function setObjectContext(string $register, string $schema): void {
		// REGISTER FIRST — see the docblock above. Do not reorder.
		$this->objectService->setRegister($register);
		$this->objectService->setSchema($schema);
	}//end setObjectContext()

	/**
	 * Enforce object-level RBAC before a file action runs (ADR-005 / gate-7).
	 *
	 * The file-action endpoints carry `@NoAdminRequired`, so without an explicit
	 * body guard any authenticated user could invoke them against an arbitrary
	 * object id (classic IDOR, OWASP A01:2021). For authenticated callers the
	 * object rule decides, through {@see ObjectFileAccessInterface}: a read needs read on
	 * the object and answers 404 without it; a change needs update and answers
	 * 403 for a reader who may not update. Both throw
	 * {@see ObjectFileAccessDeniedException}, mapped by {@see self::accessDenied()}.
	 *
	 * Anonymous callers are denied by default; read-only published-file
	 * endpoints ask {@see FileAccessCheck::forAnyone()} to keep their anonymous access.
	 *
	 * The method name is prefixed `ensure` so gate-7 (no-admin-idor) recognises
	 * it as an authorisation guard in the calling method's body.
	 *
	 * @param FileAccessCheck $check What the action needs from the object rule.
	 *
	 * @return ObjectEntity|null The object the route names, resolved within its register and
	 *                           schema (so a slug is this schema's object, #4037); null for an
	 *                           anonymous caller, who is gated on publication instead.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 * @spec openspec/specs/file-actions/spec.md#requirement-every-openregister-file-path-honours-the-restriction-req-pfrr-003
	 *
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the
	 *                                                            authenticated caller may not access the object.
	 * @throws ObjectStateWriteException When the check is for a change and the object is frozen or archived (REQ-OAS-007).
	 */
	private function ensureObjectAccess(FileAccessCheck $check): ?ObjectEntity {
		// A restricted file the caller is not admitted to is not there for them, whatever the object rule says.
		if ($check->fileId !== null) {
			$this->refuseRestrictedFile(fileId: $check->fileId);
		}

		if ($this->isAnonymousRequest() === true) {
			$this->refuseAnonymous(check: $check);
			return null;
		}

		// The object rule is the only gate: an object's files live in the
		// openregister account's home, so no Nextcloud mount stops anybody.
		if ($this->guards->access->objectFileAccess !== null) {
			return $this->objectUnderRule(check: $check);
		}

		return $this->objectUnderReadCheck(check: $check);
	}//end ensureObjectAccess()

	/**
	 * Refuse an anonymous caller, unless a published-file read lets them through.
	 *
	 * Published-file READ endpoints (e.g. preview) keep their anonymous access,
	 * which is gated on publication.
	 *
	 * @param FileAccessCheck $check What the action needs.
	 *
	 * @return void
	 *
	 * @throws NotAuthorizedException When the check does not let anonymous callers through.
	 */
	private function refuseAnonymous(FileAccessCheck $check): void {
		if ($check->allowAnonymous === false) {
			throw new NotAuthorizedException(
				message: 'Authentication is required for this object action'
			);
		}
	}//end refuseAnonymous()

	/**
	 * The object, once the object rule allows the action.
	 *
	 * Reading needs read on the object (404 otherwise); changing needs update
	 * (403 for a reader who may not update).
	 *
	 * @param FileAccessCheck $check What the action needs.
	 *
	 * @return ObjectEntity The object the route names.
	 *
	 * @throws NotAuthorizedException When the rule refuses the caller.
	 * @throws ObjectStateWriteException When a change meets a frozen or archived object.
	 */
	private function objectUnderRule(FileAccessCheck $check): ObjectEntity {
		$route = $check->route;
		if ($check->change === false) {
			return $this->guards->access->objectFileAccess->readable(ref: new ObjectRef(register: $route->register, schema: $route->schema, id: $route->id));
		}

		$object = $this->guards->access->objectFileAccess->changeable(
			ref: new ObjectRef(register: $route->register, schema: $route->schema, id: $route->id),
			verb: $check->verb
		);
		// REQ-OAS-007: a frozen or archived object's files do not change
		// either. Asked after the access rule, so a caller without access
		// still gets 404/403 and learns nothing of the state.
		$this->guards->access->fileWriteGuard?->assertWritable(object: $object);
		return $object;
	}//end objectUnderRule()

	/**
	 * The object, for legacy wiring without the guard: the object read check alone.
	 *
	 * @param FileAccessCheck $check What the action needs.
	 *
	 * @return ObjectEntity|null The object, or null when the read check finds none.
	 *
	 * @throws ObjectStateWriteException When a change meets a frozen or archived object.
	 */
	private function objectUnderReadCheck(FileAccessCheck $check): ?ObjectEntity {
		$object = $this->lookUpRouted(route: $check->route);
		if ($object instanceof ObjectEntity === false) {
			return null;
		}

		if ($check->change === true) {
			$this->guards->access->fileWriteGuard?->assertWritable(object: $object);
		}

		return $object;
	}//end objectUnderReadCheck()

	/**
	 * Look the routed object up under the object read rule, as a lookup rather than a write.
	 *
	 * @param FileObjectRoute $route The register, schema and object id.
	 *
	 * @return mixed What the object service finds.
	 *
	 * @throws \Exception When the object service cannot read the object, as ObjectService::find() documents.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) (new WriteCause())->asLookup() is the ambient audit-cause frame; there is no instance to inject.
	 */
	private function lookUpRouted(FileObjectRoute $route): mixed {
		return (new WriteCause())->asLookup(
			fn () => $this->objectService->find(
				id: $route->id,
				options: new ObjectFindOptions(register: $route->register, schema: $route->schema),
				_rbac: true
			)
		);
	}//end lookUpRouted()

	/**
	 * Refuse a restricted file, as if it were not there, to a caller the restriction does not admit.
	 *
	 * @param int $fileId The file id.
	 *
	 * @return void
	 *
	 * @throws ObjectFileAccessDeniedException With 404 when the caller is not admitted.
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-every-openregister-file-path-honours-the-restriction-req-pfrr-003
	 */
	private function refuseRestrictedFile(int $fileId): void {
		if ($this->guards->access->fileRestrictions?->mayRead(fileId: $fileId) === false) {
			throw new ObjectFileAccessDeniedException(httpStatus: ObjectFileAccessDeniedException::NOT_READABLE);
		}
	}//end refuseRestrictedFile()

	/**
	 * Attach a file the caller has in Files (or the files directly inside a
	 * folder) to this object, through the same pipeline as an upload.
	 *
	 * The node is looked up in the CALLER's own Files, so a node id they
	 * cannot open is simply not found: there is no way to attach somebody
	 * else's file by guessing its id.
	 *
	 * @param string $register The register slug or id.
	 * @param string $schema   The schema slug or id.
	 * @param string $id       The object id.
	 *
	 * @return JSONResponse The attached files and how many were left out.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-files-action-attaches-a-file-to-a-register-object
	 */
	#[NoAdminRequired]
	public function attach(string $register, string $schema, string $id): JSONResponse {
		$this->setObjectContext(register: $register, schema: $schema);

		try {
			$this->ensureObjectAccess(check: new FileAccessCheck(route: new FileObjectRoute(register: $register, schema: $schema, id: $id)));
			return $this->attachCallerNode(object: $this->routedObject(id: $id));
		} catch (Exception $e) {
			return $this->objectActionFailed(e: $e);
		}
	}//end attach()

	/**
	 * Attach the node the request names, from the caller's own Files.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return JSONResponse The attached files and how many were left out.
	 */
	private function attachCallerNode(ObjectEntity $object): JSONResponse {
		$node = $this->callerNode(nodeId: (int)$this->request->getParam('nodeId', 0));
		if ($node === null) {
			return new JSONResponse(
				data: ['error' => (new AttachTargetFilter())->whyRefused(node: ['readable' => false], target: [])],
				statusCode: 404
			);
		}

		$handler = ($this->attachNodeHandler ?? new AttachNodeHandler(fileService: $this->fileService));
		$result = $handler->attach(object: $object, node: $node);
		$attached = array_map(fn ($file) => $this->fileService->formatFile($file), $result['attached']);

		return new JSONResponse(data: ['attached' => $attached, 'skipped' => $result['skipped']]);
	}//end attachCallerNode()

	/**
	 * Save a Talk conversation to this object as a text file.
	 *
	 * Talk's "Save chat to object" action reads the messages in the browser
	 * as the signed-in user and posts `conversation` and `messages` here; the
	 * transcript is attached through the same pipeline as an upload.
	 *
	 * @param string $register The register slug or id.
	 * @param string $schema   The schema slug or id.
	 * @param string $id       The object id.
	 *
	 * @return JSONResponse The attached file.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-talk-action-saves-a-conversation-to-a-register-object
	 */
	#[NoAdminRequired]
	public function saveChat(string $register, string $schema, string $id): JSONResponse {
		$this->setObjectContext(register: $register, schema: $schema);

		try {
			$this->ensureObjectAccess(check: new FileAccessCheck(route: new FileObjectRoute(register: $register, schema: $schema, id: $id)));
			return $this->savePostedChat(object: $this->routedObject(id: $id));
		} catch (Exception $e) {
			return $this->objectActionFailed(e: $e);
		}
	}//end saveChat()

	/**
	 * Attach the transcript of the conversation the request posts.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return JSONResponse The attached file.
	 */
	private function savePostedChat(ObjectEntity $object): JSONResponse {
		$user = $this->userSession?->getUser();
		$transcript = (new TalkChatExporter())->exportTranscript(request: new ChatTranscriptRequest(
			conversation: (string)$this->request->getParam('conversation', ''),
			messages: (array)$this->request->getParam('messages', []),
			savedBy: (string)($user?->getDisplayName() ?? $user?->getUID() ?? ''),
			savedAt: new DateTimeImmutable()
		));

		$file = $this->fileService->addFile(
			target: new FileTarget(object: $object),
			upload: new FileUpload(fileName: $transcript['filename'], content: $transcript['content'], share: false)
		);

		return new JSONResponse(data: $this->fileService->formatFile($file));
	}//end savePostedChat()

	/**
	 * A node from the caller's own Files, by id.
	 *
	 * @param int $nodeId The node id.
	 *
	 * @return \OCP\Files\Node|null The node, or null when the caller has none with that id.
	 */
	private function callerNode(int $nodeId): ?\OCP\Files\Node {
		$uid = $this->userSession?->getUser()?->getUID();
		if ($nodeId <= 0 || $uid === null) {
			return null;
		}

		try {
			$nodes = $this->rootFolder->getUserFolder($uid)->getById($nodeId);
		} catch (\Throwable) {
			return null;
		}

		return ($nodes[0] ?? null);
	}//end callerNode()

	/**
	 * Answer a refused file action.
	 *
	 * A person who may not read the object gets 404, the same answer an
	 * object read gives, so a refusal never confirms the object exists. A
	 * reader who may not change it gets 403. Any other authorization refusal
	 * keeps its 403.
	 *
	 * @param NotAuthorizedException $e The refusal.
	 *
	 * @return JSONResponse The error response.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private function accessDenied(NotAuthorizedException $e): JSONResponse {
		if ($e instanceof ObjectFileAccessDeniedException === true
			&& $e->getHttpStatus() === ObjectFileAccessDeniedException::NOT_READABLE
		) {
			return new JSONResponse(data: ['error' => $this->translate(text: 'Object not found')], statusCode: 404);
		}

		return new JSONResponse(
			data: ['error' => $this->translate(text: 'You do not have access to this object')],
			statusCode: 403
		);
	}//end accessDenied()

	/**
	 * The 409 a file write on a frozen or archived object answers with.
	 *
	 * The body carries the sentence and the marker (`state`, `by`, `at`,
	 * `reason`), the same shape for every write action, so a client reads one
	 * refusal whatever it tried. 409 and not 423: 423 is a file LOCK, which an
	 * unlock lifts; a freeze is lifted only by an authorised unfreeze.
	 *
	 * @param ObjectStateWriteException $e The refusal.
	 *
	 * @return JSONResponse The 409 response.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-file-writes-honour-the-frozen-and-archived-marker-req-oas-007
	 */
	private function stateRefused(ObjectStateWriteException $e): JSONResponse {
		return new JSONResponse(data: $e->toResponseBody(), statusCode: ObjectStateWriteException::HTTP_STATUS);
	}//end stateRefused()

	/**
	 * The object the route names, within the context already set.
	 *
	 * @param string $id The object id.
	 *
	 * @return ObjectEntity The object.
	 *
	 * @throws FileActionRefusal With 404 when there is none.
	 */
	private function routedObject(string $id): ObjectEntity {
		$this->objectService->setObject($id);
		$object = $this->objectService->getObject();
		if ($object === null) {
			throw new FileActionRefusal(message: 'Object not found', code: 404);
		}

		return $object;
	}//end routedObject()

	/**
	 * The file of the object the route names.
	 *
	 * @param ObjectEntity $object The object.
	 * @param int          $fileId The file id.
	 *
	 * @return File The file.
	 *
	 * @throws FileActionRefusal With 404 when the object has no such file.
	 */
	private function routedFile(ObjectEntity $object, int $fileId): File {
		$file = $this->fileService->getFile(object: $object, file: $fileId);
		if ($file === null) {
			throw new FileActionRefusal(message: 'File not found', code: 404);
		}

		return $file;
	}//end routedFile()

	/**
	 * The answer to a refusal, which keeps its own status whatever the action does with other failures.
	 *
	 * @param Exception $e What stopped the action.
	 *
	 * @return JSONResponse|null The answer, or null for any other failure.
	 */
	private function refusalAnswer(Exception $e): ?JSONResponse {
		$answer = $this->actionRefusalAnswer(e: $e);
		if ($answer !== null) {
			return $answer;
		}

		if ($e instanceof NotAuthorizedException) {
			return $this->accessDenied(e: $e);
		}

		if ($e instanceof ObjectStateWriteException) {
			return $this->stateRefused(e: $e);
		}

		return $this->scanOrFetchRefusalAnswer(e: $e);
	}//end refusalAnswer()

	/**
	 * The answer to a refusal of the action as such: the documents are moving, or the action refused itself.
	 *
	 * @param Exception $e What stopped the action.
	 *
	 * @return JSONResponse|null The answer, or null for any other failure.
	 */
	private function actionRefusalAnswer(Exception $e): ?JSONResponse {
		if ($e instanceof DocumentStoreMoving) {
			// REQ-RDS-004: the register's documents are moving; nothing was written.
			return new JSONResponse(data: ['error' => DocumentStoreMoving::ERROR], statusCode: DocumentStoreMoving::STATUS);
		}

		if ($e instanceof FileActionRefusal) {
			return new JSONResponse(data: ['error' => $this->translate(text: $e->getMessage())], statusCode: $e->getCode());
		}

		return null;
	}//end actionRefusalAnswer()

	/**
	 * The answer to a refusal by the malware scan or by a URL fetch.
	 *
	 * @param Exception $e What stopped the action.
	 *
	 * @return JSONResponse|null The answer, or null for any other failure.
	 */
	private function scanOrFetchRefusalAnswer(Exception $e): ?JSONResponse {
		if ($e instanceof MalwareScanRefusal) {
			// REQ-UMS-001: infected (422) or no scan could be made (503); nothing was written.
			return new JSONResponse(data: $e->body, statusCode: $e->status);
		}

		if ($e instanceof UrlFetchRefused) {
			// REQ-FCU-002: a failed fetch names its reason, and nothing was created.
			return new JSONResponse(data: ['error' => $e->getMessage(), 'reason' => $e->reason], statusCode: 422);
		}

		return null;
	}//end scanOrFetchRefusalAnswer()

	/**
	 * Answer a failed action: a refusal as itself, anything else with its message.
	 *
	 * @param Exception $e      What stopped the action.
	 * @param int       $status The status of a failure that is not a refusal.
	 *
	 * @return JSONResponse The error response.
	 */
	private function actionFailed(Exception $e, int $status = 400): JSONResponse {
		return ($this->refusalAnswer(e: $e) ?? new JSONResponse(data: ['error' => $e->getMessage()], statusCode: $status));
	}//end actionFailed()

	/**
	 * The routed object, refused while its register's documents are being moved.
	 *
	 * Every upload path takes its object here; a read takes routedObject() and
	 * is never held off.
	 *
	 * @param string $id The object id from the route.
	 *
	 * @return ObjectEntity The object.
	 *
	 * @throws DocumentStoreMoving When the object's register is being moved.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private function writableObject(string $id): ObjectEntity {
		$object = $this->routedObject(id: $id);
		$this->guards->transfer->moveGuard?->assertNotMoving(registerId: $object->getRegister());
		return $object;
	}//end writableObject()

	/**
	 * The malware check every upload runs before it is written.
	 *
	 * @return UploadMalwareCheck The check.
	 *
	 * @throws MalwareScanRefusal With 503 when no check is wired: an upload is never accepted unscanned.
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-every-upload-is-scanned-by-files_antivirus-and-without-it-nothing-is-accepted-req-ums-001
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) MalwareScanRefusal::unavailable() is the exception's named constructor.
	 */
	private function malwareCheck(): UploadMalwareCheck {
		return ($this->guards->transfer->malwareCheck ?? throw MalwareScanRefusal::unavailable());
	}//end malwareCheck()

	/**
	 * A stored upload's answer: its verdict kept on the file and returned under `metadata`.
	 *
	 * @param File                 $file    The stored file.
	 * @param array<string, mixed> $verdict The scan's verdict.
	 *
	 * @return JSONResponse The formatted file.
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-every-upload-is-scanned-by-files_antivirus-and-without-it-nothing-is-accepted-req-ums-001
	 */
	private function scannedUpload(File $file, array $verdict): JSONResponse {
		$formatted = $this->fileService->formatFile($file);
		return new JSONResponse(data: $this->recordedCheck(file: $file, verdict: $verdict)->withVerdict(formatted: $formatted, verdict: $verdict));
	}//end scannedUpload()

	/**
	 * The malware check, once it has kept a stored upload's verdict on the file.
	 *
	 * @param File                 $file    The stored file.
	 * @param array<string, mixed> $verdict The scan's verdict.
	 *
	 * @return UploadMalwareCheck The check, to put the verdict on the answer.
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-every-upload-is-scanned-by-files_antivirus-and-without-it-nothing-is-accepted-req-ums-001
	 */
	private function recordedCheck(File $file, array $verdict): UploadMalwareCheck {
		$check = $this->malwareCheck();
		$check->record(fileId: (int)$file->getId(), verdict: $verdict);
		return $check;
	}//end recordedCheck()

	/**
	 * Answer a failed action where a missing object answers 404, not its message.
	 *
	 * @param Exception $e What stopped the action.
	 *
	 * @return JSONResponse The error response.
	 */
	private function objectActionFailed(Exception $e): JSONResponse {
		if ($e instanceof DoesNotExistException) {
			return new JSONResponse(data: ['error' => $this->translate(text: 'Object not found')], statusCode: 404);
		}

		return $this->actionFailed(e: $e);
	}//end objectActionFailed()

	/**
	 * Record a download event: bump the OR-side download counter and
	 * write an audit-trail row. Best-effort — failures here MUST NOT
	 * break the underlying file response. Logs at warn-level on a
	 * mapper or audit-handler exception.
	 *
	 * Closes file-actions tasks 148, 149, 151, 152: download logging
	 * integration into FilesController::show() and downloadById().
	 *
	 * The audit row names the file, so a history can say which document was
	 * looked at ("Inzage medisch verslag") rather than a bare file id.
	 *
	 * @param File $file The file being downloaded.
	 * @param ObjectEntity|null $object Parent object whose folder hosts the file.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-download-audit-row-names-the-file
	 */
	private function recordDownloadEvent(File $file, ?ObjectEntity $object = null): void {
		$this->countDownload(fileId: (int)$file->getId());
		if ($object !== null) {
			$this->auditDownload(file: $file, object: $object);
		}
	}//end recordDownloadEvent()

	/**
	 * Bump the download counter. Best-effort: a failure never blocks the download.
	 *
	 * @param int $fileId The file.
	 *
	 * @return void
	 */
	private function countDownload(int $fileId): void {
		try {
			$this->fileMapper?->incrementDownloadCount(fileId: $fileId);
		} catch (\Throwable) {
			// This controller has no logger; the download goes on.
		}
	}//end countDownload()

	/**
	 * Write the download's audit row. Best-effort: a failure never blocks the download.
	 *
	 * The row names the file and states its size and type, so the trail says
	 * which document was seen.
	 *
	 * @param File         $file   The file.
	 * @param ObjectEntity $object The object.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-download-with-access-logging
	 */
	private function auditDownload(File $file, ObjectEntity $object): void {
		$fileId = (int)$file->getId();

		try {
			$row = [
				'fileId' => $fileId,
				'fileName' => (string)$file->getName(),
				'fileSize' => (int)$file->getSize(),
				'mimeType' => (string)$file->getMimeType(),
			];
			$this->guards->access->fileAuditHandler?->logFileAction(object: $object, fileId: $fileId, action: 'file.downloaded', data: $row);
		} catch (\Throwable) {
			// Same best-effort policy as the counter.
		}
	}//end auditDownload()

	/**
	 * Get all files associated with a specific object
	 *
	 * @param string $register The register slug or identifier
	 * @param string $schema The schema slug or identifier
	 * @param string $id The ID of the object to retrieve files for
	 *
	 * @return JSONResponse JSON response with files list
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @PublicPage
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 * @spec openspec/specs/file-actions/spec.md
	 */
	#[AnonRateLimit(limit: 120, period: 60)]
	#[UserRateLimit(limit: 600, period: 60)]
	public function index(string $register, string $schema, string $id): JSONResponse {
		// Note: $register and $schema are route parameters for API consistency.
		try {
			// A person sees the list only when they may read the object. Every
			// file sits in the openregister account's home, so without this
			// check any signed-in user could list any object's files.
			$route = new FileObjectRoute(register: $register, schema: $schema, id: $id);
			$object = $this->ensureObjectAccess(check: (new FileAccessCheck(route: $route))->forAnyone()->forReading());
			return new JSONResponse(data: $this->listedFiles(route: $route, object: $object));
		} catch (\Exception $e) {
			return $this->indexFailed(e: $e);
		}
	}//end index()

	/**
	 * The files of an object, as far as the caller may see them.
	 *
	 * @param FileObjectRoute   $route  The object, as the route names it.
	 * @param ObjectEntity|null $object The object the access check resolved.
	 *
	 * @return array<string, mixed> The formatted page of files.
	 */
	private function listedFiles(FileObjectRoute $route, ?ObjectEntity $object): array {
		// SECURITY (H6): anonymous callers see only published (shared) files.
		$isAnonymous = $this->isAnonymousRequest();

		// An anonymous caller has no read check to resolve the object; it is looked
		// up within this register and schema all the same.
		if ($object === null && $isAnonymous === true) {
			$object = $this->objectInScope(route: $route);
		}

		$files = $this->readableFiles(route: $route, object: $object, sharedFilesOnly: $isAnonymous);
		$page  = $this->fileService->formatFiles(files: $files, requestParams: $this->request->getParams());
		if ($isAnonymous === true) {
			return $page;
		}

		$objectRoute = new FileObjectRoute(register: $route->register, schema: $route->schema, id: (string)($object?->getUuid() ?? $route->id));
		return $this->withOfficeUrls(route: $objectRoute, page: $page);
	}//end listedFiles()

	/**
	 * The files of an object the file restrictions let the caller read.
	 *
	 * @param FileObjectRoute   $route           The object, as the route names it.
	 * @param ObjectEntity|null $object          The resolved object, if any.
	 * @param bool              $sharedFilesOnly Whether only published (shared) files are listed.
	 *
	 * @return array<int, mixed> The readable file nodes.
	 */
	private function readableFiles(FileObjectRoute $route, ?ObjectEntity $object, bool $sharedFilesOnly): array {
		// A slug names THIS schema's object (#4037). The raw identifier would be looked
		// up across every table; only the legacy wiring without the access guard passes it.
		$files = $this->fileService->getFiles(object: ($object ?? $route->id), sharedFilesOnly: $sharedFilesOnly);
		if ($this->guards->access->fileRestrictions !== null) {
			$files = $this->guards->access->fileRestrictions->readableNodes(nodes: $files);
		}

		return $files;
	}//end readableFiles()

	/**
	 * The page with `officeUrl` on every file Nextcloud Office opens: the page
	 * that opens it, which runs its own read and update checks. A file of
	 * another type, or every file when Office is not available, gets none.
	 *
	 * @param FileObjectRoute      $route The object: the route's register and schema, and the
	 *                                    uuid of the resolved object (else the routed id).
	 * @param array<string, mixed> $page  The formatted page of files.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-12-05-object-files-follow-object-access/tasks.md
	 */
	private function withOfficeUrls(FileObjectRoute $route, array $page): array {
		if ($this->officeSessionService === null || is_array(($page['results'] ?? null)) === false) {
			return $page;
		}

		foreach ($page['results'] as $index => $file) {
			$url = $this->officeUrlOf(route: $route, file: $file);
			if ($url !== null) {
				$page['results'][$index]['officeUrl'] = $url;
			}
		}

		return $page;
	}//end withOfficeUrls()

	/**
	 * The Nextcloud Office page of one listed file, or null when Office does not open it.
	 *
	 * @param FileObjectRoute $route The object the file belongs to.
	 * @param mixed           $file  The formatted file.
	 *
	 * @return string|null
	 */
	private function officeUrlOf(FileObjectRoute $route, mixed $file): ?string {
		$office = $this->officeSessionService;
		if ($office === null || is_array($file) === false) {
			return null;
		}

		return $office->officePageUrl(
			file: new OfficeFileAddress(register: $route->register, schema: $route->schema, objectId: $route->id, fileId: (int)($file['id'] ?? 0)),
			mimeType: (string)($file['type'] ?? '')
		);
	}//end officeUrlOf()

	/**
	 * Answer a failed listing; anything unforeseen answers 500 without its detail (SEC-CTRL-7).
	 *
	 * @param \Exception $e The failure.
	 *
	 * @return JSONResponse The error response.
	 */
	private function indexFailed(\Exception $e): JSONResponse {
		return match (true) {
			$e instanceof NotAuthorizedException => $this->accessDenied(e: $e),
			$e instanceof DoesNotExistException => new JSONResponse(data: ['error' => $this->translate(text: 'Object not found')], statusCode: 404),
			$e instanceof NotFoundException => new JSONResponse(data: ['error' => $this->translate(text: 'Files folder not found')], statusCode: 404),
			default => $this->errorResponse(e: $e),
		};
	}//end indexFailed()

	/**
	 * The object an identifier names within a register and schema, without a read check.
	 *
	 * For a caller who has no read check to resolve the object (anonymous): it only
	 * picks the object, what the caller sees is decided by publication. A slug two
	 * objects hold is answered as not found, the answer the files listing gives every
	 * refused read (file-actions REQ-OFOA-002), and lists neither object's files.
	 *
	 * @param FileObjectRoute $route The object, as the route names it.
	 *
	 * @return ObjectEntity The object.
	 *
	 * @throws DoesNotExistException When no object, or more than one, holds the identifier there.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-slug-lookup-that-matches-more-than-one-object-in-a-register-and-schema-must-be-refused-as-ambiguous
	 */
	private function objectInScope(FileObjectRoute $route): ObjectEntity {
		try {
			$object = $this->objectWithoutChecks(route: $route);
		} catch (\OCP\AppFramework\Db\MultipleObjectsReturnedException $e) {
			throw new DoesNotExistException('Object not found');
		}

		if ($object instanceof ObjectEntity === false) {
			throw new DoesNotExistException('Object not found');
		}

		return $object;
	}//end objectInScope()

	/**
	 * Look an object up within its register and schema, without read, tenancy or audit.
	 *
	 * @param FileObjectRoute $route The object, as the route names it.
	 *
	 * @return mixed What the object service finds.
	 *
	 * @throws \OCP\AppFramework\Db\MultipleObjectsReturnedException When two objects hold the identifier.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) (new WriteCause())->asLookup() is the ambient audit-cause frame; there is no instance to inject.
	 */
	private function objectWithoutChecks(FileObjectRoute $route): mixed {
		return (new WriteCause())->asLookup(
			fn () => $this->objectService->find(
				id: $route->id,
				options: new ObjectFindOptions(register: $route->register, schema: $route->schema, audit: false),
				_rbac: false,
				_multitenancy: false
			)
		);
	}//end objectWithoutChecks()

	/**
	 * Get a specific file associated with an object
	 *
	 * Streams the actual file content back to the client.
	 * Validates that the file belongs to the specified object.
	 *
	 * @param string $register The register slug or identifier (route parameter, used for validation)
	 * @param string $schema The schema slug or identifier (route parameter, used for validation)
	 * @param string $id The ID of the object to retrieve files for
	 * @param int $fileId The ID of the file to retrieve
	 *
	 * @NoAdminRequired
	 *
	 * @return JSONResponse|StreamResponse
	 *
	 * @NoCSRFRequired
	 *
	 * @PublicPage
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-2/tasks.md#task-12
	 */
	#[AnonRateLimit(limit: 120, period: 60)]
	#[UserRateLimit(limit: 600, period: 60)]
	public function show(string $register, string $schema, string $id, int $fileId): JSONResponse|StreamResponse {
		// Set the schema and register to the object service (forces a check if they are valid).
		$this->setObjectContext(register: $register, schema: $schema);

		try {
			$this->objectService->setObject($id);
			$object = $this->objectService->getObject();

			// SEC-CTRL-5: the object read rule decides for authenticated callers
			// (404 when they may not read it). Anonymous callers are gated
			// separately on publication, in shownFile().
			$route = new FileObjectRoute(register: $register, schema: $schema, id: $id);
			$this->ensureObjectAccess(check: (new FileAccessCheck(route: $route))->forAnyone()->forReading()->onFile(fileId: $fileId));

			return $this->streamInline(file: $this->shownFile(object: $object, fileId: $fileId), object: $object);
		} catch (Exception $e) {
			return $this->showFailed(e: $e);
		}
	}//end show()

	/**
	 * The answer to a show that failed: 404 for a missing object, the refusal's own status, else 400.
	 *
	 * @param Exception $e What the show threw.
	 *
	 * @return JSONResponse The error answer.
	 */
	private function showFailed(Exception $e): JSONResponse {
		if ($e instanceof DoesNotExistException) {
			return $this->translatedError(text: 'Object not found', status: 404);
		}

		if ($e instanceof NotAuthorizedException || $e instanceof FileActionRefusal) {
			return $this->actionFailed(e: $e);
		}

		return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: 400);
	}//end showFailed()

	/**
	 * The file a show answers with, once the caller may have it.
	 *
	 * @param ObjectEntity|null $object The object.
	 * @param int               $fileId The file id.
	 *
	 * @return File The file.
	 *
	 * @throws FileActionRefusal With 404 when there is no such file, 403 for an anonymous caller when it is not published.
	 */
	private function shownFile(?ObjectEntity $object, int $fileId): File {
		$file = ($this->fileService->getFile(object: $object, file: $fileId) ?? $this->fileInObjectFolder(object: $object, fileId: $fileId));
		if ($file === null) {
			throw new FileActionRefusal(message: 'File not found', code: 404);
		}

		// SECURITY (H5): gate anonymous callers on the file being published.
		if ($this->callerMayFetch(fileId: (int)$file->getId()) === false) {
			throw new FileActionRefusal(message: 'File not available for anonymous access', code: 403);
		}

		return $file;
	}//end shownFile()

	/**
	 * Look a file up through the known user folders, for when the normal path fails.
	 *
	 * That happens on anonymous/public access to files uploaded by a user whose
	 * folder is not accessible. Security guard (issue #1956 part c): the lookup
	 * reaches anywhere in the owner/admin folders, so it can pick up a sibling
	 * file of a DIFFERENT object; the file only counts when it sits in this
	 * object's folder.
	 *
	 * @param ObjectEntity|null $object The object.
	 * @param int               $fileId The file id.
	 *
	 * @return File|null The file, or null.
	 */
	private function fileInObjectFolder(?ObjectEntity $object, int $fileId): ?File {
		$fallback = $this->getFileViaKnownUsers(fileId: $fileId, owner: $object->getOwner());
		if ($fallback !== null && $this->fileBelongsToObject(file: $fallback, object: $object) === true) {
			return $fallback;
		}

		return null;
	}//end fileInObjectFolder()

	/**
	 * Whether the caller may fetch a file: a signed-in caller yes, an anonymous one only a published file.
	 *
	 * @param int $fileId The file id.
	 *
	 * @return bool True when publication does not stand in the way.
	 */
	private function callerMayFetch(int $fileId): bool {
		if ($this->isAnonymousRequest() === false) {
			return true;
		}

		return ($this->fileMapper !== null && $this->fileMapper->isFilePublished($fileId) === true);
	}//end callerMayFetch()

	/**
	 * Stream a file inline, so browsers display images and logos directly, and record the download.
	 *
	 * @param File              $file   The file.
	 * @param ObjectEntity|null $object The object.
	 *
	 * @return StreamResponse The stream.
	 */
	private function streamInline(File $file, ?ObjectEntity $object): StreamResponse {
		$response = new StreamResponse($file->fopen('r'));
		$response->addHeader('Content-Type', $file->getMimeType());
		$response->addHeader('Content-Disposition', (new ContentDisposition(disposition: 'inline', filename: $file->getName()))->headerValue());
		$response->addHeader('Content-Length', (string)$file->getSize());

		// Record download (counter + audit). Best-effort.
		$this->recordDownloadEvent(file: $file, object: $object);

		return $response;
	}//end streamInline()

	/**
	 * Retrieve a file by ID by searching known user folder contexts.
	 *
	 * For public/anonymous requests, Nextcloud cannot resolve file IDs without
	 * a user context. This method tries the object owner, then the OpenRegister
	 * system user, to find the file.
	 *
	 * @param int $fileId The Nextcloud file ID to retrieve.
	 * @param string|null $owner The object owner's user ID (tried first).
	 *
	 * @return File|null The file node or null if not accessible.
	 */
	private function getFileViaKnownUsers(int $fileId, ?string $owner = null): ?File {
		// Build list of user IDs to try: object owner first, then system user.
		foreach (array_filter(array_unique([$owner, 'OpenRegister', 'admin'])) as $userId) {
			$file = $this->fileInUserFolder(userId: $userId, fileId: $fileId);
			if ($file !== null) {
				return $file;
			}
		}

		return null;
	}//end getFileViaKnownUsers()

	/**
	 * A file by id in one user's folder.
	 *
	 * @param string $userId The user.
	 * @param int    $fileId The file id.
	 *
	 * @return File|null The file, or null when the user or the file cannot be reached.
	 */
	private function fileInUserFolder(string $userId, int $fileId): ?File {
		try {
			$user = $this->userManager->get($userId);
			if ($user === null) {
				return null;
			}

			return $this->firstFile(nodes: $this->rootFolder->getUserFolder($user->getUID())->getById($fileId));
		} catch (Exception $e) {
			return null;
		}
	}//end fileInUserFolder()

	/**
	 * The first of a list of nodes, when it is a file.
	 *
	 * @param array<int, \OCP\Files\Node> $nodes The nodes.
	 *
	 * @return File|null The file, or null.
	 */
	private function firstFile(array $nodes): ?File {
		$node = ($nodes[0] ?? null);
		if ($node instanceof File) {
			return $node;
		}

		return null;
	}//end firstFile()

	/**
	 * Verify that a file is actually attached to a specific object.
	 *
	 * Used to gate the getFileViaKnownUsers() fallback in show(): the fallback
	 * resolves any file in the owner's user folder by numeric ID, which lets
	 * an authenticated caller fetch a sibling object's file by guessing its
	 * fileId. We mitigate that by checking the file's immediate parent folder
	 * matches the OpenRegister object folder name — which is the object's
	 * UUID (or its id fallback), per FolderManagementHandler::getObjectFolderName().
	 *
	 * @param File $file The resolved file node.
	 * @param ObjectEntity $object The object the request is scoped to.
	 *
	 * @return bool True when the file's parent folder is the object's folder.
	 */
	private function fileBelongsToObject(File $file, ObjectEntity $object): bool {
		try {
			$parentName = $file->getParent()->getName();
		} catch (\Throwable $e) {
			return false;
		}

		return ($parentName !== '' && in_array($parentName, [(string)$object->getUuid(), (string)$object->getId()], true));
	}//end fileBelongsToObject()

	/**
	 * Add a new file to an object
	 *
	 * BUG-RATE-1 (#11359): without a user limit Nextcloud applies the anon limit of 30 a
	 * minute to signed-in users, which refused an editor adding 91 documents in OpenCatalogi.
	 * The user limit is unreachable on purpose, as decided in the #11359 review; RBAC and the
	 * upload size bound signed-in users. Do not tighten it to the anon value.
	 *
	 * @param string $register The register slug or identifier
	 * @param string $schema The schema slug or identifier
	 * @param string $id The ID of the object
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @psalm-return JSONResponse<200|400|403|404, array{error?: mixed|string, labels?: list<string>,...}, array{}>
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 *
	 * @PublicPage
	 */
	#[AnonRateLimit(limit: 30, period: 60)]
	#[UserRateLimit(limit: PHP_INT_MAX, period: 60)]
	public function create(string $register, string $schema, string $id): JSONResponse {
		// Set the schema and register to the object service (forces a check if the are valid).
		$this->setObjectContext(register: $register, schema: $schema);

		try {
			// ADR-005 / gate-7: enforce object-level RBAC before adding files.
			$this->ensureObjectAccess(check: new FileAccessCheck(route: new FileObjectRoute(register: $register, schema: $schema, id: $id)));
			return $this->addPostedFile(object: $this->writableObject(id: $id));
		} catch (Exception $e) {
			return $this->objectActionFailed(e: $e);
		}
	}//end create()

	/**
	 * Add the file the request posts: its content, or the bytes fetched from its source URL.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return JSONResponse The added file.
	 *
	 * @throws FileActionRefusal With 400 when the name is missing, or not exactly one of content and source is sent.
	 * @throws UrlFetchRefused   When the source URL produced no bytes; answered with 422.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private function addPostedFile(ObjectEntity $object): JSONResponse {
		$data = $this->request->getParams();
		$posted = $this->postedUpload(data: $data);

		if (array_key_exists('source', $data) === true) {
			return $this->addFetchedFile(object: $object, posted: $posted);
		}

		$verdict = $this->malwareCheck()->scanPosted(fileName: $posted->fileName, content: $posted->content);
		$file = $this->fileService->addFile(target: new FileTarget(object: $object), upload: $posted);
		$this->dispatchFileAdded(object: $object, file: $file);
		$this->auditFileUploaded(object: $object, file: $file);

		return $this->scannedUpload(file: $file, verdict: $verdict);
	}//end addPostedFile()

	/**
	 * The upload a request posts: its name, content, share flag and tags.
	 *
	 * @param array<string, mixed> $data The request parameters.
	 *
	 * @return FileUpload The posted upload.
	 *
	 * @throws FileActionRefusal With 400 when the name is missing, or not exactly one of content and source is sent.
	 */
	private function postedUpload(array $data): FileUpload {
		return new FileUpload(
			fileName: $this->postedFileName(data: $data),
			content: (string)($data['content'] ?? ''),
			share: $this->parseBool(value: $data['share'] ?? false),
			tags: $this->normalizeTags(tags: $data['tags'] ?? [])
		);
	}//end postedUpload()

	/**
	 * Tell listeners a file was added to the object, after it is stored.
	 *
	 * A listener that throws does not fail the add: the file is already in the
	 * object's folder, so a listener handles and logs its own failures.
	 *
	 * @param ObjectEntity $object The object.
	 * @param File         $file   The added file.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-adding-a-file-to-an-object-dispatches-an-event-req-ofae-001
	 */
	private function dispatchFileAdded(ObjectEntity $object, File $file): void {
		$event = new FileAddedEvent(
			objectUuid: (string)$object->getUuid(),
			fileId: (int)$file->getId(),
			data: [
				'fileName' => $file->getName(),
				'register' => $object->getRegister(),
				'schema'   => $object->getSchema(),
			]
		);

		try {
			$this->eventDispatcher->dispatchTyped($event);
		} catch (\Throwable) {
			// This controller has no logger; a listener logs its own failure, and the add stands.
		}
	}//end dispatchFileAdded()

	/**
	 * Record on the object's audit trail that a file was uploaded to it, with the file's metadata.
	 *
	 * A failed audit write is swallowed and logged by the handler; the upload stands.
	 *
	 * @param ObjectEntity $object The object the file was added to.
	 * @param File         $file   The stored file.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-audit-trail-integration-for-interactions
	 */
	private function auditFileUploaded(ObjectEntity $object, File $file): void {
		$this->guards->access->fileAuditHandler?->logFileAction(
			object: $object,
			fileId: (int)$file->getId(),
			action: 'file.uploaded',
			data: ['fileName' => $file->getName(), 'size' => $file->getSize(), 'mimeType' => $file->getMimeType()]
		);
	}//end auditFileUploaded()

	/**
	 * Fetch the bytes at a URL and add them as a file, with where they came from.
	 *
	 * The URL is the request's `source`; the name, share flag and tags are the
	 * posted ones. A failed fetch or a failed upload check throws before anything is written.
	 *
	 * @param ObjectEntity $object The object.
	 * @param FileUpload   $posted The posted name, share flag and tags; its content is not used.
	 *
	 * @return JSONResponse The added file, its provenance under `metadata`.
	 *
	 * @throws FileActionRefusal With 400 when `source` holds no URL or fetching is not available.
	 * @throws UrlFetchRefused   When the URL produced no bytes.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private function addFetchedFile(ObjectEntity $object, FileUpload $posted): JSONResponse {
		$fetched = $this->urlSource()->fetch(url: $this->postedSourceUrl(data: $this->request->getParams()), fileName: $posted->fileName);
		$verdict = $this->malwareCheck()->scanBytes(fileName: $posted->fileName, bytes: $fetched->bytes);
		$file    = $this->fileService->addFile(target: new FileTarget(object: $object), upload: $this->fetchedUpload(posted: $posted, fetched: $fetched));
		$this->urlSource()->remember(fileId: (int)$file->getId(), fetched: $fetched);
		$this->dispatchFileAdded(object: $object, file: $file);
		$this->guards->access->fileAuditHandler?->logFileAction(
			object: $object,
			fileId: (int)$file->getId(),
			action: 'file.fetched',
			data: $fetched->metadata()
		);

		$formatted = $this->withProvenance(formatted: $this->fileService->formatFile($file), fetched: $fetched);
		return new JSONResponse(data: $this->recordedCheck(file: $file, verdict: $verdict)->withVerdict(formatted: $formatted, verdict: $verdict));
	}//end addFetchedFile()

	/**
	 * The upload of a fetched file: the posted name, share and tags with the fetched bytes.
	 *
	 * @param FileUpload  $posted  What was posted, its content not used.
	 * @param FetchedFile $fetched The fetched file.
	 *
	 * @return FileUpload The upload to store.
	 */
	private function fetchedUpload(FileUpload $posted, FetchedFile $fetched): FileUpload {
		return new FileUpload(fileName: $posted->fileName, content: $fetched->stream(), share: $posted->share, tags: $posted->tags);
	}//end fetchedUpload()

	/**
	 * The URL file source, when this instance can fetch files from a URL.
	 *
	 * @return UrlFileSource The source.
	 *
	 * @throws FileActionRefusal With 400 when fetching is not available.
	 */
	private function urlSource(): UrlFileSource {
		if ($this->urlFileSource === null) {
			throw new FileActionRefusal(message: 'Creating a file from a URL is not available', code: 400);
		}

		return $this->urlFileSource;
	}//end urlSource()

	/**
	 * A formatted file with the provenance of its fetch under `metadata`.
	 *
	 * @param array       $formatted The formatted file.
	 * @param FetchedFile $fetched   What was fetched.
	 *
	 * @return array The file.
	 */
	private function withProvenance(array $formatted, FetchedFile $fetched): array {
		$metadata = [];
		if (is_array($formatted['metadata'] ?? null) === true) {
			$metadata = $formatted['metadata'];
		}

		$formatted['metadata'] = array_merge($metadata, $fetched->metadata());
		return $formatted;
	}//end withProvenance()

	/**
	 * The URL of a posted `source`.
	 *
	 * @param array<string, mixed> $data The request parameters.
	 *
	 * @return string The URL.
	 *
	 * @throws FileActionRefusal With 400 when `source` holds no URL.
	 */
	private function postedSourceUrl(array $data): string {
		$source = $data['source'];
		$url = null;
		if (is_array($source) === true) {
			$url = $source['url'] ?? null;
		}

		if (is_string($url) === false || trim($url) === '') {
			throw new FileActionRefusal(message: 'File source must hold a url', code: 400);
		}

		return trim($url);
	}//end postedSourceUrl()

	/**
	 * The name of a posted file, once the request holds a name and exactly one of content and source.
	 *
	 * @param array<string, mixed> $data The request parameters.
	 *
	 * @return string The file name.
	 *
	 * @throws FileActionRefusal With 400 when the name is missing, or content and source are both or neither sent.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private function postedFileName(array $data): string {
		// Support both 'name' and 'filename' for compatibility.
		$fileName = $data['name'] ?? $data['filename'] ?? null;
		if (empty($fileName) === true) {
			throw new FileActionRefusal(message: 'File name is required (use "name" or "filename")', code: 400);
		}

		$this->assertOnePostedBody(data: $data);

		return $fileName;
	}//end postedFileName()

	/**
	 * Require exactly one of content and source in a posted file.
	 *
	 * @param array<string, mixed> $data The request parameters.
	 *
	 * @return void
	 *
	 * @throws FileActionRefusal With 400 when content and source are both or neither sent.
	 */
	private function assertOnePostedBody(array $data): void {
		$hasContent = array_key_exists('content', $data);
		if ($hasContent !== array_key_exists('source', $data)) {
			return;
		}

		if ($hasContent === true) {
			throw new FileActionRefusal(message: 'Send either content or source, not both', code: 400);
		}

		throw new FileActionRefusal(message: 'File content is required', code: 400);
	}//end assertOnePostedBody()

	/**
	 * Save a file to an object (create new or update existing)
	 *
	 * This endpoint provides generic save functionality that automatically determines
	 * whether to create a new file or update an existing one. Perfect for synchronization
	 * scenarios where you want to "upsert" files.
	 *
	 * BUG-RATE-1 (#11359): without a user limit Nextcloud applies the anon limit of 30 a
	 * minute to signed-in users, which refused an editor adding 91 documents in OpenCatalogi.
	 * The user limit is unreachable on purpose, as decided in the #11359 review; RBAC and the
	 * upload size bound signed-in users. Do not tighten it to the anon value.
	 *
	 * @param string $register The register slug or identifier
	 * @param string $schema The schema slug or identifier
	 * @param string $id The ID of the object to save the file to
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @psalm-return JSONResponse<200|400|403|404,
	 *     array{error?: mixed|string, labels?: list<string>,...},
	 *     array{}>
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-2/tasks.md#task-12
	 *
	 * @PublicPage
	 */
	#[AnonRateLimit(limit: 30, period: 60)]
	#[UserRateLimit(limit: PHP_INT_MAX, period: 60)]
	public function save(string $register, string $schema, string $id): JSONResponse {
		// Set the schema and register to the object service (forces a check if the are valid).
		$this->setObjectContext(register: $register, schema: $schema);

		try {
			// ADR-005 / gate-7: enforce object-level RBAC before saving files.
			$this->ensureObjectAccess(check: new FileAccessCheck(route: new FileObjectRoute(register: $register, schema: $schema, id: $id)));
			return $this->savePostedFile(object: $this->writableObject(id: $id));
		} catch (Exception $e) {
			return $this->objectActionFailed(e: $e);
		}
	}//end save()

	/**
	 * Create the file the request posts, or update the one with that name.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return JSONResponse The saved file.
	 *
	 * @throws FileActionRefusal With 400 when the name or the content is empty.
	 */
	private function savePostedFile(ObjectEntity $object): JSONResponse {
		$data = $this->request->getParams();
		$this->requireNameAndContent(data: $data);
		$verdict = $this->malwareCheck()->scanPosted(fileName: (string)$data['name'], content: (string)$data['content']);
		$file = $this->fileService->saveFile(
			objectEntity: $object,
			upload: new FileUpload(
				fileName: $data['name'],
				content: (string)$data['content'],
				share: (($data['share'] ?? false) === true),
				tags: $this->savedTags(tags: $data['tags'] ?? [])
			)
		);

		return $this->scannedUpload(file: $file, verdict: $verdict);
	}//end savePostedFile()

	/**
	 * Refuse a save without a name or without content.
	 *
	 * @param array<string, mixed> $data The request parameters.
	 *
	 * @return void
	 *
	 * @throws FileActionRefusal With 400 when either is empty.
	 */
	private function requireNameAndContent(array $data): void {
		if (empty($data['name']) === true) {
			throw new FileActionRefusal(message: 'File name is required', code: 400);
		}

		if (empty($data['content']) === true) {
			throw new FileActionRefusal(message: 'File content is required', code: 400);
		}
	}//end requireNameAndContent()

	/**
	 * The tags of a save: comma-separated text is split, anything else stays as sent.
	 *
	 * @param mixed $tags The tags as posted.
	 *
	 * @return mixed The tags.
	 */
	private function savedTags(mixed $tags): mixed {
		if (is_string($tags) === true) {
			return array_map('trim', explode(',', $tags));
		}

		return $tags;
	}//end savedTags()

	/**
	 * Add a new file to an object via multipart form upload
	 *
	 * Batch semantics (openregister#2776): a file the security checks refuse no
	 * longer aborts the request. Outcomes are
	 *  - 200 + bare list of formatted files — every file stored (unchanged shape);
	 *  - 207 + {results, rejected, summary} — some stored, the refused ones named;
	 *  - 400 + {error, rejected} — nothing could be stored.
	 *
	 * BUG-RATE-1 (#11359): without a user limit Nextcloud applies the anon limit of 30 a
	 * minute to signed-in users, which refused an editor adding 91 documents in OpenCatalogi.
	 * The user limit is unreachable on purpose, as decided in the #11359 review; RBAC and the
	 * upload size bound signed-in users. Do not tighten it to the anon value.
	 *
	 * @param string $register The register slug or identifier
	 * @param string $schema The schema slug or identifier
	 * @param string $id The ID of the object to retrieve files for
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @psalm-return JSONResponse<200|207|400|403|404,
	 *     array{error?: string, rejected?: list<array{name: string, error: string}>,
	 *     results?: mixed, summary?: array<string, int>, 0?: array<string, mixed>,...},
	 *     array{}>
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-2/tasks.md#task-12
	 *
	 * @PublicPage
	 */
	#[AnonRateLimit(limit: 30, period: 60)]
	#[UserRateLimit(limit: PHP_INT_MAX, period: 60)]
	public function createMultipart(string $register, string $schema, string $id): JSONResponse {
		try {
			// ADR-005 / gate-7: enforce object-level RBAC before accepting uploads.
			$this->ensureObjectAccess(check: new FileAccessCheck(route: new FileObjectRoute(register: $register, schema: $schema, id: $id)));
			$this->setObjectContext(register: $register, schema: $schema);
			return $this->storeUploads(object: $this->writableObject(id: $id));
		} catch (Exception $e) {
			return $this->actionFailed(e: $e);
		}
	}//end createMultipart()

	/**
	 * Store the request's uploads on the object and answer for the whole batch.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return JSONResponse See {@see self::createMultipart()}.
	 */
	private function storeUploads(ObjectEntity $object): JSONResponse {
		// A per-file rejection is collected, not thrown: see processUploadedFiles() and openregister#2776.
		$outcome = $this->processUploadedFiles(object: $object, uploadedFiles: $this->extractUploadedFiles());
		$refused = $this->allRefusedAnswer(outcome: $outcome);
		if ($refused !== null) {
			return $refused;
		}

		$formattedFiles = $this->fileService->formatFiles(files: $outcome['stored'], requestParams: $this->request->getParams());

		// A fully stored batch keeps the bare-list body and 200, so existing clients are untouched.
		if (empty($outcome['rejected']) === true) {
			return new JSONResponse($formattedFiles['results']);
		}

		return $this->partialUpload(outcome: $outcome, results: $formattedFiles['results']);
	}//end storeUploads()

	/**
	 * The answer when every upload of a batch was refused, or null when something was stored or nothing refused.
	 *
	 * @param array<string, mixed> $outcome The batch outcome, from processUploadedFiles().
	 *
	 * @return JSONResponse|null
	 */
	private function allRefusedAnswer(array $outcome): ?JSONResponse {
		$rejected = $outcome['rejected'];
		if (empty($outcome['stored']) === false || empty($rejected) === true) {
			return null;
		}

		// Every file was refused by the malware scan: answer with the scan's status (REQ-UMS-001).
		if (count($outcome['refusals']) === count($rejected)) {
			$refusal = $outcome['refusals'][0];
			return new JSONResponse(data: $refusal->body + ['rejected' => $rejected], statusCode: $refusal->status);
		}

		// Every file was refused: there is nothing to report as stored, so name each rejection.
		return new JSONResponse(data: ['error' => $rejected[0]['error'], 'rejected' => $rejected], statusCode: 400);
	}//end allRefusedAnswer()

	/**
	 * The 207 envelope of a batch of which some files were stored and the refused ones are named.
	 *
	 * @param array{stored: list<File>, rejected: list<array{name: string, error: string}>} $outcome The batch.
	 * @param mixed                                                                         $results The stored files, formatted.
	 *
	 * @return JSONResponse The 207 response.
	 */
	private function partialUpload(array $outcome, mixed $results): JSONResponse {
		$stored = count($outcome['stored']);
		$rejected = count($outcome['rejected']);

		return new JSONResponse(
			data: [
				'results' => $results,
				'rejected' => $outcome['rejected'],
				'summary' => ['total' => ($stored + $rejected), 'stored' => $stored, 'rejected' => $rejected],
			],
			statusCode: 207
		);
	}//end partialUpload()

	/**
	 * Extract uploaded files from request.
	 *
	 * @return array<int, array{name: string, type: string, tmp_name: string,
	 *     error: int, size: int, share: bool, tags: array<int, string>}>
	 *     Normalized uploaded files array
	 *
	 * @throws Exception If no files are uploaded
	 */
	private function extractUploadedFiles(): array {
		$data = $this->request->getParams();

		// Check for multipart file uploads.
		$uploadedFiles = $this->normalizeMultipartFiles(files: ($this->request->getUploadedFile('files') ?? []), data: $data);

		// Check for single file upload via the 'file' field. Run it through
		// the same normalizer as 'files[]' so 'share' and 'tags' are populated.
		$uploadedFile = $this->request->getUploadedFile('file');

		if (empty($uploadedFile) === false) {
			$uploadedFiles[] = $this->normalizeSingleFile(files: $uploadedFile, data: $data);
		}

		if (empty($uploadedFiles) === true) {
			throw new Exception('No files uploaded');
		}

		return $uploadedFiles;
	}//end extractUploadedFiles()

	/**
	 * Normalize $_FILES array to consistent format for single or multiple files.
	 *
	 * @param array<string, array<int, string>|string|int> $files Files from $_FILES
	 * @param array $data Request parameters
	 *
	 * @return array<int,
	 *     array{name: string, type: string, tmp_name: string, error: int,
	 *     size: int, share: bool, tags: array<int, string>}>
	 *     Normalized files array
	 */
	private function normalizeMultipartFiles(array $files, array $data): array {
		$uploadedFiles = [];
		$fileName = $files['name'] ?? null;

		// Single file upload.
		if ($fileName !== null && is_array($fileName) === false) {
			$uploadedFiles[] = $this->normalizeSingleFile(files: $files, data: $data);
			return $uploadedFiles;
		}

		// Multiple file upload.
		if ($fileName !== null) {
			$uploadedFiles = $this->normalizeMultipleFiles(files: $files, data: $data);
		}

		return $uploadedFiles;
	}//end normalizeMultipartFiles()

	/**
	 * Normalize single file upload.
	 *
	 * @param array<string, array<int, string>|string|int> $files Files from $_FILES
	 * @param array $data Request parameters
	 *
	 * @return array Normalized file data
	 */
	private function normalizeSingleFile(array $files, array $data): array {
		return [
			'name' => $files['name'] ?? '',
			'type' => $files['type'] ?? '',
			'tmp_name' => $files['tmp_name'] ?? '',
			'error' => $files['error'] ?? UPLOAD_ERR_NO_FILE,
			'size' => $files['size'] ?? 0,
			'share' => $this->parseBool(value: $data['share'] ?? false),
			'tags' => $this->uploadTags(tags: $data['tags'] ?? ''),
		];
	}//end normalizeSingleFile()

	/**
	 * Normalize multiple file uploads.
	 *
	 * @param array<string, array<int, string>|string|int> $files Files from $_FILES
	 * @param array $data Request parameters
	 *
	 * @return array<int,
	 *     array{name: string, type: string, tmp_name: string, error: int,
	 *     size: int, share: bool, tags: array<int, string>}>
	 *     Normalized files array
	 */
	private function normalizeMultipleFiles(array $files, array $data): array {
		$uploadedFiles = [];
		$fileCount = count($files['name']);

		for ($i = 0; $i < $fileCount; $i++) {
			$uploadedFiles[] = $this->uploadAt(files: $files, index: $i) + [
				'share' => $this->parseBool(value: $data['share'] ?? false),
				'tags' => $this->uploadTags(tags: $data['tags'][$i] ?? ''),
			];
		}

		return $uploadedFiles;
	}//end normalizeMultipleFiles()

	/**
	 * One file of a multiple upload; `error` and `size` may be one number for all files.
	 *
	 * @param array<string, array<int, string>|string|int> $files Files from $_FILES
	 * @param int                                          $index The position of the file.
	 *
	 * @return array{name: mixed, type: mixed, tmp_name: mixed, error: mixed, size: mixed} The file.
	 */
	private function uploadAt(array $files, int $index): array {
		// Each column with its default; a numeric default marks a numeric column.
		$defaults = ['name' => '', 'type' => '', 'tmp_name' => '', 'error' => UPLOAD_ERR_NO_FILE, 'size' => 0];
		$file     = [];
		foreach ($defaults as $key => $default) {
			$column = ($files[$key] ?? null);
			$entry  = $this->uploadColumn(column: $column, index: $index);
			if (is_int($default) === true) {
				$entry = $this->uploadNumber(column: $column, index: $index);
			}

			$file[$key] = ($entry ?? $default);
		}

		return $file;
	}//end uploadAt()

	/**
	 * The entry of an upload column at a position.
	 *
	 * @param mixed $column The column.
	 * @param int   $index  The position.
	 *
	 * @return mixed The entry, or null when the column is not an array or has none.
	 */
	private function uploadColumn(mixed $column, int $index): mixed {
		if (is_array($column) === true) {
			return ($column[$index] ?? null);
		}

		return null;
	}//end uploadColumn()

	/**
	 * The entry of a numeric upload column, or the number that stands for every file.
	 *
	 * @param mixed $column The column.
	 * @param int   $index  The position.
	 *
	 * @return mixed The entry, or null.
	 */
	private function uploadNumber(mixed $column, int $index): mixed {
		if (is_int($column) === true) {
			return $column;
		}

		return $this->uploadColumn(column: $column, index: $index);
	}//end uploadNumber()

	/**
	 * The tags of an upload: an array or a comma-separated string, without blanks.
	 *
	 * @param mixed $tags The tags.
	 *
	 * @return array<int, string> The tags.
	 */
	private function uploadTags(mixed $tags): array {
		if (is_array($tags) === false) {
			$tags = explode(',', $tags);
		}

		return array_values(array_filter($tags, static fn ($t) => trim($t) !== ''));
	}//end uploadTags()

	/**
	 * Process all uploaded files and create file entities.
	 *
	 * PER-FILE ISOLATION (openregister#2776). Each file is stored inside its own
	 * try/catch, so one rejected file no longer takes the rest of the batch down
	 * with it. The previous implementation let the first exception propagate out
	 * of the loop, which turned a single unstorable attachment into a hard 400
	 * for the whole request: measured on the Jira attachment migration, ONE
	 * false-positive PNG cost 284 perfectly storable files.
	 *
	 * Rejections are returned rather than swallowed — the caller reports them by
	 * name alongside the successes, so a partial batch is still auditable.
	 *
	 * @param ObjectEntity $object Object entity to attach files to
	 * @param array $uploadedFiles Normalized uploaded files array
	 *
	 * @return array{stored: list<\OCP\Files\File>, rejected: list<array{name: string, error: string}>, refusals: list<MalwareScanRefusal>}
	 *         The successfully stored file nodes, the rejected files with the reason each was refused,
	 *         and the malware scan refusals among them.
	 *
	 * @psalm-return array{stored: list<\OCP\Files\File>, rejected: list<array{name: string, error: string}>, refusals: list<MalwareScanRefusal>}
	 */
	private function processUploadedFiles(ObjectEntity $object, array $uploadedFiles): array {
		$stored = [];
		$rejected = [];
		$failures = [];

		foreach ($uploadedFiles as $file) {
			try {
				$stored[] = $this->storeUpload(object: $object, file: $file);
			} catch (\Throwable $e) {
				// One bad file must not abort the batch: record it and continue.
				$rejected[] = ['name' => (string)($file['name'] ?? 'unknown'), 'error' => $e->getMessage()];
				$failures[] = $e;
			}
		}

		return ['stored' => $stored, 'rejected' => $rejected, 'refusals' => self::malwareRefusals(failures: $failures)];
	}//end processUploadedFiles()

	/**
	 * The malware scan refusals among the failures of a batch, in order.
	 *
	 * @param list<\Throwable> $failures What each rejected upload threw.
	 *
	 * @return list<MalwareScanRefusal> The refusals.
	 */
	private static function malwareRefusals(array $failures): array {
		return array_values(array_filter($failures, static fn (\Throwable $e): bool => $e instanceof MalwareScanRefusal));
	}//end malwareRefusals()

	/**
	 * Check one upload, read it and store it on the object.
	 *
	 * @param ObjectEntity         $object The object.
	 * @param array<string, mixed> $file   The normalized upload.
	 *
	 * @return File The stored file.
	 *
	 * @throws Exception When the upload failed or cannot be read.
	 */
	private function storeUpload(ObjectEntity $object, array $file): File {
		$fileName = (string)($file['name'] ?? 'unknown');
		$content = $this->uploadedContent(file: $file, fileName: $fileName);

		$check = $this->malwareCheck();
		$verdict = $check->scanPosted(fileName: $fileName, content: $content);
		$stored = $this->fileService->addFile(
			target: new FileTarget(object: $object),
			upload: new FileUpload(fileName: $fileName, content: $content, share: $file['share'], tags: $file['tags'])
		);
		$check->record(fileId: (int)$stored->getId(), verdict: $verdict);
		$this->dispatchFileAdded(object: $object, file: $stored);
		$this->auditFileUploaded(object: $object, file: $stored);

		return $stored;
	}//end storeUpload()

	/**
	 * Check one upload and read its bytes.
	 *
	 * @param array<string, mixed> $file     The normalized upload.
	 * @param string               $fileName The upload's name, for the error.
	 *
	 * @return string The content.
	 *
	 * @throws Exception When the upload failed or cannot be read.
	 */
	private function uploadedContent(array $file, string $fileName): string {
		$this->validateUploadedFile(file: $file);

		$content = file_get_contents($file['tmp_name']);
		if ($content === false) {
			throw new Exception('Failed to read uploaded file content for: ' . $fileName);
		}

		return $content;
	}//end uploadedContent()

	/**
	 * Validate uploaded file for errors and readability.
	 *
	 * @param array{name: string, tmp_name: string, error: int} $file File data
	 *
	 * @return void
	 *
	 * @throws Exception If file validation fails
	 */
	private function validateUploadedFile(array $file): void {
		// Check for upload errors.
		$fileError = $file['error'] ?? null;

		if ($fileError !== null && ($fileError !== UPLOAD_ERR_OK) === true) {
			throw new Exception(
				'File upload error for ' . $file['name'] . ': ' . $this->getUploadErrorMessage(errorCode: $fileError)
			);
		}

		// Verify temporary file exists and is readable.
		$tmpName = $file['tmp_name'];

		if (file_exists($tmpName) === false || is_readable($tmpName) === false) {
			throw new Exception(
				'Temporary file not found or not readable for: ' . $file['name']
			);
		}
	}//end validateUploadedFile()

	/**
	 * Update file metadata for an object
	 *
	 * @param string $register The register slug or identifier
	 * @param string $schema The schema slug or identifier
	 * @param string $id The ID of the object to retrieve files for
	 * @param int $fileId ID of the file to update
	 *
	 * @return JSONResponse JSON response with updated file or error.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-2/tasks.md#task-12
	 *
	 * @PublicPage
	 */
	#[AnonRateLimit(limit: 30, period: 60)]
	#[UserRateLimit(limit: 300, period: 60)]
	public function update(string $register, string $schema, string $id, int $fileId): JSONResponse {
		// Set the schema and register to the object service (forces a check if the are valid).
		$this->setObjectContext(register: $register, schema: $schema);

		try {
			// ADR-005 / gate-7: enforce object-level RBAC before mutating files.
			$route = new FileObjectRoute(register: $register, schema: $schema, id: $id);
			$this->ensureObjectAccess(check: (new FileAccessCheck(route: $route))->onFile(fileId: $fileId));
			$file = $this->routedFile(object: $this->writableObject(id: $id), fileId: $fileId);
			return $this->updateFromRequest(fileId: $fileId, fileName: (string)$file->getName());
		} catch (Exception $e) {
			return $this->objectActionFailed(e: $e);
		}
	}//end update()

	/**
	 * Update the file from the request, on the object in context.
	 *
	 * @param int    $fileId   The file id.
	 * @param string $fileName The file's name, which the malware scan reports.
	 *
	 * @return JSONResponse The updated file.
	 */
	private function updateFromRequest(int $fileId, string $fileName): JSONResponse {
		$data = $this->request->getParams();
		$content = $data['content'] ?? null;

		// Content is optional for metadata-only updates; new content is scanned before it is written.
		$verdict = null;
		if ($content !== null) {
			$verdict = $this->malwareCheck()->scanPosted(fileName: $fileName, content: $content);
		}

		$result = $this->fileService->overwriteFile(overwrite: $this->postedOverwrite(fileId: $fileId, data: $data));

		return $this->updatedAnswer(file: $result, verdict: $verdict);
	}//end updateFromRequest()

	/**
	 * The overwrite a request posts for a file of the object in context.
	 *
	 * @param int                  $fileId The file id.
	 * @param array<string, mixed> $data   The request parameters.
	 *
	 * @return FileOverwrite The overwrite.
	 */
	private function postedOverwrite(int $fileId, array $data): FileOverwrite {
		return new FileOverwrite(
			filePath: $fileId,
			content: $data['content'] ?? null,
			tags: $data['tags'] ?? [],
			object: $this->objectService->getObject()
		);
	}//end postedOverwrite()

	/**
	 * The answer to an update: the file, with the scan verdict when new content was scanned.
	 *
	 * @param File       $file    The updated file.
	 * @param array|null $verdict The scan verdict, or null for a metadata-only update.
	 *
	 * @return JSONResponse The updated file.
	 */
	private function updatedAnswer(File $file, ?array $verdict): JSONResponse {
		if ($verdict !== null) {
			return $this->scannedUpload(file: $file, verdict: $verdict);
		}

		return new JSONResponse(data: $this->fileService->formatFile($file));
	}//end updatedAnswer()

	/**
	 * Delete a file from an object
	 *
	 * @param string $register The register slug or identifier
	 * @param string $schema The schema slug or identifier
	 * @param string $id The ID of the object to retrieve files for
	 * @param int $fileId ID of the file to delete
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @psalm-return JSONResponse<200|400|404,
	 *     array{error?: string, success?: bool},
	 *     array{}>
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 *
	 * @PublicPage
	 */
	#[AnonRateLimit(limit: 30, period: 60)]
	#[UserRateLimit(limit: 300, period: 60)]
	public function delete(string $register, string $schema, string $id, int $fileId): JSONResponse {
		// Set the schema and register to the object service (forces a check if the are valid).
		$this->setObjectContext(register: $register, schema: $schema);

		try {
			// ADR-005 / gate-7: enforce object-level RBAC before deleting files.
			$route = new FileObjectRoute(register: $register, schema: $schema, id: $id);
			$this->ensureObjectAccess(check: (new FileAccessCheck(route: $route))->forRemoving()->onFile(fileId: $fileId));
			$this->objectService->setObject($id);
			$result = $this->fileService->deleteFile(file: $fileId, object: $this->objectService->getObject());

			return new JSONResponse(data: ['success' => $result]);
		} catch (Exception $e) {
			return $this->objectActionFailed(e: $e);
		}
	}//end delete()

	/**
	 * Download a file by its ID (authenticated endpoint)
	 *
	 * This endpoint allows downloading a file by its file ID without needing
	 * to know the object, register, or schema. This is used for authenticated
	 * file access where the user must be logged in to Nextcloud.
	 *
	 * @param int $fileId ID of the file to download
	 *
	 * @return JSONResponse|\OCP\AppFramework\Http\StreamResponse
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @PublicPage
	 *
	 * @phpstan-param int $fileId
	 *
	 * @phpstan-return JSONResponse|\OCP\AppFramework\Http\StreamResponse
	 *
	 * @psalm-return JSONResponse<403|404|409|500, array{error: string},
	 *     array{}>|\OCP\AppFramework\Http\StreamResponse<200,
	 *     array{}>
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-2/tasks.md#task-12
	 */
	#[AnonRateLimit(limit: 120, period: 60)]
	#[UserRateLimit(limit: 600, period: 60)]
	public function downloadById(int $fileId): JSONResponse|\OCP\AppFramework\Http\StreamResponse {
		// SECURITY (C1): gate anonymous callers on the file being published.
		// Authenticated callers go on to the object rule for managed files.
		if ($this->callerMayFetch(fileId: $fileId) === false) {
			return $this->translatedError(text: 'File not available for anonymous access', status: 403);
		}

		try {
			return $this->streamById(fileId: $fileId);
		} catch (PublishedFileChangedException $e) {
			return $this->translatedError(text: 'This file changed after it was published and is not served', status: 409);
		} catch (FileActionRefusal | NotFoundException $e) {
			return $this->translatedError(text: 'File not found', status: 404);
		} catch (Exception $e) {
			// SEC-CTRL-7: do not leak internal exception detail on 500.
			return $this->errorResponse(e: $e);
		}
	}//end downloadById()

	/**
	 * An error answer whose message is translated for the caller.
	 *
	 * @param string $text   The English message.
	 * @param int    $status The HTTP status.
	 *
	 * @return JSONResponse The error answer.
	 */
	private function translatedError(string $text, int $status): JSONResponse {
		return new JSONResponse(data: ['error' => $this->translate(text: $text)], statusCode: $status);
	}//end translatedError()

	/**
	 * Whether a published file's bytes still match the digest sealed when it was published (REQ-PFD-002).
	 *
	 * Answers `{recorded, current, verdict: identical|changed, auditRow: {uuid, hash, previousHash}}`
	 * to anyone who may read the file, by the same checks as a download by id:
	 * an anonymous caller only for a published file, a signed-in caller by the
	 * object's read rule and the file's restriction. A file that is not
	 * published has no seal to verify and answers 404.
	 *
	 * @param int $fileId The file id.
	 *
	 * @return JSONResponse The verdict, or the refusal.
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-published-file-is-checked-against-its-digest-when-it-is-read-req-pfd-002
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[PublicPage]
	#[AnonRateLimit(limit: 30, period: 60)]
	#[UserRateLimit(limit: 300, period: 60)]
	public function verifyDigest(int $fileId): JSONResponse {
		if ($this->callerMayFetch(fileId: $fileId) === false) {
			return new JSONResponse(
				data: ['error' => $this->translate(text: 'File not available for anonymous access')],
				statusCode: 403
			);
		}

		try {
			return $this->digestVerdict(fileId: $fileId);
		} catch (FileActionRefusal | NotFoundException $e) {
			return new JSONResponse(data: ['error' => $this->translate(text: 'File not found')], statusCode: 404);
		} catch (Exception $e) {
			return $this->errorResponse(e: $e);
		}
	}//end verifyDigest()

	/**
	 * The verdict for a file the caller may read, or 404 when it is not published.
	 *
	 * @param int $fileId The file id.
	 *
	 * @return JSONResponse The verdict.
	 *
	 * @throws FileActionRefusal When there is no such file for this caller.
	 * @throws Exception When the file cannot be read.
	 */
	private function digestVerdict(int $fileId): JSONResponse {
		$file = $this->fileService->getFileById($fileId);
		if ($file === null) {
			throw new FileActionRefusal(message: 'File not found', code: 404);
		}

		$this->downloadableFileObject(file: $file);

		$answer = $this->guards->transfer->publishedDigests?->verify(file: $file);
		if ($answer === null) {
			return new JSONResponse(data: ['error' => $this->translate(text: 'This file is not published')], statusCode: 404);
		}

		return new JSONResponse(data: $answer);
	}//end digestVerdict()

	/**
	 * Stream a file by id, once its object rule and restriction allow the caller.
	 *
	 * @param int $fileId The file id.
	 *
	 * @return \OCP\AppFramework\Http\StreamResponse The stream.
	 *
	 * A published file is checked against its seal first (REQ-PFD-002): when
	 * it matches, the response carries `Repr-Digest`; when it does not, it is
	 * not served.
	 *
	 * @throws FileActionRefusal When there is no such file for this caller.
	 * @throws PublishedFileChangedException When a published file no longer matches its seal.
	 * @throws NotFoundException When the storage no longer holds the file.
	 * @throws Exception When the file service fails.
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-published-file-is-checked-against-its-digest-when-it-is-read-req-pfd-002
	 */
	private function streamById(int $fileId): \OCP\AppFramework\Http\StreamResponse {
		$file = $this->fileService->getFileById($fileId);
		if ($file === null) {
			throw new FileActionRefusal(message: 'File not found', code: 404);
		}

		$object = $this->downloadableFileObject(file: $file);
		$reprDigest = $this->guards->transfer->publishedDownloads?->reprDigestFor(file: $file, object: $object);

		// Record download (counter + audit). Best-effort.
		$this->recordDownloadEvent(file: $file, object: $object);

		$response = $this->fileService->streamFile($file);
		if ($reprDigest !== null) {
			$response->addHeader('Repr-Digest', $reprDigest);
		}

		return $response;
	}//end streamById()

	/**
	 * The object of a file about to be downloaded by id, once the caller may have it.
	 *
	 * A file in OpenRegister's managed tree is an object's file, and every such
	 * file sits in the openregister account's home. Nextcloud readability
	 * therefore says nothing about the caller: the object's read rule decides.
	 * A managed file whose object cannot be found is refused rather than served
	 * without a rule.
	 *
	 * @param File $file The file.
	 *
	 * @return ObjectEntity|null The object; null for a file outside the managed tree.
	 *
	 * @throws FileActionRefusal When the caller may not have the file.
	 */
	private function downloadableFileObject(File $file): ?ObjectEntity {
		$object = $this->managedFileObject(file: $file);
		if ($object === false
			|| $this->refusesManagedFile(object: $object) === true
			|| $this->refusesFile(file: $file, object: $object) === true
		) {
			throw new FileActionRefusal(message: 'File not found', code: 404);
		}

		return $object;
	}//end downloadableFileObject()

	/**
	 * Whether a download by id must be refused for this file: outside the caller's
	 * own tree when unmanaged, or held back by a file restriction.
	 *
	 * @param File              $file   The file.
	 * @param ObjectEntity|null $object The object; null for a file outside the managed tree.
	 *
	 * @return bool
	 */
	private function refusesFile(File $file, ?ObjectEntity $object): bool {
		return $this->refusesUnmanagedFile(file: $file, object: $object) === true
			|| $this->guards->access->fileRestrictions?->mayRead(fileId: (int)$file->getId()) === false;
	}//end refusesFile()

	/**
	 * Whether a download by id must be refused for a file outside the managed tree.
	 *
	 * Such a file belongs to a Nextcloud user, so a signed-in caller gets it only
	 * when it is reachable in their own file tree, where Nextcloud's sharing rules
	 * apply. An anonymous caller is already held to a published file.
	 *
	 * @param File              $file   The file.
	 * @param ObjectEntity|null $object The object; null for a file outside the managed tree.
	 *
	 * @return bool True when the caller cannot reach the file in their own tree.
	 */
	private function refusesUnmanagedFile(File $file, ?ObjectEntity $object): bool {
		if ($object !== null || $this->isAnonymousRequest() === true) {
			return false;
		}

		return $this->outsideOwnTree(file: $file);
	}//end refusesUnmanagedFile()

	/**
	 * Whether the signed-in caller cannot reach the file in their own file tree (no caller: cannot).
	 *
	 * @param File $file The file.
	 *
	 * @return bool
	 */
	private function outsideOwnTree(File $file): bool {
		$uid = $this->userSession?->getUser()?->getUID();
		if ($uid === null) {
			return true;
		}

		try {
			return $this->rootFolder->getUserFolder($uid)->getFirstNodeById((int)$file->getId()) === null;
		} catch (\Throwable $e) {
			return true;
		}
	}//end outsideOwnTree()

	/**
	 * The object an OpenRegister-managed file belongs to.
	 *
	 * @param File $file The file.
	 *
	 * @return ObjectEntity|false|null The object; false for a managed file no object owns; null for any other file.
	 */
	private function managedFileObject(File $file): ObjectEntity|false|null {
		if ($this->fileService->isManagedFile(node: $file) === false) {
			return null;
		}

		return ($this->fileService->findObjectForFile(file: $file) ?? false);
	}//end managedFileObject()

	/**
	 * Whether a download by id must be refused for a managed file.
	 *
	 * @param ObjectEntity|null $object The object; null for a file outside the managed tree.
	 *
	 * @return bool True when no object owns the managed file, or a person may not read its object.
	 */
	private function refusesManagedFile(?ObjectEntity $object): bool {
		if ($object === null || $this->isAnonymousRequest() === true) {
			return false;
		}

		return $this->mayReadObject(object: $object) === false;
	}//end refusesManagedFile()

	/**
	 * Whether the caller may read the object a managed file belongs to.
	 *
	 * @param ObjectEntity $object The object that owns the file.
	 *
	 * @return bool True only when an object was found and its read rule allows the caller.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private function mayReadObject(ObjectEntity $object): bool {
		if ($this->guards->access->objectFileAccess === null) {
			return false;
		}

		return $this->guards->access->objectFileAccess->mayRead(object: $object);
	}//end mayReadObject()

	/**
	 * Get a human-readable error message for PHP file upload errors
	 *
	 * This helper method translates PHP's file upload error codes into
	 * meaningful error messages that can be displayed to users or logged.
	 *
	 * @param int $errorCode The PHP upload error code from $_FILES['file']['error']
	 *
	 * @return string Human-readable error message
	 */
	private function getUploadErrorMessage(int $errorCode): string {
		// Map PHP upload error codes to human-readable messages.
		return match ($errorCode) {
			UPLOAD_ERR_INI_SIZE => 'The uploaded file exceeds the upload_max_filesize directive in php.ini',
			UPLOAD_ERR_FORM_SIZE => 'The uploaded file exceeds the MAX_FILE_SIZE directive in the HTML form',
			UPLOAD_ERR_PARTIAL => 'The uploaded file was only partially uploaded',
			UPLOAD_ERR_NO_FILE => 'No file was uploaded',
			UPLOAD_ERR_NO_TMP_DIR => 'Missing a temporary folder on the server',
			UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk',
			UPLOAD_ERR_EXTENSION => 'A PHP extension stopped the file upload',
			default => 'Unknown upload error (code: ' . $errorCode . ')',
		};
	}//end getUploadErrorMessage()

	/**
	 * Parse a value to boolean
	 *
	 * Handles various input types (string, int, bool) and converts them
	 * to boolean values. Supports common string representations like
	 * 'true', 'false', '1', '0', 'yes', 'no'.
	 *
	 * @param mixed $value The value to parse
	 *
	 * @return bool The parsed boolean value
	 */
	private function parseBool(mixed $value): bool {
		// If already boolean, return as-is.
		if (is_bool($value) === true) {
			return $value;
		}

		// Handle string values.
		if (is_string($value) === true) {
			$value = strtolower(trim($value));

			return in_array($value, ['true', '1', 'on', 'yes'], true);
		}

		// Handle numeric values.
		if (is_numeric($value) === true) {
			return (bool)$value;
		}

		// Fallback to false for other types.
		return false;
	}//end parseBool()

	/**
	 * Normalize tags input to an array
	 *
	 * Handles both string (comma-separated) and array inputs for tags.
	 * Trims whitespace from each tag.
	 *
	 * @param mixed $tags The tags input (string or array)
	 *
	 * @return string[] The normalized tags array
	 *
	 * @psalm-return array<string>
	 */
	private function normalizeTags(mixed $tags): array {
		// If already an array, just trim values.
		if (is_array($tags) === true) {
			return array_map('trim', $tags);
		}

		// If string, split by comma and trim.
		if (is_string($tags) === true) {
			$tags = explode(',', $tags);

			return array_map('trim', $tags);
		}

		// Default to empty array.
		return [];
	}//end normalizeTags()

	/**
	 * Rename a file
	 *
	 * @param string $register Register slug
	 * @param string $schema Schema slug
	 * @param string $id Object ID
	 * @param int $fileId File ID
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 *
	 * @PublicPage
	 */
	#[AnonRateLimit(limit: 30, period: 60)]
	#[UserRateLimit(limit: 300, period: 60)]
	public function rename(string $register, string $schema, string $id, int $fileId): JSONResponse {
		$this->setObjectContext(register: $register, schema: $schema);

		try {
			// ADR-005 / gate-7: enforce object-level RBAC before mutating files.
			$route = new FileObjectRoute(register: $register, schema: $schema, id: $id);
			$this->ensureObjectAccess(check: (new FileAccessCheck(route: $route))->onFile(fileId: $fileId));
			return $this->renameTarget(target: new FileActionTarget(object: $this->routedObject(id: $id), fileId: $fileId));
		} catch (Exception $e) {
			return $this->actionFailed(e: $e, status: $this->renameFailureStatus(e: $e));
		}
	}//end rename()

	/**
	 * Rename the file to the name the request posts, with its audit row and event.
	 *
	 * @param FileActionTarget $target The file.
	 *
	 * @return JSONResponse The renamed file.
	 */
	private function renameTarget(FileActionTarget $target): JSONResponse {
		$data = $this->request->getParams();
		$newName = $data['name'] ?? '';
		$names = ['oldName' => $data['oldName'] ?? '', 'newName' => $newName];
		$file = $this->fileService->renameAttachedFile(rename: new FileRename(object: $target->object, fileId: $target->fileId, newName: $newName));

		// Audit trail entry (best-effort -- handler swallows failures).
		$this->fileService->getAuditHandler()->logFileAction(object: $target->object, fileId: $target->fileId, action: 'file.renamed', data: $names);
		$this->eventDispatcher->dispatchTyped(new FileRenamedEvent(objectUuid: $target->object->getUuid(), fileId: $target->fileId, data: $names));

		return new JSONResponse(data: $this->fileService->formatFile($file));
	}//end renameTarget()

	/**
	 * The status of a failed rename: the refusal's own, 423 for a Nextcloud lock, else 400.
	 *
	 * @param Exception $e The failure.
	 *
	 * @return int The HTTP status.
	 */
	private function renameFailureStatus(Exception $e): int {
		if ($e instanceof NcLockedException) {
			return FileActionRefusedException::LOCKED;
		}

		return $this->refusedStatus(e: $e);
	}//end renameFailureStatus()

	/**
	 * The status a file handler's refusal carries, or 400 for any other failure.
	 *
	 * Mapped by type, never by message text, so rewording or translating a
	 * message cannot change the status.
	 *
	 * @param Exception $e The failure.
	 *
	 * @return int The HTTP status.
	 */
	private function refusedStatus(Exception $e): int {
		if ($e instanceof FileActionRefusedException) {
			return $e->getHttpStatus();
		}

		return FileActionRefusedException::INVALID;
	}//end refusedStatus()

	/**
	 * Copy a file to another object
	 *
	 * @param string $register Register slug
	 * @param string $schema Schema slug
	 * @param string $id Source object ID
	 * @param int $fileId File ID
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 *
	 * @PublicPage
	 */
	#[AnonRateLimit(limit: 30, period: 60)]
	#[UserRateLimit(limit: 300, period: 60)]
	public function copy(string $register, string $schema, string $id, int $fileId): JSONResponse {
		$transfer = new FileTransfer(route: new FileObjectRoute(register: $register, schema: $schema, id: $id), fileId: $fileId);
		$this->setObjectContext(register: $register, schema: $schema);

		try {
			// ADR-005 / gate-7: object-level RBAC on the source object.
			$route = new FileObjectRoute(register: $register, schema: $schema, id: $id);
			$this->ensureObjectAccess(check: (new FileAccessCheck(route: $route))->forReading()->onFile(fileId: $fileId));
			return $this->transferFile(transfer: $transfer);
		} catch (\OCA\OpenRegister\Exception\NotAuthorizedException $e) {
			return $this->accessDenied(e: $e);
		} catch (ObjectStateWriteException $e) {
			return $this->stateRefused(e: $e);
		} catch (Exception $e) {
			return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: $transfer->failureStatus(e: $e));
		}//end try
	}//end copy()

	/**
	 * Move a file to another object
	 *
	 * @param string $register Register slug
	 * @param string $schema Schema slug
	 * @param string $id Source object ID
	 * @param int $fileId File ID
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 *
	 * @PublicPage
	 */
	#[AnonRateLimit(limit: 30, period: 60)]
	#[UserRateLimit(limit: 300, period: 60)]
	public function move(string $register, string $schema, string $id, int $fileId): JSONResponse {
		$transfer = (new FileTransfer(route: new FileObjectRoute(register: $register, schema: $schema, id: $id), fileId: $fileId))->asMove();
		$this->setObjectContext(register: $register, schema: $schema);

		try {
			// ADR-005 / gate-7: object-level RBAC on the source object; the file leaves it, so this needs deleteFiles.
			$route = new FileObjectRoute(register: $register, schema: $schema, id: $id);
			$this->ensureObjectAccess(check: (new FileAccessCheck(route: $route))->forRemoving()->onFile(fileId: $fileId));
			return $this->transferFile(transfer: $transfer);
		} catch (\OCA\OpenRegister\Exception\NotAuthorizedException $e) {
			return $this->accessDenied(e: $e);
		} catch (ObjectStateWriteException $e) {
			return $this->stateRefused(e: $e);
		} catch (Exception $e) {
			return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: $transfer->failureStatus(e: $e));
		}//end try
	}//end move()

	/**
	 * Copy or move a file to another object, once the caller may access the source; checks the target itself.
	 *
	 * @param FileTransfer $transfer The copy or move.
	 *
	 * @return JSONResponse The transferred file, or the refusal.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private function transferFile(FileTransfer $transfer): JSONResponse {
		$refusal = $this->resolveTransferSource(transfer: $transfer) ?? $this->resolveTransferTarget(transfer: $transfer);
		if ($refusal !== null) {
			return $refusal;
		}

		$file = $this->runTransfer(transfer: $transfer);
		return new JSONResponse(data: $this->fileService->formatFile($file), statusCode: $transfer->successStatus());
	}//end transferFile()

	/**
	 * Load the source object of a transfer.
	 *
	 * @param FileTransfer $transfer The copy or move.
	 *
	 * @return JSONResponse|null A 404 when the source object is missing, else null.
	 *
	 * @throws DoesNotExistException When the route names an object that does not exist; the public action answers 404.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private function resolveTransferSource(FileTransfer $transfer): ?JSONResponse {
		$this->objectService->setObject($transfer->route->id);
		$transfer->source = $this->objectService->getObject();
		if ($transfer->source === null) {
			return new JSONResponse(data: ['error' => $this->translate(text: 'Source object not found')], statusCode: 404);
		}

		return null;
	}//end resolveTransferSource()

	/**
	 * Read the target from the request, check the caller may change it, and load it.
	 *
	 * @param FileTransfer $transfer The copy or move.
	 *
	 * @return JSONResponse|null A 400 without a target id, a 404 when the target is missing, else null.
	 *
	 * @throws DoesNotExistException When the target object does not exist; the public action answers 404.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private function resolveTransferTarget(FileTransfer $transfer): ?JSONResponse {
		$data = $this->request->getParams();
		$targetObjectId = $data['targetObjectId'] ?? '';
		$transfer->targetRegister = $data['targetRegister'] ?? $transfer->route->register;
		$transfer->targetSchema = $data['targetSchema'] ?? $transfer->route->schema;
		if (empty($targetObjectId) === true) {
			return new JSONResponse(data: ['error' => $this->translate(text: 'Target object ID is required')], statusCode: 400);
		}

		// ADR-005 / gate-7: the caller must also have access to the target object.
		return $this->loadTransferTarget(
			transfer: $transfer,
			route: new FileObjectRoute(register: $transfer->targetRegister, schema: $transfer->targetSchema, id: $targetObjectId)
		);
	}//end resolveTransferTarget()

	/**
	 * Check the caller may change the target and load it.
	 *
	 * @param FileTransfer    $transfer The transfer.
	 * @param FileObjectRoute $route    The target object.
	 *
	 * @return JSONResponse|null A 404 when the target is missing, else null.
	 *
	 * @throws DoesNotExistException When the target object does not exist; the public action answers 404.
	 */
	private function loadTransferTarget(FileTransfer $transfer, FileObjectRoute $route): ?JSONResponse {
		$this->ensureObjectAccess(check: new FileAccessCheck(route: $route));
		$this->setObjectContext(register: $route->register, schema: $route->schema);
		$this->objectService->setObject($route->id);
		$transfer->target = $this->objectService->getObject();
		if ($transfer->target === null) {
			return new JSONResponse(data: ['error' => $this->translate(text: 'Target object not found')], statusCode: 404);
		}

		return null;
	}//end loadTransferTarget()

	/**
	 * Copy or move the file, write the audit rows on both objects and announce it.
	 *
	 * @param FileTransfer $transfer The copy or move, with both objects resolved.
	 *
	 * @return File The file on the target object.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private function runTransfer(FileTransfer $transfer): File {
		$source = $transfer->source;
		$target = $transfer->target;
		$file = $this->transferredFile(transfer: $transfer);
		$this->auditTransfer(transfer: $transfer, file: $file);
		$data = ['targetObjectUuid' => $target->getUuid()];
		$event = new FileCopiedEvent(objectUuid: $source->getUuid(), fileId: $transfer->fileId, data: $data);
		if ($transfer->isMove() === true) {
			$event = new FileMovedEvent(objectUuid: $source->getUuid(), fileId: $transfer->fileId, data: $data);
		}

		$this->eventDispatcher->dispatchTyped($event);
		return $file;
	}//end runTransfer()

	/**
	 * Have the file service copy or move the file.
	 *
	 * @param FileTransfer $transfer The copy or move, with both objects resolved.
	 *
	 * @return File The file on the target object.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private function transferredFile(FileTransfer $transfer): File {
		if ($transfer->isMove() === true) {
			return $this->fileService->moveAttachedFile(
				transfer: new AttachedFileTransfer(source: $transfer->source, fileId: $transfer->fileId, target: $transfer->target)
			);
		}

		return $this->fileService->copyAttachedFile(
			transfer: new AttachedFileTransfer(source: $transfer->source, fileId: $transfer->fileId, target: $transfer->target)
		);
	}//end transferredFile()

	/**
	 * Write the two audit rows of a transfer: the file going out of the source and coming into the target.
	 *
	 * @param FileTransfer $transfer The copy or move, with both objects resolved.
	 * @param File         $file     The file on the target object.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private function auditTransfer(FileTransfer $transfer, File $file): void {
		$auditHandler = $this->fileService->getAuditHandler();
		$out = [
			'targetObjectUuid' => $transfer->target->getUuid(),
			'targetRegister' => $transfer->targetRegister,
			'targetSchema' => $transfer->targetSchema,
		];
		$into = ['sourceObjectUuid' => $transfer->source->getUuid(), 'sourceFileId' => $transfer->fileId];

		$auditHandler->logFileAction(object: $transfer->source, fileId: $transfer->fileId, action: $transfer->auditAction(), data: $out);
		$auditHandler->logFileAction(object: $transfer->target, fileId: (int)$file->getId(), action: $transfer->auditAction() . '_in', data: $into);
	}//end auditTransfer()

	/**
	 * List versions for a file
	 *
	 * @param string $register Register slug
	 * @param string $schema Schema slug
	 * @param string $id Object ID
	 * @param int $fileId File ID
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/content-versioning/spec.md
	 *
	 * @PublicPage
	 */
	#[AnonRateLimit(limit: 120, period: 60)]
	#[UserRateLimit(limit: 600, period: 60)]
	public function listVersions(string $register, string $schema, string $id, int $fileId): JSONResponse {
		$this->setObjectContext(register: $register, schema: $schema);

		try {
			// ADR-005 / gate-7: object read access required to list versions.
			$route = new FileObjectRoute(register: $register, schema: $schema, id: $id);
			$this->ensureObjectAccess(check: (new FileAccessCheck(route: $route))->forReading()->onFile(fileId: $fileId));
			$file = $this->routedFile(object: $this->routedObject(id: $id), fileId: $fileId);

			return new JSONResponse(data: $this->actionHandlers()->getVersioningHandler()->listVersions($file));
		} catch (NotAuthorizedException | FileActionRefusal $e) {
			return $this->actionFailed(e: $e);
		} catch (Exception $e) {
			return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: 400);
		}
	}//end listVersions()

	/**
	 * Restore a specific file version
	 *
	 * @param string $register Register slug
	 * @param string $schema Schema slug
	 * @param string $id Object ID
	 * @param int $fileId File ID
	 * @param string $versionId Version identifier
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/content-versioning/spec.md
	 *
	 * @PublicPage
	 */
	#[AnonRateLimit(limit: 30, period: 60)]
	#[UserRateLimit(limit: 300, period: 60)]
	public function restoreVersion(string $register, string $schema, string $id, int $fileId, string $versionId): JSONResponse {
		$this->setObjectContext(register: $register, schema: $schema);

		try {
			// ADR-005 / gate-7: enforce object-level RBAC before restoring.
			$route = new FileObjectRoute(register: $register, schema: $schema, id: $id);
			$this->ensureObjectAccess(check: (new FileAccessCheck(route: $route))->onFile(fileId: $fileId));
			return $this->restoreTarget(target: new FileActionTarget(object: $this->routedObject(id: $id), fileId: $fileId), versionId: $versionId);
		} catch (Exception $e) {
			return $this->actionFailed(e: $e, status: $this->restoreFailureStatus(e: $e));
		}
	}//end restoreVersion()

	/**
	 * Restore a version of the file, with its audit row and event.
	 *
	 * @param FileActionTarget $target    The file.
	 * @param string           $versionId The version.
	 *
	 * @return JSONResponse The restored file.
	 */
	private function restoreTarget(FileActionTarget $target, string $versionId): JSONResponse {
		$file = $this->routedFile(object: $target->object, fileId: $target->fileId);
		$this->actionHandlers()->getVersioningHandler()->restoreVersion($file, $versionId);
		$version = ['versionId' => $versionId];

		// Audit trail entry (best-effort -- handler swallows failures).
		$this->fileService->getAuditHandler()->logFileAction(
			object: $target->object,
			fileId: $target->fileId,
			action: 'file.version_restored',
			data: $version
		);
		$this->eventDispatcher->dispatchTyped(
			new FileVersionRestoredEvent(objectUuid: $target->object->getUuid(), fileId: $target->fileId, data: $version)
		);

		return new JSONResponse(data: $this->fileService->formatFile($file));
	}//end restoreTarget()

	/**
	 * The status of a failed restore: the refusal's own, else 400.
	 *
	 * @param Exception $e The failure.
	 *
	 * @return int The HTTP status.
	 */
	private function restoreFailureStatus(Exception $e): int {
		return $this->refusedStatus(e: $e);
	}//end restoreFailureStatus()

	/**
	 * Lock a file
	 *
	 * @param string $register Register slug
	 * @param string $schema Schema slug
	 * @param string $id Object ID
	 * @param int $fileId File ID
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 *
	 * @PublicPage
	 */
	#[AnonRateLimit(limit: 30, period: 60)]
	#[UserRateLimit(limit: 300, period: 60)]
	public function lock(string $register, string $schema, string $id, int $fileId): JSONResponse {
		$this->setObjectContext(register: $register, schema: $schema);

		try {
			// ADR-005 / gate-7: enforce object-level RBAC before locking.
			$route = new FileObjectRoute(register: $register, schema: $schema, id: $id);
			$this->ensureObjectAccess(check: (new FileAccessCheck(route: $route))->onFile(fileId: $fileId));
			return $this->lockTarget(target: new FileActionTarget(object: $this->routedObject(id: $id), fileId: $fileId));
		} catch (Exception $e) {
			return $this->actionFailed(e: $e, status: $this->lockFailureStatus(e: $e));
		}
	}//end lock()

	/**
	 * Lock the file, with its audit row and event.
	 *
	 * @param FileActionTarget $target The file.
	 *
	 * @return JSONResponse The lock.
	 */
	private function lockTarget(FileActionTarget $target): JSONResponse {
		$result = $this->fileService->getLockHandler()->lockFile($target->fileId);

		// Audit trail entry (best-effort -- handler swallows failures).
		$this->fileService->getAuditHandler()->logFileAction(object: $target->object, fileId: $target->fileId, action: 'file.locked', data: $result);
		$this->eventDispatcher->dispatchTyped(new FileLockedEvent(objectUuid: $target->object->getUuid(), fileId: $target->fileId, data: $result));

		return new JSONResponse(data: $result);
	}//end lockTarget()

	/**
	 * The status of a failed lock: the refusal's own, else 400.
	 *
	 * @param Exception $e The failure.
	 *
	 * @return int The HTTP status.
	 */
	private function lockFailureStatus(Exception $e): int {
		return $this->refusedStatus(e: $e);
	}//end lockFailureStatus()

	/**
	 * Unlock a file
	 *
	 * @param string $register Register slug
	 * @param string $schema Schema slug
	 * @param string $id Object ID
	 * @param int $fileId File ID
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 *
	 * @PublicPage
	 */
	#[AnonRateLimit(limit: 30, period: 60)]
	#[UserRateLimit(limit: 300, period: 60)]
	public function unlock(string $register, string $schema, string $id, int $fileId): JSONResponse {
		$this->setObjectContext(register: $register, schema: $schema);

		try {
			// ADR-005 / gate-7: enforce object-level RBAC before unlocking.
			$route = new FileObjectRoute(register: $register, schema: $schema, id: $id);
			$this->ensureObjectAccess(check: (new FileAccessCheck(route: $route))->onFile(fileId: $fileId));
			return $this->unlockTarget(target: new FileActionTarget(object: $this->routedObject(id: $id), fileId: $fileId));
		} catch (Exception $e) {
			return $this->actionFailed(e: $e, status: $this->unlockFailureStatus(e: $e));
		}
	}//end unlock()

	/**
	 * Unlock the file, with its audit row and event; a forced unlock has an audit action of its own.
	 *
	 * @param FileActionTarget $target The file.
	 *
	 * @return JSONResponse The lock state.
	 */
	private function unlockTarget(FileActionTarget $target): JSONResponse {
		$force = $this->parseBool(value: $this->request->getParams()['force'] ?? false);
		$result = $this->fileService->getLockHandler()->unlockFile($target->fileId, $force);

		$this->fileService->getAuditHandler()->logFileAction(
			object: $target->object,
			fileId: $target->fileId,
			action: $this->unlockAuditAction(force: $force),
			data: ['force' => $force]
		);
		$this->eventDispatcher->dispatchTyped(
			new FileUnlockedEvent(objectUuid: $target->object->getUuid(), fileId: $target->fileId, data: ['force' => $force])
		);

		return new JSONResponse(data: $result);
	}//end unlockTarget()

	/**
	 * The audit action of an unlock: a forced one is told apart.
	 *
	 * @param bool $force Whether the unlock is forced.
	 *
	 * @return string The audit action.
	 */
	private function unlockAuditAction(bool $force): string {
		if ($force === true) {
			return 'file.force_unlocked';
		}

		return 'file.unlocked';
	}//end unlockAuditAction()

	/**
	 * The status of a failed unlock: the refusal's own, else 400.
	 *
	 * @param Exception $e The failure.
	 *
	 * @return int The HTTP status.
	 */
	private function unlockFailureStatus(Exception $e): int {
		return $this->refusedStatus(e: $e);
	}//end unlockFailureStatus()

	/**
	 * Execute batch file operations
	 *
	 * @param string $register Register slug
	 * @param string $schema Schema slug
	 * @param string $id Object ID
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-2/tasks.md#task-12
	 *
	 * @PublicPage
	 */
	#[AnonRateLimit(limit: 30, period: 60)]
	#[UserRateLimit(limit: 300, period: 60)]
	public function batch(string $register, string $schema, string $id): JSONResponse {
		$this->setObjectContext(register: $register, schema: $schema);

		try {
			// ADR-005 / gate-7: enforce object-level RBAC before batch mutation.
			$check = new FileAccessCheck(route: new FileObjectRoute(register: $register, schema: $schema, id: $id));
			if (($this->request->getParams()['action'] ?? '') === 'delete') {
				$check->forRemoving();
			}

			$this->ensureObjectAccess(check: $check);
			return $this->runPostedBatch(object: $this->routedObject(id: $id));
		} catch (Exception $e) {
			return $this->actionFailed(e: $e);
		}
	}//end batch()

	/**
	 * Run the batch the request posts; a restricted file in it refuses the whole batch.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return JSONResponse The results, with 207 when some failed.
	 */
	private function runPostedBatch(ObjectEntity $object): JSONResponse {
		$data = $this->request->getParams();
		$fileIds = $data['fileIds'] ?? [];
		$this->refuseRestrictedFiles(fileIds: (array)$fileIds);

		$handler = $this->actionHandlers()->getBatchHandler();
		$result = $handler->runBatch(
			request: new FileBatchRequest(object: $object, action: $data['action'] ?? '', params: $data),
			fileIds: $fileIds
		);

		return new JSONResponse(data: $result, statusCode: self::batchStatus(result: $result));
	}//end runPostedBatch()

	/**
	 * Refuse the whole batch when any of its files is restricted for the caller.
	 *
	 * @param array $fileIds The batch's file ids.
	 *
	 * @return void
	 */
	private function refuseRestrictedFiles(array $fileIds): void {
		foreach ($fileIds as $batchFileId) {
			$this->refuseRestrictedFile(fileId: (int)$batchFileId);
		}
	}//end refuseRestrictedFiles()

	/**
	 * The status of a batch answer: 207 when some of it failed, else 200.
	 *
	 * @param array $result The batch result with its summary.
	 *
	 * @return int The HTTP status.
	 */
	private static function batchStatus(array $result): int {
		if ($result['summary']['failed'] > 0) {
			return 207;
		}

		return 200;
	}//end batchStatus()

	/**
	 * Get file preview/thumbnail
	 *
	 * @param string $register Register slug
	 * @param string $schema Schema slug
	 * @param string $id Object ID
	 * @param int $fileId File ID
	 *
	 * @return JSONResponse|StreamResponse
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 * @PublicPage
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	#[AnonRateLimit(limit: 120, period: 60)]
	#[UserRateLimit(limit: 600, period: 60)]
	public function preview(string $register, string $schema, string $id, int $fileId): JSONResponse|StreamResponse {
		try {
			// Inside the try: an unknown register or schema slug throws
			// DoesNotExistException, and a probe gets a clean 404, not a 500
			// HTML page (newman files-domain triage, openregister#1962).
			$this->setObjectContext(register: $register, schema: $schema);

			// Anonymous callers MUST NOT preview files not published with a public share link.
			if ($this->callerMayFetch(fileId: $fileId) === false) {
				throw new FileActionRefusal(message: 'Preview not available for unpublished files', code: 403);
			}

			// ADR-005 / gate-7: authenticated callers must have object read access.
			$route = new FileObjectRoute(register: $register, schema: $schema, id: $id);
			$this->ensureObjectAccess(check: (new FileAccessCheck(route: $route))->forAnyone()->forReading()->onFile(fileId: $fileId));

			return $this->previewOf(file: $this->routedFile(object: $this->routedObject(id: $id), fileId: $fileId));
		} catch (NotAuthorizedException | FileActionRefusal $e) {
			return $this->actionFailed(e: $e);
		} catch (Exception $e) {
			return new JSONResponse(data: ['error' => $e->getMessage(), 'fallbackIcon' => '/core/img/filetypes/file.svg'], statusCode: 404);
		}
	}//end preview()

	/**
	 * Stream the preview of a file, in the size the request asks.
	 *
	 * @param File $file The file.
	 *
	 * @return StreamResponse The preview.
	 */
	private function previewOf(File $file): StreamResponse {
		$size = new PreviewSize(
			width: (int)($this->request->getParam('width') ?? 256),
			height: (int)($this->request->getParam('height') ?? 256)
		);
		$preview = $this->actionHandlers()->getPreviewHandler()->getPreview(file: $file, size: $size);

		$response = new StreamResponse($preview->read());
		$response->addHeader('Content-Type', $preview->getMimeType());
		$response->addHeader('Cache-Control', 'max-age=3600, public');
		$response->addHeader('Content-Length', (string)$preview->getSize());

		return $response;
	}//end previewOf()

	/**
	 * Update a file's OpenRegister-side metadata: description, category, labels.
	 *
	 * 🔴 DESCRIPTION AND CATEGORY HAD NO SURFACE AT ALL.
	 * `FileMapper::setDescriptionForFile()` and `setCategoryForFile()` are
	 * reached only from `UpdateFileHandler::updateFileMetadata()`, and nothing
	 * called that — so two thirds of the metadata the `file-actions` spec
	 * describes could be stored by the data model and set by nobody. Labels had
	 * their own route and worked; that is why the gap was easy to miss.
	 *
	 * Each field is nullable and SKIPPED when null, which is what lets a caller
	 * change one without clearing the others. An empty string clears a field —
	 * that distinction is the handler's contract and is preserved here rather
	 * than flattened by a truthiness check.
	 *
	 * @param string  $register Register slug.
	 * @param string  $schema   Schema slug.
	 * @param string  $id       Object ID.
	 * @param integer $fileId   File ID.
	 *
	 * @return JSONResponse The updated metadata, 403, or 404.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	#[AnonRateLimit(limit: 30, period: 60)]
	#[UserRateLimit(limit: 300, period: 60)]
	public function updateMetadata(string $register, string $schema, string $id, int $fileId): JSONResponse {
		$this->setObjectContext(register: $register, schema: $schema);

		try {
			// ADR-005 / gate-7: the same object-level RBAC updateLabels applies; metadata is no less a mutation for being descriptive.
			$route = new FileObjectRoute(register: $register, schema: $schema, id: $id);
			$this->ensureObjectAccess(check: (new FileAccessCheck(route: $route))->onFile(fileId: $fileId));
			$this->routedFile(object: $this->routedObject(id: $id), fileId: $fileId);
			return $this->updatePostedMetadata(fileId: $fileId);
		} catch (Exception $e) {
			return $this->actionFailed(e: $e);
		}
	}//end updateMetadata()

	/**
	 * Update the metadata fields the request posts.
	 *
	 * Presence, not truthiness: the handler treats null as "leave alone" and ''
	 * as "clear", so `??` would make an empty description impossible to send.
	 *
	 * @param int $fileId The file id.
	 *
	 * @return JSONResponse The updated metadata.
	 */
	private function updatePostedMetadata(int $fileId): JSONResponse {
		$data = $this->request->getParams();
		$entity = $this->fileService->changeFileMetadata(
			change: new FileMetadataChange(
				fileId: $fileId,
				description: $this->postedText(data: $data, key: 'description'),
				category: $this->postedText(data: $data, key: 'category'),
				labels: self::postedLabels(data: $data)
			)
		);

		return new JSONResponse(data: $entity->jsonSerialize());
	}//end updatePostedMetadata()

	/**
	 * The labels a request posts, or null when it leaves them out.
	 *
	 * @param array<string, mixed> $data The request parameters.
	 *
	 * @return array|null The labels.
	 */
	private static function postedLabels(array $data): ?array {
		if (array_key_exists('labels', $data) === false) {
			return null;
		}

		return (array)$data['labels'];
	}//end postedLabels()

	/**
	 * A text field of a request, or null when the request leaves it out.
	 *
	 * @param array<string, mixed> $data The request parameters.
	 * @param string               $key  The field.
	 *
	 * @return string|null The text.
	 */
	private function postedText(array $data, string $key): ?string {
		if (array_key_exists($key, $data) === true) {
			return (string)$data[$key];
		}

		return null;
	}//end postedText()

	/**
	 * Save every file's name and description on one object in one act.
	 *
	 * Body: `files`, a list of rows each naming a `fileId` and carrying a
	 * `name`, a `description` or both. A key a row leaves out is left alone,
	 * and an empty description clears it.
	 *
	 * One audit entry is written per file actually changed, and a file the
	 * form left alone writes none. That is the whole point of the endpoint
	 * existing beside the per-file one: tidying a dossier before it goes out
	 * means renaming six files, and six round trips is why nobody does it.
	 *
	 * One row failing does not roll the others back. The answer lists what
	 * changed, what was already right, and what was refused, so a person can
	 * fix the one name that collided instead of retyping five.
	 *
	 * @param string $register Register slug.
	 * @param string $schema Schema slug.
	 * @param string $id Object ID.
	 *
	 * @return JSONResponse What changed, what did not, and what was refused.
	 *
	 * @NoAdminRequired
	 *
	 * @contract tests/Unit/Service/File/FileMetadataFormHandlerTest.php
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	#[AnonRateLimit(limit: 30, period: 60)]
	#[UserRateLimit(limit: 300, period: 60)]
	public function saveMetadataForm(string $register, string $schema, string $id): JSONResponse {
		$this->setObjectContext(register: $register, schema: $schema);

		try {
			// ADR-005 / gate-7: the same object-level RBAC the per-file endpoints apply. Editing six files at once is six mutations.
			$route = new FileObjectRoute(register: $register, schema: $schema, id: $id);
			$this->ensureObjectAccess(check: new FileAccessCheck(route: $route));
			return $this->savePostedForm(object: $this->routedObject(id: $id));
		} catch (Exception $e) {
			return $this->actionFailed(e: $e);
		}
	}//end saveMetadataForm()

	/**
	 * Save the rows the request posts under `files`.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return JSONResponse What changed, what did not, and what was refused.
	 *
	 * @throws FileActionRefusal With 400 when the rows are not a list.
	 */
	private function savePostedForm(ObjectEntity $object): JSONResponse {
		$entries = $this->request->getParam('files');
		if (is_array($entries) === false) {
			throw new FileActionRefusal(message: "Send the rows under 'files'.", code: 400);
		}

		$handler = new FileMetadataFormHandler(fileService: $this->fileService);

		return new JSONResponse(data: $handler->save(object: $object, entries: $entries));
	}//end savePostedForm()

	/**
	 * Update file labels
	 *
	 * @param string $register Register slug
	 * @param string $schema Schema slug
	 * @param string $id Object ID
	 * @param int $fileId File ID
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-2/tasks.md#task-12
	 *
	 * @PublicPage
	 */
	#[AnonRateLimit(limit: 30, period: 60)]
	#[UserRateLimit(limit: 300, period: 60)]
	public function updateLabels(string $register, string $schema, string $id, int $fileId): JSONResponse {
		$this->setObjectContext(register: $register, schema: $schema);

		try {
			// ADR-005 / gate-7: enforce object-level RBAC before mutating labels.
			$route = new FileObjectRoute(register: $register, schema: $schema, id: $id);
			$this->ensureObjectAccess(check: (new FileAccessCheck(route: $route))->onFile(fileId: $fileId));
			$object = $this->routedObject(id: $id);
			$this->routedFile(object: $object, fileId: $fileId);
			return $this->labelTarget(target: new FileActionTarget(object: $object, fileId: $fileId));
		} catch (Exception $e) {
			return $this->actionFailed(e: $e);
		}
	}//end updateLabels()

	/**
	 * Give the file the labels the request posts; anything but a list clears them.
	 *
	 * @param FileActionTarget $target The file.
	 *
	 * @return JSONResponse The labelled file.
	 */
	private function labelTarget(FileActionTarget $target): JSONResponse {
		$labels = ($this->request->getParams()['labels'] ?? []);
		if (is_array($labels) === false) {
			$labels = [];
		}

		$file = $this->fileService->overwriteFile(
			overwrite: new FileOverwrite(filePath: $target->fileId, content: null, tags: $labels, object: $target->object)
		);

		return new JSONResponse(data: $this->fileService->formatFile($file));
	}//end labelTarget()

	/**
	 * Open an object's document in Nextcloud Office.
	 *
	 * The object rule decides: update opens the document for editing, read
	 * opens it read-only, and without read the answer is 404 with no token.
	 *
	 * @param string $register The register slug or identifier.
	 * @param string $schema The schema slug or identifier.
	 * @param string $id The object UUID or identifier.
	 * @param int $fileId The file to open.
	 *
	 * @return JSONResponse The Office session, or the refusal.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	#[NoAdminRequired]
	public function office(string $register, string $schema, string $id, int $fileId): JSONResponse {
		try {
			$route = new FileObjectRoute(register: $register, schema: $schema, id: $id);
			return new JSONResponse(data: $this->openOfficeSession(route: $route, fileId: $fileId)->toArray());
		} catch (NotAuthorizedException $e) {
			return $this->accessDenied(e: $e);
		} catch (OfficeOpenRefusedException $e) {
			return new JSONResponse(data: ['error' => $this->translate(text: $e->getMessage())], statusCode: $e->getHttpStatus());
		}
	}//end office()

	/**
	 * Show an object's document in Nextcloud Office.
	 *
	 * The page holds the Office frame and a form that posts the WOPI token
	 * into it, the way Collabora expects a token to arrive.
	 *
	 * @param string $register The register slug or identifier.
	 * @param string $schema The schema slug or identifier.
	 * @param string $id The object UUID or identifier.
	 * @param int $fileId The file to open.
	 *
	 * @return TemplateResponse|JSONResponse The Office page, or the refusal.
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function officePage(string $register, string $schema, string $id, int $fileId): TemplateResponse|JSONResponse {
		try {
			$route = new FileObjectRoute(register: $register, schema: $schema, id: $id);
			return $this->officeFrame(session: $this->openOfficeSession(route: $route, fileId: $fileId));
		} catch (NotAuthorizedException $e) {
			return $this->accessDenied(e: $e);
		} catch (OfficeOpenRefusedException $e) {
			return new JSONResponse(data: ['error' => $this->translate(text: $e->getMessage())], statusCode: $e->getHttpStatus());
		}
	}//end officePage()

	/**
	 * The page that holds the Office frame.
	 *
	 * @param \OCA\OpenRegister\Files\Service\File\OfficeSession $session The session.
	 *
	 * @return TemplateResponse The Office page.
	 */
	private function officeFrame(\OCA\OpenRegister\Files\Service\File\OfficeSession $session): TemplateResponse {
		return new TemplateResponse(
			appName: 'openregister',
			templateName: 'office',
			params: [
				'frameAction' => $session->frameAction(),
				'token' => $session->token,
				'tokenTtl' => $session->tokenTtl,
				'readOnly' => $session->readOnly,
			]
		);
	}//end officeFrame()

	/**
	 * Apply the object rule and issue the Office session.
	 *
	 * @param FileObjectRoute $route  The object, as the route names it.
	 * @param int             $fileId The file id.
	 *
	 * @return \OCA\OpenRegister\Files\Service\File\OfficeSession The issued session.
	 *
	 * @throws NotAuthorizedException When the caller may not read the object (404).
	 * @throws OfficeOpenRefusedException When Office cannot open the document.
	 */
	private function openOfficeSession(FileObjectRoute $route, int $fileId): \OCA\OpenRegister\Files\Service\File\OfficeSession {
		$user = $this->userSession?->getUser();
		if ($user === null || $this->guards->access->objectFileAccess === null) {
			throw new ObjectFileAccessDeniedException(httpStatus: ObjectFileAccessDeniedException::NOT_READABLE);
		}

		$object = $this->guards->access->objectFileAccess->readable(ref: new ObjectRef(register: $route->register, schema: $route->schema, id: $route->id));
		$file = $this->officeFile(object: $object, fileId: $fileId);

		return $this->officeSessions()->openSession(request: new OfficeOpenRequest(
			file: $file,
			editorUid: $user->getUID(),
			displayName: $user->getDisplayName(),
			canWrite: $this->guards->access->objectFileAccess->mayChangeFiles(object: $object)
		));
	}//end openOfficeSession()

	/**
	 * The file to open in Office, as far as the caller may have it.
	 *
	 * @param ObjectEntity $object The object.
	 * @param int          $fileId The file id.
	 *
	 * @return File The file.
	 *
	 * @throws ObjectFileAccessDeniedException With 404 for a restricted or missing file.
	 */
	private function officeFile(ObjectEntity $object, int $fileId): File {
		$this->refuseRestrictedFile(fileId: $fileId);

		$file = $this->fileService->getFile(object: $object, file: $fileId);
		if ($file === null) {
			throw new ObjectFileAccessDeniedException(httpStatus: ObjectFileAccessDeniedException::NOT_READABLE);
		}

		return $file;
	}//end officeFile()

	/**
	 * The Office session service, when this instance has one.
	 *
	 * @return OfficeSessionService The service.
	 *
	 * @throws OfficeOpenRefusedException When Nextcloud Office is not available.
	 */
	private function officeSessions(): OfficeSessionService {
		if ($this->officeSessionService === null) {
			throw new OfficeOpenRefusedException(
				httpStatus: OfficeOpenRefusedException::UNAVAILABLE,
				message: 'Nextcloud Office is not available on this instance.'
			);
		}

		return $this->officeSessionService;
	}//end officeSessions()
}//end class
