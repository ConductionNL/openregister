<?php

/**
 * OpenRegister Example Set Organisation Removal
 *
 * Deletes an OpenRegister organisation an example set created, unless somebody
 * else still belongs to it or a live object still belongs to it. Split out of
 * ExampleSetInstance, which delegates its delete() here.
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
 * @spec openspec/specs/example-sets/spec.md#requirement-remove-deletes-exactly-what-the-install-made-req-exs-007
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Db\OrganisationMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\OrganisationObjectCountInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Deletes an organisation an example set made, unless a member or a live object keeps it.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-remove-deletes-exactly-what-the-install-made-req-exs-007
 */
class ExampleSetOrganisationRemoval {
	/**
	 * What delete() reports.
	 */
	public const DELETED = 'deleted';

	public const LEFT = 'left';

	public const IN_USE = 'in use';

	public const FAILED = 'failed';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Hands out the organisation mapper and the object count on first use.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * Delete an organisation by uuid unless somebody else belongs to it.
	 *
	 * Only a lookup that says the organisation does not exist reads as gone;
	 * any other error leaves it in the record to be tried again. An
	 * organisation with a member that is neither an account the set made or
	 * adopted nor a leftover of an account that no longer exists is a tenant
	 * now, and deleting it would change what its objects mean and who sees
	 * them, so it stays. So does an organisation that a live object still
	 * belongs to: remove runs after the set's own objects are deleted, so such
	 * an object is somebody else's (or one of the set's that could not be
	 * deleted), and deleting the organisation would leave it pointing at a
	 * tenant that no longer exists. A count that cannot be read keeps it too.
	 *
	 * @param string                    $uuid       The organisation's uuid.
	 * @param (callable(string): bool)|null $ignorable Whether a member does not keep the organisation; null: none does.
	 *
	 * @return string `deleted` (also when it was already gone), `left` (it has other members), `in use` (a live object
	 *                belongs to it) or `failed`.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-remove-deletes-exactly-what-the-install-made-req-exs-007
	 */
	public function delete(string $uuid, ?callable $ignorable = null): string {
		$organisation = $this->lookup(uuid: $uuid);
		if (is_string($organisation) === true) {
			return $organisation;
		}

		if ($this->hasOtherMembers(organisation: $organisation, ignorable: $ignorable) === true) {
			return self::LEFT;
		}

		$objects = $this->objectsKeep(uuid: $uuid);
		if ($objects !== null) {
			return $objects;
		}

		return $this->deleteEntity(organisation: $organisation);
	}//end delete()

	/**
	 * Delete the organisation entity.
	 *
	 * @param Organisation $organisation The organisation.
	 *
	 * @return string `deleted`, or `failed` when the mapper refused.
	 */
	private function deleteEntity(Organisation $organisation): string {
		try {
			$this->mapper()->delete(entity: $organisation);
		} catch (Throwable) {
			return self::FAILED;
		}

		return self::DELETED;
	}//end deleteEntity()

	/**
	 * The organisation with this uuid; `deleted` when the lookup says it does not exist, `failed` for any other error.
	 *
	 * @param string $uuid The organisation's uuid.
	 *
	 * @return Organisation|string
	 */
	private function lookup(string $uuid): Organisation|string {
		try {
			return $this->mapper()->findByUuid(uuid: $uuid);
		} catch (DoesNotExistException) {
			return self::DELETED;
		} catch (Throwable) {
			return self::FAILED;
		}
	}//end lookup()

	/**
	 * Whether an organisation has a member that keeps it: any member when nobody is ignorable.
	 *
	 * @param Organisation                  $organisation The organisation.
	 * @param (callable(string): bool)|null $ignorable    Whether a member does not keep the organisation; null: none does.
	 *
	 * @return bool
	 */
	private function hasOtherMembers(Organisation $organisation, ?callable $ignorable): bool {
		foreach (($organisation->getUsers() ?? []) as $member) {
			if ($ignorable === null || $ignorable((string) $member) === false) {
				return true;
			}
		}

		return false;
	}//end hasOtherMembers()

	/**
	 * Why the organisation's objects keep it: `in use` when a live object in any register belongs to it, `failed`
	 * when that could not be counted, null when none does.
	 *
	 * @param string $uuid The organisation's uuid.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-remove-deletes-exactly-what-the-install-made-req-exs-007
	 */
	private function objectsKeep(string $uuid): ?string {
		try {
			$count = $this->container->get(OrganisationObjectCountInterface::class)->countOrganisationObjects(organisationUuid: $uuid);
		} catch (Throwable) {
			return self::FAILED;
		}

		if ($count > 0) {
			return self::IN_USE;
		}

		return null;
	}//end objectsKeep()

	/**
	 * OpenRegister's organisation mapper.
	 *
	 * @return OrganisationMapperInterface
	 */
	private function mapper(): OrganisationMapperInterface {
		return $this->container->get(OrganisationMapperInterface::class);
	}//end mapper()
}//end class
