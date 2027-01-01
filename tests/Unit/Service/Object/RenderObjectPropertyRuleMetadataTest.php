<?php

/**
 * Property read rules read the record's own metadata, not an `@self` in its data.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/row-field-level-security/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use Closure;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\EntityRead;
use OCA\OpenRegister\Service\Object\RenderObject;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Tests the envelope RenderObject hands to the property read filter.
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\RenderObject::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RecordAnnotations::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RecurrenceOccurrences::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\VirtualCalculations::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\InverseBatch::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\InverseLookup::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ExtendTargetReads::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\InverseRelationCache::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\InverseRelationPreload::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\InverseRelationRender::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\InverseRenderSupport::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\InverseSchemaLookups::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\InverseObjectHooks::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\InverseTarget::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\EntityRead::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\WithheldProperties::class)]
class RenderObjectPropertyRuleMetadataTest extends TestCase {

	/**
	 * What the property read filter was given.
	 *
	 * @var array<int|string, mixed>|null
	 */
	private ?array $seen = null;

	/**
	 * The filter reads the record's organisation and owner, even when the data carries its own `@self`.
	 *
	 * @return void
	 */
	public function testTheFilterReadsTheRecordsMetadata(): void {
		$result = $this->filter(data: ['title' => 't', '@self' => ['organisation' => 'org-a', 'owner' => 'alice']]);

		$this->assertSame('org-b', $this->seen['@self']['organisation']);
		$this->assertSame('bob', $this->seen['@self']['owner']);
		$this->assertSame('rec-1', $this->seen['@self']['id']);
		$this->assertSame(
			['title' => 't', '@self' => ['organisation' => 'org-a', 'owner' => 'alice']],
			$result
		);
	}//end testTheFilterReadsTheRecordsMetadata()

	/**
	 * Data without `@self` comes back without one.
	 *
	 * @return void
	 */
	public function testDataWithoutSelfComesBackWithoutOne(): void {
		$result = $this->filter(data: ['title' => 't', 'secret' => 's']);

		$this->assertSame('org-b', $this->seen['@self']['organisation']);
		$this->assertSame(['title' => 't'], $result);
	}//end testDataWithoutSelfComesBackWithoutOne()

	/**
	 * Run filterAuthorizedProperties for a record of `org-b` owned by `bob`.
	 *
	 * The filter double records its input and drops `secret`.
	 *
	 * @param array<string, mixed> $data The data being rendered.
	 *
	 * @return array<int|string, mixed>
	 */
	private function filter(array $data): array {
		$rbac = $this->createMock(PropertyRbacHandler::class);
		$rbac->method('filterReadableProperties')->willReturnCallback(
			function (Schema $schema, array $object): array {
				$this->seen = $object;
				unset($object['secret']);

				return $object;
			}
		);

		$renderer = (new ReflectionClass(objectOrClass: RenderObject::class))->newInstanceWithoutConstructor();
		Closure::bind(
			static function (RenderObject $target) use ($rbac): void {
				$target->propertyRbacHandler = $rbac;
			},
			null,
			RenderObject::class
		)($renderer);

		$record = new ObjectEntity();
		$record->setUuid('rec-1');
		$record->setOrganisation('org-b');
		$record->setOwner('bob');
		$record->setObject($data);

		$method = new ReflectionMethod(objectOrMethod: RenderObject::class, method: 'filterAuthorizedProperties');

		return $method->invoke($renderer, new EntityRead(entity: $record, schema: new Schema()), $data);
	}//end filter()
}//end class
