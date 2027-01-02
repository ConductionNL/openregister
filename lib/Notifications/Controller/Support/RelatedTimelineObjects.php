<?php

/**
 * Resolves the object a timeline call is about, and the objects an entry relates to.
 *
 * Split out of TimelineEntriesController. Every object is looked up through
 * ReadableObject, so RBAC applies to each one.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Controller
 * @package   OCA\OpenRegister\Notifications\Controller\Support
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Controller\Support;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;

/**
 * The readable objects named by a timeline call's path and its related objects.
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
final class RelatedTimelineObjects {

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objects The object service, which applies RBAC on lookup.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objects,
	) {
	}//end __construct()

	/**
	 * Resolve the objects a multi-object note also writes on.
	 *
	 * @param array<string,mixed> $data The payload.
	 *
	 * @return array<int, ObjectEntity>|JSONResponse The objects, or the refusal naming the one that failed.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#REQ-TER-004
	 */
	public function resolveRelated(array $data): array|JSONResponse {
		if (isset($data['relatedObjects']) === false || is_array($data['relatedObjects']) === false) {
			return [];
		}

		$related = [];
		foreach ($data['relatedObjects'] as $entry) {
			$resolved = $this->resolveRelatedOne(entry: $entry);
			if ($resolved instanceof JSONResponse) {
				return $resolved;
			}

			$related[] = $resolved;
		}

		return $related;
	}//end resolveRelated()

	/**
	 * Resolve an object through the RBAC boundary.
	 *
	 * REGISTER FIRST: `setSchema()` scopes its slug lookup to whatever register
	 * is currently set on this shared service, so setting the schema first
	 * resolves it against a register left behind by an unrelated call.
	 *
	 * @param array<string, string> $path The register slug or id, schema slug or id and object uuid.
	 *
	 * @return ObjectEntity|JSONResponse The object, or a 404.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-unified-interaction-timeline-api
	 */
	public function resolveObject(array $path): ObjectEntity|JSONResponse {
		if ($path['register'] === '' || $path['schema'] === '' || $path['id'] === '') {
			return new JSONResponse(['message' => 'Object not found'], Http::STATUS_NOT_FOUND);
		}

		return (new ReadableObject(objects: $this->objects))->resolve(path: $path);
	}//end resolveObject()

	/**
	 * Resolve one object a multi-object note also writes on.
	 *
	 * @param mixed $entry The `relatedObjects` entry: its register, schema and id.
	 *
	 * @return ObjectEntity|JSONResponse The object, or the refusal naming it.
	 */
	private function resolveRelatedOne(mixed $entry): ObjectEntity|JSONResponse {
		if (is_array($entry) === false) {
			return new JSONResponse(
				['message' => 'Each related object names its register, schema and id'],
				Http::STATUS_BAD_REQUEST
			);
		}

		$path = $this->relatedPath(entry: $entry);
		$resolved = $this->resolveObject(path: $path);
		if ($resolved instanceof JSONResponse) {
			return new JSONResponse(['message' => 'Related object '.$path['id'].' could not be reached'], Http::STATUS_NOT_FOUND);
		}

		return $resolved;
	}//end resolveRelatedOne()

	/**
	 * The register, schema and id a `relatedObjects` entry names, as strings.
	 *
	 * @param array<string, mixed> $entry The `relatedObjects` entry.
	 *
	 * @return array{register: string, schema: string, id: string} The object path.
	 */
	private function relatedPath(array $entry): array {
		return [
			'register' => (string)($entry['register'] ?? ''),
			'schema' => (string)($entry['schema'] ?? ''),
			'id' => (string)($entry['id'] ?? ''),
		];
	}//end relatedPath()

}//end class
