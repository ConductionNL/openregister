<?php

/**
 * ContactsController
 *
 * REST controller for contact relation operations on OpenRegister objects.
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
use OCA\OpenRegister\Controller\Support\ContactsControllerServices;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Kernel\Contracts\ContactDetails;
use OCA\OpenRegister\Kernel\Contracts\ContactMatcherInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * ContactsController handles contact relation operations for objects.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 */
class ContactsController extends Controller {

	/**
	 * Object service.
	 *
	 * @var ObjectOperationsInterface
	 */
	private readonly ObjectOperationsInterface $objectService;

	/**
	 * The controller's injected services.
	 *
	 * @var ContactsControllerServices
	 */
	private readonly ContactsControllerServices $services;

	/**
	 * Constructor.
	 *
	 * @param IRequest $request HTTP request
	 * @param ContactsControllerServices $services The contacts controller services.
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		ContactsControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->services = $services;

		$this->objectService = $services->domain->objectService;
	}//end __construct()

	/**
	 * List all contacts for a specific object.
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
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	public function index(string $register, string $schema, string $id): JSONResponse {
		$ref = new ObjectRef(register: $register, schema: $schema, id: $id);

		return $this->listing(ref: $ref, handler: fn (ObjectEntity $object): JSONResponse => $this->services->links()->listFor(object: $object));
	}//end index()

	/**
	 * Link or create a contact for an object.
	 *
	 * If addressbookId and contactUri are provided, links an existing contact.
	 * If fullName or displayName is provided, creates a new contact and links
	 * it (back-compat path for callers that don't use `/contacts/new`).
	 *
	 * Tier-2 — both the link and create paths thread the object's
	 * register + schema ids into the link row so the consumer side can
	 * scope the picker by `schemaId` without extra round-trips.
	 *
	 * @param string $register The register slug
	 * @param string $schema The schema slug
	 * @param string $id The object ID
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity) Existing suppression, kept.
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	public function create(string $register, string $schema, string $id): JSONResponse {
		$ref = new ObjectRef(register: $register, schema: $schema, id: $id);

		return $this->withWritableObject(
			ref: $ref,
			handler: fn (ObjectEntity $object): JSONResponse => $this->services->links()->link(object: $object, data: $this->request->getParams())
		);
	}//end create()

	/**
	 * Create a new contact (only) and link it to an object.
	 *
	 * Tier-2 dedicated route — surfaced to the `CnContactCreate` dialog
	 * so the consumer can hit a single unambiguous endpoint for the
	 * create-only flow. Accepts `displayName` (or `fullName`), `email`,
	 * `phone`, `org`, `role`. Rejects payloads carrying `contactUri`
	 * (link-existing) with a 400 — those callers must use the bare
	 * POST endpoint instead.
	 *
	 * @param string $register The register slug
	 * @param string $schema The schema slug
	 * @param string $id The object ID
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-2/tasks.md#task-16
	 */
	public function createNew(string $register, string $schema, string $id): JSONResponse {
		$ref = new ObjectRef(register: $register, schema: $schema, id: $id);

		return $this->withWritableObject(
			ref: $ref,
			handler: fn (ObjectEntity $object): JSONResponse => $this->services->links()->createNew(object: $object, data: $this->request->getParams())
		);
	}//end createNew()

	/**
	 * Run a handler on a validated object, mapping a missing object and a
	 * thrown service exception (its HTTP code, else 400) to their responses.
	 *
	 * Every per-object write shares this frame, so the 404 for an unknown
	 * object and the status of a service exception are decided once.
	 *
	 * @param ObjectRef $ref The register, schema and object id of the route.
	 * @param callable(ObjectEntity): JSONResponse $handler What to do with the object.
	 *
	 * @return JSONResponse The handler's response, or the error's.
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	private function withObject(ObjectRef $ref, callable $handler): JSONResponse {
		try {
			return $this->onObject(ref: $ref, handler: $handler);
		} catch (DoesNotExistException $e) {
			return new JSONResponse(['error' => 'Object not found'], 404);
		} catch (Exception $e) {
			return $this->errorResponse(exception: $e);
		}
	}//end withObject()

	/**
	 * Run a read on a validated object, as withObject() does, but answer an
	 * exception without an HTTP code with 500.
	 *
	 * @param ObjectRef $ref The register, schema and object id of the route.
	 * @param callable(ObjectEntity): JSONResponse $handler What to do with the object.
	 *
	 * @return JSONResponse The handler's response, or the error's.
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	private function listing(ObjectRef $ref, callable $handler): JSONResponse {
		try {
			return $this->onObject(ref: $ref, handler: $handler);
		} catch (DoesNotExistException $e) {
			return new JSONResponse(['error' => 'Object not found'], 404);
		} catch (Exception $e) {
			return $this->errorResponse(exception: $e, fallbackStatus: 500);
		}
	}//end listing()

	/**
	 * Run a handler on the object of a route: 404 when it resolves to nothing.
	 *
	 * @param ObjectRef $ref The register, schema and object id of the route.
	 * @param callable(ObjectEntity): JSONResponse $handler What to do with the object.
	 *
	 * @return JSONResponse The handler's response, or the 404.
	 *
	 * @throws DoesNotExistException When no such object exists.
	 * @throws Exception             When loading the object or the handler fails.
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	private function onObject(ObjectRef $ref, callable $handler): JSONResponse {
		$object = $this->validateObject(ref: $ref);
		if ($object === null) {
			return new JSONResponse(['error' => 'Object not found'], 404);
		}

		return $handler($object);
	}//end onObject()

	/**
	 * Run a handler on a validated object the caller may update.
	 *
	 * Changing an object's contacts changes the object, so it needs the same
	 * `update` right as editing the object; a caller who may only read it gets 403.
	 *
	 * @param ObjectRef $ref The register, schema and object id of the route.
	 * @param callable(ObjectEntity): JSONResponse $handler What to do with the object.
	 *
	 * @return JSONResponse The handler's response, or the error's.
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	private function withWritableObject(ObjectRef $ref, callable $handler): JSONResponse {
		return $this->withObject(
			ref: $ref,
			handler: function (ObjectEntity $object) use ($handler): JSONResponse {
				if ($this->mayUpdate(object: $object) === false) {
					return new JSONResponse(['error' => 'You may not change this object, so you cannot change its contacts.'], 403);
				}

				return $handler($object);
			}
		);
	}//end withWritableObject()

	/**
	 * Whether the caller holds the `update` right on the object, in the current schema.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return bool False also when no schema is set.
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	private function mayUpdate(ObjectEntity $object): bool {
		$schemaEntity = $this->objectService->getCurrentSchemaEntity();
		if ($schemaEntity === null) {
			return false;
		}

		return $this->services->platform->permissions->hasPermission(
			ask: (new PermissionAsk(schema: $schemaEntity, action: 'update'))
				->askedBy(userId: null, objectOwner: $object->getOwner())
				->about(object: $object, register: null)
		) !== false;
	}//end mayUpdate()

	/**
	 * A non-empty string request parameter, or null.
	 *
	 * @param string $name The parameter.
	 *
	 * @return string|null The value.
	 */
	private function optionalParam(string $name): ?string {
		$value = $this->request->getParam($name);
		if (is_string($value) === false || $value === '') {
			return null;
		}

		return $value;
	}//end optionalParam()

	/**
	 * A service exception as a response: its code when it is an HTTP status, the fallback otherwise.
	 *
	 * @param Exception $exception The exception.
	 * @param int $fallbackStatus The status for a code that is not an HTTP one.
	 *
	 * @return JSONResponse The response.
	 */
	private function errorResponse(Exception $exception, int $fallbackStatus = 400): JSONResponse {
		$code = (int)$exception->getCode();
		if (in_array($code, [400, 401, 403, 404, 409, 422], true) === true) {
			return new JSONResponse(['error' => $exception->getMessage()], $code);
		}

		return new JSONResponse(['error' => $exception->getMessage()], $fallbackStatus);
	}//end errorResponse()

	/**
	 * Update a contact link (role change).
	 *
	 * @param string $register The register slug
	 * @param string $schema The schema slug
	 * @param string $id The object ID
	 * @param string $contactUid The contact UID
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) Route-bound; method 501 pending role updates.
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	public function update(string $register, string $schema, string $id, string $contactUid): JSONResponse {
		$ref = new ObjectRef(register: $register, schema: $schema, id: $id);

		return $this->withWritableObject(
			ref: $ref,
			handler: fn (ObjectEntity $object): JSONResponse => $this->services->links()->change(
				object: $object,
				contactUid: $contactUid,
				data: $this->request->getParams(),
				currentRole: $this->optionalParam(name: 'currentRole')
			)
		);
	}//end update()

	/**
	 * Remove a contact link.
	 *
	 * `{contactUid}` may be either the vCard UID *or* a numeric link id
	 * — the route requirement is `[^/]+` and consumers historically
	 * passed both shapes. The service resolves the contact-uid form via
	 * the (objectUuid, contactUid) composite index, falling back to the
	 * id-based path when the param looks numeric. Both code paths
	 * tolerate a missing underlying vCard per Phase F-3.
	 *
	 * @param string $register The register slug
	 * @param string $schema The schema slug
	 * @param string $id The object ID
	 * @param string $contactUid The contact UID (or numeric link id).
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	public function destroy(string $register, string $schema, string $id, string $contactUid): JSONResponse {
		$ref = new ObjectRef(register: $register, schema: $schema, id: $id);

		return $this->withWritableObject(
			ref: $ref,
			handler: fn (ObjectEntity $object): JSONResponse => $this->services->links()->remove(
				object: $object,
				contactUid: $contactUid,
				role: $this->optionalParam(name: 'role')
			)
		);
	}//end destroy()

	/**
	 * The cases panel of one contact: every object it is linked to, grouped by schema.
	 *
	 * Links come only from the caller's own address books; an object the caller
	 * may not read is counted in `unreadable`, never named.
	 *
	 * @param string $contactUid The contact's vCard UID.
	 *
	 * @return JSONResponse `{groups, unreadable, total, truncated}`.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @no-admin-idor-exempt The contact UID is scoped to the caller's own address books by
	 *   ContactService::getObjectsForContact(), which returns [] for an anonymous session, and
	 *   every linked object is read with the caller's rights.
	 *
	 * @spec openspec/changes/archive/2026-12-06-contacts-leaf-cases-panel/specs/integration-contacts/spec.md
	 */
	public function cases(string $contactUid): JSONResponse {
		if ($this->services->cases === null) {
			return new JSONResponse(['error' => 'The cases panel is not available'], 503);
		}

		return new JSONResponse($this->services->cases->forContact(contactUid: $contactUid));
	}//end cases()

	/**
	 * Find all objects linked to a contact.
	 *
	 * @param string $contactUid The contact UID
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @no-admin-idor-exempt Guarded downstream: ContactService::getObjectsForContact scopes
	 *   the result to the caller's own addressbooks (cardDavBackend->getAddressBooksForUser
	 *   for the session principal) and returns [] for an anonymous session, so a caller only
	 *   ever sees links for contacts in addressbooks they own.
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	public function objects(string $contactUid): JSONResponse {
		try {
			$results = $this->services->links()->objectsOf(contactUid: $contactUid);

			return new JSONResponse(['results' => $results, 'total' => count($results)]);
		} catch (Exception $e) {
			return new JSONResponse(['error' => $e->getMessage()], 500);
		}
	}//end objects()

	/**
	 * Validate that the object exists.
	 *
	 * @param ObjectRef $ref The register, schema and object id
	 *
	 * @return ObjectEntity|null
	 *
	 * @throws DoesNotExistException When no such object exists. Deliberately propagated rather
	 *                               than caught: every call site already wraps this helper and translates it to a 404.
	 *                               Swallowing it here would collapse "no such object" into the same null this method
	 *                               returns for other reasons, which the caller could no longer tell apart.
	 */
	private function validateObject(ObjectRef $ref): ?ObjectEntity {
		$this->objectService->setRegister($ref->register);
		$this->objectService->setSchema($ref->schema);
		$this->objectService->setObject($ref->id);

		return $this->objectService->getObject();
	}//end validateObject()

	/**
	 * Match contacts against OpenRegister objects by email, name, or organization.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @no-admin-idor-exempt No per-object resource: free-text matching over caller-supplied
	 *   email/name/organization strings against schemas that opt into linkedTypes:["contact"];
	 *   takes no caller-supplied object id.
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	public function match(): JSONResponse {
		$contact = $this->requestedContact();
		if ($contact === null) {
			return $this->matchError(error: $this->services->platform->l10n->t('At least email or name must be provided'), status: 400);
		}

		try {
			$enrichedMatches = $this->enrichMatches(matches: $this->services->domain->matchingService->matchContact(contact: $contact));

			return new JSONResponse(['matches' => $enrichedMatches, 'total' => count($enrichedMatches)]);
		} catch (\Exception $e) {
			$this->services->platform->logger->error('[ContactsAPI] Match failed: {error}', ['error' => $e->getMessage(), 'exception' => $e]);

			return $this->matchError(error: $this->services->platform->l10n->t('Internal server error'), status: 500);
		}
	}//end match()

	/**
	 * The contact the request asks to match; null when it names neither an email nor a name.
	 *
	 * @return ContactDetails|null
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	private function requestedContact(): ?ContactDetails {
		$email = $this->request->getParam('email', '');
		$name = $this->request->getParam('name', '');
		if (empty($email) === true && empty($name) === true) {
			return null;
		}

		return new ContactDetails(
			email: (string)$email,
			name: self::textOrNull(value: $name),
			organization: self::textOrNull(value: $this->request->getParam('organization', ''))
		);
	}//end requestedContact()

	/**
	 * A request value as text, or null when it is empty.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null
	 */
	private static function textOrNull(mixed $value): ?string {
		if (empty($value) === true) {
			return null;
		}

		return (string)$value;
	}//end textOrNull()

	/**
	 * A failed match: the error, with an empty result.
	 *
	 * @param string $error  The translated error.
	 * @param int    $status The HTTP status.
	 *
	 * @return JSONResponse
	 */
	private function matchError(string $error, int $status): JSONResponse {
		return new JSONResponse(['error' => $error, 'matches' => [], 'total' => 0], $status);
	}//end matchError()

	/**
	 * Enrich matches with deep link URLs and icons.
	 *
	 * @param array $matches The raw matches
	 *
	 * @return array Enriched matches
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	private function enrichMatches(array $matches): array {
		return array_map(
			function (array $match): array {
				$registerId = (int)($match['register']['id'] ?? 0);
				$schemaId = (int)($match['schema']['id'] ?? 0);
				$match['url'] = $this->services->domain->deepLinkRegistry->resolveUrl($registerId, $schemaId, $match);
				$match['icon'] = $this->services->domain->deepLinkRegistry->resolveIcon($registerId, $schemaId);

				return $match;
			},
			$matches
		);
	}//end enrichMatches()
}//end class
