<?php

/**
 * RelatedTimelineObjects: the path's object and an entry's related objects, readable only.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Controller\Support;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Notifications\Controller\Support\ReadableObject;
use OCA\OpenRegister\Notifications\Controller\Support\RelatedTimelineObjects;
use OCP\AppFramework\Http\JSONResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(RelatedTimelineObjects::class)]
#[UsesClass(ReadableObject::class)]
#[UsesClass(ObjectEntity::class)]
final class RelatedTimelineObjectsTest extends TestCase {

	/**
	 * The resolver over an object service that knows the given ids.
	 *
	 * @param array<string, ObjectEntity> $known Readable objects by id
	 *
	 * @return RelatedTimelineObjects
	 */
	private function related(array $known): RelatedTimelineObjects {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('setRegister')->willReturnSelf();
		$objects->method('setSchema')->willReturnSelf();
		$current = null;
		$objects->method('setObject')->willReturnCallback(
			static function (mixed $id) use ($known, &$current, $objects): ObjectOperationsInterface {
				if (isset($known[$id]) === false) {
					throw new RuntimeException('not readable');
				}

				$current = $known[$id];
				return $objects;
			}
		);
		$objects->method('getObject')->willReturnCallback(static function () use (&$current): ?ObjectEntity {
			return $current;
		});

		return new RelatedTimelineObjects(objects: $objects);
	}//end related()

	/**
	 * A full path to a readable object resolves to it; an incomplete or unknown one is a 404.
	 *
	 * @return void
	 */
	public function testResolveObject(): void {
		$object  = new ObjectEntity();
		$related = $this->related(['o-1' => $object]);

		$this->assertSame($object, $related->resolveObject(path: ['register' => 'r', 'schema' => 's', 'id' => 'o-1']));

		$missing = $related->resolveObject(path: ['register' => 'r', 'schema' => '', 'id' => 'o-1']);
		$this->assertInstanceOf(JSONResponse::class, $missing);
		$this->assertSame(404, $missing->getStatus());

		$unknown = $related->resolveObject(path: ['register' => 'r', 'schema' => 's', 'id' => 'o-2']);
		$this->assertInstanceOf(JSONResponse::class, $unknown);
		$this->assertSame(404, $unknown->getStatus());
	}//end testResolveObject()

	/**
	 * No related objects give an empty list; readable ones resolve in order.
	 *
	 * @return void
	 */
	public function testResolveRelated(): void {
		$first   = new ObjectEntity();
		$second  = new ObjectEntity();
		$related = $this->related(['a' => $first, 'b' => $second]);

		$this->assertSame([], $related->resolveRelated(data: []));
		$this->assertSame([], $related->resolveRelated(data: ['relatedObjects' => 'a']));
		$this->assertSame(
			[$first, $second],
			$related->resolveRelated(data: ['relatedObjects' => [
				['register' => 'r', 'schema' => 's', 'id' => 'a'],
				['register' => 'r', 'schema' => 's', 'id' => 'b'],
			]])
		);
	}//end testResolveRelated()

	/**
	 * A malformed related object is a 400, an unreachable one a 404 naming its id.
	 *
	 * @return void
	 */
	public function testResolveRelatedRefusals(): void {
		$related = $this->related(['a' => new ObjectEntity()]);

		$malformed = $related->resolveRelated(data: ['relatedObjects' => ['a']]);
		$this->assertInstanceOf(JSONResponse::class, $malformed);
		$this->assertSame(400, $malformed->getStatus());

		$unreachable = $related->resolveRelated(data: ['relatedObjects' => [['register' => 'r', 'schema' => 's', 'id' => 'zz']]]);
		$this->assertInstanceOf(JSONResponse::class, $unreachable);
		$this->assertSame(404, $unreachable->getStatus());
		$this->assertSame(['message' => 'Related object zz could not be reached'], $unreachable->getData());
	}//end testResolveRelatedRefusals()
}//end class
