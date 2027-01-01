<?php

/**
 * An object without a schema is served with no properties at all.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Federation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Federation;

use OCA\OpenRegister\Db\FederatedShare;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Federation\CreatorPropertyFilter;
use OCA\OpenRegister\Service\Federation\ShareCreatorCheck;
use OCA\OpenRegister\Kernel\Contracts\Core\PropertyRbacHandlerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * CreatorPropertyFilter::readable() for an object whose schema is unknown.
 */
#[CoversClass(CreatorPropertyFilter::class)]
#[UsesClass(ObjectEntity::class)]
#[UsesClass(FederatedShare::class)]
class CreatorPropertyFilterTailTest extends TestCase {

	/**
	 * Without a schema no property can be judged readable, so only the id and metadata are served.
	 *
	 * @return void
	 */
	public function testAnObjectWithoutASchemaKeepsOnlyItsIdAndMetadata(): void {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->expects($this->never())->method('find');
		$creator = $this->createMock(ShareCreatorCheck::class);
		$creator->expects($this->never())->method('asCreator');

		$filter = new CreatorPropertyFilter(
			$creator,
			$schemas,
			$this->createMock(PropertyRbacHandlerInterface::class),
			$this->createMock(LoggerInterface::class)
		);

		$object = new ObjectEntity();
		$object->setUuid('obj-1');

		$served = $filter->readable(
			share: new FederatedShare(),
			object: $object,
			rendered: ['@self' => ['id' => 'obj-1'], 'id' => 'obj-1', 'title' => 'Open', 'bsn' => '123456782']
		);

		$this->assertSame(['@self' => ['id' => 'obj-1'], 'id' => 'obj-1'], $served);
	}//end testAnObjectWithoutASchemaKeepsOnlyItsIdAndMetadata()

	/**
	 * When the schema cannot be read, the warning names the share and the reason, and no property is served.
	 *
	 * @return void
	 */
	public function testAnUnreadableSchemaIsLoggedWithTheShareAndServedBare(): void {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willThrowException(new \RuntimeException('schema gone'));
		$creator = $this->createMock(ShareCreatorCheck::class);
		$creator->expects($this->never())->method('asCreator');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'[Federation] shared object served without properties: schema gone',
			['shareId' => 42]
		);

		$filter = new CreatorPropertyFilter($creator, $schemas, $this->createMock(PropertyRbacHandlerInterface::class), $logger);

		$share = new FederatedShare();
		$share->setId(42);
		$object = new ObjectEntity();
		$object->setSchema('9');

		$served = $filter->readable(share: $share, object: $object, rendered: ['id' => 'obj-2', 'title' => 'Open']);

		$this->assertSame(['id' => 'obj-2'], $served);
	}//end testAnUnreadableSchemaIsLoggedWithTheShareAndServedBare()
}//end class
