<?php

/**
 * The key an object is known by on a render path.
 *
 * A record served by an object-source provider is identified by its table's
 * key, so a permit and its applicant can both be `1`. Keyed on the bare
 * identifier, an extend of the applicant read as the permit again and was
 * rendered as a cycle.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-05-dbal-virtual-registers/tasks.md#task-7.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Object\RenderObject;
use PHPUnit\Framework\TestCase;

/**
 * RenderObject::visitKey()
 */
class RenderObjectVisitKeyTest extends TestCase {

	/**
	 * An object of one schema with one identifier.
	 *
	 * @param string|null $uuid   The identifier.
	 * @param string      $schema The schema id.
	 *
	 * @return ObjectEntity
	 */
	private function object(?string $uuid, string $schema): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setSchema($schema);
		return $object;
	}//end object()

	/**
	 * RenderObject::visitKey(), which is private to the render path.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return string|null
	 */
	private function visitKey(ObjectEntity $object): ?string {
		return (new \ReflectionMethod(RenderObject::class, 'visitKey'))->invoke(null, $object);
	}//end visitKey()

	/**
	 * A uuid is its own key, whatever the schema.
	 *
	 * @return void
	 */
	public function testAUuidIsItsOwnKey(): void {
		$uuid = '6fde3a96-12c1-4659-b3d8-a598e2f493d6';
		$this->assertSame($uuid, $this->visitKey(object: $this->object(uuid: $uuid, schema: '66')));
		$this->assertSame($uuid, $this->visitKey(object: $this->object(uuid: $uuid, schema: '65')));
	}//end testAUuidIsItsOwnKey()

	/**
	 * A table key is qualified by its schema, so `1` of permits is not `1` of applicants.
	 *
	 * @return void
	 */
	public function testATableKeyIsQualifiedByItsSchema(): void {
		$permit    = $this->visitKey(object: $this->object(uuid: '1', schema: '66'));
		$applicant = $this->visitKey(object: $this->object(uuid: '1', schema: '65'));
		$this->assertSame('schema:66:1', $permit);
		$this->assertNotSame($permit, $applicant);
	}//end testATableKeyIsQualifiedByItsSchema()

	/**
	 * An object without an identifier has no key.
	 *
	 * @return void
	 */
	public function testNoIdentifierNoKey(): void {
		$this->assertNull($this->visitKey(object: $this->object(uuid: null, schema: '66')));
		$this->assertNull($this->visitKey(object: $this->object(uuid: '', schema: '66')));
	}//end testNoIdentifierNoKey()

	/**
	 * Only an exact uuid, in any case, is a key of its own; a near miss is a table key of its schema.
	 *
	 * @return void
	 */
	public function testOnlyAnExactUuidIsItsOwnKey(): void {
		$upper = '6FDE3A96-12C1-4659-B3D8-A598E2F493D6';
		$this->assertSame($upper, $this->visitKey(object: $this->object(uuid: $upper, schema: '66')));

		$nearMisses = [
			"6fde3a96-12c1-4659-b3d8-a598e2f493d6\n",
			' 6fde3a96-12c1-4659-b3d8-a598e2f493d6',
			'6fde3a96-12c1-4659-b3d8-a598e2f493d',
			'6fde3a9612c14659b3d8a598e2f493d6',
			'xfde3a96-12c1-4659-b3d8-a598e2f493d6',
		];
		foreach ($nearMisses as $key) {
			$this->assertSame('schema:66:'.$key, $this->visitKey(object: $this->object(uuid: $key, schema: '66')));
		}
	}//end testOnlyAnExactUuidIsItsOwnKey()
}//end class
