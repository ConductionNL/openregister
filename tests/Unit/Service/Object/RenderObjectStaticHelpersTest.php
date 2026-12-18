<?php

/**
 * RenderObject static helper characterisation tests
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Object\RenderObject;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Pins how the extend selection becomes a list and how an object's owner is read for a permission ask.
 */
class RenderObjectStaticHelpersTest extends TestCase {
	/**
	 * Extend selections and the list they give.
	 *
	 * @return array<string, array{mixed, array}>
	 */
	public static function extendSelections(): array {
		return [
			'null'   => [null, []],
			'array'  => [['calculations', '_mail'], ['calculations', '_mail']],
			'string' => ['calculations', ['calculations']],
			'empty'  => ['', ['']],
		];
	}

	/**
	 * An array stays as is, null is no entries, anything else is its only entry.
	 *
	 * @param mixed $extend   The extend selection.
	 * @param array $expected The list.
	 *
	 * @return void
	 */
	#[DataProvider('extendSelections')]
	public function testExtendAsList(mixed $extend, array $expected): void {
		$method = new ReflectionMethod(RenderObject::class, 'extendAsList');
		$this->assertSame($expected, $method->invoke(null, $extend));
	}

	/**
	 * A string owner is kept; no owner stays null.
	 *
	 * @return void
	 */
	public function testStringOwnerOf(): void {
		$method = new ReflectionMethod(RenderObject::class, 'stringOwnerOf');

		$owned = new ObjectEntity();
		$owned->setOwner('alice');
		$this->assertSame('alice', $method->invoke(null, $owned));

		$this->assertNull($method->invoke(null, new ObjectEntity()));
	}

	/**
	 * A page row names its schema id only when it is an object with a uuid and a schema.
	 *
	 * @return void
	 */
	public function testRowSchemaId(): void {
		$method = new ReflectionMethod(RenderObject::class, 'rowSchemaId');

		$row = new ObjectEntity();
		$row->setUuid('u-1');
		$row->setSchema('7');
		$this->assertSame('7', $method->invoke(null, $row));

		$noUuid = new ObjectEntity();
		$noUuid->setSchema('7');
		$this->assertNull($method->invoke(null, $noUuid));

		$noSchema = new ObjectEntity();
		$noSchema->setUuid('u-2');
		$this->assertNull($method->invoke(null, $noSchema));

		$this->assertNull($method->invoke(null, ['uuid' => 'u-3', 'schema' => '7']));
	}
}
