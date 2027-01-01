<?php

/**
 * FlowSubjectLookup
 *
 * This file is part of the OpenRegister app for Nextcloud.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\WriteCause;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Loads the object a flow run is about, for FlowLocator::resolveObject().
 *
 * The object service comes from the container on first use, not at
 * construction: the locator is asked which flows listen on every file write,
 * delete, share and tag event, and building the object service is ~10 ms.
 * Only resolving a run's object needs it.
 *
 * @category Service
 * @package  OCA\OpenRegister
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 *
 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
 */
final class FlowSubjectLookup {
	/**
	 * The object service, resolved on the first object lookup.
	 *
	 * @var ObjectOperationsInterface|null
	 */
	private ?ObjectOperationsInterface $objectService = null;

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Resolves the object service that loads the object a run is about.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * The subject object, with RBAC and multitenancy off, or null when it cannot be found.
	 *
	 * See FlowLocator::resolveObject() for why the checks are off and why no
	 * request may reach this without its own authorisation.
	 *
	 * @param ObjectRef $ref The subject's register, schema and uuid.
	 *
	 * @return ObjectEntity|null The subject, or null.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	public function find(ObjectRef $ref): ?ObjectEntity {
		$object = $this->findSubject(ref: $ref);
		if (($object instanceof ObjectEntity) === true) {
			return $object;
		}

		return null;
	}//end find()

	/**
	 * The object service that loads the object a run is about.
	 *
	 * @return ObjectOperationsInterface The object service.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	private function objects(): ObjectOperationsInterface {
		return $this->objectService ??= $this->container->get(ObjectOperationsInterface::class);
	}//end objects()

	/**
	 * Find the subject with RBAC and multitenancy off (see resolveObject()), or null on failure.
	 *
	 * @param ObjectRef $ref The subject's register, schema and uuid.
	 *
	 * @return mixed What the object service returned, or null when it threw.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) (new WriteCause())->asLookup() is the ambient audit-cause frame; there is no instance to inject.
	 */
	private function findSubject(ObjectRef $ref): mixed {
		try {
			return (new WriteCause())->asLookup(fn () => $this->objects()->find(
				id: $ref->id,
				options: new ObjectFindOptions(register: $ref->register, schema: $ref->schema),
				_rbac: false,
				_multitenancy: false
			));
		} catch (Throwable $e) {
			return null;
		}
	}//end findSubject()
}//end class
