<?php

/**
 * Loading, listing and saving DSAR cases through the object layer.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Gdpr\Case
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Gdpr\Case;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\DsarService;
use OCA\OpenRegister\Service\Gdpr\Case\CaseObjectAccessor;
use OCA\OpenRegister\Service\Gdpr\Case\CaseObjectAccessorInterface;
use OCA\OpenRegister\Tests\Unit\Support\FindCallShape;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;

/**
 * Every case read is RBAC- and tenant-scoped; a listed row without uuid, or one the caller
 * cannot load, is dropped; a save stamps the DSAR processing activity when one exists.
 */
#[CoversClass(\OCA\OpenRegister\Service\Gdpr\Case\CaseObjectAccessor::class)]
#[UsesClass(\OCA\OpenRegister\Service\WriteCause::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Service\CauseFrame::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectDeletion::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Contract\BulkBatchDefaults::class)]
#[UsesClass(\OCA\OpenRegister\Contract\BulkSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSelection::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SearchOptions::class)]
final class CaseObjectAccessorTest extends TestCase {

	private ObjectOperationsInterface&MockObject $objects;

	private DsarService&MockObject $dsar;

	private CaseObjectAccessor $accessor;

	/**
	 * Fresh collaborators per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->objects = $this->createMock(ObjectOperationsInterface::class);
		$this->dsar = $this->createMock(DsarService::class);
		$this->accessor = new CaseObjectAccessor(objectService: $this->objects, dsarService: $this->dsar);
	}//end setUp()

	/**
	 * Listed rows are reloaded by uuid (from @self or id); rows without uuid or unloadable are dropped.
	 *
	 * @return void
	 */
	public function testListedCasesAreReloadedAndUnloadableRowsDropped(): void {
		$caseA = new ObjectEntity();
		$caseA->setUuid('a');
		$this->objects->expects($this->once())->method('findAll')->with(
			['filters' => ['register' => CaseObjectAccessorInterface::REGISTER_SLUG, 'schema' => CaseObjectAccessorInterface::SCHEMA_SLUG]],
			true,
			true
		)->willReturn([['@self' => ['uuid' => 'a']], ['id' => 'b'], 'not a row', ['@self' => []]]);
		$loaded = [];
		$this->objects->method('find')->willReturnCallback(
			static function (...$args) use ($caseA, &$loaded): ?ObjectEntity {
				[$id, $_extend, $files, $register, $schema, $_rbac, $_multitenancy] = FindCallShape::find(args: $args);
				$loaded[] = [$id, $register, $schema, $_rbac, $_multitenancy];
				return $id === 'a' ? $caseA : null;
			}
		);

		$this->assertSame([$caseA], $this->accessor->findAllCaseEntities());
		$this->assertSame(
			[
				['a', CaseObjectAccessorInterface::REGISTER_SLUG, CaseObjectAccessorInterface::SCHEMA_SLUG, true, true],
				['b', CaseObjectAccessorInterface::REGISTER_SLUG, CaseObjectAccessorInterface::SCHEMA_SLUG, true, true],
			],
			$loaded
		);
	}//end testListedCasesAreReloadedAndUnloadableRowsDropped()

	/**
	 * findAll() returns ObjectEntity rows, as it does live: they are the cases,
	 * with no second read.
	 *
	 * @return void
	 */
	public function testObjectEntityRowsAreTheCases(): void {
		$case = new ObjectEntity();
		$case->setUuid('case-1');
		$this->objects->method('findAll')->willReturn([$case]);
		$this->objects->expects($this->never())->method('find');

		$this->assertSame([$case], $this->accessor->findAllCaseEntities());
	}//end testObjectEntityRowsAreTheCases()

	/**
	 * An id no table holds is an absent case (null), not an exception: the
	 * DSAR routes answer 404 for it instead of a 500 page.
	 *
	 * @return void
	 */
	public function testAnUnknownCaseIdLoadsAsNull(): void {
		$this->objects->method('find')->willThrowException(new DoesNotExistException('Object with identifier \'x\' not found in any magic table'));

		$this->assertNull($this->accessor->load(caseUuid: '00000000-0000-4000-8000-000000000000'));
	}//end testAnUnknownCaseIdLoadsAsNull()

	/**
	 * The retention sweep deletes through the scoped object layer with the sweep flag.
	 *
	 * @return void
	 */
	public function testTheSweepDeletesWithTheRetentionFlag(): void {
		$this->objects->expects($this->once())->method('deleteObject')->with(
			$this->callback(static fn (ObjectDeletion $deletion): bool => $deletion->uuid == 'case-1' && $deletion->target->register == CaseObjectAccessorInterface::REGISTER_SLUG && $deletion->target->schema == CaseObjectAccessorInterface::SCHEMA_SLUG),
			true,
			true,
			true
		)->willReturn(false);

		$this->assertFalse($this->accessor->deleteForSweep(caseUuid: 'case-1'));
	}//end testTheSweepDeletesWithTheRetentionFlag()

	/**
	 * A save writes the data, stamps the processing activity, and saves scoped under the case uuid.
	 *
	 * @return void
	 */
	public function testASaveStampsTheProcessingActivity(): void {
		$case = new ObjectEntity();
		$case->setUuid('case-1');
		$saved = new ObjectEntity();
		$this->dsar->method('getDsarProcessingActivityUuid')->willReturn('pa-9');
		$this->objects->expects($this->once())->method('saveObject')->with(
			$case,
			$this->callback(static fn (ObjectSaveOptions $options): bool => $options->extend == [] && $options->target->register == CaseObjectAccessorInterface::REGISTER_SLUG && $options->target->schema == CaseObjectAccessorInterface::SCHEMA_SLUG && $options->uuid == 'case-1'),
			true,
			true
		)->willReturn($saved);

		$this->assertSame($saved, $this->accessor->save(case: $case, data: ['status' => 'open']));
		$this->assertSame('open', $case->getObject()['status']);
		$this->assertSame('pa-9', $case->getProcessingActivityId());
	}//end testASaveStampsTheProcessingActivity()

	/**
	 * Without a DSAR processing activity the case keeps the one it had.
	 *
	 * @return void
	 */
	public function testWithoutAnActivityTheCaseKeepsItsOwn(): void {
		$case = new ObjectEntity();
		$case->setUuid('case-1');
		$case->setProcessingActivityId('existing');
		$this->dsar->method('getDsarProcessingActivityUuid')->willReturn(null);
		$this->objects->method('saveObject')->willReturnArgument(0);

		$this->assertSame('existing', $this->accessor->save(case: $case, data: [])->getProcessingActivityId());
	}//end testWithoutAnActivityTheCaseKeepsItsOwn()
}//end class
