<?php

/**
 * OpenRegister DeletionDelegates
 *
 * Who else takes part in an object delete: external object-source providers and the object-event listeners.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Service\ObjectSource\ObjectSourceRegistryInterface;
use OCP\EventDispatcher\IEventDispatcher;

/**
 * The writable object-source providers a delete is handed to, and the dispatcher that announces it.
 *
 * Every part is optional: without them a delete stays local and unannounced.
 *
 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
 */
final class DeletionDelegates {

	/**
	 * Constructor.
	 *
	 * @param ObjectSourceRegistryInterface|null    $objectSourceRegistry Writable object-source provider registry.
	 * @param RegisterMapperInterface|null $registerMapper       Register mapper for register lookups.
	 * @param IEventDispatcher|null        $eventDispatcher      Announces a delete, soft or permanent, to the object-event listeners.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	public function __construct(
		public readonly ?ObjectSourceRegistryInterface $objectSourceRegistry=null,
		public readonly ?RegisterMapperInterface $registerMapper=null,
		public readonly ?IEventDispatcher $eventDispatcher=null,
	) {
	}//end __construct()

	/**
	 * The register of an object-source delete as an entity, or null when it does not resolve.
	 *
	 * @param Register|int|string|null $register The register (entity or identifier).
	 *
	 * @return Register|null The register entity.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	public function resolveRegister(Register|int|string|null $register): ?Register {
		if ($register instanceof Register) {
			return $register;
		}

		if ($register === null || $this->registerMapper === null) {
			return null;
		}

		return $this->findRegister(registers: $this->registerMapper, register: $register);
	}//end resolveRegister()

	/**
	 * Look a register up by id; one that cannot be found resolves to null.
	 *
	 * @param RegisterMapperInterface $registers The register mapper.
	 * @param int|string                                    $register  The register id.
	 *
	 * @return Register|null The register entity.
	 */
	private function findRegister(RegisterMapperInterface $registers, int|string $register): ?Register {
		try {
			return $registers->find($register);
		} catch (\Throwable $e) {
			return null;
		}
	}//end findRegister()
}//end class
