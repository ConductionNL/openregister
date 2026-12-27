<?php
/**
 * Tests for the write-validator pipeline.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md#requirement-the-validator-is-an-adapter-of-the-magic-engines-write-path-req-shv-017
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\WriteValidationException;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectWriteContext;
use OCA\OpenRegister\Kernel\Contracts\Core\WriteValidationOutcome;
use OCA\OpenRegister\Kernel\Contracts\Core\WriteValidatorInterface;
use OCA\OpenRegister\Service\Object\WriteValidatorPipeline;
use PHPUnit\Framework\TestCase;

/**
 * The engine side of the write-validator port: order, merge, refuse and metadata.
 */
class WriteValidatorPipelineTest extends TestCase {

	/**
	 * A validator that answers with a fixed outcome and logs the order it ran in.
	 *
	 * @param string                   $key     The validator key.
	 * @param callable                 $decide  Maps the context to an outcome.
	 * @param array<int, string>|null  $log     The run log, by reference.
	 *
	 * @return WriteValidatorInterface The validator.
	 */
	private static function validator(string $key, callable $decide, ?array &$log=null): WriteValidatorInterface {
		return new class($key, $decide, $log) implements WriteValidatorInterface {
			/**
			 * @param string $key The key.
			 * @param mixed  $decide The decision.
			 * @param mixed  $log The log.
			 */
			public function __construct(private string $key, private $decide, private &$log) {
			}

			/** @return string The key. */
			public function key(): string {
				return $this->key;
			}

			/**
			 * @param ObjectWriteContext $context The write.
			 *
			 * @return WriteValidationOutcome The outcome.
			 */
			public function validate(ObjectWriteContext $context): WriteValidationOutcome {
				if (is_array($this->log) === true) {
					$this->log[] = $this->key;
				}

				return ($this->decide)($context);
			}
		};
	}//end validator()

	/**
	 * A create of one object with the given body.
	 *
	 * @param array<string, mixed> $object The body.
	 *
	 * @return ObjectWriteContext The context.
	 */
	private static function create(array $object): ObjectWriteContext {
		return new ObjectWriteContext(object: $object, facts: ['schemaId' => 7, 'registerId' => 3]);
	}//end create()

	/**
	 * An object about to be written in register 3, schema 7 (the write of create()), with an optional uuid.
	 *
	 * @param string|null $uuid   The object's uuid.
	 * @param string      $schema The schema id.
	 *
	 * @return ObjectEntity The object.
	 */
	private static function entity(?string $uuid=null, string $schema='7'): ObjectEntity {
		$object = new ObjectEntity();
		$object->setRegister('3');
		$object->setSchema($schema);
		$object->setUuid($uuid);
		return $object;
	}//end entity()

	/**
	 * With no validator registered the pipeline does nothing and holds nothing.
	 *
	 * @return void
	 */
	public function testNoValidatorChangesNothing(): void {
		$pipeline = new WriteValidatorPipeline();
		$this->assertFalse($pipeline->hasValidators());
		$this->assertSame([], $pipeline->run(context: self::create(object: ['name' => 'a'])));

		$object = self::entity();
		$object->setValidation(['unique' => []]);
		$pipeline->writeHeldInto(object: $object);
		$this->assertSame(['unique' => []], $object->getValidation());
	}//end testNoValidatorChangesNothing()

	/**
	 * Validators run in registration order.
	 *
	 * @return void
	 */
	public function testValidatorsRunInRegistrationOrder(): void {
		$log      = [];
		$pipeline = new WriteValidatorPipeline();
		$pipeline->register(validator: self::validator(key: 'shacl', decide: fn () => WriteValidationOutcome::accept(), log: $log));
		$pipeline->register(validator: self::validator(key: 'test', decide: fn () => WriteValidationOutcome::accept(), log: $log));

		$pipeline->run(context: self::create(object: ['name' => 'a']));

		$this->assertSame(['shacl', 'test'], $log);
	}//end testValidatorsRunInRegistrationOrder()

	/**
	 * A second adapter rides the same port: its refusal answers with its entry and the first adapter still ran.
	 *
	 * Scenario "A second adapter rides the same port" (REQ-SHV-017). The "SHACL
	 * adapter" here is a stub until the SHACL lane lands.
	 *
	 * @return void
	 */
	public function testOutcomesAreMerged(): void {
		$pipeline = new WriteValidatorPipeline();
		$pipeline->register(
			validator: self::validator(
				key: 'shacl',
				decide: fn () => WriteValidationOutcome::record(entries: [], metadata: ['conforms' => true, 'shapesEvaluated' => 3, 'shapesViolated' => 0])
			)
		);
		$pipeline->register(
			validator: self::validator(
				key: 'test',
				decide: function (ObjectWriteContext $context): WriteValidationOutcome {
					if (($context->object['name'] ?? null) !== 'forbidden') {
						return WriteValidationOutcome::accept();
					}

					return WriteValidationOutcome::refusal(
						entries: [['property' => 'name', 'keyword' => 'test:forbidden', 'message' => 'This name is not allowed.']]
					);
				}
			)
		);

		try {
			$pipeline->run(context: self::create(object: ['name' => 'forbidden']));
			$this->fail('The refusing adapter should refuse the write.');
		} catch (WriteValidationException $e) {
			$this->assertSame(422, WriteValidationException::HTTP_STATUS);
			$this->assertSame(
				[
					'message' => 'This name is not allowed.',
					'error'   => 'test_violation',
					'errors'  => [['property' => 'name', 'keyword' => 'test:forbidden', 'message' => 'This name is not allowed.']],
				],
				$e->toResponseBody()
			);
		}

		// A refused write stores nothing, so no metadata waits for it.
		$object = self::entity();
		$pipeline->writeHeldInto(object: $object);
		$this->assertSame([], $object->getValidation());

		// The same pipeline accepts another name and writes the SHACL adapter's metadata.
		$metadata = $pipeline->run(context: self::create(object: ['name' => 'allowed']));
		$this->assertSame(['shacl' => ['conforms' => true, 'shapesEvaluated' => 3, 'shapesViolated' => 0]], $metadata);
	}//end testOutcomesAreMerged()

	/**
	 * Entries of every validator are kept, in order, and the first refusing validator names the error.
	 *
	 * @return void
	 */
	public function testEveryEntryIsKeptAndTheFirstRefuserNamesTheError(): void {
		$pipeline = new WriteValidatorPipeline();
		$pipeline->register(
			validator: self::validator(
				key: 'shacl',
				decide: fn () => WriteValidationOutcome::record(entries: [['property' => 'telefoon', 'keyword' => 'sh:minCount', 'message' => 'Warning.']], metadata: null)
			)
		);
		$pipeline->register(
			validator: self::validator(
				key: 'consent',
				decide: fn () => WriteValidationOutcome::refusal(entries: [['property' => 'bsn', 'keyword' => 'consent', 'message' => 'No consent.']])
			)
		);
		$pipeline->register(
			validator: self::validator(
				key: 'dmn',
				decide: fn () => WriteValidationOutcome::refusal(entries: [['property' => 'age', 'keyword' => 'dmn', 'message' => 'Too young.']])
			)
		);

		$this->expectException(WriteValidationException::class);
		try {
			$pipeline->run(context: self::create(object: []));
		} catch (WriteValidationException $e) {
			$this->assertSame('consent_violation', $e->getError());
			$this->assertSame(['telefoon', 'bsn', 'age'], array_column($e->getEntries(), 'property'));
			$this->assertSame('Warning.', $e->getMessage());
			throw $e;
		}
	}//end testEveryEntryIsKeptAndTheFirstRefuserNamesTheError()

	/**
	 * Held metadata goes into the object's validation envelope once, beside the keys already there.
	 *
	 * @return void
	 */
	public function testMetadataIsWrittenIntoTheEnvelopeOnce(): void {
		$pipeline = new WriteValidatorPipeline();
		$pipeline->register(validator: self::validator(key: 'shacl', decide: fn () => WriteValidationOutcome::record(entries: [], metadata: ['conforms' => false, 'warnings' => 1])));
		$pipeline->run(context: self::create(object: ['name' => 'a']));

		$object = self::entity();
		$object->setValidation(['unique' => [], 'shacl' => ['conforms' => true]]);
		$pipeline->writeHeldInto(object: $object);
		$this->assertSame(['unique' => [], 'shacl' => ['conforms' => false, 'warnings' => 1]], $object->getValidation());

		// A second write that did not run the validators gets nothing.
		$other = self::entity();
		$pipeline->writeHeldInto(object: $other);
		$this->assertSame([], $other->getValidation());
	}//end testMetadataIsWrittenIntoTheEnvelopeOnce()

	/**
	 * Released metadata is not written into a later object.
	 *
	 * @return void
	 */
	public function testReleasedMetadataIsNotWritten(): void {
		$pipeline = new WriteValidatorPipeline();
		$pipeline->register(validator: self::validator(key: 'shacl', decide: fn () => WriteValidationOutcome::record(entries: [], metadata: ['conforms' => true])));
		$pipeline->run(context: self::create(object: []));
		$pipeline->release();

		$object = self::entity();
		$pipeline->writeHeldInto(object: $object);
		$this->assertSame([], $object->getValidation());
	}//end testReleasedMetadataIsNotWritten()

	/**
	 * A related object written on the way (another schema) does not take the held metadata; the object itself still does.
	 *
	 * @return void
	 */
	public function testAnotherObjectWrittenOnTheWayDoesNotTakeTheMetadata(): void {
		$pipeline = new WriteValidatorPipeline();
		$pipeline->register(validator: self::validator(key: 'shacl', decide: fn () => WriteValidationOutcome::record(entries: [], metadata: ['conforms' => true])));
		$pipeline->run(context: self::create(object: ['name' => 'parent']));

		$child = self::entity(uuid: 'child-uuid', schema: '8');
		$pipeline->writeHeldInto(object: $child);
		$this->assertSame([], $child->getValidation());

		$parent = self::entity(uuid: 'parent-uuid');
		$pipeline->writeHeldInto(object: $parent);
		$this->assertSame(['shacl' => ['conforms' => true]], $parent->getValidation());
	}//end testAnotherObjectWrittenOnTheWayDoesNotTakeTheMetadata()

	/**
	 * On an update only the object with the stored uuid takes the metadata.
	 *
	 * @return void
	 */
	public function testAnUpdateWritesOnlyIntoTheStoredObject(): void {
		$pipeline = new WriteValidatorPipeline();
		$pipeline->register(validator: self::validator(key: 'shacl', decide: fn () => WriteValidationOutcome::record(entries: [], metadata: ['conforms' => false])));
		$pipeline->run(
			context: new ObjectWriteContext(
				object: ['name' => 'b'],
				facts: ['schemaId' => 7, 'registerId' => 3, 'stored' => ['@self' => ['id' => 'stored-uuid']]]
			)
		);

		$sibling = self::entity(uuid: 'sibling-uuid');
		$pipeline->writeHeldInto(object: $sibling);
		$this->assertSame([], $sibling->getValidation());

		$stored = self::entity(uuid: 'stored-uuid');
		$pipeline->writeHeldInto(object: $stored);
		$this->assertSame(['shacl' => ['conforms' => false]], $stored->getValidation());
	}//end testAnUpdateWritesOnlyIntoTheStoredObject()
}//end class
