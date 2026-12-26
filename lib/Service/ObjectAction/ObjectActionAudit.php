<?php

/**
 * The one audit entry every run of an action writes on its subject.
 *
 * ```json
 * { "declaredAction": "publish", "kind": "steps", "run": "<uuid>|null", "inputsDigest": "sha256:…",
 *   "changes": [ { "step": "Indiener geïnformeerd", "kind": "message" } ], "outcome": "completed" }
 * ```
 *
 * The writes inside a run audit as usual; this entry is what ties them to
 * the pressed action by name. `kind: transition` has no run: its change is
 * the transition's own audit entry. Earlier `action.macro` entries stay as
 * they are, because the hash chain forbids rewriting them, and the history
 * reads both names.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ObjectAction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-every-run-is-audited-once-and-the-objects-action-history-can-be-read
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ObjectAction;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAuditEntry;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAuditRecorderInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Writes `action.run` entries.
 *
 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-every-run-is-audited-once-and-the-objects-action-history-can-be-read
 */
class ObjectActionAudit {

	/**
	 * The audit action of a run of a declared action.
	 *
	 * @var string
	 */
	public const ACTION_RUN = 'action.run';

	/**
	 * The audit action earlier macro runs wrote.
	 *
	 * @var string
	 */
	public const ACTION_MACRO = 'action.macro';

	/**
	 * Constructor.
	 *
	 * @param ObjectAuditRecorderInterface $auditTrail Writes the entry.
	 * @param LoggerInterface           $logger     Records a failure to write it.
	 * @param ObjectActionGate          $gate       The acting user.
	 */
	public function __construct(
		private readonly ObjectAuditRecorderInterface $auditTrail,
		private readonly LoggerInterface $logger,
		private readonly ObjectActionGate $gate,
	) {
	}//end __construct()

	/**
	 * Write the entry. A failure is logged and never undoes the run, which has happened.
	 *
	 * @param ObjectEntity           $object       The subject.
	 * @param ObjectActionDefinition $definition   The declared action: its key and kind.
	 * @param ObjectActionRunOutcome $outcome      The run's uuid (null for a transition), its changes and its outcome.
	 * @param string                 $inputsDigest The digest of the storable inputs.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-every-run-is-audited-once-and-the-objects-action-history-can-be-read
	 */
	public function record(
		ObjectEntity $object,
		ObjectActionDefinition $definition,
		ObjectActionRunOutcome $outcome,
		string $inputsDigest,
	): void {
		$context = self::runContext(definition: $definition, outcome: $outcome);
		$context['inputsDigest'] = $inputsDigest;
		try {
			$entry = new ObjectAuditEntry(object: $object, action: self::ACTION_RUN, context: $context, actorId: $this->gate->userId());
			$this->auditTrail->writeObjectEvent(entry: $entry);
		} catch (Throwable $e) {
			$this->logFailure(failure: $e, context: $context);
		}
	}//end record()

	/**
	 * The audit context of a run, with `inputsDigest` in its place for the caller to fill in.
	 *
	 * @param ObjectActionDefinition $definition The declared action: its key and kind.
	 * @param ObjectActionRunOutcome $outcome    The run's uuid, its changes and its outcome.
	 *
	 * @return array<string, mixed> The context.
	 */
	private static function runContext(ObjectActionDefinition $definition, ObjectActionRunOutcome $outcome): array {
		return [
			'declaredAction' => $definition->key,
			'kind' => (string)$definition->kind,
			'run' => $outcome->run,
			'inputsDigest' => null,
			'changes' => $outcome->changes,
			'outcome' => $outcome->outcome,
		];
	}//end runContext()

	/**
	 * Log that the entry of a run could not be written.
	 *
	 * @param Throwable            $failure Why the write failed.
	 * @param array<string, mixed> $context The run's audit context.
	 *
	 * @return void
	 */
	private function logFailure(Throwable $failure, array $context): void {
		$this->logger->error(
			message: '[ObjectActionAudit] Could not write the audit entry for action "' . $context['declaredAction'] . '": ' . $failure->getMessage(),
			context: ['action' => $context['declaredAction'], 'run' => $context['run']]
		);
	}//end logFailure()
}//end class
