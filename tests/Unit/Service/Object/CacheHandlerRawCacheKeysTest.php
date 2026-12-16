<?php

/**
 * CacheHandler raw object-cache key characterisation tests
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
use OCA\OpenRegister\Service\Object\CacheHandler;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Pins which unscoped keys an object's cache entries are cleared under.
 */
class CacheHandlerRawCacheKeysTest extends TestCase {
	/**
	 * The id always, the UUID only when set.
	 *
	 * @return void
	 */
	public function testRawCacheKeysAreIdAndUuid(): void {
		$method = new ReflectionMethod(CacheHandler::class, 'rawCacheKeysOf');

		$object = new ObjectEntity();
		$object->setId(42);
		$this->assertSame(['42'], $method->invoke(null, $object));

		$object->setUuid('6f1d4d2a-0000-4000-8000-000000000001');
		$this->assertSame(['42', '6f1d4d2a-0000-4000-8000-000000000001'], $method->invoke(null, $object));
	}
}
