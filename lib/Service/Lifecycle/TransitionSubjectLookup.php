<?php

/**
 * OpenRegister TransitionSubjectLookup
 *
 * Finds the object a transition or an action listing is about, as the caller
 * can see it. Moved unchanged out of TransitionEngine.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Lifecycle;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\LifecycleSubjectNotFoundException;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\WriteCause;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * Finds a transition subject the caller can see.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class TransitionSubjectLookup {
	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objectService Finds the object.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objectService,
	) {
	}//end __construct()

	/**
	 * Load the object a lifecycle call acts on, as the CALLER sees it.
	 *
	 * `ObjectService::find()` is RBAC-filtered and refuses an object the caller
	 * may not read in two ways: the id-only cross-table lookup drops the row
	 * and throws OCP's `DoesNotExistException`, and a schema-level read denial
	 * throws `NotAuthorizedException`. Neither is a `RuntimeException`, so the
	 * first escaped `TransitionController` as an HTTP 500 and the second
	 * answered 403, confirming the object exists.
	 *
	 * Both now read as "not found", exactly like an object that is not there.
	 * That is what `GET /api/objects/{register}/{schema}/{id}` answers for an
	 * object the caller cannot see (404 for both, deliberately, so existence
	 * does not leak), and the lifecycle endpoints must not leak what the read
	 * endpoint hides. The `update` denial on an object the caller CAN see stays
	 * a 403 in {@see TransitionEngine::resolveTransitionSubject()}.
	 *
	 * The not-found exception is a distinct type, still a RuntimeException: the
	 * write endpoint has to tell "this object is gone" (404) apart from "this
	 * move was refused" (422) and "the provider broke" (502), and those first
	 * two shared a status code until this type existed.
	 *
	 * @param string $objectId Object id/uuid/slug.
	 * @param bool $asSystem True on the system path: read without RBAC and the organisation filter.
	 *
	 * @return ObjectEntity The object, readable by the caller (or by the system, on the system path).
	 *
	 * @throws LifecycleSubjectNotFoundException When the object does not exist
	 *                                           or the caller may not read it.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Set only on the system path, see transitionAsSystem().
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) (new WriteCause())->asLookup() is the ambient audit-cause frame; there is no instance to inject.
	 */
	public function find(string $objectId, bool $asSystem = false): ObjectEntity {
		$notFound = sprintf('Object "%s" not found.', $objectId);

		try {
			$object = $this->lookup(objectId: $objectId, scoped: ($asSystem === false));
		} catch (DoesNotExistException | NotAuthorizedException $e) {
			throw new LifecycleSubjectNotFoundException(message: $notFound, previous: $e);
		}

		if ($object === null) {
			throw new LifecycleSubjectNotFoundException(message: $notFound);
		}

		return $object;
	}//end find()

	/**
	 * Read the object in the ambient lookup frame, with or without the caller's access checks.
	 *
	 * @param string $objectId The object's id or uuid.
	 * @param bool   $scoped   Whether RBAC and multitenancy apply; false only on the system path.
	 *
	 * @return ObjectEntity|null The object, or null when the read returns none.
	 *
	 * @throws DoesNotExistException When the object does not exist.
	 * @throws NotAuthorizedException When the caller may not read it.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Set only on the system path, see transitionAsSystem().
	 * @SuppressWarnings(PHPMD.StaticAccess) (new WriteCause())->asLookup() is the ambient audit-cause frame; there is no instance to inject.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function lookup(string $objectId, bool $scoped): ?ObjectEntity {
		return (new WriteCause())->asLookup(fn () => $this->objectService->find(
			id: $objectId,
			_rbac: $scoped,
			_multitenancy: $scoped
		));
	}//end lookup()
}//end class
