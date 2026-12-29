<?php

/**
 * Unit tests for the DsarStores value object.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\VerwerkingsactiviteitMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectWriterInterface;
use OCA\OpenRegister\Service\DsarObjectAccess;
use OCA\OpenRegister\Service\DsarStores;
use OCP\IAppConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The stores a data subject access request reads and writes. Every constructor argument is carried unchanged.
 */
#[CoversClass(DsarStores::class)]
#[CoversClass(DsarObjectAccess::class)]
final class DsarStoresValueTest extends TestCase {

	/**
	 * Each argument comes back on its own public property, by identity.
	 *
	 * @return void
	 */
	public function testCarriesEveryArgumentUnchanged(): void {
		$db = $this->createMock(IDBConnection::class);
		$objects = $this->createMock(ObjectReaderInterface::class);
		$writer = $this->createMock(ObjectWriterInterface::class);
		$vrwMapper = $this->createMock(VerwerkingsactiviteitMapperInterface::class);
		$appConfig = $this->createMock(IAppConfig::class);

		$value = new DsarStores(db: $db, access: new DsarObjectAccess(objects: $objects, writer: $writer), vrwMapper: $vrwMapper, appConfig: $appConfig);

		$this->assertSame($db, $value->db);
		$this->assertSame($objects, $value->objects);
		$this->assertSame($writer, $value->writer);
		$this->assertSame($vrwMapper, $value->vrwMapper);
		$this->assertSame($appConfig, $value->appConfig);

	}//end testCarriesEveryArgumentUnchanged()
}//end class
