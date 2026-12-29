<?php

/**
 * VectorResultFilter — keeps only the vector hits the caller may open.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Search
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/vector-embeddings/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Search;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ReadableFileHitsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\StoredViewQueriesInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\WriteCause;
use OCP\IUserSession;
use Throwable;

/**
 * One read-rights filter for every vector result.
 *
 * A `file` hit is kept when the caller can open the file, an `object` hit
 * when the object read check (RBAC and multitenancy) finds the object for the
 * caller. A hit of any other type is dropped: unknown means unreadable. Each
 * distinct entity is checked once per call, however many chunks of it rank.
 *
 * @spec openspec/specs/vector-embeddings/spec.md
 */
class VectorResultFilter {

	/**
	 * How many candidates a search asks for per result it returns, so a page
	 * the filter thinned is still full when it can be.
	 */
	public const OVER_FETCH = 3;

	/**
	 * Wire the read checks.
	 *
	 * @param ReadableFileHitsInterface  $files       Whether the caller can open a file.
	 * @param ObjectOperationsInterface  $objects     Finds an object as the caller.
	 * @param StoredViewQueriesInterface $views       Resolves a view the caller may use.
	 * @param IUserSession               $userSession The signed-in caller.
	 */
	public function __construct(
		private readonly ReadableFileHitsInterface $files,
		private readonly ObjectOperationsInterface $objects,
		private readonly StoredViewQueriesInterface $views,
		private readonly IUserSession $userSession,
	) {
	}//end __construct()

	/**
	 * Keep the hits the caller may open, in their original order.
	 *
	 * @param array<int, array<string, mixed>> $results Hits carrying `entity_type` and `entity_id`.
	 *
	 * @return array<int, array<string, mixed>> The readable hits.
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	public function readable(array $results): array {
		if ($results === [] || $this->userSession->getUser() === null) {
			return [];
		}

		return $this->readableOf(results: $results);
	}//end readable()

	/**
	 * The results the signed-in user may read, one verdict per entity.
	 *
	 * @param array<int, array<string, mixed>> $results The search results.
	 *
	 * @return array<int, array<string, mixed>> The readable results, in order.
	 */
	private function readableOf(array $results): array {
		$verdicts = [];
		$readable = [];
		foreach ($results as $result) {
			$key = self::entityKey(result: $result);
			if (array_key_exists($key, $verdicts) === false) {
				$verdicts[$key] = $this->mayRead(result: $result);
			}

			if ($verdicts[$key] === true) {
				$readable[] = $result;
			}
		}

		return $readable;
	}//end readableOf()

	/**
	 * The `<entity_type>:<entity_id>` key a result's read verdict is cached under.
	 *
	 * @param array<string, mixed> $result The search result.
	 *
	 * @return string The key.
	 */
	private static function entityKey(array $result): string {
		return ($result['entity_type'] ?? '') . ':' . (string)($result['entity_id'] ?? '');
	}//end entityKey()

	/**
	 * Narrow object hits to the registers and schemas of the given views.
	 *
	 * File hits are not in any register and pass. A view the caller may not
	 * use, or that does not exist, contributes nothing, so naming only such
	 * views leaves no object hits.
	 *
	 * @param array<int, array<string, mixed>> $results Hits.
	 * @param array<int, int|string>           $viewIds The view ids; empty means no narrowing.
	 *
	 * @return array<int, array<string, mixed>> The hits inside the views.
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	public function inViews(array $results, array $viewIds): array {
		if ($viewIds === []) {
			return $results;
		}

		$scopes = $this->viewScopes(viewIds: $viewIds);

		return array_values(
			array_filter(
				$results,
				fn (array $result): bool => ($result['entity_type'] ?? null) !== 'object'
					|| $this->insideAnyScope(metadata: $this->metadataOf(result: $result), scopes: $scopes)
			)
		);
	}//end inViews()

	/**
	 * Whether the caller may open the entity one hit points at.
	 *
	 * @param array<string, mixed> $result One hit.
	 *
	 * @return bool
	 */
	private function mayRead(array $result): bool {
		$entityId = $result['entity_id'] ?? null;
		if (is_int($entityId) === false && (is_string($entityId) === false || $entityId === '')) {
			return false;
		}

		return match ($result['entity_type'] ?? null) {
			'file' => $this->files->readableResults(results: [$result]) !== [],
			'object' => $this->mayReadObject(id: $entityId, metadata: $this->metadataOf(result: $result)),
			default => false,
		};
	}//end mayRead()

	/**
	 * Whether the object read check finds the object for the caller.
	 *
	 * @param int|string           $id       The object id or uuid.
	 * @param array<string, mixed> $metadata The hit's metadata, which may place it in a register and schema.
	 *
	 * @return bool
	 */
	private function mayReadObject(int|string $id, array $metadata): bool {
		try {
			// A permission check on a search hit is a lookup, not a person opening the object.
			$object = (new WriteCause())->asLookup(fn () => $this->objects->find(
				id: $id,
				options: $this->findOptionsOf(metadata: $metadata),
				_rbac: true,
				_multitenancy: true
			));
		} catch (Throwable $e) {
			return false;
		}

		return $object instanceof ObjectEntity;
	}//end mayReadObject()

	/**
	 * The find options for a hit: its register and schema when the metadata names them, no render, no audit.
	 *
	 * @param array<string, mixed> $metadata The hit's metadata.
	 *
	 * @return ObjectFindOptions The options.
	 */
	private function findOptionsOf(array $metadata): ObjectFindOptions {
		return new ObjectFindOptions(
			register: $this->scalarOf(value: $metadata['register'] ?? null),
			schema: $this->scalarOf(value: $metadata['schema'] ?? null),
			render: false,
			audit: false
		);
	}//end findOptionsOf()

	/**
	 * The registers and schemas of each usable view.
	 *
	 * @param array<int, int|string> $viewIds The view ids.
	 *
	 * @return array<int, array{registers: string[], schemas: string[]}>
	 */
	private function viewScopes(array $viewIds): array {
		$uid = $this->userSession->getUser()?->getUID();
		if ($uid === null) {
			return [];
		}

		$scopes = [];
		foreach ($viewIds as $viewId) {
			$scope = $this->viewScope(viewId: $viewId, uid: $uid);
			if ($scope !== null) {
				$scopes[] = $scope;
			}
		}

		return $scopes;
	}//end viewScopes()

	/**
	 * The registers and schemas of one view the caller may use, or null when it cannot be read.
	 *
	 * @param int|string $viewId The view id.
	 * @param string     $uid    The caller's uid.
	 *
	 * @return array{registers: string[], schemas: string[]}|null The scope, or null.
	 */
	private function viewScope(int|string $viewId, string $uid): ?array {
		try {
			$query = ($this->views->usableQueryOf(viewId: $viewId, owner: $uid) ?? []);
		} catch (Throwable $e) {
			return null;
		}

		return [
			'registers' => $this->idList(value: $query['registers'] ?? []),
			'schemas' => $this->idList(value: $query['schemas'] ?? []),
		];
	}//end viewScope()

	/**
	 * Whether a hit's register and schema fall inside one of the scopes.
	 *
	 * An empty register or schema list in a view does not narrow on it.
	 *
	 * @param array<string, mixed>                                      $metadata The hit's metadata.
	 * @param array<int, array{registers: string[], schemas: string[]}> $scopes   The views' scopes.
	 *
	 * @return bool
	 */
	private function insideAnyScope(array $metadata, array $scopes): bool {
		$register = (string)($this->scalarOf(value: $metadata['register'] ?? null) ?? '');
		$schema = (string)($this->scalarOf(value: $metadata['schema'] ?? null) ?? '');

		foreach ($scopes as $scope) {
			if (self::allows(allowed: $scope['registers'], value: $register) === true
				&& self::allows(allowed: $scope['schemas'], value: $schema) === true
			) {
				return true;
			}
		}

		return false;
	}//end insideAnyScope()

	/**
	 * Whether a scope's list allows a value: an empty list allows every value.
	 *
	 * @param string[] $allowed The scope's ids.
	 * @param string   $value   The id.
	 *
	 * @return bool
	 */
	private static function allows(array $allowed, string $value): bool {
		return $allowed === [] || in_array($value, $allowed, true) === true;
	}//end allows()

	/**
	 * A hit's metadata as an array.
	 *
	 * @param array<string, mixed> $result One hit.
	 *
	 * @return array<string, mixed>
	 */
	private function metadataOf(array $result): array {
		$metadata = ($result['metadata'] ?? []);
		if (is_array($metadata) === false) {
			return [];
		}

		return $metadata;
	}//end metadataOf()

	/**
	 * A register or schema reference as an int or string, or null.
	 *
	 * @param mixed $value The stored reference.
	 *
	 * @return int|string|null
	 */
	private function scalarOf(mixed $value): int|string|null {
		if (is_int($value) === true || (is_string($value) === true && $value !== '')) {
			return $value;
		}

		return null;
	}//end scalarOf()

	/**
	 * A view's register or schema list as strings.
	 *
	 * @param mixed $value One id, or a list of ids.
	 *
	 * @return string[]
	 */
	private function idList(mixed $value): array {
		if (is_array($value) === false) {
			$value = [$value];
		}

		$ids = [];
		foreach ($value as $id) {
			if (self::isId(value: $id) === true) {
				$ids[] = (string)$id;
			}
		}

		return $ids;
	}//end idList()

	/**
	 * Whether a value is an id: an int or a non-empty string.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool
	 */
	private static function isId(mixed $value): bool {
		return is_int($value) === true || (is_string($value) === true && $value !== '');
	}//end isId()
}//end class
