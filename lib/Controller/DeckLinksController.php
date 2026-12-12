<?php

/**
 * DeckLinksController — Tier-2 REST controller for Deck card links.
 *
 * Augments the Tier-1 {@see DeckController} with explicit link/create
 * endpoints and a board/stack discovery surface so the picker UX can
 * drive the multi-step modal without leaking Deck internals.
 *
 * Endpoints:
 *   - GET  /api/objects/{register}/{schema}/{id}/deck            — list
 *   - POST /api/objects/{register}/{schema}/{id}/deck            — link existing card
 *   - POST /api/objects/{register}/{schema}/{id}/deck/new        — create + link
 *   - DELETE /api/objects/{register}/{schema}/{id}/deck/{cardId} — unlink
 *   - GET  /api/integrations/deck/boards                         — list boards
 *   - GET  /api/integrations/deck/boards/{boardId}/stacks        — list stacks
 *   - GET  /api/integrations/deck/schemas/{schema}/default       — get sticky default
 *   - PUT  /api/integrations/deck/schemas/{schema}/default       — set sticky default
 *
 * @category  Controller
 * @package   OCA\OpenRegister\Controller
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use Exception;
use OCA\OpenRegister\Controller\Support\DeckLinksControllerServices;
use OCA\OpenRegister\Controller\Support\LinkedSourceResponses;
use OCA\OpenRegister\Controller\Trait\ObjectLinkActionsTrait;
use OCA\OpenRegister\Controller\Support\ObjectLinkRoute;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Kernel\Contracts\DeckPlacement;
use OCA\OpenRegister\Service\DeckLinkServiceInterface;
use OCA\OpenRegister\Service\CardDraft;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Kernel\Contracts\AppSettingsInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Tier-2 Deck links controller.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 */
class DeckLinksController extends Controller {
	use ObjectLinkActionsTrait;

	/**
	 * Backing service.
	 *
	 * @var DeckLinkServiceInterface
	 */
	private readonly DeckLinkServiceInterface $deckLinkService;

	/**
	 * OR object resolver.
	 *
	 * @var ObjectOperationsInterface
	 */
	private readonly ObjectOperationsInterface $objectService;

	/**
	 * Settings service for sticky default.
	 *
	 * @var AppSettingsInterface
	 */
	private readonly AppSettingsInterface $settingsService;

	/**
	 * Constructor.
	 *
	 * @param IRequest $request HTTP request.
	 * @param DeckLinksControllerServices $services The controller's collaborators.
	 */
	public function __construct(
		IRequest $request,
		DeckLinksControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->deckLinkService = $services->deckLinkService;
		$this->objectService = $services->objectService;
		$this->settingsService = $services->settingsService;
	}//end __construct()

	/**
	 * List linked Deck cards for an object.
	 *
	 * @param string $register Register slug or id.
	 * @param string $schema Schema slug or id.
	 * @param string $id Object id.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 *
	 * @no-admin-idor-exempt ObjectLinkActionsTrait::runOnLinkedObject resolves the object through ObjectService under read RBAC +
	 *   multitenancy and answers 404 when the caller cannot read it; the listing is that readable object's own link rows.
	 */
	public function index(string $register, string $schema, string $id): JSONResponse {
		return $this->indexFor(ref: new ObjectRef(register: $register, schema: $schema, id: $id));
	}//end index()

	/**
	 * List linked Deck cards for an object: the body of index() for the object its route names.
	 *
	 * @param ObjectRef $ref The object the route names.
	 *
	 * @return JSONResponse
	 */
	private function indexFor(ObjectRef $ref): JSONResponse {
		if ($this->deckLinkService->isDeckAvailable() === false) {
			return $this->appNotInstalled(appName: 'Nextcloud Deck');
		}

		return $this->listLinkedObject(
			route: $this->routeOf(ref: $ref),
			action: $this->resultsOf(fetch: fn (ObjectEntity $object): array => $this->deckLinkService->getLinkedCards($object->getUuid()))
		);
	}//end indexFor()

	/**
	 * Link an existing Deck card.
	 *
	 * Body: `{ cardId: int }`.
	 *
	 * @param string $register Register slug or id.
	 * @param string $schema Schema slug or id.
	 * @param string $id Object id.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 *
	 * @no-admin-idor-exempt ObjectLinkActionsTrait::runOnLinkedObject answers 404 unless the caller can read the object (ObjectService, read
	 *   RBAC + multitenancy); DeckLinkService reads the card through Deck's own CardService as the session user, so a card the caller cannot
	 *   see is not linked.
	 */
	public function link(string $register, string $schema, string $id): JSONResponse {
		return $this->linkFor(ref: new ObjectRef(register: $register, schema: $schema, id: $id));
	}//end link()

	/**
	 * Link an existing Deck card: the body of link() for the object its route names.
	 *
	 * @param ObjectRef $ref The object the route names.
	 *
	 * @return JSONResponse
	 */
	private function linkFor(ObjectRef $ref): JSONResponse {
		if ($this->deckLinkService->isDeckAvailable() === false) {
			return $this->appNotInstalled(appName: 'Nextcloud Deck');
		}

		return $this->onLinkedObject(route: $this->routeOf(ref: $ref), action: $this->linkCardTo(...));
	}//end linkFor()

	/**
	 * Link the card the body names to a resolved object.
	 *
	 * @param ObjectEntity $object The resolved object.
	 *
	 * @return JSONResponse 201 with the link, or 400 without a card id.
	 */
	private function linkCardTo(ObjectEntity $object): JSONResponse {
		$cardId = (int)$this->request->getParam('cardId', 0);
		if ($cardId === 0) {
			return new JSONResponse(['error' => 'cardId is required'], 400);
		}

		$link = $this->deckLinkService->linkCard($this->linkTargetOf(object: $object), $cardId);

		return new JSONResponse($link->jsonSerialize(), 201);
	}//end linkCardTo()

	/**
	 * Create a new Deck card and link it.
	 *
	 * Body: `{ boardId, stackId, title, description?, duedate? }`.
	 *
	 * @param string $register Register slug or id.
	 * @param string $schema Schema slug or id.
	 * @param string $id Object id.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity) Composed of independent
	 *     guard clauses (Deck-availability, object resolve, three required-
	 *     field checks, two optional-field reads, two HTTP error mappings).
	 *     Each branch carries a distinct surface contract — splitting would
	 *     scatter the request-handling intent across helper methods.
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 *
	 * @no-admin-idor-exempt ObjectLinkActionsTrait::runOnLinkedObject answers 404 unless the caller can read the object (ObjectService, read
	 *   RBAC + multitenancy); the new card is created in Deck as the session user, on a board Deck lets that user write to.
	 */
	public function createNew(string $register, string $schema, string $id): JSONResponse {
		return $this->createNewFor(ref: new ObjectRef(register: $register, schema: $schema, id: $id));
	}//end createNew()

	/**
	 * Create a new Deck card and link it: the body of createNew() for the object its route names.
	 *
	 * @param ObjectRef $ref The object the route names.
	 *
	 * @return JSONResponse
	 */
	private function createNewFor(ObjectRef $ref): JSONResponse {
		if ($this->deckLinkService->isDeckAvailable() === false) {
			return $this->appNotInstalled(appName: 'Nextcloud Deck');
		}

		return $this->onLinkedObject(
			route: $this->routeOf(ref: $ref),
			action: fn (ObjectEntity $object): JSONResponse => $this->createCardFor(ref: $ref, object: $object)
		);
	}//end createNewFor()

	/**
	 * Create the card the body describes, link it to a resolved object and
	 * remember its board and stack as the schema's sticky default.
	 *
	 * @param ObjectRef    $ref    The object the route names.
	 * @param ObjectEntity $object The resolved object.
	 *
	 * @return JSONResponse 201 with the link, or 400 when a required field is missing.
	 */
	private function createCardFor(ObjectRef $ref, ObjectEntity $object): JSONResponse {
		$placement = $this->placementFromBody();
		$title = (string)$this->request->getParam('title', '');
		if ($placement->boardId === 0 || $placement->stackId === 0 || $title === '') {
			return new JSONResponse(['error' => 'boardId, stackId and title are required'], 400);
		}

		$link = $this->deckLinkService->createAndLinkCard(
			target: $this->linkTargetOf(object: $object),
			card: $this->cardDraftOf(title: $title, placement: $placement)
		);
		$this->rememberPlacement(schemaKeys: $this->schemaKeysOf(ref: $ref, object: $object), placement: $placement);

		return new JSONResponse($link->jsonSerialize(), 201);
	}//end createCardFor()

	/**
	 * The board and stack the body names; 0 for one it leaves out.
	 *
	 * @return DeckPlacement The placement.
	 */
	private function placementFromBody(): DeckPlacement {
		return new DeckPlacement(
			boardId: (int)$this->request->getParam('boardId', 0),
			stackId: (int)$this->request->getParam('stackId', 0)
		);
	}//end placementFromBody()

	/**
	 * The card to create: title and place, with the body's optional description and due date.
	 *
	 * @param string        $title     The card title.
	 * @param DeckPlacement $placement The board and stack.
	 *
	 * @return CardDraft The draft.
	 */
	private function cardDraftOf(string $title, DeckPlacement $placement): CardDraft {
		return (new CardDraft(title: $title, stackId: $placement->stackId))
			->onBoard(boardId: $placement->boardId)
			->withDetails(
				description: $this->optionalParam(name: 'description'),
				duedate: $this->optionalParam(name: 'duedate')
			);
	}//end cardDraftOf()

	/**
	 * A body parameter as a string, or null when it is absent.
	 *
	 * @param string $name The parameter.
	 *
	 * @return string|null The value.
	 */
	private function optionalParam(string $name): ?string {
		$value = $this->request->getParam($name);
		if ($value === null) {
			return null;
		}

		return (string)$value;
	}//end optionalParam()

	/**
	 * AD-1: persist the sticky schema-level default after each successful create,
	 * under every name this schema is read by: the route's spelling (slug or id)
	 * and the object's schema id, which the app's own pages use. Keyed on the
	 * route alone, a card created over /objects/{reg}/{slug}/... never
	 * pre-selected anything on a page that reads /default/{id}.
	 *
	 * @param list<string>  $schemaKeys The names the schema is read by ({@see schemaKeysOf()}).
	 * @param DeckPlacement $placement  The board and stack the card went to.
	 *
	 * @return void
	 */
	private function rememberPlacement(array $schemaKeys, DeckPlacement $placement): void {
		foreach ($schemaKeys as $schemaKey) {
			$this->settingsService->setDeckDefault(schemaSlug: $schemaKey, placement: $placement);
		}
	}//end rememberPlacement()

	/**
	 * Unlink a card.
	 *
	 * @param string $register Register slug or id.
	 * @param string $schema Schema slug or id.
	 * @param string $id Object id.
	 * @param string $cardId Deck card id (numeric).
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 *
	 * @no-admin-idor-exempt ObjectLinkActionsTrait::runOnLinkedObject answers 404 unless the caller can read the object (ObjectService, read
	 *   RBAC + multitenancy); the delete is scoped to that object's uuid (ObjectKeyLinkTrait::deleteObjectLinks).
	 */
	public function destroy(string $register, string $schema, string $id, string $cardId): JSONResponse {
		return $this->destroyFor(ref: new ObjectRef(register: $register, schema: $schema, id: $id), cardId: $cardId);
	}//end destroy()

	/**
	 * Unlink a card: the body of destroy() for the object its route names.
	 *
	 * @param ObjectRef $ref The object the route names.
	 * @param string $cardId Deck card id (numeric).
	 *
	 * @return JSONResponse
	 */
	private function destroyFor(ObjectRef $ref, string $cardId): JSONResponse {
		if ($this->deckLinkService->isDeckAvailable() === false) {
			return $this->appNotInstalled(appName: 'Nextcloud Deck');
		}

		return $this->onLinkedObject(
			route: $this->routeOf(ref: $ref),
			action: function (ObjectEntity $object) use ($cardId): JSONResponse {
				$this->deckLinkService->unlinkCard($object->getUuid(), (int)$cardId);

				return new JSONResponse(['success' => true]);
			}
		);
	}//end destroyFor()

	/**
	 * List Deck boards visible to the current user.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 * @no-admin-idor-exempt Session-scoped list: Deck BoardService returns only boards the current user may access; no unguarded caller-supplied id.
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 */
	public function boards(): JSONResponse {
		if ($this->deckLinkService->isDeckAvailable() === false) {
			return $this->appNotInstalled(appName: 'Nextcloud Deck');
		}

		$boards = $this->deckLinkService->getAvailableBoards();
		return new JSONResponse(['results' => $boards, 'total' => count($boards)]);
	}//end boards()

	/**
	 * List stacks for a board.
	 *
	 * @param string $boardId Deck board id.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 * @no-admin-idor-exempt Guarded downstream: DeckLinkService::getStacksForBoard delegates to Deck StackService::findAll,
	 *   which calls PermissionService::checkPermission(READ) on the board and throws NoPermissionException for non-members.
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 */
	public function stacks(string $boardId): JSONResponse {
		if ($this->deckLinkService->isDeckAvailable() === false) {
			return $this->appNotInstalled(appName: 'Nextcloud Deck');
		}

		$stacks = $this->deckLinkService->getStacksForBoard((int)$boardId);
		return new JSONResponse(['results' => $stacks, 'total' => count($stacks)]);
	}//end stacks()

	/**
	 * Get the schema-level sticky default board+stack.
	 *
	 * Returns `{boardId: null, stackId: null}` when no default has been saved.
	 *
	 * @param string $schema Schema slug.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @no-admin-idor-exempt Operates on schema-level Deck configuration (the
	 *   sticky default board+stack for a schema), not on a user-owned object.
	 *   There is no per-object resource to scope; the value is shared config
	 *   for everyone authoring objects of this schema.
	 *
	 * @spec openspec/changes/nextcloud-entity-relations/tasks.md#deck-card-relations
	 */
	public function getDefault(string $schema): JSONResponse {
		$default = $this->settingsService->getDeckDefault(schemaSlug: $schema);
		if ($default === null) {
			return new JSONResponse(['boardId' => null, 'stackId' => null]);
		}

		return new JSONResponse($default);
	}//end getDefault()

	/**
	 * Set (or update) the schema-level sticky default board+stack.
	 *
	 * Body: `{ boardId: int, stackId: int }`.
	 *
	 * @param string $schema Schema slug.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @no-admin-idor-exempt Operates on schema-level Deck configuration (the
	 *   sticky default board+stack for a schema), not on a user-owned object.
	 *   There is no per-object resource to scope; the value is shared config
	 *   for everyone authoring objects of this schema.
	 *
	 * @spec openspec/changes/nextcloud-entity-relations/tasks.md#deck-card-relations
	 */
	public function setDefault(string $schema): JSONResponse {
		$boardId = (int)$this->request->getParam('boardId', 0);
		$stackId = (int)$this->request->getParam('stackId', 0);

		if ($boardId === 0 || $stackId === 0) {
			return new JSONResponse(['error' => 'boardId and stackId are required'], 400);
		}

		$this->settingsService->setDeckDefault(
			schemaSlug: $schema,
			placement: new DeckPlacement(boardId: $boardId, stackId: $stackId),
		);

		return new JSONResponse(['boardId' => $boardId, 'stackId' => $stackId]);
	}//end setDefault()

	/**
	 * The names a schema's sticky Deck default is stored under: the route's
	 * spelling and the object's schema id, once each.
	 *
	 * @param ObjectRef    $ref    The object the route names.
	 * @param ObjectEntity $object The resolved object.
	 *
	 * @return list<string>
	 */
	private function schemaKeysOf(ObjectRef $ref, ObjectEntity $object): array {
		$keys = [(string)$ref->schema];
		$schemaId = (string)($object->getSchema() ?? '');
		if ($schemaId !== '' && in_array($schemaId, $keys, true) === false) {
			$keys[] = $schemaId;
		}

		return $keys;
	}//end schemaKeysOf()

	/**
	 * Map a service-layer Exception to a JSONResponse.
	 *
	 * Exception codes carry HTTP intent:
	 *   - 409 → conflict
	 *   - 404 → not found
	 *   - 503 → service unavailable
	 *   - everything else → 400 bad request
	 *
	 * @param Exception $exception Source exception.
	 *
	 * @return JSONResponse
	 */
	protected function mapException(Exception $exception): JSONResponse {
		return LinkedSourceResponses::failure(exception: $exception, passThrough: [404, 409, 503]);
	}//end mapException()

	/**
	 * The link route of the object a route names.
	 *
	 * @param ObjectRef $ref The object the route names.
	 *
	 * @return ObjectLinkRoute The route the link traits resolve.
	 */
	private function routeOf(ObjectRef $ref): ObjectLinkRoute {
		return new ObjectLinkRoute(register: (string)$ref->register, schema: (string)$ref->schema, id: $ref->id);
	}//end routeOf()
}//end class
