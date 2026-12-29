<?php

/**
 * OpenRegister ConsentEnvelopeOnSaveListener
 *
 * Subscribes to ObjectCreatingEvent + ObjectUpdatingEvent. For each
 * `x-openregister-consent` property declared on the schema, fills the
 * read-only evidentiary fields on every newly appended array entry and
 * refuses any write that mutates or drops an already-persisted entry.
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
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/consent-evidence-envelope/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Listener\Support\ConsentSaveContext;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Fills evidence and enforces append-only on every `x-openregister-consent` property.
 *
 * @template-implements IEventListener<ObjectCreatingEvent|ObjectUpdatingEvent>
 *
 * @spec openspec/specs/consent-evidence-envelope/spec.md
 */
class ConsentEnvelopeOnSaveListener implements IEventListener {

	/**
	 * The error code a refused write carries, so a client can branch on it.
	 *
	 * @var string
	 */
	public const ERROR_CODE = 'consent-envelope-mutated';


	/**
	 * Constructor.
	 *
	 * @param ConsentSchemaProperties   $properties The consent properties of the schema an object belongs to.
	 * @param ConsentPropertyEvaluation $evaluation Evaluates one consent property with the write's acting identity, address and user agent.
	 * @param LoggerInterface           $logger     The logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ConsentSchemaProperties $properties,
		private readonly ConsentPropertyEvaluation $evaluation,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Handle the inbound event.
	 *
	 * @param Event $event The inbound event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/consent-evidence-envelope/spec.md
	 */
	#[\Override]
	public function handle(Event $event): void {
		if ($event instanceof ObjectCreatingEvent) {
			$this->evaluate(event: $event, newObject: $event->getObject());
			return;
		}

		if ($event instanceof ObjectUpdatingEvent) {
			$this->evaluate(event: $event, newObject: $event->getNewObject());
		}
	}//end handle()

	/**
	 * Evaluate every `x-openregister-consent` property for one write.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event The write event (refused via `setErrors()`+`stopPropagation()`).
	 * @param ObjectEntity $newObject The object as the caller submitted it.
	 *
	 * @return void
	 */
	private function evaluate(ObjectCreatingEvent|ObjectUpdatingEvent $event, ObjectEntity $newObject): void {
		try {
			$context = $this->contextOf(event: $event, newObject: $newObject);
			if ($context === null) {
				return;
			}

			// A refusal returns null too: the event already carries the reason.
			$changed = $this->applyConsentProperties(context: $context);
			if ($changed !== null) {
				// Mutate the entity directly, the same idiom
				// CalculationOnSaveListener uses (`$object->setObject($data)`),
				// rather than the separate setModifiedData()/MagicMapper-merge
				// path: this listener has already assembled the complete,
				// correct payload for every touched property, so a shallow
				// merge downstream would be redundant, not additive.
				$newObject->setObject($changed);
			}
		} catch (Throwable $failure) {
			// A consent property that cannot be evaluated must not become the
			// reason nothing can be written; the failure is named in the log
			// (mirrors UniqueConstraintListener's fail-open-on-internal-error
			// posture — this guards against a bug in this listener, not
			// against a caller's malformed input, which is refused above).
			$this->logEvaluationFailure(failure: $failure);
		}//end try
	}//end evaluate()

	/**
	 * Name a failed evaluation in the log; the save goes ahead.
	 *
	 * @param Throwable $failure Why the evaluation failed.
	 *
	 * @return void
	 */
	private function logEvaluationFailure(Throwable $failure): void {
		$this->logger->warning(
			message: '[ConsentEnvelopeOnSaveListener] The evaluation itself failed, allowing the save: ' . $failure->getMessage(),
			context: ['file' => __FILE__, 'line' => __LINE__, 'exception' => get_class($failure)]
		);
	}//end logEvaluationFailure()

	/**
	 * Resolve the schema's consent-shaped properties plus the incoming and
	 * previously persisted payloads for one write, or null when there is
	 * nothing for this listener to do.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event The event that can refuse the save.
	 * @param ObjectEntity $newObject The object as the caller submitted it.
	 *
	 * @return ConsentSaveContext|null
	 */
	private function contextOf(ObjectCreatingEvent|ObjectUpdatingEvent $event, ObjectEntity $newObject): ?ConsentSaveContext {
		$consentProperties = $this->properties->of(object: $newObject);
		$incomingData = $newObject->getObject();
		if ($consentProperties === []) {
			return null;
		}

		return new ConsentSaveContext(
			event: $event,
			properties: $consentProperties,
			incoming: $incomingData,
			persisted: self::persistedDataOf(oldObject: self::oldObjectOf(event: $event))
		);
	}//end contextOf()

	/**
	 * The previously persisted object of an update, or null on a create.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event The write event.
	 *
	 * @return ObjectEntity|null The stored object.
	 */
	private static function oldObjectOf(ObjectCreatingEvent|ObjectUpdatingEvent $event): ?ObjectEntity {
		if ($event instanceof ObjectUpdatingEvent) {
			return $event->getOldObject();
		}

		return null;
	}//end oldObjectOf()

	/**
	 * The stored object data, or an empty array on a create.
	 *
	 * @param ObjectEntity|null $oldObject The stored object, null on a create.
	 *
	 * @return array<string, mixed> The stored data.
	 */
	private static function persistedDataOf(?ObjectEntity $oldObject): array {
		$persisted = $oldObject?->getObject();
		if (is_array($persisted) === false) {
			return [];
		}

		return $persisted;
	}//end persistedDataOf()

	/**
	 * Evaluate every declared consent-shaped property against one write.
	 *
	 * @param ConsentSaveContext $context The save: its event (refused via `setErrors()`+`stopPropagation()`), the schema's
	 *                                    `x-openregister-consent` properties, the submitted and the persisted payload.
	 *
	 * @return array<string, mixed>|null The updated payload to persist, or null when nothing changed
	 *     (also null once the event is stopped — the caller checks `isPropagationStopped()`).
	 */
	private function applyConsentProperties(ConsentSaveContext $context): ?array {
		$run = self::newRun(context: $context);
		foreach (array_keys($context->properties) as $name) {
			$run->property = $name;
			$result = $this->evaluateProperty(run: $run);
			if ($context->event->isPropagationStopped() === true) {
				return null;
			}

			if ($result !== ($run->data[$name] ?? [])) {
				$run->data[$name] = $result;
			}
		}

		return self::changedPayload(before: $context->incoming, after: $run->data);
	}//end applyConsentProperties()

	/**
	 * A fresh run over a save, starting from the incoming data.
	 *
	 * @param ConsentSaveContext $context The save being evaluated.
	 *
	 * @return ConsentApplyRun
	 */
	private static function newRun(ConsentSaveContext $context): ConsentApplyRun {
		$run = new ConsentApplyRun();
		$run->context = $context;
		$run->data = $context->incoming;
		return $run;
	}//end newRun()

	/**
	 * The payload after evaluation when it differs from the submitted one, else null.
	 *
	 * @param array<string, mixed> $before The submitted payload.
	 * @param array<string, mixed> $after  The payload after evaluation.
	 *
	 * @return array<string, mixed>|null The changed payload.
	 */
	private static function changedPayload(array $before, array $after): ?array {
		if ($after === $before) {
			return null;
		}

		return $after;
	}//end changedPayload()

	/**
	 * Evaluate one consent-shaped property: resolves the NC-coupled inputs
	 * (acting identity, IP, user agent) and delegates the pure append-only
	 * check + evidence fill to {@see ConsentPropertyEvaluation}.
	 *
	 * @param ConsentApplyRun $run The save, the property being evaluated and the incoming payload so far
	 *                             (for the value and `subjectProperty` resolution).
	 *
	 * @return array<int, array<string, mixed>> The array to persist (unchanged from the caller's array
	 *     when the event was stopped — the caller must check `isPropagationStopped()`).
	 */
	private function evaluateProperty(ConsentApplyRun $run): array {
		$result = $this->evaluation->evaluate(run: $run);

		if ($result['refused'] === true) {
			$this->refuse(run: $run, message: (string)$result['message']);
		}

		return $result['value'];
	}//end evaluateProperty()

	/**
	 * Refuse the current write with a structured error.
	 *
	 * @param ConsentApplyRun $run The save whose event to stop, on its offending property.
	 * @param string $message The reason.
	 *
	 * @return void
	 */
	private function refuse(ConsentApplyRun $run, string $message): void {
		$event = $run->context->event;
		$event->setErrors([
			'code' => self::ERROR_CODE,
			'message' => $message,
			'property' => $run->property,
		]);
		$event->stopPropagation();
	}//end refuse()
}//end class
