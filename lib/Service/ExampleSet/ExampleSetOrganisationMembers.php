<?php

/**
 * OpenRegister Example Set Organisation Members
 *
 * What happens to the members of an organisation an example set has just
 * created: each also joins the default organisation, and, for the set's own
 * organisation, it becomes the active organisation of each member who has
 * none. Split out of ExampleSetInstance.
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
 * @spec openspec/specs/example-sets/spec.md#requirement-a-cast-organisation-may-declare-its-quota-and-its-members
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Db\OrganisationMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\DefaultOrganisationInterface;
use OCP\IConfig;
use Psr\Container\ContainerInterface;
use RuntimeException;
use Throwable;

/**
 * The members of an organisation an example set created: kept in the default organisation, and given it as active one.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-cast-organisation-may-declare-its-quota-and-its-members
 */
class ExampleSetOrganisationMembers {
	/**
	 * Where OpenRegister stores a user's active organisation (app `openregister`, user preference).
	 */
	private const ACTIVE_ORGANISATION_KEY = 'active_organisation';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Hands out the organisation mapper and the default organisation on first use.
	 * @param IConfig            $config    Nextcloud's config, for the members' active organisation.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly IConfig $config,
	) {
	}//end __construct()

	/**
	 * Keep each member of a new organisation in the default organisation and, when asked, make the new one their
	 * active organisation where they have none.
	 *
	 * @param array<int, string> $members The new organisation's members' accounts.
	 * @param Organisation       $created The organisation just created.
	 * @param bool               $active  Whether it becomes the active organisation of members who have none.
	 *
	 * @return string The error, or '' when everything was settled.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-cast-organisation-may-declare-its-quota-and-its-members
	 */
	public function settle(array $members, Organisation $created, bool $active): string {
		$error = $this->keepInDefault(members: $members, created: $created);
		if ($error === '' && $active === true) {
			$error = $this->activateFor(members: $members, created: $created);
		}

		return $error;
	}//end settle()

	/**
	 * Make a new organisation the active organisation of each of its members who has none stored.
	 *
	 * The set's own organisation holds the set's objects. Its members (the set's employees) would
	 * otherwise get the oldest organisation they belong to, the default one, as their active one,
	 * and every read would filter out the set's objects. A member who already chose an active
	 * organisation keeps it; the default organisation stays among everyone's organisations.
	 *
	 * @param array<int, string> $members The new organisation's members' accounts.
	 * @param Organisation       $created The organisation just created.
	 *
	 * @return string The error, or '' when every member without one has it as their active organisation.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-cast-organisation-may-declare-its-quota-and-its-members
	 */
	private function activateFor(array $members, Organisation $created): string {
		$uuid = (string) $created->getUuid();
		try {
			foreach ($members as $member) {
				$stored = $this->config->getUserValue($member, 'openregister', self::ACTIVE_ORGANISATION_KEY, '');
				if ($stored === '') {
					$this->config->setUserValue($member, 'openregister', self::ACTIVE_ORGANISATION_KEY, $uuid);
				}
			}
		} catch (Throwable $e) {
			return 'it could not become its members\' active organisation: '.$e->getMessage();
		}

		return '';
	}//end activateFor()

	/**
	 * Make each member of a new organisation a member of the default organisation too.
	 *
	 * A user's active organisation is the oldest one they belong to. A cast person whose only
	 * membership is the new organisation would get it as their active one, and every read would
	 * then filter out the set's objects, which sit in the default organisation. The default
	 * organisation is older than any organisation a set creates, so it stays their active one,
	 * and the new organisation is still among their organisations.
	 *
	 * @param array<int, string> $members The new organisation's members' accounts.
	 * @param Organisation       $created The organisation just created.
	 *
	 * @return string The error, or '' when every member belongs to the default organisation.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-cast-organisation-may-declare-its-quota-and-its-members
	 */
	private function keepInDefault(array $members, Organisation $created): string {
		if ($members === []) {
			return '';
		}

		try {
			$default = $this->defaultOrganisation();
			if ((string) $default->getUuid() === (string) $created->getUuid()) {
				return '';
			}

			$this->addMissingMembers(organisation: $default, members: $members);
		} catch (Throwable $e) {
			return 'its members could not join the default organisation: '.$e->getMessage();
		}

		return '';
	}//end keepInDefault()

	/**
	 * The default organisation, ensured.
	 *
	 * @return Organisation
	 *
	 * @throws RuntimeException When the default organisation is not an organisation entity.
	 */
	private function defaultOrganisation(): Organisation {
		$default = $this->container->get(DefaultOrganisationInterface::class)->ensureDefaultOrganisation();
		if ($default instanceof Organisation === false) {
			throw new RuntimeException('it is not an organisation entity');
		}

		return $default;
	}//end defaultOrganisation()

	/**
	 * Add the accounts that are not yet members to an organisation, and store it when any was added.
	 *
	 * @param Organisation       $organisation The organisation.
	 * @param array<int, string> $members      The accounts that must be members.
	 *
	 * @return void
	 */
	private function addMissingMembers(Organisation $organisation, array $members): void {
		$missing = array_filter($members, static fn (string $member): bool => $organisation->hasUser($member) === false);
		if ($missing === []) {
			return;
		}

		foreach ($missing as $member) {
			$organisation->addUser($member);
		}

		$this->mapper()->update(entity: $organisation);
	}//end addMissingMembers()

	/**
	 * OpenRegister's organisation mapper.
	 *
	 * @return OrganisationMapperInterface
	 */
	private function mapper(): OrganisationMapperInterface {
		return $this->container->get(OrganisationMapperInterface::class);
	}//end mapper()
}//end class
