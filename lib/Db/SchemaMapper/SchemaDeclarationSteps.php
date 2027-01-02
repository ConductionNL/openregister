<?php

/**
 * OpenRegister SchemaDeclarationSteps
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db\SchemaMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\SchemaMapper;

use Closure;
use LogicException;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaDeclarationCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaDeclarationChecksInterface;
use OCP\EventDispatcher\IEventDispatcher;
use Psr\Log\LoggerInterface;

/**
 * The save-time declaration checks of a schema, section by section, in SchemaDeclarationOrder's slots,
 * with the checks other areas contribute in theirs.
 *
 * SchemaMapper builds one per save from its own collaborators and runs each section through it.
 *
 * @spec exclude schema mapper plumbing moved out of the mapper, not a capability of its own
 */
final class SchemaDeclarationSteps {

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface      $logger          Where advisory checks warn.
	 * @param IEventDispatcher     $eventDispatcher Collects the contributed checks.
	 * @param Closure              $authorizationCheck Refuses an authorization block that cannot hold (the mapper's own check).
	 * @param SchemaSaveCheckState $state           The mapper's save-check state: discarded annotations and the contributed checks.
	 * @param Closure              $findSchema      Reads a schema by id without RBAC or multitenancy, for the relation check.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly IEventDispatcher $eventDispatcher,
		private readonly Closure $authorizationCheck,
		private readonly SchemaSaveCheckState $state,
		private readonly Closure $findSchema
	) {
	}//end __construct()

	/**
	 * Run one section's checks and the contributed checks in its slots, in slot order.
	 *
	 * The first check that throws refuses the save, so the order of
	 * SchemaDeclarationOrder decides which fault a schema with several is refused for.
	 *
	 * @param array<int, Closure> $steps  The mapper's own checks of one section, by slot.
	 * @param Schema              $schema The schema being saved.
	 *
	 * @return void
	 *
	 * @throws LogicException When a contributed check claims a slot already taken.
	 *
	 * @spec exclude schema mapper plumbing moved out of the mapper, not a capability of its own
	 */
	public function run(array $steps, Schema $schema): void {
		$steps = $this->withContributedSteps(steps: $steps, schema: $schema);
		ksort($steps);
		foreach ($steps as $step) {
			$step();
		}
	}//end run()

	/**
	 * The section's own steps plus the contributed checks whose slot falls in that section.
	 *
	 * @param array<int, callable> $steps  The section's own steps, keyed by slot.
	 * @param Schema               $schema The schema being saved.
	 *
	 * @return array<int, callable> The steps, keyed by slot, not yet in slot order.
	 *
	 * @throws LogicException When a contributed check claims a slot that is already taken.
	 */
	private function withContributedSteps(array $steps, Schema $schema): array {
		$section   = SchemaDeclarationOrder::sectionOf(position: (int) array_key_first($steps));
		$discarded = $this->state->discarded ?? new DiscardedAnnotations();
		foreach ($this->contributedDeclarationChecks() as $check) {
			$slot = $check->position();
			if ($slot < $section[0] || $slot > $section[1]) {
				continue;
			}

			if (isset($steps[$slot]) === true) {
				throw new LogicException('Two schema declaration checks claim slot '.$slot);
			}

			$steps[$slot] = static fn () => $check->check(schema: $schema, discarded: $discarded);
		}

		return $steps;
	}//end withContributedSteps()

	/**
	 * The checks other areas contribute, collected once per mapper (the save-check state keeps them).
	 *
	 * @return array<int, SchemaDeclarationCheckInterface>
	 *
	 * @throws LogicException When a contributed check names a slot outside every section.
	 */
	private function contributedDeclarationChecks(): array {
		$state = $this->state;
		if ($state->contributed !== null) {
			return $state->contributed;
		}

		$event = new SchemaDeclarationChecksEvent(
			warnsOnUnlinkable: static fn (): bool => $state->warnUnlinkable,
			storedSchema: static fn (): ?Schema => $state->stored
		);
		$this->eventDispatcher->dispatch(SchemaDeclarationChecksInterface::class, $event);
		self::assertKnownSlots(checks: $event->checks());
		$state->contributed = $event->checks();

		return $state->contributed;
	}//end contributedDeclarationChecks()

	/**
	 * Refuse a contributed check whose slot lies outside every section.
	 *
	 * @param array<int, SchemaDeclarationCheckInterface> $checks The contributed checks.
	 *
	 * @return void
	 *
	 * @throws LogicException When a check names an unknown slot.
	 */
	private static function assertKnownSlots(array $checks): void {
		foreach ($checks as $check) {
			if (SchemaDeclarationOrder::isSlot(position: $check->position()) === false) {
				throw new LogicException('Schema declaration check in unknown slot '.$check->position());
			}
		}
	}//end assertKnownSlots()

	/**
	 * What objects of this schema do: actions, relations and their records.
	 *
	 * @param Schema $schema The schema being saved.
	 *
	 * @return array<int, Closure> The checks by slot.
	 *
	 * @spec exclude schema mapper plumbing moved out of the mapper, not a capability of its own
	 */
	public function behaviourSteps(Schema $schema): array {
		return [
			SchemaDeclarationOrder::CONSENT => static fn () => (new SubjectDeclarationRefusals())->checkConsent(schema: $schema),
			SchemaDeclarationOrder::RELATIONS => fn () => (new RelationDeclarationCheck(
				findSchema: $this->findSchema
			))->check(schema: $schema),
		];
	}//end behaviourSteps()

	/**
	 * What the data of this schema means: quality, dedup, merge, party and retention; Compliance adds the archival check, Search the widgets.
	 *
	 * @param Schema $schema The schema being saved.
	 *
	 * @return array<int, Closure> The checks by slot.
	 *
	 * @spec exclude schema mapper plumbing moved out of the mapper, not a capability of its own
	 */
	public function dataSteps(Schema $schema): array {
		$advisory = new AdvisoryAnnotationChecks(logger: $this->logger, discarded: $this->state->discarded);
		$records = new RecordAnnotationRefusals();
		return [
			SchemaDeclarationOrder::QUALITY => static fn () => $advisory->checkQuality(schema: $schema),
			SchemaDeclarationOrder::DEDUP => static fn () => $advisory->checkDedup(schema: $schema),
			SchemaDeclarationOrder::IDENTITY => static fn () => (new IdentityDeclarationCheck())->check(schema: $schema),
			SchemaDeclarationOrder::HINGE => static fn () => $advisory->checkHinge(schema: $schema),
			SchemaDeclarationOrder::SURVIVORSHIP => static fn () => $advisory->checkSurvivorship(schema: $schema),
			SchemaDeclarationOrder::MERGE => static fn () => $advisory->checkMerge(schema: $schema),
			SchemaDeclarationOrder::PROCESSING => static fn () => $records->checkProcessing(schema: $schema),
			SchemaDeclarationOrder::SEARCH_RESULT => static fn () => $records->checkSearchResult(schema: $schema),
		];
	}//end dataSteps()

	/**
	 * How objects leave or enter: registry, links and extending forms; Integrations adds the hand-off and MCP checks.
	 *
	 * @param Schema $schema The schema being saved.
	 *
	 * @return array<int, Closure> The checks by slot.
	 *
	 * @spec exclude schema mapper plumbing moved out of the mapper, not a capability of its own
	 */
	public function exchangeSteps(Schema $schema): array {
		return [
			SchemaDeclarationOrder::REGISTRY => static fn () => (new SubjectDeclarationRefusals())->checkRegistry(schema: $schema),
			SchemaDeclarationOrder::EXTERNAL_LINKS => fn () => (new RecordAnnotationRefusals())->checkExternalLinks(schema: $schema),
			SchemaDeclarationOrder::EXTENDING_FORM => static fn () => (new PropertyDeclarationRefusals())->checkExtendingForm(schema: $schema),
		];
	}//end exchangeSteps()

	/**
	 * Who reaches what: authorization, hierarchy, matrix, reveal audit and classification.
	 *
	 * @param Schema $schema The schema being saved.
	 *
	 * @return array<int, Closure> The checks by slot.
	 *
	 * @spec exclude schema mapper plumbing moved out of the mapper, not a capability of its own
	 */
	public function accessSteps(Schema $schema): array {
		$access = new AccessDeclarationChecks(logger: $this->logger);
		return [
			SchemaDeclarationOrder::AUTHORIZATION => fn () => ($this->authorizationCheck)($schema),
			SchemaDeclarationOrder::HIERARCHY => static fn () => $access->checkHierarchy(schema: $schema),
			SchemaDeclarationOrder::DEPARTMENT_MATRIX => static fn () => $access->checkDepartmentMatrix(schema: $schema),
			SchemaDeclarationOrder::REVEAL_AUDIT => static fn () => $access->checkRevealAudit(schema: $schema),
			SchemaDeclarationOrder::CLASSIFICATION => static fn () => $access->checkClassification(schema: $schema),
			SchemaDeclarationOrder::BREAK_GLASS => static fn () => $access->checkBreakGlass(schema: $schema),
			SchemaDeclarationOrder::RELATIONSHIP_GRANTS => static fn () => $access->checkRelationshipGrants(schema: $schema),
			SchemaDeclarationOrder::CONFIDENTIALITY => static fn () => $access->checkConfidentiality(schema: $schema),
			SchemaDeclarationOrder::ORGANISATION => static fn () => $access->checkOrganisation(schema: $schema),
		];
	}//end accessSteps()
}//end class
