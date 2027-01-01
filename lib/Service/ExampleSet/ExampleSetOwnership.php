<?php

/**
 * OpenRegister ExampleSetOwnership
 *
 * The owner of a stored object, read and handed over, for the example-set loader.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-declared-object-may-name-its-owner-from-the-cast
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

use Closure;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectGrantsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Core\OwnershipReassignment;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Reads the owner of a stored object and hands an object to an account through OpenRegister's audited ownership change.
 *
 * Split out of ExampleSetStore (phpmd CouplingBetweenObjects).
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-declared-object-may-name-its-owner-from-the-cast
 */
final class ExampleSetOwnership {
	/**
	 * Constructor.
	 *
	 * @param Closure            $objectService Hands out OpenRegister's object operations, or null when they cannot be built.
	 * @param ContainerInterface $container     Hands out ObjectGrantsInterface.
	 */
	public function __construct(
		private readonly Closure $objectService,
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * The owner of a stored object, or null when it cannot be read.
	 *
	 * @param ObjectRef $ref The register slug, the schema slug and the object's id.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-declared-object-may-name-its-owner-from-the-cast
	 */
	public function ownerOf(ObjectRef $ref): ?string {
		try {
			return ($this->objectService)()
				?->find(id: $ref->id, options: new ObjectFindOptions(register: $ref->register, schema: $ref->schema), _rbac: false, _multitenancy: false)
				?->getOwner();
		} catch (Throwable) {
			return null;
		}
	}//end ownerOf()

	/**
	 * Hand a stored object to an account, as the system, through OpenRegister's audited ownership change.
	 *
	 * @param string $id    The object's id; OpenRegister finds its register and schema.
	 * @param string $owner The account.
	 *
	 * @return string '' when handed over, otherwise why not.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-declared-object-may-name-its-owner-from-the-cast
	 */
	public function assignOwner(string $id, string $owner): string {
		$service = ($this->objectService)();
		if ($service === null) {
			return 'OpenRegister\'s object service is not available';
		}

		$reassignment = new OwnershipReassignment(newOwner: $owner, cascade: false);
		try {
			$outcome = $service->runAsSystem(
				fn () => $this->container->get(ObjectGrantsInterface::class)->reassign(identifiers: [$id], reassignment: $reassignment)
			);
		} catch (Throwable $e) {
			return $e->getMessage();
		}

		return implode('; ', array_column((array) ($outcome['failed'] ?? []), 'reason'));
	}//end assignOwner()
}//end class
