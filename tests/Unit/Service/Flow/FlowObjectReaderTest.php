<?php

/**
 * Unit tests for FlowObjectReader.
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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\Flow\FlowObjectReader;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

/**
 * A user reads only the flows whose objects the access rules let them read.
 *
 * @spec openspec/changes/flows-stored-as-objects/specs/flow-storage/spec.md
 */
class FlowObjectReaderTest extends TestCase {

	/**
	 * The object store.
	 *
	 * @var ObjectOperationsInterface&MockObject
	 */
	private ObjectOperationsInterface&MockObject $objects;

	/**
	 * The reader under test.
	 *
	 * @var FlowObjectReader
	 */
	private FlowObjectReader $reader;

	protected function setUp(): void {
		parent::setUp();
		$this->objects = $this->createMock(ObjectOperationsInterface::class);
		$this->reader  = new FlowObjectReader(objects: $this->objects);
	}//end setUp()

	private static function object(string $uuid, string $name): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setOwner('anna');
		$object->setOrganisation('org-1');
		$object->setObject(['name' => $name, 'trigger' => 'object.created']);

		return $object;
	}//end object()

	public function testAFlowIsOpenedWithTheObjectsAccessRules(): void {
		$this->objects->expects(self::once())
			->method('find')
			->with(
				'flow-1',
				self::callback(static fn (ObjectFindOptions $options): bool => $options->register === 'flows' && $options->schema === 'flow'),
				true,
				true
			)
			->willReturn(self::object('flow-1', 'Close stale cases'));

		$flow = $this->reader->find('flow-1');

		$this->assertSame('flow-1', $flow->getUuid());
		$this->assertSame('Close stale cases', $flow->getName());
		$this->assertSame('org-1', $flow->getOrganisation());
	}//end testAFlowIsOpenedWithTheObjectsAccessRules()

	public function testAFlowObjectTheUserMayNotReadDoesNotExist(): void {
		$this->objects->method('find')->willThrowException(new RuntimeException('Not authorized to read this object'));

		$this->expectException(DoesNotExistException::class);
		$this->expectExceptionMessage('No such flow');
		$this->reader->find('theirs');
	}//end testAFlowObjectTheUserMayNotReadDoesNotExist()

	public function testAnUnknownUuidAnswersTheSameAsAnUnreadableOne(): void {
		$this->objects->method('find')->willReturn(null);

		$this->expectException(DoesNotExistException::class);
		$this->expectExceptionMessage('No such flow');
		$this->reader->find('gone');
	}//end testAnUnknownUuidAnswersTheSameAsAnUnreadableOne()

	public function testTheListIsSearchedWithTheObjectsAccessRules(): void {
		$this->objects->expects(self::once())
			->method('searchObjects')
			->with(['@self' => ['register' => 'flows', 'schema' => 'flow'], '_limit' => 20, '_offset' => 40], true, true)
			->willReturn([self::object('a', 'First'), 'not an object', self::object('b', 'Second')]);

		$flows = $this->reader->list(20, 40);

		$this->assertSame(['a', 'b'], array_map(static fn ($flow): ?string => $flow->getUuid(), $flows));
	}//end testTheListIsSearchedWithTheObjectsAccessRules()

	public function testASearchAnsweringACountListsNothing(): void {
		$this->objects->method('searchObjects')->willReturn(3);

		$this->assertSame([], $this->reader->list(20));
	}//end testASearchAnsweringACountListsNothing()
	public function testTheListingFiltersNarrowTheSearch(): void {
		$this->objects->expects(self::once())
			->method('searchObjects')
			->with(
				['@self' => ['register' => 'flows', 'schema' => 'flow'], '_limit' => 10, '_offset' => 0, 'app' => 'zaakafhandeling', 'enabled' => false],
				true,
				true
			)
			->willReturn([]);

		$this->reader->list(10, 0, ['app' => 'zaakafhandeling', 'applicationSlug' => null, 'enabled' => false, 'organisation' => 'org-2']);
	}//end testTheListingFiltersNarrowTheSearch()
}//end class
