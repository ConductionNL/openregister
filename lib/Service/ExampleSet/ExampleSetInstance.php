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
use OCA\OpenRegister\Kernel\Contracts\DefaultOrganisationInterface;
use OCA\OpenRegister\Kernel\Contracts\OrganisationObjectCountInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IConfig;
use Psr\Container\ContainerInterface;
use RuntimeException;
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
	 * Where OpenRegister stores a user's active organisation (app `openregister`, user preference).
	 */
	private const ACTIVE_ORGANISATION_KEY = 'active_organisation';

	/**
	 * What delete() reports.
	 */
	public const DELETED = 'deleted';

	public const LEFT = 'left';

	public const IN_USE = 'in use';

	public const FAILED = 'failed';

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
		$error   = $this->keepInDefault(members: $members, created: $saved);
		if ($error === '' && $active === true) {
			$error = $this->activateFor(members: $members, created: $saved);
		}

		return ['uuid' => (string) $saved->getUuid(), 'created' => true, 'error' => $error];
	}//end create()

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
