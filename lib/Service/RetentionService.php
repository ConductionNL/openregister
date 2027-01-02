<?php

/**
 * OpenRegister Retention Service
 *
 * Orchestrates archival lifecycle operations: metadata population, archiefactiedatum
 * calculation, selectielijst lookup, legal hold management, and destruction coordination.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/retention-management/spec.md#requirement-objects-must-carry-mdto-compliant-archival-metadata-in-the-retention-field
 * @spec openspec/specs/retention-management/spec.md#requirement-the-system-must-calculate-archiefactiedatum-using-configurable-afleidingswijzen
 * @spec openspec/specs/retention-management/spec.md#requirement-the-system-must-generate-destruction-lists-via-a-background-job
 * @spec openspec/specs/retention-management/spec.md
 * @spec openspec/specs/retention-management/spec.md
 * @spec openspec/specs/retention-management/spec.md
 * @spec openspec/specs/retention-management/spec.md
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Service\Archival\CategoryChange;
use OCA\OpenRegister\Service\Archival\DestructionListDraft;
use OCA\OpenRegister\Service\Archival\DestructionListTally;
use OCA\OpenRegister\Service\Archival\RetentionBlockRules;
use OCA\OpenRegister\Service\Archival\PendingDestructionLists;
use DateTime;
use Exception;
use OCA\OpenRegister\Service\Archival\HoldStamp;
use OCA\OpenRegister\Service\Archival\LegalHoldLedger;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\ObjectStateWriteException;
use OCA\OpenRegister\Exception\ValidationException;
use OCA\OpenRegister\Service\Archival\Appraisal;
use OCA\OpenRegister\Service\Archival\ActionDateFollower;
use OCA\OpenRegister\Service\Archival\ArchivalDefaults;
use OCA\OpenRegister\Service\Archival\ArchiveActionDateCalculator;
use OCA\OpenRegister\Service\Archival\CategoryDeclaration;
use OCA\OpenRegister\Service\Archival\ClassificationOverride;
use OCA\OpenRegister\Service\Archival\RecordState;
use OCA\OpenRegister\Service\Archival\RetentionRowScanner;
use OCA\OpenRegister\Service\Archival\SelectielijstResolver;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Service\Archival\HoldAction;

/**
 * Service for managing retention lifecycle of register objects.
 *
 * Handles MDTO-compliant archival metadata, selectielijst lookups,
 * archiefactiedatum calculation, legal holds, and destruction workflows.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 */
class RetentionService implements RetentionServiceInterface {

	/**
	 * Why a destruction rule refused an object (destructionRefusalIn()).
	 */
	public const REFUSAL_NOT_NOMINATED = RetentionBlockRules::REFUSAL_NOT_NOMINATED;
	public const REFUSAL_NOT_LIVE = RetentionBlockRules::REFUSAL_NOT_LIVE;
	public const REFUSAL_NOT_DUE = RetentionBlockRules::REFUSAL_NOT_DUE;
	public const REFUSAL_FROZEN = 'record_frozen';
	public const REFUSAL_LEGAL_HOLD = 'legal_hold';
	public const REFUSAL_ALREADY_LISTED = 'already_on_a_list';
	public const REFUSAL_NOT_NOMINATED_FOR_ANONYMISING = 'not_nominated_for_anonymising';

	/**
	 * Immutable archival statuses (no further updates allowed).
	 *
	 * @var string[]
	 */
	private const IMMUTABLE_STATUSES = RecordState::IMMUTABLE_ALIASES;

	/**
	 * Reads the destruction lists still pending.
	 *
	 * @var PendingDestructionLists
	 */
	private readonly PendingDestructionLists $pendingLists;

	/**
	 * Builds a new destruction list and its entries.
	 *
	 * @var DestructionListDraft
	 */
	private readonly DestructionListDraft $draft;

	/**
	 * Decides whether an update changes a record's category, and whether it may.
	 *
	 * @var CategoryChange
	 */
	private readonly CategoryChange $categoryChange;

	/**
	 * Counts what a carried-out destruction list destroyed, for its certificate.
	 *
	 * @var DestructionListTally
	 */
	private readonly DestructionListTally $tally;

	/**
	 * The disposal rules read from a retention block alone.
	 *
	 * @var RetentionBlockRules
	 */
	private readonly RetentionBlockRules $blockRules;

	/**
	 * The archival defaults a record gets when it is first archived.
	 *
	 * @var ArchivalDefaults
	 */
	private readonly ArchivalDefaults $defaults;

	/**
	 * The optional inherited appraisal and destruction-list link conflicts.
	 *
	 * @var RetentionArchivalChecks
	 */
	private readonly RetentionArchivalChecks $archival;

	/**
	 * Current user session.
	 *
	 * @var IUserSession
	 */
	private readonly IUserSession $userSession;

	/**
	 * Logger.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Constructor.
	 *
	 * @param RetentionStores $stores The object, schema, register and audit trail mappers.
	 * @param RetentionRules $rules Archival settings, row scanner, action date calculator and selectielijst resolver.
	 * @param RetentionRuntime $runtime The user session and the logger.
	 * @param RetentionArchivalChecks|null $archival The inherited appraisal and the destruction-list link conflicts, each optional.
	 *
	 * @SuppressWarnings(PHPMD.ExcessiveParameterList) A DI constructor for an aggregate service.
	 *              Every parameter is a distinct collaborator this class genuinely uses, and the tenth
	 *              arrived by EXTRACTING logic out of this class rather than adding any: collapsing them
	 *              behind a parameter object would hide the dependency graph without reducing it.
	 */
	public function __construct(
		private readonly RetentionStores $stores,
		private readonly RetentionRules $rules,
		RetentionRuntime $runtime,
		?RetentionArchivalChecks $archival=null,
	) {
		$this->userSession  = $runtime->userSession;
		$this->logger       = $runtime->logger;
		$this->archival     = ($archival ?? new RetentionArchivalChecks());
		$this->pendingLists = new PendingDestructionLists(stores: $stores, rules: $rules);
		$this->draft        = new DestructionListDraft();
		$this->categoryChange = new CategoryChange();
		$this->tally          = new DestructionListTally();
		$this->blockRules     = new RetentionBlockRules();
		$this->defaults       = new ArchivalDefaults(rules: $rules);
	}//end __construct()

	/**
	 * Apply archival metadata to an object based on its schema's archive configuration.
	 *
	 * Called during object creation to populate retention fields from schema defaults
	 * and selectielijst mappings.
	 *
	 * @param ObjectEntity $object The object entity to populate
	 * @param Schema $schema The schema with archive configuration
	 *
	 * @return ObjectEntity The object with archival metadata applied
	 *
	 * @spec openspec/specs/retention-management/spec.md#requirement-objects-must-carry-mdto-compliant-archival-metadata-in-the-retention-field
	 * @spec openspec/specs/retention-management/spec.md
	 */
	#[\Override]
	public function applyArchivalMetadata(ObjectEntity $object, Schema $schema): ObjectEntity {
		$archiveConfig = $schema->getArchive();

		// Skip if archive is not enabled for this schema.
		if (empty($archiveConfig) === true || ($archiveConfig['enabled'] ?? false) === false) {
			return $object;
		}

		$retention = $object->getRetention() ?? [];

		// Do not overwrite if archival metadata already present.
		if (empty($retention['archiefnominatie']) === false) {
			return $object;
		}

		$object->setRetention($this->defaults->retentionFor(object: $object, schema: $schema));

		return $object;
	}//end applyArchivalMetadata()

	/**
	 * Refuse a record whose category override names no selectielijst row.
	 *
	 * @param Schema               $schema The record's schema
	 * @param array<string, mixed> $data   The record's data as it will be stored
	 *
	 * @return void
	 *
	 * @throws ValidationException When the override is not text or matches no selectielijst row
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	#[\Override]
	public function guardClassificationOverride(Schema $schema, array $data): void {
		$override = new ClassificationOverride();
		$override->guard(
			record: [
				'property' => $override->propertyOf(archive: $schema->getArchive(), configuration: ($schema->getConfiguration() ?? [])),
				'data' => $data,
			],
			resolver: $this->rules->listResolver
		);
	}//end guardClassificationOverride()

	/**
	 * Follow a changed category override on one update of a record.
	 *
	 * A record that is still active is re-derived from its new category. A
	 * record already nominated at its terminal state keeps that decision:
	 * changing its category is refused, because re-nominating it is the
	 * explicit recompute's job, which records who asked and why.
	 *
	 * Only a change of the override itself counts: an edit that leaves it
	 * alone never re-derives or refuses, even when the schema's own category
	 * has moved since the record was created.
	 *
	 * @param RecordUpdate $update The record, its schema and its data before the update
	 *
	 * @return ObjectEntity The record, re-derived when its category changed
	 *
	 * @throws ObjectStateWriteException When a nominated record's category changes
	 * @throws ValidationException       When the override is not text or matches no selectielijst row
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	#[\Override]
	public function applyClassification(RecordUpdate $update): ObjectEntity {
		$object   = $update->object;
		$property = $this->categoryChange->property(update: $update);
		if ($property === null || $this->categoryChange->unchanged(update: $update, property: $property) === true) {
			return $object;
		}

		$data = $object->getObject();
		$this->guardClassificationOverride(schema: $update->schema, data: $data);

		// An archivist's assignment wins over the property, so changing the property changes nothing.
		if ((new ClassificationOverride())->assigned(retention: $object->getRetention()) !== null) {
			return $object;
		}

		$declaration = new CategoryDeclaration(archive: $update->schema->getArchive(), configuration: ($update->schema->getConfiguration() ?? []));
		$effective = (new ClassificationOverride())->effective(declaration: $declaration, data: $data);
		$retention = ($object->getRetention() ?? []);
		if ($effective === ($retention['classification'] ?? null)) {
			return $object;
		}

		$this->categoryChange->assertMayChange(retention: $retention, effective: $effective);

		unset($retention['archiefnominatie'], $retention['archiefactiedatum'], $retention['selectielijstBron']);
		$object->setRetention($retention);

		return $this->applyArchivalMetadata(object: $object, schema: $update->schema);
	}//end applyClassification()

	/**
	 * Calculate archiefactiedatum based on the schema's afleidingswijze.
	 *
	 * Delegates to {@see ArchiveActionDateCalculator}, which owns the whole
	 * question of where a retention period starts counting from and what to do
	 * when it cannot be answered. Kept here because callers and the spec both
	 * name this method.
	 *
	 * @param RetentionClock $clock The object, its schema (with the afleidingswijze config) and the ISO 8601 retention period
	 *
	 * @return string|null ISO 8601 date string or null if calculation not possible
	 *
	 * @spec openspec/specs/retention-management/spec.md#requirement-the-system-must-calculate-archiefactiedatum-using-configurable-afleidingswijzen
	 * @spec openspec/specs/retention-management/spec.md
	 */
	#[\Override]
	public function calculateArchiveActionDate(RetentionClock $clock): ?string {
		return $this->rules->actionDateCalculator->calculate(clock: $clock);
	}//end calculateArchiveActionDate()

	/**
	 * Recalculate archiefactiedatum when one update changed the source property.
	 *
	 * The source is the property the schema's derivation method reads: the
	 * `sourceDateProperty` under `ander_datumkenmerk`, the reference under the
	 * relation methods, `bronEigenschap` under `eigenschap` and the closure
	 * field under `afgehandeld` and `termijn`.
	 *
	 * @param RecordUpdate $update The record, its schema and its data before the update
	 *
	 * @return ObjectEntity The object with recalculated dates
	 *
	 * @spec openspec/specs/retention-management/spec.md#requirement-the-destruction-date-follows-its-source-date-under-every-method
	 */
	#[\Override]
	public function recalculateActionDate(RecordUpdate $update): ObjectEntity {
		$object = $update->object;
		$archiveConfig = $update->schema->getArchive();
		if (empty($archiveConfig) === true || ($archiveConfig['enabled'] ?? false) === false) {
			return $object;
		}

		$property = $this->rules->actionDateCalculator->sourcePropertyOf(archiveConfig: $archiveConfig);
		if ($property === null) {
			return $object;
		}

		if (($update->previousData[$property] ?? null) !== ($object->getObject()[$property] ?? null)) {
			$this->followSourceDate(object: $object, schema: $update->schema);
		}

		return $object;
	}//end recalculateActionDate()

	/**
	 * Recalculate a record's archiefactiedatum from its current source date.
	 *
	 * Used for a record whose own data did not change but whose source date
	 * did, such as a contact person whose client's end date moved.
	 *
	 * @param ObjectEntity $object The record
	 * @param Schema       $schema Its schema
	 *
	 * @return bool True when the archiefactiedatum changed
	 *
	 * @spec openspec/specs/retention-management/spec.md#requirement-the-destruction-date-follows-its-source-date-under-every-method
	 */
	#[\Override]
	public function followSourceDate(ObjectEntity $object, Schema $schema): bool {
		$archiveConfig = $schema->getArchive();
		if (empty($archiveConfig) === true || ($archiveConfig['enabled'] ?? false) === false) {
			return false;
		}

		$retention = ($object->getRetention() ?? []);

		if (empty($retention['archiefnominatie']) === true) {
			if (empty($archiveConfig['defaultNominatie']) === true) {
				return false;
			}

			$this->applyArchivalMetadata(object: $object, schema: $schema);

			return (($object->getRetention() ?? [])['archiefactiedatum'] ?? null) !== ($retention['archiefactiedatum'] ?? null);
		}

		$follower = new ActionDateFollower(calculator: $this->rules->actionDateCalculator, auditMapper: $this->stores->auditMapper, logger: $this->logger);

		return $follower->follow(object: $object, schema: $schema);
	}//end followSourceDate()

	/**
	 * Look up a selectielijst entry by categorie code.
	 *
	 * Delegates to {@see \OCA\OpenRegister\Service\Archival\SelectielijstResolver},
	 * which owns the whole question of WHICH revision of a category applies now
	 * that a list is imported with a version. Kept here because callers and the
	 * spec both name this method, the same arrangement
	 * {@see calculateArchiveActionDate()} has with ArchiveActionDateCalculator.
	 *
	 * @param string $category The selectielijst category code (e.g., B1, A1)
	 *
	 * @return array|null The selectielijst entry data or null if not found
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	#[\Override]
	public function lookupSelectielijstEntry(string $category): ?array {
		return $this->rules->listResolver->lookupSelectielijstEntry(category: $category);
	}//end lookupSelectielijstEntry()

	/**
	 * Validate that an object is not in an immutable archival status.
	 *
	 * @param ObjectEntity $object The object to check
	 *
	 * @return string|null Error code if immutable, null if mutable
	 *
	 * @spec exclude Archival-status immutability guard (vernietigd/overgebracht → error code); sibling of the
	 *              already-annotated archival methods, owned by archival-destruction-workflow. No distinct contract.
	 */
	#[\Override]
	public function validateNotImmutable(ObjectEntity $object): ?string {
		$retention = $object->getRetention() ?? [];
		$status = $retention['archiefstatus'] ?? null;

		// Both spellings of both states. An install that has not written a
		// record since the vocabulary landed still holds the Dutch one, and a
		// guard that stopped recognising `overgebracht` would unlock every
		// transferred record it has.
		if (in_array($status, RecordState::DESTROYED_ALIASES, true) === true) {
			return 'OBJECT_DESTROYED';
		}

		if (in_array($status, RecordState::TRANSFERRED_ALIASES, true) === true) {
			return 'OBJECT_TRANSFERRED';
		}

		return null;
	}//end validateNotImmutable()

	/**
	 * Place a legal hold on an object, as ordered.
	 *
	 * @param ObjectEntity $object The object to place the hold on
	 * @param HoldOrder    $order  Why, and for which matter
	 *
	 * @return ObjectEntity The object with legal hold applied
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	#[\Override]
	public function placeHold(ObjectEntity $object, HoldOrder $order): ObjectEntity {
		$stamp = new HoldStamp(userId: $this->currentUserIdOrSystem(), now: (new DateTime())->format('c'));
		// One hold per matter, the same ledger LegalHoldService writes (#4172).
		$object->setRetention(
			(new LegalHoldLedger())->placeAction(
				retention: ($object->getRetention() ?? []),
				action: new HoldAction(ownerKey: $order->ownerKey, reason: $order->reason, stamp: $stamp)
			)
		);

		return $object;
	}//end placeHold()

	/**
	 * Release a legal hold on an object, as ordered.
	 *
	 * @param ObjectEntity $object The object to release the hold from
	 * @param HoldOrder    $order  Why, and for which matter; no matter releases every hold
	 *
	 * @return ObjectEntity The object with legal hold released
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	#[\Override]
	public function releaseHold(ObjectEntity $object, HoldOrder $order): ObjectEntity {
		$retention = $object->getRetention() ?? [];
		$ledger = new LegalHoldLedger();
		if ($ledger->activeHolds(retention: $retention) === []) {
			return $object;
		}

		$stamp = new HoldStamp(userId: $this->currentUserIdOrSystem(), now: (new DateTime())->format('c'));
		$object->setRetention(
			$ledger->releaseAction(
				retention: $retention,
				action: new HoldAction(ownerKey: $order->ownerKey, reason: $order->reason, stamp: $stamp)
			)
		);

		return $object;
	}//end releaseHold()

	/**
	 * Check if an object has an active legal hold.
	 *
	 * Delegates to {@see ObjectEntity::hasActiveLegalHold()}, the single
	 * definition of "held". Kept as a service method because the destruction
	 * and sweep jobs already ask the question here.
	 *
	 * @param ObjectEntity $object The object to check
	 *
	 * @return bool True if object has active legal hold
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	#[\Override]
	public function hasActiveLegalHold(ObjectEntity $object): bool {
		return $object->hasActiveLegalHold();
	}//end hasActiveLegalHold()

	/**
	 * Extend archiefactiedatum by a period for excluded/rejected objects.
	 *
	 * @param ObjectEntity $object The object to extend
	 * @param string|null $extensionPeriod ISO 8601 duration (default from settings)
	 *
	 * @return ObjectEntity The object with extended archiefactiedatum
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	#[\Override]
	public function extendArchiveActionDate(ObjectEntity $object, ?string $extensionPeriod = null): ObjectEntity {
		$retention = $object->getRetention() ?? [];

		if (empty($retention['archiefactiedatum']) === true) {
			return $object;
		}

		$extensionPeriod ??= ($this->rules->settingsHandler->getArchivalSettingsOnly()['defaultExtensionPeriod'] ?? 'P1Y');

		try {
			$retention = $this->blockRules->withExtendedActionDate(retention: $retention, extensionPeriod: $extensionPeriod);
			$object->setRetention($retention);
		} catch (Exception $e) {
			$this->logger->warning('[RetentionService] Failed to extend archiefactiedatum: ' . $e->getMessage());
		}

		return $object;
	}//end extendArchiveActionDate()

	/**
	 * Visit every object carrying a retention decision, wherever it lives.
	 *
	 * Delegates to {@see RetentionRowScanner}, which owns the whole question of
	 * WHERE a retention decision is stored: the per-schema magic tables and the
	 * legacy blob table both, paged, with a cap per run. Kept here because both
	 * archival background jobs already ask this service for the sweep.
	 *
	 * @param callable $accept     Predicate answering whether one object is a match.
	 * @param int|null $maxMatches Cap for this run; defaults to the scanner's own.
	 *
	 * @return array{objects: ObjectEntity[], scanned: int, truncated: bool} The matches,
	 *               how many rows were inspected, and whether the cap stopped the run.
	 *
	 * @psalm-param callable(ObjectEntity): bool $accept
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 * @spec openspec/specs/retention-management/spec.md#requirement-the-system-must-generate-destruction-lists-via-a-background-job
	 */
	#[\Override]
	public function scanObjectsWithRetention(callable $accept, ?int $maxMatches = null): array {
		return $this->rules->rowScanner->scan(accept: $accept, maxMatches: $maxMatches);
	}//end scanObjectsWithRetention()

	/**
	 * Find objects eligible for destruction.
	 *
	 * Objects whose appraisal is destroy, whose archiefactiedatum has passed,
	 * whose record state is still live, that are not immutable, carry no active
	 * legal hold, and are not already on a pending destruction list.
	 *
	 * @param array $excludeUuids UUIDs to exclude (already on pending lists)
	 *
	 * @return ObjectEntity[] Array of eligible objects
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	#[\Override]
	public function findEligibleForDestruction(array $excludeUuids = []): array {
		$sweep = new DisposalSweep(today: (new DateTime())->format('Y-m-d'), excludeUuids: $excludeUuids);

		$scan = $this->scanObjectsWithRetention(
			accept: fn (ObjectEntity $object): bool => $this->destructionRefusalIn(object: $object, sweep: $sweep) === null
		);

		return $scan['objects'];
	}//end findEligibleForDestruction()

	/**
	 * Find objects a destruction list should carry for anonymising.
	 *
	 * The same rules as {@see findEligibleForDestruction()} with the one word
	 * changed: the appraisal is anonymise (any spelling). The list carries them
	 * with `action: anonymise`, so the reviewer sees them beside the records to
	 * destroy and an approval never destroys them (design D-1: anonymising is
	 * its own action, not a destroy with exceptions).
	 *
	 * @param array $excludeUuids UUIDs to exclude (already on pending lists)
	 *
	 * @return ObjectEntity[] Array of eligible objects
	 *
	 * @spec openspec/specs/retention-management/spec.md#requirement-anonymising-is-an-archival-action-a-result-type-can-choose-req-aao-001
	 */
	#[\Override]
	public function findEligibleForAnonymisation(array $excludeUuids = []): array {
		$sweep = new DisposalSweep(today: (new DateTime())->format('Y-m-d'), excludeUuids: $excludeUuids);

		$scan = $this->scanObjectsWithRetention(
			accept: fn (ObjectEntity $object): bool => $this->anonymisationRefusalIn(object: $object, sweep: $sweep) === null
		);

		return $scan['objects'];
	}//end findEligibleForAnonymisation()

	/**
	 * The first rule that keeps one object off a list as an anonymisation, or null when none does.
	 *
	 * The destruction rules, in the same order, over an anonymise nomination: a
	 * record that is not live, not due, frozen, held, already listed or held
	 * back by a permanently kept ancestor is not anonymised either.
	 *
	 * @param ObjectEntity  $object The object to judge.
	 * @param DisposalSweep $sweep  Today, and the UUIDs already on a pending destruction list.
	 *
	 * @return string|null REFUSAL_NOT_NOMINATED_FOR_ANONYMISING, another REFUSAL_* reason, an InheritedAppraisal reason, or null.
	 *
	 * @spec openspec/specs/retention-management/spec.md#requirement-anonymising-is-an-archival-action-a-result-type-can-choose-req-aao-001
	 */
	public function anonymisationRefusalIn(ObjectEntity $object, DisposalSweep $sweep): ?string {
		$retention = ($object->getRetention() ?? []);
		if (in_array(($retention['archiefnominatie'] ?? ''), Appraisal::ANONYMISE_ALIASES, true) === false) {
			return self::REFUSAL_NOT_NOMINATED_FOR_ANONYMISING;
		}

		return ($this->blockRules->dueAndLiveRefusal(retention: $retention, today: $sweep->today)
			?? $this->objectDestructionRefusal(object: $object, excludeUuids: $sweep->excludeUuids)
			?? $this->heldBackByAncestor(object: $object));
	}//end anonymisationRefusalIn()

	/**
	 * The first destruction rule that refuses one object in a sweep, or null when none does.
	 *
	 * The one rule, read by the daily sweep (through findEligibleForDestruction())
	 * and by an app that asks for a list of its own (DestructionListCreator),
	 * so the two cannot drift apart.
	 *
	 * @param ObjectEntity  $object The object to judge.
	 * @param DisposalSweep $sweep  Today, and the UUIDs already on a pending destruction list.
	 *
	 * @return string|null One of the REFUSAL_* reasons or an InheritedAppraisal reason, or null when the object may be destroyed.
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 * @spec openspec/specs/archivering-vernietiging/spec.md
	 */
	#[\Override]
	public function destructionRefusalIn(ObjectEntity $object, DisposalSweep $sweep): ?string {
		// The retention rules first, then the rules about this object, then the
		// ancestors it inherits a permanent appraisal from, in that order: the
		// walk reads other objects, so it runs only for an object that would
		// otherwise go.
		return ($this->blockRules->destructionRefusal(retention: ($object->getRetention() ?? []), today: $sweep->today)
			?? $this->objectDestructionRefusal(object: $object, excludeUuids: $sweep->excludeUuids)
			?? $this->heldBackByAncestor(object: $object));
	}//end destructionRefusalIn()

	/**
	 * Why a declared ancestor holds an object back, or null when none does.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return string|null An InheritedAppraisal reason naming the ancestor or the unresolved reference.
	 *
	 * @spec openspec/specs/archivering-vernietiging/spec.md
	 */
	#[\Override]
	public function heldBackByAncestor(ObjectEntity $object): ?string {
		return $this->archival->inherited?->holdBack(object: $object);
	}//end heldBackByAncestor()

	/**
	 * The first rule on the object's state that refuses destruction.
	 *
	 * @param ObjectEntity $object       The object to judge.
	 * @param array        $excludeUuids UUIDs already on a pending destruction list.
	 *
	 * @return string|null REFUSAL_FROZEN, REFUSAL_LEGAL_HOLD, REFUSAL_ALREADY_LISTED, or null.
	 */
	private function objectDestructionRefusal(ObjectEntity $object, array $excludeUuids): ?string {
		// Skip objects in an immutable archival status (destroyed, transferred).
		//
		// ⚠️ THIS IS A BELT OVER BRACES AND NO TEST CAN REDDEN ON IT ALONE: every
		// spelling {@see validateNotImmutable()} rejects is already outside
		// ACTIVE_ALIASES, so the check above has excluded the object first. It
		// is kept, and its redundancy named rather than quietly relied on,
		// because the live-state list is the thing most likely to grow: the day
		// a new state counts as live, this line is what stops a transferred
		// record being swept while nobody is looking at this method.
		if ($this->validateNotImmutable(object: $object) !== null) {
			return self::REFUSAL_FROZEN;
		}

		if (((($object->getRetention() ?? [])['legalHold'] ?? [])['active'] ?? false) === true) {
			return self::REFUSAL_LEGAL_HOLD;
		}

		if (in_array($object->getUuid(), $excludeUuids, true) === true) {
			return self::REFUSAL_ALREADY_LISTED;
		}

		return null;
	}//end objectDestructionRefusal()

	/**
	 * Find objects eligible for transfer to an e-Depot.
	 *
	 * Objects whose appraisal is retain-permanently, whose archiefactiedatum has
	 * passed, whose record state is not already transferred or destroyed, that
	 * carry no active legal hold, and are not already on an active transfer
	 * list.
	 *
	 * @param array $excludeUuids UUIDs to exclude (already on active transfer lists)
	 *
	 * @return ObjectEntity[] Array of eligible objects
	 *
	 * @spec openspec/specs/edepot-transfer/spec.md#requirement-the-system-must-support-transfer-list-management
	 */
	#[\Override]
	public function findEligibleForTransfer(array $excludeUuids = []): array {
		$sweep = new DisposalSweep(today: (new DateTime())->format('Y-m-d'), excludeUuids: $excludeUuids);

		$scan = $this->scanObjectsWithRetention(
			accept: fn (ObjectEntity $object): bool => in_array($object->getUuid(), $sweep->excludeUuids, true) === false
				&& $this->blockRules->isTransferable(retention: ($object->getRetention() ?? []), today: $sweep->today)
		);

		return $scan['objects'];
	}//end findEligibleForTransfer()

	/**
	 * Get UUIDs of objects already on pending destruction lists.
	 *
	 * @return string[] Array of object UUIDs
	 *
	 * @spec openspec/specs/retention-management/spec.md#requirement-the-system-must-generate-destruction-lists-via-a-background-job
	 */
	#[\Override]
	public function getObjectsOnPendingDestructionLists(): array {
		$listTable = $this->pendingLists->ids();
		if ($listTable === null) {
			return [];
		}

		try {
			return $this->pendingLists->listedUuids(ids: $listTable);
		} catch (Exception $e) {
			$this->logger->warning(
				'[RetentionService] Failed to get pending destruction list objects: ' . $e->getMessage()
			);
			return [];
		}//end try
	}//end getObjectsOnPendingDestructionLists()

	/**
	 * Create a destruction list as a register object.
	 *
	 * @param ObjectEntity[] $objects The objects to include in the destruction list
	 *
	 * @return array|null The destruction list data or null on failure
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 * @spec openspec/specs/archival-destruction-workflow/spec.md#requirement-a-destruction-list-names-the-linked-records-its-entries-clash-with
	 */
	#[\Override]
	public function createDestructionList(array $objects): ?array {
		if ($this->pendingLists->ids() === null) {
			$this->logger->warning('[RetentionService] Cannot create destruction list: register/schema not configured');
			return null;
		}

		// Once for the whole list: the finder queries each referencing
		// schema once for every entry together, never once per entry.
		$conflicts = ($this->archival->linkConflicts?->forEntries(entries: array_values($objects)) ?? []);

		$objectEntries = [];
		foreach ($objects as $object) {
			$found           = ($conflicts[(string) $object->getUuid()] ?? ['conflicts' => [], 'truncated' => false]);
			$entry           = $this->draft->entry(object: $object, action: self::listActionOf(retention: ($object->getRetention() ?? [])));
			$objectEntries[] = $this->draft->withConflicts(entry: $entry, found: $found);
		}

		$list = $this->draft->inReview(createdBy: $this->currentUserIdOrSystem(), entries: $objectEntries);
		return [...$list, 'linkConflictCount' => $this->draft->conflictCount(entries: $objectEntries)];
	}//end createDestructionList()

	/**
	 * The current user's ID, or 'system' when no user is logged in.
	 *
	 * @return string The user ID
	 */
	private function currentUserIdOrSystem(): string {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return 'system';
		}

		return $user->getUID();
	}//end currentUserIdOrSystem()

	/**
	 * The archival action a list entry carries: anonymise for an anonymise nomination, destroy otherwise.
	 *
	 * @param array<string, mixed> $retention The record's retention block.
	 *
	 * @return string Appraisal::ANONYMISE or Appraisal::DESTROY.
	 *
	 * @spec openspec/specs/retention-management/spec.md#requirement-anonymising-is-an-archival-action-a-result-type-can-choose-req-aao-001
	 */
	public static function listActionOf(array $retention): string {
		if (in_array(($retention['archiefnominatie'] ?? ''), Appraisal::ANONYMISE_ALIASES, true) === true) {
			return Appraisal::ANONYMISE;
		}

		return Appraisal::DESTROY;
	}//end listActionOf()

	/**
	 * The destruction certificate for a destruction that was carried out.
	 *
	 * @param ExecutedDestruction $execution The list, how many were destroyed, and when
	 *
	 * @return array The destruction certificate data
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	#[\Override]
	public function certify(ExecutedDestruction $execution): array {
		$destructionList = $execution->destructionList;

		return [
			'type' => 'verklaring_van_vernietiging',
			'destructionDate' => $execution->executedAt,
			'approvedBy' => array_column($destructionList['approvals'] ?? [], 'userId'),
			'destructionListUuid' => $destructionList['uuid'] ?? null,
			'totalDestroyed' => $execution->destroyedCount,
			'groupedBySchema' => $this->tally->groupedBySchema(destructionList: $destructionList),
			'selectielijstBron' => $this->tally->selectionListSources(destructionList: $destructionList),
			'complianceStatement' => 'Vernietiging conform Archiefwet 1995 en Archiefbesluit 1995',
			'immutable' => true,
		];
	}//end certify()
}//end class
