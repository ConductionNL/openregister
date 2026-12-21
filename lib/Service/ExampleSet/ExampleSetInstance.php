<?php

/**
 * OpenRegister Example Set Instance
 *
 * What this instance offers an example set: its address, for
 * `{{instance:baseUrl}}` (Nextcloud's `overwrite.cli.url`), and the OpenRegister organisations (tenants, not objects) an example set refers
 * to with `{{organisation:slug-or-name}}`, and the ones its cast declares in
 * `openregisterOrganisations`. A declared organisation that is not on the
 * instance is created and recorded; remove deletes only what the set created.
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
 * @spec openspec/specs/example-sets/spec.md#requirement-a-set-finds-openregister-organisations-and-creates-the-ones-its-cast-needs-req-exs-016
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Db\OrganisationMapperInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IConfig;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * The instance's address, and OpenRegister organisations found, created and deleted for an example set.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-set-finds-openregister-organisations-and-creates-the-ones-its-cast-needs-req-exs-016
 */
class ExampleSetInstance {
	/**
	 * The most organisations one lookup reads.
	 */
	private const LIMIT = 1000;

	/**
	 * What delete() reports.
	 */
	public const DELETED = ExampleSetOrganisationRemoval::DELETED;

	public const LEFT = ExampleSetOrganisationRemoval::LEFT;

	public const IN_USE = ExampleSetOrganisationRemoval::IN_USE;

	public const FAILED = ExampleSetOrganisationRemoval::FAILED;

	/**
	 * The quota a set may declare, with the organisation's getter and setter of each.
	 */
	private const QUOTA = [
		'storage'       => ['getStorageQuota', 'setStorageQuota'],
		'requests'      => ['getRequestQuota', 'setRequestQuota'],
		'bandwidth'     => ['getBandwidthQuota', 'setBandwidthQuota'],
		'users'         => ['getUserQuota', 'setUserQuota'],
		'objects'       => ['getObjectQuota', 'setObjectQuota'],
		'objectsSchema' => ['getObjectQuotaSchema', 'setObjectQuotaSchema'],
	];

	/**
	 * Everything a set fills in on an organisation it made when the organisation has none: its quota and its TOOI id.
	 *
	 * @var array<string, array{0: string, 1: string}>
	 */
	private const FILLED = self::QUOTA + ['tooi' => ['getTooi', 'setTooi']];

	/**
	 * Deletes an organisation the set made, unless someone else still needs it.
	 *
	 * @var ExampleSetOrganisationRemoval
	 */
	private readonly ExampleSetOrganisationRemoval $removal;

	/**
	 * Keeps a new organisation's members in the default organisation and makes it their active one.
	 *
	 * @var ExampleSetOrganisationMembers
	 */
	private readonly ExampleSetOrganisationMembers $members;

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Hands out the organisation mapper on first use.
	 * @param IConfig            $config    Nextcloud's system config.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly IConfig $config,
	) {
		$this->removal = new ExampleSetOrganisationRemoval(container: $container);
		$this->members = new ExampleSetOrganisationMembers(container: $container, config: $config);
	}//end __construct()

	/**
	 * What `{{instance:...}}` fills: `baseUrl`, the address in `overwrite.cli.url`
	 * without a trailing slash. A value the instance does not set is left out,
	 * so its placeholder is refused rather than filled with nothing.
	 *
	 * @return array<string, string>
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-every-placeholder-resolves-or-the-set-is-refused-req-exs-002
	 */
	public function values(): array {
		$baseUrl = rtrim($this->config->getSystemValueString('overwrite.cli.url', ''), '/');
		if ($baseUrl === '') {
			return [];
		}

		return ['baseUrl' => $baseUrl];
	}//end values()

	/**
	 * The uuid of every organisation on the instance, by slug and by name.
	 *
	 * A slug wins over a name that happens to be the same text.
	 *
	 * @return array<string, string>
	 *
	 * @phpstan-impure It reads the instance, which ensure() changes.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-set-finds-openregister-organisations-and-creates-the-ones-its-cast-needs-req-exs-016
	 */
	public function uuids(): array {
		try {
			$all = $this->mapper()->findAll(limit: self::LIMIT);
		} catch (Throwable) {
			return [];
		}

		return array_merge(
			$this->index(all: $all, key: static fn (Organisation $organisation): string => (string) $organisation->getName()),
			$this->index(all: $all, key: static fn (Organisation $organisation): string => (string) $organisation->getSlug())
		);
	}//end uuids()

	/**
	 * The uuid of every organisation by one of its texts; an organisation without that text is left out.
	 *
	 * @param iterable<Organisation>            $all The organisations.
	 * @param callable(Organisation): string    $key The text to index by.
	 *
	 * @return array<string, string>
	 */
	private function index(iterable $all, callable $key): array {
		$index = [];
		foreach ($all as $organisation) {
			if ($key($organisation) !== '') {
				$index[$key($organisation)] = (string) $organisation->getUuid();
			}
		}

		return $index;
	}//end index()

	/**
	 * Create an organisation with this slug unless one exists.
	 *
	 * @param array<string, mixed> $declared The declared organisation; a new one gets its quota and members.
	 * @param array<int, string>   $made     Uuids of the organisations this set created; such an existing one
	 *                                       gains the declared quota where it has none.
	 * @param bool                 $active   Whether a new organisation becomes the active organisation of each
	 *                                       declared member who has none stored (the set's own organisation).
	 *
	 * @return array{uuid: string, created: bool, error: string}
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-set-finds-openregister-organisations-and-creates-the-ones-its-cast-needs-req-exs-016
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-organisation-the-set-made-gains-the-quota-it-declares-later
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-cast-organisation-may-declare-its-quota-and-its-members
	 */
	public function ensure(array $declared, array $made, bool $active): array {
		$found = $this->found(declared: $declared, made: $made);
		if ($found !== null) {
			return $found;
		}

		return $this->create(declared: $declared, active: $active);
	}//end ensure()

	/**
	 * The organisation with the declared slug, its missing quota filled when the set made it; null when there is none,
	 * so it is created.
	 *
	 * @param array<string, mixed> $declared The declared organisation.
	 * @param array<int, string>   $made     Uuids of the organisations this set created.
	 *
	 * @return array{uuid: string, created: bool, error: string}|null
	 */
	private function found(array $declared, array $made): ?array {
		try {
			$organisation = $this->mapper()->findBySlug(slug: $declared['slug']);
			$filled       = null;
			if (in_array((string) $organisation->getUuid(), $made, true) === true) {
				$filled = $this->declaredFill(declared: $declared);
			}

			return $this->kept(found: $organisation, quota: $filled);
		} catch (DoesNotExistException) {
			return null;
		} catch (Throwable $e) {
			// A lookup that failed says nothing about the organisation; creating one now could duplicate the slug.
			return ['uuid' => '', 'created' => false, 'error' => $e->getMessage()];
		}
	}//end found()

	/**
	 * What the set fills in on an organisation it made: the declared quota, and the TOOI id when one is declared.
	 *
	 * @param array<string, mixed> $declared The declared organisation.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-cast-organisation-may-declare-its-tooi-identifier
	 */
	private function declaredFill(array $declared): array {
		$filled = (array) ($declared['quota'] ?? []);
		if ((string) ($declared['tooi'] ?? '') !== '') {
			$filled['tooi'] = (string) $declared['tooi'];
		}

		return $filled;
	}//end declaredFill()

	/**
	 * An organisation that is there: kept, gaining the quota and TOOI id it lacks when the set made it.
	 *
	 * @param Organisation              $found The organisation as stored.
	 * @param array<string, mixed>|null $quota The declared quota and TOOI id when this set made the organisation, null when it did not.
	 *
	 * @return array{uuid: string, created: bool, error: string}
	 */
	private function kept(Organisation $found, ?array $quota): array {
		$error = '';
		if ($quota !== null) {
			$error = $this->fillQuota(organisation: $found, quota: $quota);
		}

		return ['uuid' => (string) $found->getUuid(), 'created' => false, 'error' => $error];
	}//end kept()

	/**
	 * Create the declared organisation.
	 *
	 * @param array<string, mixed> $declared The declared organisation.
	 * @param bool                 $active   Whether it becomes the active organisation of members who have none.
	 *
	 * @return array{uuid: string, created: bool, error: string}
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-cast-organisation-may-declare-its-quota-and-its-members
	 */
	private function create(array $declared, bool $active): array {
		try {
			$organisation = $this->newOrganisation(declared: $declared);
			$saved        = $this->mapper()->insert(entity: $organisation);
		} catch (Throwable $e) {
			return ['uuid' => '', 'created' => false, 'error' => $e->getMessage()];
		}

		$members = array_values(array_map('strval', (array) ($declared['members'] ?? [])));
		$error   = $this->members->settle(members: $members, created: $saved, active: $active);

		return ['uuid' => (string) $saved->getUuid(), 'created' => true, 'error' => $error];
	}//end create()

	/**
	 * The declared organisation, with its quota and members, as it is created.
	 *
	 * @param array<string, mixed> $declared The declared organisation.
	 *
	 * @return Organisation
	 */
	private function newOrganisation(array $declared): Organisation {
		$organisation = new Organisation();
		$organisation->setName($declared['name']);
		$organisation->setSlug($declared['slug']);
		$organisation->setDescription($declared['description']);
		$this->setTypeAndContact(organisation: $organisation, declared: $declared);
		$this->setQuota(organisation: $organisation, quota: ($declared['quota'] ?? []));
		if ((string) ($declared['tooi'] ?? '') !== '') {
			$organisation->setTooi((string) $declared['tooi']);
		}

		foreach (($declared['members'] ?? []) as $member) {
			$organisation->addUser($member);
		}

		return $organisation;
	}//end newOrganisation()

	/**
	 * Put the declared type and contact address on a new organisation; one not declared keeps the default.
	 *
	 * @param Organisation         $organisation The new organisation.
	 * @param array<string, mixed> $declared     The declared organisation.
	 *
	 * @return void
	 */
	private function setTypeAndContact(Organisation $organisation, array $declared): void {
		// A partner (ketenpartner) is an organisation of type partner; empty keeps the default.
		if (($declared['type'] ?? '') !== '') {
			$organisation->setType($declared['type']);
		}

		if (($declared['contactEmail'] ?? '') !== '') {
			$organisation->setContactEmail($declared['contactEmail']);
		}
	}//end setTypeAndContact()

	/**
	 * Put the declared quota on a new organisation; a quota not declared is none.
	 *
	 * @param Organisation         $organisation The new organisation.
	 * @param array<string, mixed> $quota        The declared quota.
	 *
	 * @return void
	 */
	private function setQuota(Organisation $organisation, array $quota): void {
		$organisation->setStorageQuota($quota['storage'] ?? null);
		$organisation->setRequestQuota($quota['requests'] ?? null);
		$organisation->setBandwidthQuota($quota['bandwidth'] ?? null);
		$organisation->setUserQuota($quota['users'] ?? null);
		$organisation->setObjectQuota($quota['objects'] ?? null);
		$organisation->setObjectQuotaSchema($quota['objectsSchema'] ?? null);
	}//end setQuota()

	/**
	 * Give an organisation the declared quota where it has none; a quota it holds is never changed.
	 *
	 * @param Organisation         $organisation The organisation as stored.
	 * @param array<string, mixed> $quota        The declared quota.
	 *
	 * @return string The error, or '' when nothing was missing or it was written.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-organisation-the-set-made-gains-the-quota-it-declares-later
	 */
	private function fillQuota(Organisation $organisation, array $quota): string {
		if ($this->addMissingQuota(organisation: $organisation, quota: $quota) === false) {
			return '';
		}

		try {
			$this->mapper()->update(entity: $organisation);
		} catch (Throwable $e) {
			return 'its quota could not be written: '.$e->getMessage();
		}

		return '';
	}//end fillQuota()

	/**
	 * Give an organisation each declared quota, and the TOOI id, it has none of.
	 *
	 * @param Organisation         $organisation The organisation as stored.
	 * @param array<string, mixed> $quota        The declared quota and TOOI id.
	 *
	 * @return bool Whether anything was added.
	 */
	private function addMissingQuota(Organisation $organisation, array $quota): bool {
		$changed = false;
		foreach (self::FILLED as $key => [$getter, $setter]) {
			if (isset($quota[$key]) === true && in_array($organisation->$getter(), [null, ''], true) === true) {
				$organisation->$setter($quota[$key]);
				$changed = true;
			}
		}

		return $changed;
	}//end addMissingQuota()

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
		return $this->removal->delete(uuid: $uuid, ignorable: $ignorable);
	}//end delete()

	/**
	 * OpenRegister's organisation mapper.
	 *
	 * @return OrganisationMapperInterface
	 */
	private function mapper(): OrganisationMapperInterface {
		return $this->container->get(OrganisationMapperInterface::class);
	}//end mapper()
}//end class
