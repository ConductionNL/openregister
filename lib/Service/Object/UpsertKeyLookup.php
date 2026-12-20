<?php

/**
 * Looks up the records holding an upsert key.
 *
 * The import's MatchResolver runs the capped, RBAC-scoped lookup; a lookup
 * that could not run is answered with a 503, never read as "no match".
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/objects-crud/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Service\Import\MatchLookupFailedException;
use OCA\OpenRegister\Service\Import\MatchQuery;
use OCA\OpenRegister\Service\Import\MatchResolver;

/**
 * The uuids of the records holding one upsert key.
 *
 * @spec openspec/specs/objects-crud/spec.md
 */
final class UpsertKeyLookup {
	/**
	 * Constructor.
	 *
	 * @param MatchResolver $matchResolver The import's capped, RBAC-scoped key lookup.
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	public function __construct(
		private readonly MatchResolver $matchResolver,
	) {
	}//end __construct()

	/**
	 * The uuids holding the key, or a 503 when the lookup could not run.
	 *
	 * @param UpsertOnKeyRequest                                             $request    The body and where it goes.
	 * @param array{name:string,properties:array<int,string>,action:string} $constraint The constraint.
	 *
	 * @return array The matching uuids.
	 *
	 * @throws UpsertOnKeyException When the lookup could not run.
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	public function uuidsHolding(UpsertOnKeyRequest $request, array $constraint): array {
		try {
			return $this->matchResolver->matchesOf(
				query: new MatchQuery(
					object: $request->object,
					matchKey: $constraint['properties'],
					table: new RegisterSchema(register: $request->register, schema: $request->schema)
				)
			);
		} catch (MatchLookupFailedException $exception) {
			// A lookup that could not run is not "no match": creating now
			// would duplicate the record the key should have found.
			throw $this->lookupFailed(previous: $exception);
		}
	}//end uuidsHolding()

	/**
	 * The 503 of a key lookup that could not run.
	 *
	 * @param MatchLookupFailedException $previous Why it could not run.
	 *
	 * @return UpsertOnKeyException
	 */
	private function lookupFailed(MatchLookupFailedException $previous): UpsertOnKeyException {
		return new UpsertOnKeyException(
			statusCode: 503,
			body: ['error' => 'The key could not be looked up, so nothing was written. Try again.'],
			headers: ['Retry-After' => '5'],
			previous: $previous
		);
	}//end lookupFailed()
}//end class
