<?php

/**
 * GeneratedIdentifierIssuer: gives a created object the numbers its schema declares.
 *
 * The create half of GeneratedIdentifierListener. The listener decides WHEN a
 * number is issued (on create, or when an object leaves draft); this class
 * decides WHICH properties get one and refuses the write when no number can
 * be issued. GeneratedIdentifierNumbers draws each number from its counter.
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
 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use DateTimeImmutable;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Kernel\Contracts\Core\RunningNumbersInterface;
use OCP\IConfig;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Issues the declared identifiers of an object that is being created.
 *
 * @spec openspec/specs/computed-fields/spec.md
 */
final class GeneratedIdentifierIssuer {

	/**
	 * Draws the number of one property from its counter.
	 *
	 * @var GeneratedIdentifierNumbers
	 */
	private readonly GeneratedIdentifierNumbers $numbers;

	/**
	 * Constructor.
	 *
	 * @param GeneratedIdentifierDeclarations $declarations Reads the declared properties.
	 * @param RunningNumbersInterface         $sequences    Reserves a number, atomically.
	 * @param LoggerInterface                 $logger       PSR logger.
	 * @param IConfig|null                    $config       The instance secret that keys a random sequence.
	 */
	public function __construct(
		public readonly GeneratedIdentifierDeclarations $declarations,
		RunningNumbersInterface $sequences,
		private readonly LoggerInterface $logger,
		?IConfig $config=null,
	) {
		$this->numbers = new GeneratedIdentifierNumbers(sequences: $sequences, config: $config);
	}//end __construct()

	/**
	 * Give every empty declared property its number.
	 *
	 * EVERY declared property, not the first: a schema may declare a second
	 * identifier beside the first, each drawing from its own counter, and a
	 * loop that stopped at one would leave the second silently empty.
	 *
	 * A failure here is NOT swallowed the way a marker's is. An object created
	 * without the number it was declared to carry is a record somebody will
	 * quote in a letter, so the create is refused and says why.
	 *
	 * @param ObjectEntity $object The object being created, or leaving draft.
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event The write being prepared; it carries a refusal.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-property-declares-a-generated-identifier-from-a-sequence-and-a-format
	 */
	public function fill(ObjectEntity $object, ObjectCreatingEvent|ObjectUpdatingEvent $event): void {
		$declarations = $this->declarations->forObject(object: $object);
		if ($declarations === []) {
			return;
		}

		$run = new GeneratedIdentifierIssueRun();
		$run->event = $event;
		$run->declarations = $declarations;
		$run->data = $object->getObject();
		$run->now = new DateTimeImmutable('now');
		$issued = $this->issueAll(run: $run);
		if ($issued !== null && $issued !== []) {
			$object->setObject(array_replace($run->data, $issued));
		}

	}//end fill()

	/**
	 * Issue a number for every declared property the data leaves empty.
	 *
	 * @param GeneratedIdentifierIssueRun $run The write, its declarations, data and moment.
	 *
	 * @return array<string, string>|null The issued values by property, or null when the write was refused.
	 *
	 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-property-declares-a-generated-identifier-from-a-sequence-and-a-format
	 */
	private function issueAll(GeneratedIdentifierIssueRun $run): ?array {
		$issued = [];
		foreach (array_keys($run->declarations) as $field) {
			try {
				$issued[$field] = $this->numbers->numberFor(run: $run, field: (string)$field);
			} catch (Throwable $failure) {
				$message = '[GeneratedIdentifierListener] could not issue '.$field.': '.$failure->getMessage();
				$this->logger->error(message: $message, context: ['file' => __FILE__, 'line' => __LINE__, 'exception' => $failure]);
				$this->refuseUnavailable(run: $run, field: (string)$field);
				return null;
			}
		}

		return array_filter($issued, 'is_string');

	}//end issueAll()


	/**
	 * Refuse the write because a number could not be issued.
	 *
	 * @param GeneratedIdentifierIssueRun $run   The write; its declaration names the counter.
	 * @param string                      $field The property that got no number.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-property-declares-a-generated-identifier-from-a-sequence-and-a-format
	 */
	private function refuseUnavailable(GeneratedIdentifierIssueRun $run, string $field): void {
		$message = sprintf('The identifier for "%s" could not be issued, so the object was not created.', $field);
		$sequence = $run->declarations[$field]->sequence();
		$run->event->setErrors(
			['code' => 'generated-identifier-unavailable', 'message' => $message, 'property' => $field, 'sequence' => $sequence]
		);
		$run->event->stopPropagation();

	}//end refuseUnavailable()

}//end class
