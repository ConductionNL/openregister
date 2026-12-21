<?php

/**
 * GeneratedIdentifierListener: the number an object is given, and then keeps.
 *
 * Two jobs, one class, because they are two halves of one rule. On create it
 * fills an empty declared property from its counter. On update it refuses any
 * change to that property. Split across two listeners, the second is the one
 * somebody forgets to register, and a frozen identifier that is not frozen
 * fails in the quietest way available: the number in the letter stops matching
 * the number in the record, and nothing anywhere errors.
 *
 * It runs on ObjectCreatingEvent, beside LifecycleInitialStateListener and for
 * the same reason: the value has to be in the object's body before it is
 * written, not added afterwards, or the object's first version is the one
 * without a number.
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
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Kernel\Contracts\Core\RunningNumbersInterface;
use OCA\OpenRegister\Service\Object\ObjectEventGateInterface;
use OCA\OpenRegister\Service\Schemas\GeneratedIdentifierDeclarationInterface;
use OCA\OpenRegister\Service\Schemas\GeneratedIdentifierDeclarationReader;
use OCA\OpenRegister\Service\Schemas\IdentityRewriteScope;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IConfig;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Fills a declared identifier on create, and freezes it afterwards.
 *
 * @spec openspec/specs/computed-fields/spec.md
 *
 * @template-implements IEventListener<ObjectCreatingEvent|ObjectUpdatingEvent>
 */
class GeneratedIdentifierListener implements IEventListener {

	/**
	 * The error code an update refusal carries.
	 *
	 * @var string
	 */
	public const ERROR_CODE = 'generated-identifier-frozen';

	/**
	 * The width of the openregister_sequences.scope_key column.
	 *
	 * @var int
	 */
	private const SCOPE_KEY_LENGTH = 64;

	/**
	 * Constructor.
	 *
	 * @param SchemaMapperInterface $schemaMapper Resolves the object's schema.
	 * @param RunningNumbersInterface $sequences Reserves a number, atomically.
	 * @param LoggerInterface $logger PSR logger.
	 * @param ObjectEventGateInterface $gate Decides what a draft is held from.
	 * @param IConfig|null $config The instance secret that keys a random sequence.
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemaMapper,
		private readonly RunningNumbersInterface $sequences,
		private readonly LoggerInterface $logger,
		private readonly ObjectEventGateInterface $gate,
		private readonly ?IConfig $config=null,
	) {
	}//end __construct()

	/**
	 * Fill on create, refuse a change on update.
	 *
	 * A draft is not created yet (decisions 201 and 227): it takes no number
	 * on its first save, and the save that leaves draft is its creation, so
	 * the number is issued there. The gate that holds a draft's creation side
	 * effects answers both questions, so "is this a creation" is decided in
	 * one place before a write as after it.
	 *
	 * @param Event $event Dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-property-declares-a-generated-identifier-from-a-sequence-and-a-format
	 * @spec openspec/changes/draft-creation-side-effects/specs/object-events/spec.md#requirement-a-generated-identifier-must-be-issued-when-the-object-leaves-draft
	 */
	#[\Override]
	public function handle(Event $event): void {
		if ($event instanceof ObjectCreatingEvent) {
			if ($this->gate->holdsCreation(object: $event->getObject()) === false) {
				$this->fill(object: $event->getObject(), event: $event);
			}

			return;
		}

		if ($event instanceof ObjectUpdatingEvent) {
			if ($this->gate->leavesDraft(new: $event->getNewObject(), old: $event->getOldObject()) === true) {
				$this->fill(object: $event->getNewObject(), event: $event);

				return;
			}

			$this->freeze(event: $event);
		}

	}//end handle()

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
	private function fill(ObjectEntity $object, ObjectCreatingEvent|ObjectUpdatingEvent $event): void {
		$declarations = $this->declarationsFor(object: $object);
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
				$issued[$field] = $this->numberFor(run: $run, field: (string)$field);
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
	 * The number one empty property gets, or null when a value was supplied.
	 *
	 * A create or import that brought its own value keeps it, and pushes the
	 * counter past it so the next create cannot collide with what was just
	 * imported.
	 *
	 * @param GeneratedIdentifierIssueRun $run   The write, its declarations, data and moment.
	 * @param string                      $field The declared property.
	 *
	 * @return string|null The rendered identifier, or null when the supplied value is kept.
	 *
	 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-property-declares-a-generated-identifier-from-a-sequence-and-a-format
	 */
	private function numberFor(GeneratedIdentifierIssueRun $run, string $field): ?string {
		$declaration = $run->declarations[$field];
		$supplied = (string)($run->data[$field] ?? '');
		if ($supplied !== '') {
			$this->advancePast(declaration: $declaration, value: $supplied, partition: $this->partitionOf(declaration: $declaration, data: $run->data));
			return null;
		}

		$scope = $this->scopeKey(
			declaration: $declaration,
			period: $declaration->periodAt(moment: $run->now),
			partition: $this->partitionOf(declaration: $declaration, data: $run->data)
		);

		return $this->firstUnreserved(declaration: $declaration, scope: $scope, moment: $run->now);

	}//end numberFor()

	/**
	 * Take numbers from the counter until one renders to a value that is not reserved.
	 *
	 * A skipped number is spent, never handed out later, so a reserved value
	 * stays unissued for good. A reserved pattern that matches every value would
	 * spin forever; after MAX_RESERVED_SKIPS the issue fails and the create is refused.
	 *
	 * @param GeneratedIdentifierDeclarationInterface $declaration The identifier's declaration.
	 * @param string                                  $scope       The key of the counter to take from.
	 * @param DateTimeImmutable                       $moment      The moment of the create.
	 *
	 * @return string The first unreserved value.
	 *
	 * @throws RuntimeException When every value tried is reserved.
	 *
	 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-second-human-identifier-reserved-values-and-a-scheme-change-as-a-migration-req-gid-006
	 */
	private function firstUnreserved(GeneratedIdentifierDeclarationInterface $declaration, string $scope, DateTimeImmutable $moment): string {
		for ($tried = 0; $tried <= GeneratedIdentifierDeclarationInterface::MAX_RESERVED_SKIPS; $tried++) {
			$value = $declaration->render(
				sequenceValue: $this->sequences->reserveNext($scope),
				moment: $moment,
				randomKey: $this->randomKey(declaration: $declaration)
			);
			if ($declaration->isReserved(value: $value) === false) {
				return $value;
			}
		}

		throw new RuntimeException(sprintf('every value of sequence "%s" tried was reserved', $declaration->sequence()));
	}//end firstUnreserved()

	/**
	 * The permutation key of a random sequence: the instance secret narrowed to
	 * the sequence's name, so two sequences never share a code order.
	 *
	 * @param GeneratedIdentifierDeclarationInterface $declaration The identifier's declaration.
	 *
	 * @return string|null The key, or null for a counter.
	 *
	 * @throws RuntimeException When the instance has no secret to key a random sequence with.
	 *
	 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-sequence-may-be-random-rather-than-counted-req-gid-004
	 */
	private function randomKey(GeneratedIdentifierDeclarationInterface $declaration): ?string {
		if ($declaration->isRandom() === false) {
			return null;
		}

		$secret = (string)($this->config?->getSystemValueString('secret', '') ?? '');
		if ($secret === '') {
			throw new RuntimeException('the instance has no secret to key a random sequence');
		}

		return hash_hmac('sha256', 'openregister-generated-identifier:'.$declaration->sequence(), $secret);
	}//end randomKey()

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

	/**
	 * Refuse an update that changes a generated identifier.
	 *
	 * An update that OMITS the property is not a change: a partial write that
	 * never mentioned the number is not an attempt to renumber the record, and
	 * treating it as one would refuse most ordinary edits.
	 *
	 * @param ObjectUpdatingEvent $event The update being prepared.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-generated-identifier-is-frozen-after-creation
	 */
	private function freeze(ObjectUpdatingEvent $event): void {
		$old = $event->getOldObject();
		// The audited identifier scheme migration is the one writer that may
		// change an issued value; it keeps the old one as a foreign identifier.
		if ($old === null || (new IdentityRewriteScope())->isActive() === true) {
			return;
		}

		$new = $event->getNewObject();
		$run = new GeneratedIdentifierFreezeRun();
		$run->event = $event;
		$run->before = $old->getObject();
		$fields = array_keys($this->declarationsFor(object: $new));
		$run->after = $new->getObject();
		$field = $this->changedIdentifier(run: $run, fields: $fields);
		if ($field !== null) {
			$this->refuseChange(run: $run, field: $field);
		}

	}//end freeze()

	/**
	 * The first declared property whose issued value the update changes, or null.
	 *
	 * Only the property NAMES matter here: the freeze compares the value before
	 * with the value after, and never renders anything.
	 *
	 * @param GeneratedIdentifierFreezeRun $run    The update, with the data before and after.
	 * @param array<int, string>           $fields The declared property names.
	 *
	 * @return string|null The property, or null when none changed.
	 *
	 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-generated-identifier-is-frozen-after-creation
	 */
	private function changedIdentifier(GeneratedIdentifierFreezeRun $run, array $fields): ?string {
		foreach ($fields as $field) {
			if ($this->isRenumbered(run: $run, field: $field) === true) {
				return $field;
			}
		}

		return null;

	}//end changedIdentifier()

	/**
	 * Whether the update writes a different value over an issued identifier.
	 *
	 * An update that OMITS the property is not a change.
	 *
	 * @param GeneratedIdentifierFreezeRun $run   The update, with the data before and after.
	 * @param string                       $field The property.
	 *
	 * @return bool True when the identifier changes.
	 *
	 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-generated-identifier-is-frozen-after-creation
	 */
	private function isRenumbered(GeneratedIdentifierFreezeRun $run, string $field): bool {
		$was = (string)($run->before[$field] ?? '');
		return $was !== '' && array_key_exists($field, $run->after) === true && (string)$run->after[$field] !== $was;

	}//end isRenumbered()

	/**
	 * Refuse the update: it changes a generated identifier.
	 *
	 * @param GeneratedIdentifierFreezeRun $run   The update; its data before holds the value issued.
	 * @param string                       $field The property it changes.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-generated-identifier-is-frozen-after-creation
	 */
	private function refuseChange(GeneratedIdentifierFreezeRun $run, string $field): void {
		$was = (string)$run->before[$field];
		$run->event->setErrors(
			[
				'code' => self::ERROR_CODE,
				'message' => sprintf('"%s" is a generated identifier and cannot be changed. It was issued as "%s".', $field, $was),
				'property' => $field,
				'issued' => $was,
			]
		);
		$run->event->stopPropagation();

	}//end refuseChange()

	/**
	 * Push a counter past a value somebody else supplied.
	 *
	 * A value that does not parse against the format is left alone rather than
	 * refused. An instance that numbered its cases by hand before the
	 * annotation existed still has to be importable, and its old numbers are
	 * not this counter's to reason about.
	 *
	 * @param GeneratedIdentifierDeclarationInterface $declaration The property's declaration.
	 * @param string $value The value that was supplied.
	 * @param string $partition The value that splits the counter, '' for none.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-generated-identifier-is-frozen-after-creation
	 */
	private function advancePast(GeneratedIdentifierDeclarationInterface $declaration, string $value, string $partition=''): void {
		$parsed = $declaration->parse(value: $value);
		if ($parsed === null) {
			return;
		}

		$this->sequences->advanceTo(
			$this->scopeKey(declaration: $declaration, period: $parsed['period'], partition: $partition),
			reserved: $parsed['sequence']
		);

	}//end advancePast()

	/**
	 * The scope key one named counter draws from.
	 *
	 * A named sequence is stored at register 0 and schema 0, a pair no register
	 * and no schema can carry, so a NAMED counter can never collide with one
	 * the `sequence` calculation node scopes to a real (register, schema). That
	 * sentinel is also what lets two schemas share a counter by naming it,
	 * which a per-schema scope cannot express.
	 *
	 * A partitioned counter adds the partition value, encoded so that no value
	 * can read as another sequence's name or period. An empty partition value
	 * draws from the unpartitioned counter, the one the sequence had before it
	 * was partitioned. A key that would not fit the scope_key column
	 * (SCOPE_KEY_LENGTH) carries a hash of the sequence and partition instead.
	 *
	 * @param GeneratedIdentifierDeclarationInterface $declaration The property's declaration.
	 * @param string $period The period keying the counter.
	 * @param string $partition The value that splits the counter, '' for none.
	 *
	 * @return string The scope key.
	 *
	 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-two-schemas-may-share-one-sequence
	 * @spec openspec/specs/computed-fields/spec.md#requirement-a-sequence-may-count-separately-per-value-of-a-property
	 */
	private function scopeKey(GeneratedIdentifierDeclarationInterface $declaration, string $period, string $partition=''): string {
		if ($partition === '') {
			return 'gen:'.$declaration->sequence().'|'.$period;
		}

		$key = 'gen:'.$declaration->sequence().'@'.rawurlencode($partition).'|'.$period;
		if (strlen($key) <= self::SCOPE_KEY_LENGTH) {
			return $key;
		}

		// Too long for the scope_key column: the sequence and partition are
		// hashed together, so a long value (a uuid, a full name) still gets a
		// counter of its own, the same one on every write, and the period
		// still ends the key.
		return 'gen:#'.sha1($declaration->sequence().'@'.$partition).'|'.$period;

	}//end scopeKey()

	/**
	 * The value of the object's partition property, or '' when the sequence has
	 * none or the object leaves it empty.
	 *
	 * Only a text or number value splits the counter; anything else (a list, an
	 * object) is not a value two objects can sensibly share, and counts as empty.
	 *
	 * @param GeneratedIdentifierDeclarationInterface $declaration The property's declaration.
	 * @param array<string, mixed> $data The object's data.
	 *
	 * @return string The partition value.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#requirement-a-sequence-may-count-separately-per-value-of-a-property
	 */
	private function partitionOf(GeneratedIdentifierDeclarationInterface $declaration, array $data): string {
		$property = $declaration->getPartitionBy();
		if ($property === null) {
			return '';
		}

		$value = ($data[$property] ?? null);
		if (is_string($value) === true || is_int($value) === true) {
			return trim((string)$value);
		}

		return '';

	}//end partitionOf()

	/**
	 * Every property of the object's schema that declares a generated identifier.
	 *
	 * @param ObjectEntity $object The object being written.
	 *
	 * @return array<string, GeneratedIdentifierDeclarationInterface> Property name to its declaration; empty without a schema.
	 */
	private function declarationsFor(ObjectEntity $object): array {
		$schema = $this->loadSchema(object: $object);
		if ($schema === null) {
			return [];
		}

		return $this->declarationsOf(schema: $schema, schemaId: (int)$object->getSchema());

	}//end declarationsFor()

	/**
	 * Every property of a schema that declares a generated identifier.
	 *
	 * The schema id is passed IN rather than read off the entity: `getId()` on a
	 * Nextcloud Entity is answered by `__call`, so a test double cannot be told
	 * what to return for it, and a log line is not worth an untestable branch.
	 *
	 * A malformed declaration is skipped here rather than thrown: the schema
	 * save already refused it, so one that reaches this path came from a
	 * schema written before the validation existed, and refusing every create
	 * on that schema would be a worse answer than issuing no number.
	 *
	 * @param Schema $schema The object's schema.
	 * @param int $schemaId The schema's id, as the object carries it.
	 *
	 * @return array<string, GeneratedIdentifierDeclarationInterface> Property name to its declaration.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) `fromProperty()` is a named constructor.
	 *                                       Injecting a factory to build a value object
	 *                                       from an array it already has would add a
	 *                                       collaborator that answers one question and
	 *                                       holds no state.
	 */
	private function declarationsOf(Schema $schema, int $schemaId): array {
		$properties = $schema->getProperties();

		$declarations = [];
		foreach (array_filter($properties, 'is_array') as $name => $property) {
			try {
				$declarations[(string)$name] = GeneratedIdentifierDeclarationReader::fromProperty(property: $property, path: (string)$name);
			} catch (Throwable $failure) {
				$message = '[GeneratedIdentifierListener] schema '.(string)$schemaId.' property '.$name.' has an unusable declaration: ';
				$this->logger->warning(message: $message.$failure->getMessage(), context: ['file' => __FILE__, 'line' => __LINE__]);
			}
		}

		return array_filter($declarations, static fn ($declaration): bool => $declaration !== null);

	}//end declarationsOf()

	/**
	 * Resolve the object's schema, or null when it cannot be read.
	 *
	 * Read WITHOUT the writer's RBAC and multitenancy. The write itself was
	 * already authorised; the schema is only consulted for its declarations.
	 * Read as the writer, a user whose organisation does not own the schema
	 * (a case made from a mail by a municipal adviser) got no declarations,
	 * so the object was stored without the number it declares.
	 *
	 * @param ObjectEntity $object The object being written.
	 *
	 * @return Schema|null The schema, or null.
	 */
	private function loadSchema(ObjectEntity $object): ?Schema {
		$schemaId = (int)$object->getSchema();
		if ($schemaId === 0) {
			return null;
		}

		try {
			return $this->schemaMapper->find(id: $schemaId, _rbac: false, _multitenancy: false);
		} catch (Throwable $failure) {
			$this->logger->debug(
				sprintf('[GeneratedIdentifierListener] schema %d not readable: %s', $schemaId, $failure->getMessage())
			);
			return null;
		}

	}//end loadSchema()
}//end class
