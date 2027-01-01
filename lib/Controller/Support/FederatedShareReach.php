<?php

/**
 * What a federated share reaches and how it serves it
 *
 * The single-object reach guard (scope, query and visibility) and the per-record visibility
 * (organisation, recipient deny, confidentiality) and rendering the share
 * applies. Split out of FederationController.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Controller
 * @package   OCA\OpenRegister\Controller\Support
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\FederatedShare;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\WriteCause;
use OCP\AppFramework\Db\DoesNotExistException;
use Throwable;

/**
 * The reach and visibility of a federated share.
 *
 * @spec openspec/specs/federation-scope-enforcement/spec.md
 */
final class FederatedShareReach {

	/**
	 * Reads and searches objects without RBAC, inside the share's register and schema.
	 *
	 * @var ObjectOperationsInterface
	 */
	private readonly ObjectOperationsInterface $objectService;

	/**
	 * Which records the share may serve, and how it renders them.
	 *
	 * @var FederatedShareVisibility
	 */
	private readonly FederatedShareVisibility $visibility;

	/**
	 * The findAll scope config of a share.
	 *
	 * @var FederatedShareScope
	 */
	private readonly FederatedShareScope $scope;

	/**
	 * Constructor.
	 *
	 * @param FederationControllerServices $services The federation controller's collaborators.
	 */
	public function __construct(FederationControllerServices $services) {
		$this->objectService = $services->objectService;
		$this->visibility    = new FederatedShareVisibility(services: $services);
		$this->scope         = new FederatedShareScope(services: $services);
	}//end __construct()

	/**
	 * The object a single-object call addresses, rendered, when the share reaches it.
	 *
	 * Every single-object endpoint runs without access control, so this is its
	 * guard: the id must be inside the share's scope, the object must exist,
	 * and it must pass the same organisation and confidentiality filter the
	 * collection path applies. Anything else is null, which the endpoints
	 * answer with a 404 so a token cannot tell "outside the grant" from
	 * "does not exist".
	 *
	 * @param FederatedShare $share The share being served.
	 * @param string         $id    The object id/uuid taken from the URL.
	 *
	 * @return array<string, mixed>|null The rendered object, or null.
	 *
	 * @throws Throwable When the lookup itself fails.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) (new WriteCause())->asLookup() is the ambient audit-cause frame; there is no instance to inject.
	 *
	 * @spec openspec/specs/federation-scope-enforcement/spec.md
	 */
	public function reachableObject(FederatedShare $share, string $id): ?array {
		$entity = $this->reachableEntity(share: $share, id: $id);
		if ($entity === null) {
			return null;
		}

		return ($this->visibility->visible(objects: [$entity], share: $share)[0] ?? null);
	}//end reachableObject()

	/**
	 * The object a single-object call addresses, when the share reaches it.
	 *
	 * The same guard as {@see reachableObject()}, answering with the stored
	 * object rather than its rendering, so a write can name it by its uuid.
	 *
	 * @param FederatedShare $share The share being served.
	 * @param string         $id    The object id/uuid taken from the URL.
	 *
	 * @return ObjectEntity|null The object, or null.
	 *
	 * @throws Throwable When the lookup itself fails.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) (new WriteCause())->asLookup() is the ambient audit-cause frame; there is no instance to inject.
	 *
	 * @spec openspec/specs/federation-scope-enforcement/spec.md
	 */
	public function reachableEntity(FederatedShare $share, string $id): ?ObjectEntity {
		if ($this->scopeCoversObject(share: $share, id: $id) === false) {
			return null;
		}

		$entity = $this->findInShare(share: $share, id: $id);
		if ($entity === null || $this->shareShows(share: $share, entity: $entity) === false) {
			return null;
		}

		return $entity;
	}//end reachableEntity()

	/**
	 * Whether a share's query covers a stored object and its visibility keeps it.
	 *
	 * @param FederatedShare $share  The share being served.
	 * @param ObjectEntity   $entity The stored object.
	 *
	 * @return bool True when the share shows the object.
	 */
	private function shareShows(FederatedShare $share, ObjectEntity $entity): bool {
		return $this->queryCoversObject(share: $share, entity: $entity) === true
			&& $this->visibility->visible(objects: [$entity], share: $share) !== [];
	}//end shareShows()

	/**
	 * The stored object with this id in the share's register and schema, without access control, or null.
	 *
	 * @param FederatedShare $share The share being served.
	 * @param string         $id    The object id/uuid taken from the URL.
	 *
	 * @return ObjectEntity|null The object, or null when it does not exist.
	 *
	 * @throws Throwable When the lookup itself fails.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) (new WriteCause())->asLookup() is the ambient audit-cause frame; there is no instance to inject.
	 */
	private function findInShare(FederatedShare $share, string $id): ?ObjectEntity {
		try {
			return (new WriteCause())->asLookup(fn () => $this->objectService->find(
				id: $id,
				options: new ObjectFindOptions(register: $share->getRegister(), schema: $share->getSchema()),
				_rbac: false,
				_multitenancy: false
			));
		} catch (DoesNotExistException $e) {
			return null;
		}
	}//end findInShare()

	/**
	 * Whether a query-scope share's filter selects the record being addressed.
	 *
	 * The collection path serves only what the share's query selects; the
	 * single-object paths ask the same query, unchanged, narrowed to this
	 * record's uuid through `ids`, and accept only a hit on that same uuid
	 * (`ids` also matches slugs). Other scopes have no query and are covered.
	 *
	 * `ids` replaces a share's own `_ids` condition in the search, so that list
	 * is asked first.
	 *
	 * @param FederatedShare $share  The share being served.
	 * @param ObjectEntity   $entity The record the URL id resolved to.
	 *
	 * @return boolean Whether the share's query selects this record.
	 *
	 * @throws Throwable When the lookup itself fails.
	 */
	private function queryCoversObject(FederatedShare $share, ObjectEntity $entity): bool {
		if ($share->getScope() !== 'query') {
			return true;
		}

		$uuid = (string)$entity->getUuid();
		$config = $this->scope->scopeConfig(share: $share);
		if ($this->ownIdsCoverObject(filters: $config['filters'], entity: $entity) === false) {
			return false;
		}

		$config['ids'] = [$uuid];
		$config['limit'] = 10;

		$this->scope->setServeContext(share: $share);

		return $this->findsObject(config: $config, uuid: $uuid);
	}//end queryCoversObject()

	/**
	 * Whether the share's narrowed search returns the object with this uuid.
	 *
	 * @param array<string, mixed> $config The search, narrowed to the uuid.
	 * @param string               $uuid   The object's uuid.
	 *
	 * @return bool True when it is among the hits.
	 */
	private function findsObject(array $config, string $uuid): bool {
		foreach ($this->objectService->findAll(config: $config, _rbac: false, _multitenancy: false) as $hit) {
			if ($uuid !== '' && $hit instanceof ObjectEntity === true && $hit->getUuid() === $uuid) {
				return true;
			}
		}

		return false;
	}//end findsObject()

	/**
	 * Whether a query's own `_ids` condition lists the record, by uuid or slug as the search does.
	 *
	 * An empty condition selects by nothing, as on the collection path. A `_ids`
	 * that is not a list makes the collection search fail, so it covers nothing here.
	 *
	 * @param array<string, mixed> $filters The share's filters.
	 * @param ObjectEntity         $entity  The record being addressed.
	 *
	 * @return boolean Whether the condition admits the record.
	 */
	private function ownIdsCoverObject(array $filters, ObjectEntity $entity): bool {
		$listed = ($filters['_ids'] ?? null);
		if (empty($listed) === true) {
			return true;
		}

		if (is_array($listed) === false) {
			return false;
		}

		$identifiers = array_filter([(string)$entity->getUuid(), (string)$entity->getSlug()], static fn (string $id): bool => $id !== '');

		return array_intersect($identifiers, array_filter($listed, 'is_scalar')) !== [];
	}//end ownIdsCoverObject()

	/**
	 * Whether a share's scope actually covers the single object being addressed.
	 *
	 * An OBJECT-scope share grants exactly one object — the one the sharer
	 * picked — and that is what the collection endpoint serves, because
	 * `buildScopeConfig()` pins `filters['uuid']` to the share's `objectUri`.
	 * The single-object endpoints took `{id}` straight from the URL and never
	 * compared it to the grant, so the item path was strictly wider than the
	 * list path that guards it: a token for one object read (and, on a
	 * read-write share, overwrote or deleted) ANY object in the same
	 * register/schema. `applyShareVisibility()` does not close that, because it
	 * deliberately skips the confidentiality filter for object scope — so the
	 * widened reach also reached objects the register/schema scopes may never
	 * serve.
	 *
	 * Non-object scopes are unchanged: their breadth IS the grant, and
	 * `applyShareVisibility()` remains the guard there.
	 *
	 * @param FederatedShare $share The share being served.
	 * @param string $id The object id/uuid taken from the URL.
	 *
	 * @return boolean Whether the share covers this object.
	 */
	private function scopeCoversObject(FederatedShare $share, string $id): bool {
		if ($share->getScope() !== 'object') {
			return true;
		}

		$granted = (string)$share->getObjectUri();
		if ($granted === '') {
			// An object-scope share that names no object grants nothing. Failing
			// closed here is the only safe reading of a malformed grant.
			return false;
		}

		$segments = explode('/', rtrim($granted, '/'));
		return ((string)end($segments) === $id);
	}//end scopeCoversObject()

	/**
	 * The records a share may serve, rendered for it.
	 *
	 * @param array<int, mixed> $objects The records found.
	 * @param FederatedShare    $share   The share being served.
	 *
	 * @return array<int, array<string, mixed>> The visible records, rendered.
	 *
	 * @spec openspec/specs/federation-scope-enforcement/spec.md
	 */
	public function visible(array $objects, FederatedShare $share): array {
		return $this->visibility->visible(objects: $objects, share: $share);
	}//end visible()

	/**
	 * An object as the share serves it.
	 *
	 * @param FederatedShare $share  The share being served.
	 * @param ObjectEntity   $object The object.
	 *
	 * @return array<string, mixed> The rendered object.
	 *
	 * @spec openspec/specs/federation-scope-enforcement/spec.md
	 */
	public function rendered(FederatedShare $share, ObjectEntity $object): array {
		return $this->visibility->rendered(share: $share, object: $object);
	}//end rendered()
}//end class
