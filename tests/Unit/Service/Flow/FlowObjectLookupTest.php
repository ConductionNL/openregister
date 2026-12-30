<?php

/**
 * Unit tests for FlowObjectLookup.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Db\Flow\TriggerLookup;
use OCA\OpenRegister\Db\FlowReadCache;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Flow\FlowObjectLookup;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

/**
 * The flow lookup answers from the `flow` objects as the table lookup did.
 *
 * @spec openspec/changes/flows-stored-as-objects/specs/flow-storage/spec.md
 */
class FlowObjectLookupTest extends TestCase {

	/**
	 * The object store.
	 *
	 * @var ObjectOperationsInterface&MockObject
	 */
	private ObjectOperationsInterface&MockObject $objects;

	/**
	 * The lookup under test.
	 *
	 * @var FlowObjectLookup
	 */
	private FlowObjectLookup $lookup;

	protected function setUp(): void {
		parent::setUp();
		$this->objects = $this->createMock(ObjectOperationsInterface::class);
		$this->lookup  = new FlowObjectLookup(objects: $this->objects);
	}//end setUp()

	private static function object(string $uuid, array $data, string $organisation = 'org-1'): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setOwner('anna');
		$object->setOrganisation($organisation);
		$object->setObject($data);

		return $object;
	}//end object()

	public function testAFlowIsFoundByUuidWithoutRbacOrTenancyAndWithoutAnAuditEntry(): void {
		$this->objects->expects(self::once())
			->method('find')
			->with(
				'flow-1',
				self::callback(static fn (ObjectFindOptions $options): bool => $options->register === 'flows'
					&& $options->schema === 'flow' && $options->render === false && $options->audit === false),
				false,
				false
			)
			->willReturn(self::object('flow-1', ['name' => 'Close stale cases', 'nodes' => [['id' => 'n1']]]));

		$flow = $this->lookup->findByUuid('flow-1');

		$this->assertSame('flow-1', $flow->getUuid());
		$this->assertSame('Close stale cases', $flow->getName());
		$this->assertSame([['id' => 'n1']], $flow->getNodes());
	}//end testAFlowIsFoundByUuidWithoutRbacOrTenancyAndWithoutAnAuditEntry()

	public function testAMissingFlowObjectDoesNotExist(): void {
		$this->objects->method('find')->willReturn(null);

		$this->expectException(DoesNotExistException::class);
		$this->lookup->findByUuid('gone');
	}//end testAMissingFlowObjectDoesNotExist()

	public function testAFailedReadDoesNotExist(): void {
		$this->objects->method('find')->willThrowException(new RuntimeException('Object not found'));

		$this->expectException(DoesNotExistException::class);
		$this->lookup->findByUuid('gone');
	}//end testAFailedReadDoesNotExist()

	public function testADeclaredFlowIsSearchedByNameAndSchema(): void {
		$this->objects->expects(self::once())
			->method('searchObjects')
			->with(
				['@self' => ['register' => 'flows', 'schema' => 'flow'], '_limit' => 1, 'name' => 'notify', 'triggerSchema' => 'case'],
				false,
				false
			)
			->willReturn([self::object('flow-2', ['name' => 'notify', 'triggerSchema' => 'case'])]);

		$this->assertSame('flow-2', $this->lookup->findDeclared('notify', 'case')?->getUuid());
	}//end testADeclaredFlowIsSearchedByNameAndSchema()

	public function testNoDeclaredFlowIsNull(): void {
		$this->objects->method('searchObjects')->willReturn([]);

		$this->assertNull($this->lookup->findDeclared('notify', 'case'));
	}//end testNoDeclaredFlowIsNull()

	public function testATriggerFindsEnabledFlowsWhoseRestrictionsAllowTheSubject(): void {
		$this->objects->expects(self::once())
			->method('searchObjects')
			->with(['@self' => ['register' => 'flows', 'schema' => 'flow'], '_limit' => 1000, 'trigger' => 'object.created'], false, false)
			->willReturn([
				self::object('any', ['trigger' => 'object.created', 'enabled' => true]),
				self::object('empty', ['trigger' => 'object.created', 'enabled' => true, 'triggerRegister' => '', 'triggerSchema' => '']),
				self::object('same', ['trigger' => 'object.created', 'enabled' => true, 'triggerRegister' => 'zaken', 'triggerSchema' => 'case']),
				self::object('other-schema', ['trigger' => 'object.created', 'enabled' => true, 'triggerSchema' => 'person']),
				self::object('other-register', ['trigger' => 'object.created', 'enabled' => true, 'triggerRegister' => 'hr']),
				self::object('disabled', ['trigger' => 'object.created', 'enabled' => false]),
				self::object('unset', ['trigger' => 'object.created']),
			]);

		$found = $this->lookup->findByTrigger(new TriggerLookup(trigger: 'object.created', register: 'zaken', schema: 'case'));

		$this->assertSame(['any', 'empty', 'same'], array_map(static fn ($flow): ?string => $flow->getUuid(), $found));
	}//end testATriggerFindsEnabledFlowsWhoseRestrictionsAllowTheSubject()

	public function testATriggerOutsideAnObjectMatchesEveryRestriction(): void {
		$this->objects->method('searchObjects')->willReturn([
			self::object('restricted', ['trigger' => 'schedule', 'enabled' => true, 'triggerSchema' => 'case']),
		]);

		$found = $this->lookup->findByTrigger(new TriggerLookup(trigger: 'schedule'));

		$this->assertCount(1, $found);
	}//end testATriggerOutsideAnObjectMatchesEveryRestriction()

	public function testATriggerForOneOrganisationLeavesOtherOrganisationsOut(): void {
		$this->objects->method('searchObjects')->willReturn([
			self::object('mine', ['trigger' => 'object.created', 'enabled' => true], 'org-1'),
			self::object('theirs', ['trigger' => 'object.created', 'enabled' => true], 'org-2'),
		]);

		$found = $this->lookup->findByTrigger(new TriggerLookup(trigger: 'object.created', organisation: 'org-1'));

		$this->assertSame(['mine'], array_map(static fn ($flow): ?string => $flow->getUuid(), $found));
	}//end testATriggerForOneOrganisationLeavesOtherOrganisationsOut()

	public function testASearchAnsweringACountFindsNothing(): void {
		$this->objects->method('searchObjects')->willReturn(0);

		$this->assertSame([], $this->lookup->findByTrigger(new TriggerLookup(trigger: 'object.created')));
	}//end testASearchAnsweringACountFindsNothing()
	/**
	 * A read cache over an array, as a distributed cache would hold it.
	 *
	 * @return FlowReadCache
	 */
	private function readCache(): FlowReadCache {
		$store = [];
		$cache = $this->createMock(ICache::class);
		$cache->method('get')->willReturnCallback(static function (string $key) use (&$store) {
			return ($store[$key] ?? null);
		});
		$cache->method('set')->willReturnCallback(static function (string $key, mixed $value) use (&$store): bool {
			$store[$key] = $value;
			return true;
		});

		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('isAvailable')->willReturn(true);
		$factory->method('createDistributed')->willReturn($cache);

		return new FlowReadCache(cacheFactory: $factory);
	}//end readCache()

	public function testATriggerAskedTwiceReadsTheObjectsOnceWithACache(): void {
		$this->objects->expects(self::once())
			->method('searchObjects')
			->willReturn([
				self::object('mine', ['trigger' => 'object.created', 'enabled' => true, 'nodes' => [['id' => 'n1']]], 'org-1'),
				self::object('theirs', ['trigger' => 'object.created', 'enabled' => true], 'org-2'),
			]);
		$lookup = new FlowObjectLookup(objects: $this->objects, reads: $this->readCache());

		$first  = $lookup->findByTrigger(new TriggerLookup(trigger: 'object.created', organisation: 'org-1'));
		$second = $lookup->findByTrigger(new TriggerLookup(trigger: 'object.created', organisation: 'org-2'));

		$this->assertSame(['mine'], array_map(static fn ($flow): ?string => $flow->getUuid(), $first));
		$this->assertSame([['id' => 'n1']], $first[0]->getNodes());
		$this->assertSame('anna', $first[0]->getOwner());
		$this->assertSame(['theirs'], array_map(static fn ($flow): ?string => $flow->getUuid(), $second));
	}//end testATriggerAskedTwiceReadsTheObjectsOnceWithACache()

	public function testAWrittenFlowObjectMakesTheNextTriggerReadTheObjectsAgain(): void {
		$this->objects->expects(self::exactly(2))
			->method('searchObjects')
			->willReturnOnConsecutiveCalls(
				[self::object('old', ['trigger' => 'object.created', 'enabled' => true])],
				[self::object('new', ['trigger' => 'object.created', 'enabled' => true])]
			);
		$reads  = $this->readCache();
		$lookup = new FlowObjectLookup(objects: $this->objects, reads: $reads);

		$lookup->findByTrigger(new TriggerLookup(trigger: 'object.created'));
		$reads->forget();
		$found = $lookup->findByTrigger(new TriggerLookup(trigger: 'object.created'));

		$this->assertSame(['new'], array_map(static fn ($flow): ?string => $flow->getUuid(), $found));
	}//end testAWrittenFlowObjectMakesTheNextTriggerReadTheObjectsAgain()

	public function testEachTriggerIsHeldApart(): void {
		$this->objects->expects(self::exactly(2))->method('searchObjects')->willReturn([]);
		$lookup = new FlowObjectLookup(objects: $this->objects, reads: $this->readCache());

		$lookup->findByTrigger(new TriggerLookup(trigger: 'object.created'));
		$lookup->findByTrigger(new TriggerLookup(trigger: 'object.updated'));
		$lookup->findByTrigger(new TriggerLookup(trigger: 'object.created'));
	}//end testEachTriggerIsHeldApart()
}//end class
