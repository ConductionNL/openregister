<?php

/**
 * OpenRegister DeclaredFlowDraft
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use DateTime;
use InvalidArgumentException;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\Flow\FlowSelection;
use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;

/**
 * Shapes the stored flow for one `x-openregister-flows` declaration: its
 * identity, the flow it shipped last time, a new inert flow, and the
 * declared graph and settings copied onto it.
 *
 * Built by {@see SchemaFlowImportListener}; it never stores anything.
 *
 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
 */
final class DeclaredFlowDraft {

	/**
	 * Constructor.
	 *
	 * @param FlowMapperInterface $flows The flow store, read to find a flow shipped earlier.
	 */
	public function __construct(
		private readonly FlowMapperInterface $flows,
	) {

	}//end __construct()

	/**
	 * The identity of one declaration: app, trimmed name and declaring schema.
	 *
	 * @param array<string, mixed> $declaration The declared flow.
	 * @param string               $schemaSlug  The declaring schema's slug.
	 *
	 * @return DeclaredFlowRun The identity.
	 *
	 * @throws InvalidArgumentException When the declaration has no name.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	public function runFor(array $declaration, string $schemaSlug): DeclaredFlowRun {
		$name = trim((string)($declaration['name'] ?? ''));
		if ($name === '') {
			throw new InvalidArgumentException('a declared flow needs a name');
		}

		$run = new DeclaredFlowRun();
		$run->name = $name;
		$run->app = (string)($declaration['app'] ?? 'openregister');
		$run->schemaSlug = $schemaSlug;
		return $run;
	}//end runFor()

	/**
	 * The stored flow this declaration shipped last time: same app, name and trigger schema.
	 *
	 * @param DeclaredFlowRun $run The declaring app, flow name and declaring schema's slug.
	 *
	 * @return Flow|null The flow, or null on a first import.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	public function findDeclared(DeclaredFlowRun $run): ?Flow {
		foreach ($this->flows->findAllFlows(selection: new FlowSelection(app: $run->app), query: new ListQuery(limit: 500)) as $candidate) {
			if ($candidate->getName() === $run->name && (string)$candidate->getTriggerSchema() === $run->schemaSlug) {
				return $candidate;
			}
		}

		return null;
	}//end findDeclared()

	/**
	 * A new flow for a first import: inert until adopted, and owned by a tenant.
	 *
	 * 🔴 IT MUST BELONG TO A TENANT, or it is imported into invisibility.
	 * Every flow READ is organisation-scoped (`FlowService::findAll()`), so a
	 * flow stored with no organisation is returned by nothing: it does not
	 * appear in the flows list, so it cannot be opened, so it can never be
	 * adopted — while sitting perfectly intact in the table. Measured
	 * 2026-08-28: the first shipped `x-openregister-flows` declaration
	 * imported with organisation NULL and was invisible to the API that lists
	 * it, next to two seeded flows that carried one and showed up fine.
	 *
	 * @param DeclaredFlowRun $run          The declaring app, flow name and declaring schema's slug.
	 * @param string|null     $organisation The tenant the flow belongs to.
	 *
	 * @return Flow The new, not yet stored flow.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	public function newFlow(DeclaredFlowRun $run, ?string $organisation): Flow {
		$flow = new Flow();
		$flow->setUuid($this->newUuid());
		$flow->setApp($run->app);
		$flow->setName($run->name);
		$flow->setTriggerSchema($run->schemaSlug);
		$flow->setCreated(new DateTime());

		// Inert until adopted. See SchemaFlowImportListener's class docblock.
		$flow->setEnabled(false);
		$flow->setOwner(null);
		$flow->setOrganisation($organisation);

		return $flow;
	}//end newFlow()

	/**
	 * Copy the declared graph and settings onto the flow (never enabled, owner or organisation).
	 *
	 * @param Flow                 $flow        The flow being imported.
	 * @param array<string, mixed> $declaration The declared flow.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	public function applyDeclaration(Flow $flow, array $declaration): void {
		$flow->setDescription(($declaration['description'] ?? null));
		$flow->setTrigger(($declaration['trigger'] ?? null));
		$flow->setTriggerRegister(($declaration['triggerRegister'] ?? null));
		$flow->setCron(($declaration['cron'] ?? null));
		$flow->setExecutionMode((string)($declaration['executionMode'] ?? Flow::MODE_ASYNC));
		$flow->setNodes((array)($declaration['nodes'] ?? []));
		$flow->setEdges((array)($declaration['edges'] ?? []));
		$flow->setLimits((array)($declaration['limits'] ?? []));
		$flow->setUpdated(new DateTime());
	}//end applyDeclaration()

	/**
	 * Mint a v4 uuid.
	 *
	 * @return string The uuid.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	private function newUuid(): string {
		$bytes = random_bytes(16);
		$bytes[6] = chr(0x40 | (ord($bytes[6]) & 0x0f));
		$bytes[8] = chr(0x80 | (ord($bytes[8]) & 0x3f));

		return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
	}//end newUuid()
}//end class
