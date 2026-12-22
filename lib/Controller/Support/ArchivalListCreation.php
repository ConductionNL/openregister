<?php

/**
 * OpenRegister archival list creation
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use InvalidArgumentException;
use OCA\OpenRegister\Service\Archival\DestructionListCreatorInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Creates a destruction list for the objects an app names.
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */
final class ArchivalListCreation {

	/**
	 * How many uuids one request to create a destruction list may carry.
	 */
	public const CREATE_LIST_LIMIT = 1000;

	/**
	 * Creates a destruction list for the objects an app names.
	 *
	 * @var DestructionListCreatorInterface
	 */
	private readonly DestructionListCreatorInterface $creator;

	/**
	 * Constructor.
	 *
	 * @param ArchivalControllerServices $services The archival controller services.
	 */
	public function __construct(ArchivalControllerServices $services) {
		$this->creator = $services->nomination->creator;
	}//end __construct()

	/**
	 * Create a destruction list from the `objects` a request sent.
	 *
	 * @param mixed $uuids The `objects` parameter.
	 *
	 * @return JSONResponse The created list, or why none was created.
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	public function createFrom(mixed $uuids): JSONResponse {
		if ($this->isCreateListBody(uuids: $uuids) === false) {
			return new JSONResponse(
				data: ['error' => sprintf('Send "objects" as a list of 1 to %d object uuids.', self::CREATE_LIST_LIMIT)],
				statusCode: Http::STATUS_BAD_REQUEST
			);
		}

		return $this->createListFor(uuids: array_values($uuids));
	}//end createFrom()

	/**
	 * Create a destruction list for the objects and answer what was made and refused.
	 *
	 * @param array<int, string> $uuids The object uuids.
	 *
	 * @return JSONResponse The created list, the refusal of every object, or 409 when nothing is configured.
	 */
	private function createListFor(array $uuids): JSONResponse {
		try {
			$created = $this->creator->createFor(uuids: $uuids);
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(
				data: ['error' => $e->getMessage(), 'configured' => false],
				statusCode: Http::STATUS_CONFLICT
			);
		}

		return $this->createdListResponse(created: $created);
	}//end createListFor()

	/**
	 * Whether the posted `objects` is a list of 1 to CREATE_LIST_LIMIT non-blank uuids.
	 *
	 * @param mixed $uuids The posted `objects`.
	 *
	 * @return bool
	 */
	private function isCreateListBody(mixed $uuids): bool {
		if (is_array($uuids) === false || $uuids === [] || count($uuids) > self::CREATE_LIST_LIMIT) {
			return false;
		}

		return count(array_filter($uuids, static fn ($uuid): bool => is_string($uuid) === false || trim($uuid) === '')) === 0;
	}//end isCreateListBody()

	/**
	 * The answer to a list creation: 201 with the list, or 422 when nothing was eligible.
	 *
	 * @param array $created The creator's outcome: the list (or null) and the refusals.
	 *
	 * @return JSONResponse
	 */
	private function createdListResponse(array $created): JSONResponse {
		if ($created['list'] === null) {
			return $this->noListCreated(refused: $created['refused']);
		}

		return new JSONResponse(
			data: [
				'uuid' => ($created['list']['uuid'] ?? null),
				'status' => ($created['list']['status'] ?? null),
				'entryCount' => count(($created['list']['objects'] ?? [])),
				'refused' => $created['refused'],
			],
			statusCode: Http::STATUS_CREATED
		);
	}//end createdListResponse()

	/**
	 * The answer when every object was refused, so no list exists.
	 *
	 * @param array $refused The refused objects with their reasons.
	 *
	 * @return JSONResponse A 422 naming the refusals.
	 */
	private function noListCreated(array $refused): JSONResponse {
		return new JSONResponse(
			data: [
				'error' => 'None of the objects may be destroyed now, so no list was created.',
				'refused' => $refused,
			],
			statusCode: Http::STATUS_UNPROCESSABLE_ENTITY
		);
	}//end noListCreated()
}//end class
