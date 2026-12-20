<?php

/**
 * OpenRegister ObjectSharingTarget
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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Finds the object a sharing route names, or the 404 to answer for it.
 *
 * Split out of {@see ObjectSharingEndpoint}.
 *
 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
 */
final class ObjectSharingTarget {
	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objectService Aims at and loads the object.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objectService,
	) {
	}//end __construct()

	/**
	 * Resolve the target object, or the 404 to answer.
	 *
	 * @param ObjectRef $ref The register, schema and object uuid the route names.
	 *
	 * @return ObjectEntity|JSONResponse The object, or the response to return.
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
	 */
	public function resolve(ObjectRef $ref): ObjectEntity|JSONResponse {
		// An unknown register or schema is the caller's 404 like an unknown
		// object (a made-up path answered 500 before); any other failure of
		// the lookup still propagates.
		try {
			$this->objectService->setRegister((string)$ref->register);
			$this->objectService->setSchema((string)$ref->schema);
		} catch (DoesNotExistException $e) {
			return HiddenObjectAnswer::notFound();
		}
		if ($this->aimAt(id: $ref->id) === false) {
			return HiddenObjectAnswer::notFound();
		}

		return ($this->current() ?? HiddenObjectAnswer::notFound());
	}//end resolve()

	/**
	 * Aim the service at the object, or false when its lookup finds no row the caller may read.
	 *
	 * The lookup is RBAC-bounded: a row the caller may not read and a row that
	 * does not exist both answer DoesNotExistException. Either is the same 404
	 * as an unreadable object, never a 500 that tells the two apart.
	 *
	 * @param string $id The object uuid.
	 *
	 * @return bool True when the service is aimed at a row.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function aimAt(string $id): bool {
		try {
			$this->objectService->setObject($id);
		} catch (DoesNotExistException $e) {
			return false;
		}

		return true;
	}//end aimAt()

	/**
	 * The object the service is aimed at, or null when the caller cannot read it or it is missing.
	 *
	 * @return ObjectEntity|null The readable object.
	 */
	private function current(): ?ObjectEntity {
		try {
			$object = $this->objectService->getObject();
		} catch (\Throwable $e) {
			return null;
		}

		if (($object instanceof ObjectEntity) === false) {
			return null;
		}

		return $object;
	}//end current()
}//end class
