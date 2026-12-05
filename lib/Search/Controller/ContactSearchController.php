<?php

/**
 * The contacts leaf's name search endpoint.
 *
 * `GET /api/integrations/contacts/search?q=` answers the contacts in the
 * current user's readable address books whose name, e-mail address or
 * organisation contains the query.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/contacts-leaf-cases-panel/specs/integration-contacts/spec.md#requirement-the-contacts-leaf-offers-a-name-search
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Controller;

use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Search\Controller\Support\ContactSearchControllerServices;
use OCA\OpenRegister\Search\Service\Integration\ContactSearch;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Name search for the contacts leaf.
 *
 * @spec openspec/changes/contacts-leaf-cases-panel/specs/integration-contacts/spec.md#requirement-the-contacts-leaf-offers-a-name-search
 */
class ContactSearchController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest                        $request  The request.
	 * @param ContactSearchControllerServices $services The search and the signed-in user.
	 */
	public function __construct(
		IRequest $request,
		private readonly ContactSearchControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Contacts matching `q`.
	 *
	 * Every signed-in user may search: the contacts manager only reads the
	 * address books that user can already read.
	 *
	 * @return JSONResponse The rows and their count, or 400 for a query that is too short.
	 *
	 * @no-admin-idor-exempt No caller-supplied id reaches a lookup: the query is free text, and
	 *     the contacts manager searches only the signed-in user's own address books.
	 *
	 * @spec openspec/changes/contacts-leaf-cases-panel/specs/integration-contacts/spec.md#requirement-the-contacts-leaf-offers-a-name-search
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function search(): JSONResponse {
		$user = $this->services->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Authentication required', 'results' => [], 'total' => 0], Http::STATUS_UNAUTHORIZED);
		}

		$query = trim((string)$this->request->getParam('q', ''));
		if (mb_strlen($query) < ContactSearch::MIN_QUERY_LENGTH) {
			return new JSONResponse(
				[
					'error' => sprintf('Type at least %d characters to search.', ContactSearch::MIN_QUERY_LENGTH),
					'results' => [],
					'total' => 0,
				],
				Http::STATUS_BAD_REQUEST
			);
		}

		$rows = $this->services->search->search(query: $query);

		return new JSONResponse(['results' => $rows, 'total' => count($rows)]);
	}//end search()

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
	 * @no-admin-idor-exempt The contact UID is scoped to the caller's own address books by
	 *   ContactService::getObjectsForContact(), and every linked object is read with the caller's rights.
	 *
	 * @spec openspec/changes/contacts-leaf-cases-panel/specs/integration-contacts/spec.md
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function cases(string $contactUid): JSONResponse {
		if ($this->services->userSession->getUser() === null) {
			return new JSONResponse(['error' => 'Authentication required'], Http::STATUS_UNAUTHORIZED);
		}

		if ($this->services->cases === null) {
			return new JSONResponse(['error' => 'The cases panel is not available'], Http::STATUS_SERVICE_UNAVAILABLE);
		}

		return new JSONResponse($this->services->cases->forContact(contactUid: $contactUid));
	}//end cases()
}//end class
