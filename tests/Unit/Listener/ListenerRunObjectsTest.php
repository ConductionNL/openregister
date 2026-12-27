<?php

/**
 * The run objects listeners build for one pass, and two listener support values
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use Error;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Listener\AssigneeFollowRun;
use OCA\OpenRegister\Listener\CalculationApplyRun;
use OCA\OpenRegister\Listener\ConsentApplyRun;
use OCA\OpenRegister\Listener\DeclaredFlowRun;
use OCA\OpenRegister\Listener\GeneratedIdentifierFreezeRun;
use OCA\OpenRegister\Listener\NotifyPushRun;
use OCA\OpenRegister\Listener\ObjectEventFilterRun;
use OCA\OpenRegister\Listener\ObjectEventSlugMapRun;
use OCA\OpenRegister\Listener\ObjectExtractionRun;
use OCA\OpenRegister\Listener\PartyAddressUnionRun;
use OCA\OpenRegister\Listener\Support\ConsentSaveContext;
use OCA\OpenRegister\Listener\Support\PartyCarryOver;
use OCA\OpenRegister\Listener\SurvivorshipRecomputeRun;
use OCA\OpenRegister\Listener\UniqueConstraintRun;
use OCA\OpenRegister\Listener\ViewAlertDeliveryRun;
use OCA\OpenRegister\Service\Party\PartyDefinition;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use TypeError;

/**
 * A listener's run object starts empty, holds exactly the fields its listener
 * fills, and is final so it never leaves that listener (ADR-011 Rule 3).
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
final class ListenerRunObjectsTest extends TestCase {

	/**
	 * Every listener run object without a direct test, with the state a fresh
	 * one starts in (field name => default, in declaration order).
	 *
	 * @return array<string, array{0: class-string, 1: array<string, mixed>}>
	 */
	public static function runObjects(): array {
		return [
			'assignee follow'              => [AssigneeFollowRun::class, ['schema' => null, 'object' => null, 'old' => null]],
			'calculation apply'            => [CalculationApplyRun::class, ['pass' => null, 'name' => '', 'expression' => null]],
			'consent apply'                => [ConsentApplyRun::class, ['context' => null, 'data' => [], 'property' => '']],
			'declared flow'                => [DeclaredFlowRun::class, ['app' => '', 'name' => '', 'schemaSlug' => '']],
			'generated identifier freeze'  => [GeneratedIdentifierFreezeRun::class, ['event' => null, 'before' => [], 'after' => []]],
			'notify push'                  => [NotifyPushRun::class, ['queue' => null, 'action' => '', 'object' => null, 'payload' => [], 'readers' => []]],
			'object event filter'          => [ObjectEventFilterRun::class, ['id' => null, 'isSchema' => false]],
			'object event slug map'        => [ObjectEventSlugMapRun::class, ['isSchema' => false, 'mapStart' => 0.0, 'tokens' => [], 'cache' => null, 'cacheKey' => '']],
			'object extraction'            => [ObjectExtractionRun::class, ['mode' => '', 'objectId' => 0, 'objectUuid' => '']],
			'party address union'          => [PartyAddressUnionRun::class, ['survivor' => null, 'loser' => null, 'step' => null]],
			'survivorship recompute'       => [SurvivorshipRecomputeRun::class, ['object' => null, 'schema' => null, 'config' => [], 'data' => []]],
			'unique constraint'            => [UniqueConstraintRun::class, ['event' => null, 'object' => null, 'schema' => null, 'data' => []]],
			'view alert delivery'          => [ViewAlertDeliveryRun::class, ['uids' => [], 'parameters' => []]],
		];
	}//end runObjects()

	/**
	 * A fresh run object holds exactly its declared fields, each at its empty
	 * default, so a listener never reads a value left by an earlier pass.
	 *
	 * @param class-string         $class    The run object.
	 * @param array<string, mixed> $defaults The fields and their defaults.
	 *
	 * @return void
	 */
	#[DataProvider('runObjects')]
	public function testAFreshRunHoldsOnlyItsFieldsAtTheirDefaults(string $class, array $defaults): void {
		$this->assertSame($defaults, get_object_vars(new $class()));
	}//end testAFreshRunHoldsOnlyItsFieldsAtTheirDefaults()

	/**
	 * A run object is final and takes no constructor argument: it is built
	 * empty by its own listener and filled step by step.
	 *
	 * @param class-string $class The run object.
	 *
	 * @return void
	 */
	#[DataProvider('runObjects')]
	public function testARunIsFinalAndBuiltEmpty(string $class): void {
		$reflection = new ReflectionClass($class);

		$this->assertTrue($reflection->isFinal());
		$this->assertNull($reflection->getConstructor());
	}//end testARunIsFinalAndBuiltEmpty()

	/**
	 * The typed fields refuse a value of another type, so a step that hands
	 * the wrong thing on fails where it hands it, not further down.
	 *
	 * @return void
	 */
	public function testATypedFieldRefusesAnotherType(): void {
		$run = new ObjectExtractionRun();

		$this->expectException(TypeError::class);
		$run->objectId = 'twelve';
	}//end testATypedFieldRefusesAnotherType()

	/**
	 * A field written in one step reads back unchanged in the next.
	 *
	 * @return void
	 */
	public function testAFieldKeepsWhatAStepWrote(): void {
		$object = new ObjectEntity();
		$run    = new NotifyPushRun();

		$run->action  = 'update';
		$run->object  = $object;
		$run->readers = ['ines', 'anneli'];

		$this->assertSame('update', $run->action);
		$this->assertSame($object, $run->object);
		$this->assertSame(['ines', 'anneli'], $run->readers);
	}//end testAFieldKeepsWhatAStepWrote()

	/**
	 * A run started for an action carries the queue, the action and the object,
	 * and has no payload or readers yet.
	 *
	 * @return void
	 */
	public function testARunForAnActionCarriesQueueActionAndObject(): void {
		$object = new ObjectEntity();
		$queue  = new \stdClass();
		$run    = NotifyPushRun::forAction(queue: $queue, resolved: ['delete', $object]);

		$this->assertSame($queue, $run->queue);
		$this->assertSame('delete', $run->action);
		$this->assertSame($object, $run->object);
		$this->assertSame([], $run->payload);
		$this->assertSame([], $run->readers);
	}//end testARunForAnActionCarriesQueueActionAndObject()

	/**
	 * The carry-over keeps what the merge handed it and its memo names the
	 * operation, the party merged away and the mode, the three values a
	 * reversal needs.
	 *
	 * @return void
	 */
	public function testACarryOverMemoNamesOperationOriginAndMode(): void {
		$definition = new PartyDefinition();
		$carry      = new PartyCarryOver(
			survivorUuid: 'survivor-uuid',
			fromUuid: 'loser-uuid',
			operationId: 'op-7',
			definition: $definition
		);

		$this->assertSame('survivor-uuid', $carry->survivorUuid);
		$this->assertSame('loser-uuid', $carry->fromUuid);
		$this->assertSame('op-7', $carry->operationId);
		$this->assertSame($definition, $carry->definition);
		$this->assertSame(['operation' => 'op-7', 'from' => 'loser-uuid', 'mode' => 'repointed'], $carry->memo('repointed'));
		$this->assertSame(['operation' => 'op-7', 'from' => 'loser-uuid', 'mode' => 'union'], $carry->memo('union'));
	}//end testACarryOverMemoNamesOperationOriginAndMode()

	/**
	 * The consent context keeps a create or an update event with the consent
	 * properties, the submitted and the persisted payload, and cannot be
	 * changed once built.
	 *
	 * @return void
	 */
	public function testAConsentContextKeepsTheSaveAndIsReadOnly(): void {
		$create  = new ObjectCreatingEvent(new ObjectEntity());
		$update  = new ObjectUpdatingEvent(new ObjectEntity(), new ObjectEntity());
		$created = new ConsentSaveContext($create, ['newsletter' => ['type' => 'object']], ['newsletter' => ['given' => true]], []);
		$updated = new ConsentSaveContext($update, ['newsletter' => []], [], ['newsletter' => ['given' => false]]);

		$this->assertSame($create, $created->event);
		$this->assertSame(['newsletter' => ['type' => 'object']], $created->properties);
		$this->assertSame(['newsletter' => ['given' => true]], $created->incoming);
		$this->assertSame([], $created->persisted);
		$this->assertSame($update, $updated->event);
		$this->assertSame(['newsletter' => ['given' => false]], $updated->persisted);

		$this->expectException(Error::class);
		$created->incoming = [];
	}//end testAConsentContextKeepsTheSaveAndIsReadOnly()
}//end class
