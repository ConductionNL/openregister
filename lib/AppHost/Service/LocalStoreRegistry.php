<?php

/**
 * OpenRegister AppHost — Local Store Registry
 *
 * Reads a store from this instance's own register, for a store whose
 * `registry_url` is `local`. There is no HTTP request, so the SSRF guard of
 * the remote path has nothing to guard: the read goes through the object
 * service under the caller's RBAC. Organisation scoping is off, because a
 * catalogue is shared by the whole instance.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\AppHost\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/apphost-store-plane/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\AppHost\Service;

use OCA\OpenRegister\Contract\RegisterSchemaSlugs;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;

/**
 * Reads store items from a register on this instance.
 */
class LocalStoreRegistry {

	/**
	 * The most results a read returns when the query names no `_limit`;
	 * the same cap GenericStoreService puts on a search.
	 *
	 * @var integer
	 */
	private const DEFAULT_LIMIT = 50;

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Resolves the object service when a read happens.
	 * @param LoggerInterface    $logger    Server-side diagnostics only.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The objects of one schema in one register, as arrays.
	 *
	 * A missing register or schema reads as unreachable, never as an empty
	 * store. When `slug` is asked for, it is matched here as well as passed
	 * to the search, so a filter that is not applied cannot hand back another
	 * item.
	 *
	 * @param RegisterSchemaRef    $store  The register and schema slugs.
	 * @param array<string, mixed> $params The query a remote registry would get (`_limit`, `_search`, `kind`, `slug`).
	 *
	 * @return array{outcome: string, results: array<int, mixed>}
	 *
	 * @spec openspec/specs/apphost-store-plane/spec.md
	 */
	public function read(RegisterSchemaRef $store, array $params): array {
		$limit = (int)($params['_limit'] ?? self::DEFAULT_LIMIT);
		unset($params['_limit']);

		$rows = $this->found(store: $store, params: $params);
		if ($rows === null) {
			return ['outcome' => GenericStoreService::OUTCOME_UNREACHABLE, 'results' => []];
		}

		$results = $this->withRequestedSlug(rows: $rows, params: $params);

		return ['outcome' => GenericStoreService::OUTCOME_OK, 'results' => array_slice($results, 0, $limit)];
	}//end read()

	/**
	 * The object service, or null when the container hands back something else.
	 *
	 * The concrete class is asked for: not every app's container aliases the interface.
	 *
	 * @return ObjectServiceInterface|null
	 */
	private function objects(): ?ObjectServiceInterface {
		$objects = $this->container->get(ObjectOperationsInterface::class);
		if ($objects instanceof ObjectServiceInterface) {
			return $objects;
		}

		return null;
	}//end objects()

	/**
	 * The rows the register holds for the query, or null when the register cannot be read.
	 *
	 * @param RegisterSchemaRef    $store  The register and schema slugs.
	 * @param array<string, mixed> $params The query, without `_limit`.
	 *
	 * @return array<int, array<string, mixed>>|null
	 */
	private function found(RegisterSchemaRef $store, array $params): ?array {
		try {
			$objects = $this->objects();
			if ($objects === null) {
				return null;
			}

			$found = $this->search(objects: $objects, store: $store, params: $params);
		} catch (Throwable $e) {
			$this->logger->warning('AppHost store: local registry read failed: '.$e->getMessage());
			return null;
		}

		return $this->asArrays(found: $found);
	}//end found()

	/**
	 * What the object service answers for the query, with RBAC on and across organisations.
	 *
	 * @param ObjectServiceInterface $objects The object service.
	 * @param RegisterSchemaRef      $store   The register and schema slugs.
	 * @param array<string, mixed>   $params  The query, without `_limit`.
	 *
	 * @return mixed
	 */
	private function search(ObjectServiceInterface $objects, RegisterSchemaRef $store, array $params): mixed {
		return $objects->searchObjectsBySlug(
			target: new RegisterSchemaSlugs(register: (string)$store->register, schema: (string)$store->schema),
			filters: $params,
			_rbac: true,
			_multitenancy: false
		);
	}//end search()

	/**
	 * The rows whose slug is the requested `slug`, or every row when no slug was asked for.
	 *
	 * @param array<int, array<string, mixed>> $rows   The rows found.
	 * @param array<string, mixed>             $params The query.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function withRequestedSlug(array $rows, array $params): array {
		$results = [];
		foreach ($rows as $object) {
			if (isset($params['slug']) === true && (string) ($object['slug'] ?? '') !== (string) $params['slug']) {
				continue;
			}

			$results[] = $object;
		}

		return $results;
	}//end withRequestedSlug()

	/**
	 * Write a published item into the register: the object that carries the
	 * same slug is updated, else one is created.
	 *
	 * The body is the filtered publish body (the slug plus the declared
	 * fields), so nothing the descriptor did not name is written. A failed
	 * write answers unreachable, never ok.
	 *
	 * @param RegisterSchemaRef    $store The register and schema slugs.
	 * @param array<string, mixed> $body  The publish body; carries `slug`.
	 *
	 * @return array{outcome: string, slug: string}
	 *
	 * @spec openspec/specs/apphost-store-plane/spec.md
	 */
	public function write(RegisterSchemaRef $store, array $body): array {
		$slug = (string) ($body['slug'] ?? '');

		$existing = $this->read(store: $store, params: ['slug' => $slug, '_limit' => 1]);
		if ($existing['outcome'] !== GenericStoreService::OUTCOME_OK) {
			return ['outcome' => $existing['outcome'], 'slug' => ''];
		}

		$options = new ObjectSaveOptions(
			target: new ObjectFindTarget(register: (string)$store->register, schema: (string)$store->schema),
			uuid: $this->idOf(object: ($existing['results'][0] ?? []))
		);
		if ($this->saved(body: $body, options: $options) === false) {
			return ['outcome' => GenericStoreService::OUTCOME_UNREACHABLE, 'slug' => ''];
		}

		return ['outcome' => GenericStoreService::OUTCOME_OK, 'slug' => $slug];
	}//end write()

	/**
	 * Save the body; false when the register cannot be written.
	 *
	 * @param array<string, mixed> $body    The publish body.
	 * @param ObjectSaveOptions    $options Where it goes, and the uuid it updates.
	 *
	 * @return bool
	 */
	private function saved(array $body, ObjectSaveOptions $options): bool {
		try {
			$objects = $this->objects();
			$objects?->saveObject(object: $body, options: $options);
		} catch (Throwable $e) {
			$this->logger->warning('AppHost store: local registry write failed: '.$e->getMessage());
			return false;
		}

		return $objects !== null;
	}//end saved()

	/**
	 * The id of a stored object, or null.
	 *
	 * @param mixed $object The object as an array.
	 *
	 * @return string|null
	 */
	private function idOf(mixed $object): ?string {
		if (is_array($object) === false) {
			return null;
		}

		$id = ($object['id'] ?? ($object['@self']['id'] ?? null));
		if (is_string($id) === false || $id === '') {
			return null;
		}

		return $id;
	}//end idOf()

	/**
	 * The search answer as a list of arrays: entities are serialised, anything
	 * else is dropped.
	 *
	 * @param mixed $found What the object service returned.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function asArrays(mixed $found): array {
		if (is_array($found) === false) {
			return [];
		}

		$rows = [];
		foreach ($found as $object) {
			$row = $this->asArray(object: $object);
			if ($row !== null) {
				$rows[] = $row;
			}
		}

		return $rows;
	}//end asArrays()

	/**
	 * One search answer item as an array: an entity serialised, an array as is, anything else null.
	 *
	 * @param mixed $object The item.
	 *
	 * @return array<string, mixed>|null
	 */
	private function asArray(mixed $object): ?array {
		if (is_object($object) === true && method_exists($object, 'jsonSerialize') === true) {
			$object = $object->jsonSerialize();
		}

		if (is_array($object) === true) {
			return $object;
		}

		return null;
	}//end asArray()
}//end class
