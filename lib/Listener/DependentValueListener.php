<?php

/**
 * OpenRegister DependentValueListener
 *
 * Refuses an object whose value for a property falls outside the pairs its
 * dependent value table allows for the controlling property's value.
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
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Service\Rules\DependentValueTableInterface;
use OCA\OpenRegister\Service\Rules\DependentValueWrite;
use OCA\OpenRegister\Kernel\Contracts\Core\DependentValueCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\EventSchemaLookup;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Throwable;

/**
 * The dependent value table, enforced on the one save pipeline.
 *
 * It is a listener on the two write events rather than a branch in the
 * controller, for the reason REQ-REO-004 names: the API create, the API
 * update, the patch, the import, a flow node write and a bulk job write all
 * dispatch these events, so one subscription covers every path and a path
 * added later cannot quietly skip the table.
 *
 * FAIL-SOFT ON ITS OWN FAILURE, FAIL-CLOSED ON THE RULE. A value outside the
 * table refuses the save. The guard being unable to read the schema at all
 * does not: a table that cannot be read must not become the reason nothing in
 * the register can be written. That is the same split
 * {@see CodedValueValidationListener} makes, and the log line says which
 * happened.
 *
 * @template-implements IEventListener<ObjectCreatingEvent|ObjectUpdatingEvent>
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
class DependentValueListener implements IEventListener, DependentValueCheckInterface {

	/**
	 * The error code a refused dependent value carries, so a client can branch on it.
	 *
	 * @var string
	 */
	public const ERROR_CODE = DependentValueTableInterface::CODE_VALUE_NOT_ALLOWED;

	/**
	 * Constructor.
	 *
	 * @param DependentValueTableInterface $tables Reads the tables and names what they refuse.
	 * @param EventSchemaLookup $lookup Resolves the object's schema and logs a failure.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly DependentValueTableInterface $tables,
		private readonly EventSchemaLookup $lookup,
	) {
	}//end __construct()

	/**
	 * Refuse a write the table does not allow.
	 *
	 * @param Event $event The inbound event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	#[\Override]
	public function handle(Event $event): void {
		if ($event instanceof ObjectCreatingEvent || $event instanceof ObjectUpdatingEvent) {
			$this->validate(event: $event);
		}
	}//end handle()

	/**
	 * The dependent-value refusals of an object as it would be saved.
	 *
	 * The same tables and the same comparison the listener applies on a write,
	 * so a validate-only call and a save agree. When the guard itself fails,
	 * nothing is refused, as the save goes ahead in that case.
	 *
	 * @param array<string, mixed> $object   The object data.
	 * @param Schema               $schema   Its schema.
	 * @param ObjectEntity|null    $existing The stored object on an update.
	 *
	 * @return array<int, array{property: string, message: string, rule: string}>
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-a-record-can-be-validated-without-saving-it
	 */
	#[\Override]
	public function check(array $object, Schema $schema, ?ObjectEntity $existing): array {
		try {
			$violations = $this->violationsAgainst(
				properties: $this->declaringProperties(schema: $schema),
				write: new DependentValueWrite(data: $object, stored: $this->storedData(stored: $existing))
			);
		} catch (Throwable $failure) {
			$this->logFailure(failure: $failure);
			return [];
		}

		return self::asRefusals(violations: $violations);
	}//end check()

	/**
	 * The violations in the shape every validate-only refusal takes.
	 *
	 * @param array<int, array<string, string>> $violations The dependent-value violations.
	 *
	 * @return array<int, array{property: string, message: string, rule: string}>
	 */
	private static function asRefusals(array $violations): array {
		return array_map(
			static fn (array $violation): array => [
				'property' => (string)$violation['property'],
				'message' => (string)$violation['message'],
				'rule' => 'dependent-value',
			],
			$violations
		);
	}//end asRefusals()

	/**
	 * Validate one write against every table its schema declares.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event The write event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function validate(ObjectCreatingEvent|ObjectUpdatingEvent $event): void {
		try {
			$violations = $this->violationsIn(event: $event);
			if ($violations !== []) {
				$this->refuse(event: $event, violations: $violations);
			}
		} catch (Throwable $failure) {
			$this->logFailure(failure: $failure);
		}
	}//end validate()

	/**
	 * Name a failure of the guard itself; the save goes ahead.
	 *
	 * @param Throwable $failure The failure.
	 *
	 * @return void
	 */
	private function logFailure(Throwable $failure): void {
		$this->lookup->logger->warning(
			message: '[DependentValueListener] The guard itself failed, allowing the save: ' . $failure->getMessage(),
			context: ['file' => __FILE__, 'line' => __LINE__, 'exception' => get_class($failure)]
		);
	}//end logFailure()

	/**
	 * What the tables refuse, or nothing when the schema declares none.
	 *
	 * @param array<string, mixed>|null $properties The schema's properties, null when it declares no table.
	 * @param DependentValueWrite       $write      The object as it would be saved, and as stored.
	 *
	 * @return array<int, array<string, string>>
	 */
	private function violationsAgainst(?array $properties, DependentValueWrite $write): array {
		if ($properties === null) {
			return [];
		}

		return $this->tables->violations(properties: $properties, write: $write);
	}//end violationsAgainst()

	/**
	 * A schema's properties, when it declares at least one table.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return array<string, mixed>|null The properties, or null.
	 */
	private function declaringProperties(Schema $schema): ?array {
		$properties = $schema->getProperties();
		if ($this->tables->declaresAny(properties: $properties) === false) {
			return null;
		}

		return $properties;
	}//end declaringProperties()

	/**
	 * What the schema's tables refuse in a write: the new object, and on an update the stored one.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event The write event.
	 *
	 * @return array<int, array<string, string>> The refusals, empty when the write may go ahead.
	 */
	private function violationsIn(ObjectCreatingEvent|ObjectUpdatingEvent $event): array {
		if ($event instanceof ObjectUpdatingEvent) {
			return $this->violationsOf(object: $event->getNewObject(), stored: $event->getOldObject());
		}

		return $this->violationsOf(object: $event->getObject(), stored: null);
	}//end violationsIn()

	/**
	 * What the schema's tables refuse in this write.
	 *
	 * The whole cost for a schema that declares no table: one array scan, no
	 * lookup of the stored object, no refusal path. That is the "behaves
	 * exactly as before" of task 5.3.
	 *
	 * @param ObjectEntity $object The object the write carries.
	 * @param ObjectEntity|null $stored The object as it stands, on an update.
	 *
	 * @return array<int, array<string, string>> The refusals, empty when the write may go ahead.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function violationsOf(ObjectEntity $object, ?ObjectEntity $stored): array {
		$data = $object->getObject();
		$properties = $this->tablesFor(object: $object);
		if ($properties === null) {
			return [];
		}

		return $this->tables->violations(properties: $properties, write: new DependentValueWrite(data: $data, stored: $this->storedData(stored: $stored)));
	}//end violationsOf()

	/**
	 * The schema's properties, when it declares at least one table.
	 *
	 * Null means "there is nothing here for this guard to do", which is the
	 * answer for a schema with no table, an object with no schema, and a
	 * schema whose properties cannot be read. All three are the same decision
	 * for the caller, so they are one answer rather than three branches.
	 *
	 * @param ObjectEntity $object The object the write carries.
	 *
	 * @return array<string, mixed>|null The properties, or null.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function tablesFor(ObjectEntity $object): ?array {
		$reference = $object->getSchema();
		if ((string)$reference === '') {
			return null;
		}

		$schema = $this->lookup->catalog->schemas()->find(id: $reference, _rbac: false, _multitenancy: false);
		return $this->declaringProperties(schema: $schema);
	}//end tablesFor()

	/**
	 * The object as it stands, or an empty array on a create.
	 *
	 * @param ObjectEntity|null $stored The stored object, on an update.
	 *
	 * @return array<string, mixed> The stored data.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function storedData(?ObjectEntity $stored): array {
		if ($stored === null) {
			return [];
		}

		$data = $stored->getObject();

		return $data;
	}//end storedData()

	/**
	 * Stop the write, naming both properties in every refusal.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event The write event.
	 * @param array<int, array<string, string>> $violations The refusals, each naming both properties.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function refuse(ObjectCreatingEvent|ObjectUpdatingEvent $event, array $violations): void {
		$byProperty = [];
		foreach ($violations as $violation) {
			$byProperty[$violation['property']] = $violation['message'];
		}

		$message = implode(' ', array_values($byProperty));
		$event->setErrors(array_merge(['code' => self::ERROR_CODE, 'message' => $message], $byProperty));
		$event->stopPropagation();
	}//end refuse()
}//end class
