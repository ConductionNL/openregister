<?php

/**
 * DeckController
 *
 * REST controller for Deck card relation operations on OpenRegister objects.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use Exception;
use OCA\OpenRegister\Controller\Support\DeckControllerServices;
use OCA\OpenRegister\Controller\Support\LinkedSourceResponses;
use OCA\OpenRegister\Controller\Trait\HandlesExceptionsTrait;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\DeckCardServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * DeckController handles Deck card relation operations for objects.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 */
class DeckController extends Controller {
	use HandlesExceptionsTrait;

	/**
	 * Logger, read by HandlesExceptionsTrait to log the detail of a failure.
	 *
	 * @var LoggerInterface|null
	 */
	protected readonly ?LoggerInterface $logger;

	/**
	 * Deck card service.
	 *
	 * @var DeckCardServiceInterface
	 */
	private readonly DeckCardServiceInterface $deckCardService;

	/**
	 * Object service.
	 *
	 * @var ObjectOperationsInterface
	 */
	private readonly ObjectOperationsInterface $objectService;

	/**
	 * Constructor.
	 *
	 * @param IRequest $request HTTP request.
	 * @param DeckControllerServices $services The controller's collaborators.
	 */
	public function __construct(
		IRequest $request,
		DeckControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->deckCardService = $services->deckCardService;
		$this->objectService = $services->objectService;
		$this->logger = $services->logger;
	}//end __construct()

	/**
	 * List all Deck cards for a specific object.
	 *
	 * @param string $register The register slug
	 * @param string $schema The schema slug
	 * @param string $id The object ID
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-misc/tasks.md#task-3
	 */
	public function index(string $register, string $schema, string $id): JSONResponse {
		return $this->indexFor(ref: new ObjectRef(register: $register, schema: $schema, id: $id));
	}//end index()

	/**
	 * List all Deck cards for a specific object: the body of index() for the object its route names.
	 *
	 * @param ObjectRef $ref The object the route names.
	 *
	 * @return JSONResponse
	 */
	private function indexFor(ObjectRef $ref): JSONResponse {
		if ($this->deckCardService->isDeckAvailable() === false) {
			return $this->deckMissing();
		}

		try {
			return $this->cardsOf(ref: $ref);
		} catch (DoesNotExistException $e) {
			return new JSONResponse(['error' => 'Object not found'], 404);
		} catch (Exception $e) {
			return $this->handleApiException(e: $e, context: 'Failed to list the Deck cards of an object');
		}
	}//end indexFor()

	/**
	 * The Deck cards linked to the addressed object, or a 404 when it is not found.
	 *
	 * @param ObjectRef $ref The register, schema and id.
	 *
	 * @return JSONResponse The cards, or the 404.
	 *
	 * @throws DoesNotExistException When the object does not exist.
	 * @throws Exception When the cards cannot be read.
	 */
	private function cardsOf(ObjectRef $ref): JSONResponse {
		$object = $this->validateObject(ref: $ref);
		if ($object === null) {
			return new JSONResponse(['error' => 'Object not found'], 404);
		}

		return new JSONResponse($this->deckCardService->getCardsForObject($object->getUuid()));
	}//end cardsOf()

	/**
	 * Create or link a Deck card to an object.
	 *
	 * @param string $register The register slug
	 * @param string $schema The schema slug
	 * @param string $id The object ID
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-misc/tasks.md#task-3
	 */
	public function create(string $register, string $schema, string $id): JSONResponse {
		return $this->createFor(ref: new ObjectRef(register: $register, schema: $schema, id: $id));
	}//end create()

	/**
	 * Create or link a Deck card to an object: the body of create() for the object its route names.
	 *
	 * @param ObjectRef $ref The object the route names.
	 *
	 * @return JSONResponse
	 */
	private function createFor(ObjectRef $ref): JSONResponse {
		if ($this->deckCardService->isDeckAvailable() === false) {
			return $this->deckMissing();
		}

		try {
			return $this->linkCardTo(ref: $ref);
		} catch (DoesNotExistException $e) {
			return new JSONResponse(['error' => 'Object not found'], 404);
		} catch (Exception $e) {
			// A 409 (already linked) and a 404 keep their code; anything else is a bad request.
			return LinkedSourceResponses::failure(exception: $e, passThrough: [409, 404]);
		}
	}//end createFor()

	/**
	 * Link or create a card on the object the route names, from the request body.
	 *
	 * @param ObjectRef $ref The register, schema and object the route names
	 *
	 * @return JSONResponse 201 with the link, or 404 for a null object
	 *
	 * @throws DoesNotExistException When no such object exists
	 * @throws Exception When the card service refuses
	 */
	private function linkCardTo(ObjectRef $ref): JSONResponse {
		$object = $this->validateObject(ref: $ref);
		if ($object === null) {
			return new JSONResponse(['error' => 'Object not found'], 404);
		}

		$data = $this->request->getParams();

		$link = $this->deckCardService->linkOrCreateCard(
			$object->getUuid(),
			(int)$object->getRegister(),
			$data
		);

		return new JSONResponse($link, 201);
	}//end linkCardTo()

	/**
	 * The answer when the Deck app is not installed.
	 *
	 * @return JSONResponse 501
	 */
	private function deckMissing(): JSONResponse {
		return new JSONResponse(
			['error' => 'Nextcloud Deck app is not installed', 'code' => 'APP_NOT_AVAILABLE'],
			501
		);
	}//end deckMissing()

	/**
	 * Find all objects linked to cards on a board.
	 *
	 * @param string $boardId The board ID
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @no-admin-idor-exempt Guarded downstream: DeckCardService::getObjectsForBoard gates on
	 *   Deck's own BoardService::find (board ACL, throws for non-members) and returns [] when
	 *   the caller cannot access the board, so link metadata never leaks for boards the caller
	 *   has no Deck access to.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-misc/tasks.md#task-3
	 */
	public function objects(string $boardId): JSONResponse {
		if ($this->deckCardService->isDeckAvailable() === false) {
			return $this->deckMissing();
		}

		try {
			$results = $this->deckCardService->getObjectsForBoard((int)$boardId);

			return new JSONResponse(['results' => $results, 'total' => count($results)]);
		} catch (Exception $e) {
			return $this->handleApiException(e: $e, context: 'Failed to list the objects linked to a Deck board');
		}
	}//end objects()

	/**
	 * Validate that the object exists.
	 *
	 * @param ObjectRef $ref The register, schema and object the route names
	 *
	 * @return \OCA\OpenRegister\Db\ObjectEntity|null
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-misc/tasks.md#task-3
	 *
	 * @throws DoesNotExistException When no such object exists. Deliberately propagated rather
	 *                               than caught: every call site already wraps this helper and translates it to a 404.
	 *                               Swallowing it here would collapse "no such object" into the same null this method
	 *                               returns for other reasons, which the caller could no longer tell apart.
	 */
	private function validateObject(ObjectRef $ref): ?\OCA\OpenRegister\Db\ObjectEntity {
		$this->objectService->setRegister($ref->register);
		$this->objectService->setSchema($ref->schema);
		$this->objectService->setObject($ref->id);

		return $this->objectService->getObject();
	}//end validateObject()
}//end class
