<?php

/**
 * OpenRegister SearchTrailFiller
 *
 * Completes a new search trail with the search, the request and the user.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db\SearchTrail
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\SearchTrail;

use OCA\OpenRegister\Db\SearchTrail;
use OCP\IRequest;
use OCA\OpenRegister\Service\AuditSessionDigest;
use OCP\IUserSession;

/**
 * Sets the search parameters, request information and user on a new search trail.
 */
class SearchTrailFiller
{
	/**
	 * Constructor
	 *
	 * @param IRequest     $request     Request object for getting request data
	 * @param IUserSession       $userSession   User session for getting user information
	 * @param AuditSessionDigest $sessionDigest Turns the session id into the keyed hash the trail stores
	 */
	public function __construct(
		private readonly IRequest $request,
		private readonly IUserSession $userSession,
		private readonly AuditSessionDigest $sessionDigest,
	) {
	}//end __construct()

	/**
	 * Set the search parameters, the request information and the user information.
	 *
	 * @param SearchTrail $searchTrail The search trail entity
	 * @param array       $query       The search query parameters
	 *
	 * @return void
	 */
	public function fill(SearchTrail $searchTrail, array $query): void {
		$this->searchParameters(searchTrail: $searchTrail, query: $query);
		$this->requestInformation(searchTrail: $searchTrail);
		$this->userInformation(searchTrail: $searchTrail);
	}//end fill()

	/**
	 * Extract search parameters from the query and set them on the search trail
	 *
	 * @param SearchTrail $searchTrail The search trail entity
	 * @param array $query The search query parameters
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.NPathComplexity)      Search parameter extraction requires many conditional checks
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
	 */
	private function searchParameters(SearchTrail $searchTrail, array $query): void {
		$searchTrail->setSearchTerm($query['_search'] ?? null);
		$searchTrail->setPage($query['_page'] ?? null);
		$searchTrail->setLimit($query['_limit'] ?? null);
		$searchTrail->setOffset($query['_offset'] ?? null);
		$searchTrail->setFacetsRequested(isset($query['_facets']));
		$searchTrail->setFacetableRequested(isset($query['_facetable']) && $query['_facetable'] === true);
		$this->recordRegisterAndSchema(searchTrail: $searchTrail, metadataFilters: ($query['@self'] ?? []));
		$searchTrail->setSortParameters($this->sortParameters(order: ($query['_order'] ?? null)));

		// Non-system parameters are the filters; the original query keeps @self.
		$searchTrail->setFilters(array_filter($query, fn ($key) => strpos($key, '_') !== 0 && $key !== '@self', ARRAY_FILTER_USE_KEY));
		$searchTrail->setQueryParameters(array_filter($query, fn ($key) => strpos($key, '_') !== 0, ARRAY_FILTER_USE_KEY));
	}//end searchParameters()

	/**
	 * Record the register and schema an `@self` filter names, as an id when numeric and as a uuid when a string.
	 *
	 * A numeric string is recorded both ways. The trail is fresh, so a
	 * reference that is neither leaves its fields untouched.
	 *
	 * @param SearchTrail $searchTrail     The trail being built.
	 * @param mixed       $metadataFilters The `@self` filter.
	 *
	 * @return void
	 */
	private function recordRegisterAndSchema(SearchTrail $searchTrail, mixed $metadataFilters): void {
		$register = ($metadataFilters['register'] ?? null);
		if ($register !== null) {
			$searchTrail->setRegister($this->numericReference(reference: $register));
			$searchTrail->setRegisterUuid($this->stringReference(reference: $register));
		}

		$schema = ($metadataFilters['schema'] ?? null);
		if ($schema !== null) {
			$searchTrail->setSchema($this->numericReference(reference: $schema));
			$searchTrail->setSchemaUuid($this->stringReference(reference: $schema));
		}
	}//end recordRegisterAndSchema()

	/**
	 * A reference as an integer id, or null when it is not numeric.
	 *
	 * @param mixed $reference The reference.
	 *
	 * @return int|null
	 */
	private function numericReference(mixed $reference): ?int {
		if (is_numeric($reference) === true) {
			return (int)$reference;
		}

		return null;
	}//end numericReference()

	/**
	 * A reference as a uuid string, or null when it is not a string.
	 *
	 * @param mixed $reference The reference.
	 *
	 * @return string|null
	 */
	private function stringReference(mixed $reference): ?string {
		if (is_string($reference) === true) {
			return $reference;
		}

		return null;
	}//end stringReference()

	/**
	 * The sort parameters an `_order` value stands for: none, the array itself, or one value wrapped.
	 *
	 * @param mixed $order The `_order` value.
	 *
	 * @return array
	 */
	private function sortParameters(mixed $order): array {
		if ($order === null) {
			return [];
		}

		if (is_array($order) === true) {
			return $order;
		}

		return [$order];
	}//end sortParameters()

	/**
	 * Set request information on the search trail
	 *
	 * @param SearchTrail $searchTrail The search trail entity
	 *
	 * @return void
	 */
	private function requestInformation(SearchTrail $searchTrail): void {
		$searchTrail->setIpAddress($this->request->getRemoteAddress());
		$searchTrail->setUserAgent($this->request->getHeader('User-Agent'));
		$searchTrail->setRequestUri($this->request->getRequestUri());
		$searchTrail->setHttpMethod($this->request->getMethod());
	}//end requestInformation()

	/**
	 * Set user information on the search trail
	 *
	 * @param SearchTrail $searchTrail The search trail entity
	 *
	 * @return void
	 */
	private function userInformation(SearchTrail $searchTrail): void {
		$user = $this->userSession->getUser();
		if ($user !== null) {
			$searchTrail->setUser($user->getUID());
			$searchTrail->setUserName($user->getDisplayName());
		}

		$sessionId = $this->request->getHeader('X-Session-ID');
		if ($sessionId === '') {
			$sessionId = session_id();
		}

		if ($sessionId === false) {
			$sessionId = '';
		}

		// The trail keeps a keyed hash, never the id: a reader of the table cannot take over a live session.
		$searchTrail->setSession($this->sessionDigest->of(sessionId: $sessionId));
	}//end userInformation()
}//end class
