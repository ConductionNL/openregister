<?php

/**
 * ObjectFileProperties on a write without a schema: each value decides for
 * itself whether it is a file, and plain values are left alone.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject;

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Object\SaveObject\FilePropertyHandler;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectFileProperties;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectFileWrite;
use OCA\OpenRegister\Db\MagicMapper\StatisticsScope;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(ObjectFileProperties::class)]
#[UsesClass(ListQuery::class)]
#[UsesClass(StatisticsScope::class)]
#[UsesClass(ObjectFileWrite::class)]
#[UsesClass(ObjectEntity::class)]
final class ObjectFilePropertiesSchemalessTest extends TestCase {

	public function testWithoutASchemaEachValueDecidesAndPlainValuesAreLeftAlone(): void {
		$files = $this->createMock(FilePropertyHandler::class);
		$files->expects($this->never())->method('isFileInSchema');
		$asked = [];
		$files->method('isFileValue')->willReturnCallback(
			static function (mixed $value) use (&$asked): bool {
				$asked[] = $value;
				return false;
			}
		);
		$handled = [];
		$files->method('handleFileProperty')->willReturnCallback(
			static function (ObjectFileWrite $write, string $propertyName) use (&$handled): void {
				$handled[] = $propertyName;
			}
		);

		$write = new ObjectFileWrite();
		$write->entity = new ObjectEntity();
		$write->data = ['naam' => 'Jan', 'leeftijd' => 42];

		$objects = $this->createMock(MagicMapperInterface::class);
		$objects->expects($this->never())->method('update');

		$entity = (new ObjectFileProperties($files, $objects, new NullLogger()))->storeForCreate($write);

		$this->assertSame(['Jan', 42], $asked);
		$this->assertSame([], $handled);
		$this->assertSame($write->entity, $entity);
	}//end testWithoutASchemaEachValueDecidesAndPlainValuesAreLeftAlone()
}//end class
