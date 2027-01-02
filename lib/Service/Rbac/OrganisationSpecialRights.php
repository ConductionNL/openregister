<?php

/**
 * Reads an organisation's special rights, and answers whether a caller holds one.
 *
 * WHAT A SPECIAL RIGHT IS. An organisation's `authorization` block carries the
 * create, read, update and delete lists per entity type, and beside them three
 * rights that are not one of those four: `agent_use`, `llm_use` and
 * `grant_manage` ({@see \OCA\OpenRegister\Db\Organisation}). The organisation
 * editor shows them in its "Special Rights" tab. Each is a list of entries.
 *
 * `object_publish` and `dashboard_view` are retired (decisions 247, 248). They
 * were never enforced. An organisation that still stores them loads as before;
 * nothing reads or writes them.
 *
 * WHY THIS CLASS EXISTS. It is the one read of every special right: a right
 * over one record, `grant_manage` ({@see holdsOn()}), and the rights a caller
 * USES, `agent_use` and `llm_use` ({@see mayUse()}).
 *
 * A RIGHT A CALLER USES. Read from the organisation the thing being used
 * belongs to: an agent's organisation for `agent_use`, a conversation's for
 * `llm_use`. A list of group ids, where `*` stands for every signed-in user.
 * An administrator always holds it. A key the organisation does not carry is
 * not narrowed, and holds for everybody: an upgrade must not refuse a caller
 * nobody decided to refuse. The repair step
 * {@see \OCA\OpenRegister\Repair\OpenSpecialRightsToEveryone} writes that `*`
 * into every organisation once, so an administrator sees it and can narrow it.
 *
 * `grant_manage` lets its holder list, add and remove the grants on a record
 * and name the record's owning group, on records the holder does not own. It is
 * for a service identity that keeps grants in step with a rule (dossiq's
 * background service account, decision 234). It opens nothing else: holding it
 * does not let the holder read or change the record's contents, and the two
 * services that honour it refuse a holder who names itself or one of its own
 * groups, so the right cannot be turned into a read.
 *
 * AN ENTRY. Either a group id, which holds the right on every record of the
 * organisation, as `agent_use` and `llm_use` are written. Or an object naming a
 * group and narrowing it:
 *
 *   {"group": "dossiq-background-service", "register": "dossiq", "schemas": ["reviewBatch"]}
 *
 * `register` and `schemas` name a slug, a uuid or an id. A narrowing that is
 * present and unreadable admits nobody.
 *
 * FAIL-CLOSED. A record whose organisation cannot be found, a block that is not
 * a list, an entry that is neither shape, a register or schema that cannot be
 * loaded: each answers false. `*` is not a group here. A right that lets its
 * holder decide who reads a record is not given to everybody by a wildcard.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/object-ownership/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Db\OrganisationMapperInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface;
use OCP\IGroupManager;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The one reader, and the one in-process writer, of an organisation's special rights.
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Decision 239 asks for ONE reader of every special
 *                                                   right; a right over a record and a right a caller
 *                                                   uses are answered here so they cannot drift apart.
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)   Same reason: the record, register, schema and
 *                                                   organisation lookups plus the group manager.
 *
 * @spec openspec/specs/object-ownership/spec.md
 */
class OrganisationSpecialRights implements OrganisationSpecialRightsInterface {

	/**
	 * Organisations read per page when giving a right in all of them.
	 *
	 * @var int
	 */
	private const PAGE = 200;

	/**
	 * Loads a record's register, for a narrowed entry.
	 *
	 * @var RegisterMapperInterface
	 */
	private readonly RegisterMapperInterface $registers;

	/**
	 * Loads a record's schema, for a narrowed entry.
	 *
	 * @var SchemaMapperInterface
	 */
	private readonly SchemaMapperInterface $schemas;

	/**
	 * Constructor.
	 *
	 * @param OrganisationMapperInterface    $organisations Loads the organisation a record belongs to.
	 * @param RegisterSchemaCatalogInterface $catalog       The register and schema mappers.
	 * @param LoggerInterface                $logger        Logger.
	 * @param IGroupManager                  $groupManager  Says whether a caller is an administrator, and which groups it is in.
	 */
	public function __construct(
		private readonly OrganisationMapperInterface $organisations,
		RegisterSchemaCatalogInterface $catalog,
		private readonly LoggerInterface $logger,
		private readonly IGroupManager $groupManager,
	) {
		$this->registers = $catalog->registers();
		$this->schemas   = $catalog->schemas();
	}//end __construct()

	/**
	 * Whether a caller holds a special right on one record.
	 *
	 * The right is read from the organisation the RECORD belongs to, not from
	 * the caller's active organisation: a service identity has no active
	 * organisation, and a right over a record is the business of whoever the
	 * record belongs to. A record that names no organisation is read against
	 * the instance's default organisation, which is where the tenancy layer
	 * puts it too.
	 *
	 * @param string $right The special right's key.
	 * @param string[] $userGroups The caller's group ids.
	 * @param ObjectEntity $object The record.
	 *
	 * @return bool True when one of the caller's groups holds the right on this record.
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	#[\Override]
	public function holdsOn(string $right, array $userGroups, ObjectEntity $object): bool {
		if ($userGroups === []) {
			return false;
		}

		$mine = array_filter(
			$this->rightEntries(right: $right, object: $object),
			fn (mixed $entry): bool => $this->namesAGroupOf(entry: $entry, userGroups: $userGroups)
		);

		return $this->anyCovers(entries: $mine, object: $object);
	}//end holdsOn()

	/**
	 * The entries of a special right in the organisation the record belongs to.
	 *
	 * @param string       $right  The special right's key.
	 * @param ObjectEntity $object The record.
	 *
	 * @return array<int|string, mixed> The entries; empty when the organisation or the right is missing.
	 */
	private function rightEntries(string $right, ObjectEntity $object): array {
		$organisation = $this->organisationOf(object: $object);
		if ($organisation === null) {
			return [];
		}

		$entries = ($organisation->getAuthorization()[$right] ?? null);
		if (is_array($entries) === false) {
			return [];
		}

		return $entries;
	}//end rightEntries()

	/**
	 * Whether one of the entries covers the record's register and schema, asked in order.
	 *
	 * @param array<int|string, mixed> $entries The caller's entries of the right.
	 * @param ObjectEntity             $object  The record.
	 *
	 * @return bool True at the first entry that covers it.
	 */
	private function anyCovers(array $entries, ObjectEntity $object): bool {
		foreach ($entries as $entry) {
			if ($this->entryCovers(entry: $entry, object: $object) === true) {
				return true;
			}
		}

		return false;
	}//end anyCovers()

	/**
	 * Whether a caller may use something a special right guards, in one organisation.
	 *
	 * For the rights in {@see OPEN_BY_DEFAULT}; any other right answers false.
	 *
	 * - An administrator may.
	 * - The organisation is the one the used thing belongs to. When it names
	 *   none, the instance's default organisation is read. When there is no
	 *   default either, no organisation could have narrowed the right, and the
	 *   caller may: that is how the instance behaved before the right was read.
	 * - An organisation that is named and cannot be loaded refuses.
	 * - A key the organisation does not carry is not narrowed: the caller may.
	 * - A value that is not a list refuses. A list holding `*` admits every
	 *   signed-in user. Otherwise the caller must be in one of the listed groups.
	 *   An empty list admits only administrators.
	 *
	 * @param string $right The special right's key.
	 * @param string $userId The caller.
	 * @param string|null $organisationUuid The organisation the used thing belongs to, or null.
	 *
	 * @return bool True when the caller may.
	 *
	 * @spec openspec/specs/organisation-special-rights/spec.md
	 */
	#[\Override]
	public function mayUse(string $right, string $userId, ?string $organisationUuid): bool {
		if ($this->isRightInUse(right: $right, userId: $userId) === false) {
			return false;
		}

		if ($this->groupManager->isAdmin($userId) === true) {
			return true;
		}

		$entries = $this->entriesInUse(right: $right, organisationUuid: $organisationUuid);
		if ($entries === null) {
			return true;
		}

		return $this->entriesAdmit(entries: $entries, userId: $userId);
	}//end mayUse()

	/**
	 * Whether a signed-in caller asks about a right that is read as a right in use.
	 *
	 * @param string $right  The special right's key.
	 * @param string $userId The caller.
	 *
	 * @return bool False for an anonymous caller or a right that is not in {@see OPEN_BY_DEFAULT}.
	 */
	private function isRightInUse(string $right, string $userId): bool {
		return $userId !== '' && in_array(needle: $right, haystack: self::OPEN_BY_DEFAULT, strict: true) === true;
	}//end isRightInUse()

	/**
	 * Whether a list of a right a caller uses admits the caller: `*`, or one of its groups.
	 *
	 * @param array<int|string, mixed> $entries The stored entries.
	 * @param string $userId The caller.
	 *
	 * @return bool True when it does.
	 */
	private function entriesAdmit(array $entries, string $userId): bool {
		foreach ($entries as $entry) {
			if ($this->entryAdmits(entry: $entry, userId: $userId) === true) {
				return true;
			}
		}

		return false;
	}//end entriesAdmit()

	/**
	 * Whether one entry of a right a caller uses admits the caller.
	 *
	 * @param mixed  $entry  The entry as stored.
	 * @param string $userId The caller.
	 *
	 * @return bool True for `*`, or a group the caller is in.
	 */
	private function entryAdmits(mixed $entry, string $userId): bool {
		if ($entry === self::EVERYONE) {
			return true;
		}

		return is_string($entry) === true && $entry !== '' && $this->groupManager->isInGroup($userId, $entry) === true;
	}//end entryAdmits()

	/**
	 * The list a right a caller uses is read from, or null when nothing narrows it.
	 *
	 * @param string $right The special right's key.
	 * @param string|null $organisationUuid The organisation the used thing belongs to, or null.
	 *
	 * @return array<int|string, mixed>|null The stored entries; empty when the organisation
	 *                                       cannot be loaded or the value is not a list.
	 */
	private function entriesInUse(string $right, ?string $organisationUuid): ?array {
		$uuid = $this->uuidOrDefault(uuid: $organisationUuid);
		if ($uuid === null) {
			return null;
		}

		return $this->entriesInOrganisation(right: $right, uuid: $uuid);
	}//end entriesInUse()

	/**
	 * The list a right a caller uses is read from in one named organisation.
	 *
	 * @param string $right The special right's key.
	 * @param string $uuid  The organisation.
	 *
	 * @return array<int, mixed>|null The stored entries, null when the key is not carried; empty
	 *                                when the organisation cannot be loaded or the value is not a list.
	 */
	private function entriesInOrganisation(string $right, string $uuid): ?array {
		$authorization = $this->authorizationInUse(right: $right, uuid: $uuid);
		if ($authorization === null) {
			return [];
		}

		if (array_key_exists($right, $authorization) === false) {
			return null;
		}

		return $this->entriesUnder(authorization: $authorization, right: $right);
	}//end entriesInOrganisation()

	/**
	 * The authorization block of the organisation a right in use is read from.
	 *
	 * @param string $right The special right's key, for the log line.
	 * @param string $uuid  The organisation.
	 *
	 * @return array<string, mixed>|null The block, or null when the organisation cannot be loaded.
	 */
	private function authorizationInUse(string $right, string $uuid): ?array {
		try {
			return $this->organisations->findByUuid($uuid)->getAuthorization();
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[OrganisationSpecialRights] Could not load the organisation a special right is read from; refused',
				context: ['file' => __FILE__, 'line' => __LINE__, 'right' => $right, 'organisation' => $uuid, 'error' => $e->getMessage()]
			);
		}

		return null;
	}//end authorizationInUse()

	/**
	 * The organisation uuid given, or the configured default when none is given.
	 *
	 * @param mixed $uuid The uuid a record or a used thing carries.
	 *
	 * @return string|null The uuid, or null when neither names an organisation.
	 */
	private function uuidOrDefault(mixed $uuid): ?string {
		if ($this->namesOrganisation(uuid: $uuid) === true) {
			return $uuid;
		}

		$default = $this->organisations->getDefaultOrganisationFromConfig();
		if ($this->namesOrganisation(uuid: $default) === true) {
			return $default;
		}

		return null;
	}//end uuidOrDefault()

	/**
	 * Whether a value names an organisation: a non-empty string.
	 *
	 * @param mixed $uuid The value.
	 *
	 * @return bool True when it does.
	 */
	private function namesOrganisation(mixed $uuid): bool {
		return is_string($uuid) === true && $uuid !== '';
	}//end namesOrganisation()

	/**
	 * The list stored under a right, or an empty list when the value is not a list.
	 *
	 * @param array<string, mixed> $authorization The organisation's authorization block.
	 * @param string               $right         The special right's key.
	 *
	 * @return array<int, mixed> The entries, re-indexed.
	 */
	private function entriesUnder(array $authorization, string $right): array {
		if (is_array($authorization[$right] ?? null) === false) {
			return [];
		}

		return array_values($authorization[$right]);
	}//end entriesUnder()

	/**
	 * Give every signed-in user a special right in every organisation that does not already.
	 *
	 * For the upgrade that starts reading a right: it writes down what the
	 * instance did before, so nothing is refused until an administrator
	 * narrows it. Adds `*` to the list and keeps whatever groups it names. An
	 * organisation whose list already holds `*` is not written.
	 *
	 * @param string $right The special right's key, one of {@see OPEN_BY_DEFAULT}.
	 *
	 * @return array{organisations: int, changed: int} How many organisations were seen and written.
	 *
	 * @throws InvalidArgumentException When the right may not be given to everybody.
	 *
	 * @spec openspec/specs/organisation-special-rights/spec.md
	 */
	#[\Override]
	public function openToEveryoneInEveryOrganisation(string $right): array {
		if (in_array(needle: $right, haystack: self::OPEN_BY_DEFAULT, strict: true) === false) {
			throw new InvalidArgumentException(message: 'The special right ' . $right . ' is never given to everybody');
		}

		return $this->inEveryOrganisation(
			change: fn (Organisation $organisation): bool => $this->openToEveryoneIn(organisation: $organisation, right: $right)
		);
	}//end openToEveryoneInEveryOrganisation()

	/**
	 * Add `*` to a right's list in one organisation, unless it is already there.
	 *
	 * @param Organisation $organisation The organisation.
	 * @param string       $right        The special right's key.
	 *
	 * @return bool True when the organisation was written.
	 */
	private function openToEveryoneIn(Organisation $organisation, string $right): bool {
		$authorization = $organisation->getAuthorization();
		$entries = $this->entriesUnder(authorization: $authorization, right: $right);
		if (in_array(needle: self::EVERYONE, haystack: $entries, strict: true) === true) {
			return false;
		}

		$entries[] = self::EVERYONE;
		$authorization[$right] = $entries;
		$organisation->setAuthorization($authorization);
		$this->organisations->update($organisation);

		return true;
	}//end openToEveryoneIn()

	/**
	 * Apply one change to every organisation of the instance, a page at a time.
	 *
	 * @param callable(Organisation): bool $change Changes one organisation; true when it wrote it.
	 *
	 * @return array{organisations: int, changed: int} How many organisations were seen and written.
	 */
	private function inEveryOrganisation(callable $change): array {
		$answer = ['organisations' => 0, 'changed' => 0];
		$offset = 0;
		do {
			$page = $this->organisations->findAll(limit: self::PAGE, offset: $offset);
			$pageFull = count($page) === self::PAGE;
			$offset += self::PAGE;
			$answer = self::appliedToPage(page: $page, change: $change, answer: $answer);
		} while ($pageFull === true);

		return $answer;
	}//end inEveryOrganisation()

	/**
	 * Apply one change to each organisation of a page and add the counts.
	 *
	 * @param array<int, Organisation>                    $page   The organisations of one page.
	 * @param callable(Organisation): bool               $change Changes one organisation; true when it wrote it.
	 * @param array{organisations: int, changed: int}    $answer The counts so far.
	 *
	 * @return array{organisations: int, changed: int} The counts with this page added.
	 */
	private static function appliedToPage(array $page, callable $change, array $answer): array {
		foreach ($page as $organisation) {
			$answer['organisations']++;
			if ($change($organisation) === true) {
				$answer['changed']++;
			}
		}

		return $answer;
	}//end appliedToPage()

	/**
	 * Give a group a special right in one organisation, or narrow or widen what it has.
	 *
	 * For code shipped with an app: an app that brings a service identity names
	 * what that identity may do when the app is installed. It is not reachable
	 * over HTTP; the organisation endpoint is, and it lets only an administrator
	 * or the organisation's owner change this right.
	 *
	 * One entry per group. Giving a group the right again replaces its entry, so
	 * an app that changes its list of schemas does not leave the old one behind.
	 *
	 * @param string            $organisationUuid The organisation.
	 * @param SpecialRightGrant $grant            The right, the group that holds it and what it is narrowed to.
	 *
	 * @return bool True when the stored block changed.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When there is no such organisation.
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	#[\Override]
	public function give(string $organisationUuid, SpecialRightGrant $grant): bool {
		$organisation = $this->organisations->findByUuid($organisationUuid);
		$authorization = $organisation->getAuthorization();

		$before = $this->entriesUnder(authorization: $authorization, right: $grant->right);
		$after = $this->withEntry(entries: $before, grant: $grant);
		if ($after === $before) {
			return false;
		}

		$authorization[$grant->right] = $after;
		$organisation->setAuthorization($authorization);
		$this->organisations->update($organisation);

		return true;
	}//end give()

	/**
	 * The entries with the grant's group's entry replaced by the grant's, last.
	 *
	 * @param array<int, mixed> $entries The entries as stored.
	 * @param SpecialRightGrant $grant   The grant.
	 *
	 * @return array<int, mixed> The entries.
	 */
	private function withEntry(array $entries, SpecialRightGrant $grant): array {
		$after = [];
		foreach ($entries as $existing) {
			if ($this->groupOf(entry: $existing) !== $grant->group) {
				$after[] = $existing;
			}
		}

		$after[] = $grant->entry();
		return $after;
	}//end withEntry()

	/**
	 * Give a group a special right in every organisation of the instance.
	 *
	 * The right is read from the organisation a record belongs to, so an app
	 * whose service identity works on records of every organisation names it in
	 * each. Run again on every upgrade: an organisation made since is covered
	 * then, and one that already has the entry is not written.
	 *
	 * @param SpecialRightGrant $grant The right, the group that holds it and what it is narrowed to.
	 *
	 * @return array{organisations: int, changed: int} How many organisations were seen and written.
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	#[\Override]
	public function giveInEveryOrganisation(SpecialRightGrant $grant): array {
		return $this->inEveryOrganisation(
			change: fn (Organisation $organisation): bool => $this->give(organisationUuid: (string)$organisation->getUuid(), grant: $grant)
		);
	}//end giveInEveryOrganisation()

	/**
	 * The organisation a record belongs to, or null when it cannot be found.
	 *
	 * @param ObjectEntity $object The record.
	 *
	 * @return Organisation|null The organisation, or null.
	 */
	private function organisationOf(ObjectEntity $object): ?Organisation {
		$uuid = $this->uuidOrDefault(uuid: $object->getOrganisation());
		if ($uuid === null) {
			return null;
		}

		try {
			return $this->organisations->findByUuid($uuid);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[OrganisationSpecialRights] Could not load the organisation of a record; no special right is read',
				context: ['file' => __FILE__, 'line' => __LINE__, 'organisation' => $uuid, 'error' => $e->getMessage()]
			);
		}

		return null;
	}//end organisationOf()

	/**
	 * The group one entry names, or null when the entry is neither shape.
	 *
	 * @param mixed $entry The entry as stored.
	 *
	 * @return string|null The group id, or null.
	 */
	private function groupOf(mixed $entry): ?string {
		if (is_array($entry) === true) {
			$entry = ($entry['group'] ?? null);
		}

		if (is_string($entry) === false || in_array(needle: $entry, haystack: ['', self::EVERYONE], strict: true) === true) {
			return null;
		}

		return $entry;
	}//end groupOf()

	/**
	 * Whether one entry names one of the caller's groups.
	 *
	 * @param mixed    $entry      The entry as stored.
	 * @param string[] $userGroups The caller's group ids.
	 *
	 * @return bool True when it does.
	 */
	private function namesAGroupOf(mixed $entry, array $userGroups): bool {
		$group = $this->groupOf(entry: $entry);

		return $group !== null && in_array(needle: $group, haystack: $userGroups, strict: true) === true;
	}//end namesAGroupOf()

	/**
	 * Whether one entry reaches this record: a plain group reaches every record, a narrowed one only its register and schemas.
	 *
	 * @param mixed        $entry  The entry as stored.
	 * @param ObjectEntity $object The record.
	 *
	 * @return bool True when it does.
	 */
	private function entryCovers(mixed $entry, ObjectEntity $object): bool {
		if (is_array($entry) === false) {
			return true;
		}

		return $this->registerCovers(entry: $entry, object: $object) === true
			&& $this->schemasCover(entry: $entry, object: $object) === true;
	}//end entryCovers()

	/**
	 * Whether a narrowed entry's register, when it names one, is the record's register.
	 *
	 * @param array<string, mixed> $entry  The entry as stored.
	 * @param ObjectEntity         $object The record.
	 *
	 * @return bool True when the entry names no register or names this one.
	 */
	private function registerCovers(array $entry, ObjectEntity $object): bool {
		if (array_key_exists('register', $entry) === false) {
			return true;
		}

		return $this->names(wanted: [$entry['register']], names: $this->namesOf(
			id: (string)$object->getRegister(),
			load: fn (string $id): Register => $this->registers->find(id: $id, _rbac: false, _multitenancy: false)
		));
	}//end registerCovers()

	/**
	 * Whether a narrowed entry's schema list, when it has one, names the record's schema.
	 *
	 * @param array<string, mixed> $entry  The entry as stored.
	 * @param ObjectEntity         $object The record.
	 *
	 * @return bool True when the entry has no schema list or it names this schema; false for a list that is not a list.
	 */
	private function schemasCover(array $entry, ObjectEntity $object): bool {
		if (array_key_exists('schemas', $entry) === false) {
			return true;
		}

		if (is_array($entry['schemas']) === false) {
			return false;
		}

		return $this->names(wanted: $entry['schemas'], names: $this->namesOf(
			id: (string)$object->getSchema(),
			load: fn (string $id): Schema => $this->schemas->find(id: $id, _rbac: false, _multitenancy: false)
		));
	}//end schemasCover()

	/**
	 * Whether one of the wanted references is among the names a record answers to.
	 *
	 * @param array<int|string, mixed> $wanted The references an entry lists.
	 * @param string[] $names The slug, uuid and id of the record's register or schema.
	 *
	 * @return bool True on a match. An empty list on either side matches nothing.
	 */
	private function names(array $wanted, array $names): bool {
		foreach ($wanted as $reference) {
			if ($this->isReference(reference: $reference) === true
				&& in_array(needle: (string)$reference, haystack: $names, strict: true) === true
			) {
				return true;
			}
		}

		return false;
	}//end names()

	/**
	 * Whether a listed value can name a register or schema: a non-empty string or an int.
	 *
	 * @param mixed $reference The value an entry lists.
	 *
	 * @return bool True when it can.
	 */
	private function isReference(mixed $reference): bool {
		return (is_string($reference) === true && $reference !== '') || is_int($reference) === true;
	}//end isReference()

	/**
	 * The id, slug and uuid a record's register or schema answers to.
	 *
	 * @param string $id The id the record carries.
	 * @param callable(string): (Register|Schema) $load Loads it, without the caller's own rules.
	 *
	 * @return string[] The names, empty when it cannot be loaded.
	 */
	private function namesOf(string $id, callable $load): array {
		if ($id === '') {
			return [];
		}

		$entity = $this->loadedOrNull(id: $id, load: $load);
		if ($entity === null) {
			return [];
		}

		return array_values(
			array_filter(
				[$id, (string)$entity->getSlug(), (string)$entity->getUuid()],
				static fn (string $name): bool => $name !== ''
			)
		);
	}//end namesOf()

	/**
	 * The register or schema a record names, or null (logged) when it cannot be loaded.
	 *
	 * @param string                              $id   The id the record carries.
	 * @param callable(string): (Register|Schema) $load Loads it, without the caller's own rules.
	 *
	 * @return Register|Schema|null The entity.
	 */
	private function loadedOrNull(string $id, callable $load): Register|Schema|null {
		try {
			return $load($id);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[OrganisationSpecialRights] Could not load the register or schema of a record; a narrowed entry admits nobody',
				context: ['file' => __FILE__, 'line' => __LINE__, 'id' => $id, 'error' => $e->getMessage()]
			);

			return null;
		}
	}//end loadedOrNull()
}//end class
