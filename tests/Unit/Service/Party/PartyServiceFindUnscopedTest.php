<?php

/**
 * Direct tests of PartyService::findUnscoped(): the read for trusted writes with no user.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Party
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/example-set-install-agrees-with-the-store/specs/example-sets/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Party;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\Party\PartyService;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Party\PartyService
 * @uses \OCA\OpenRegister\Db\ObjectEntity
 * @uses \OCA\OpenRegister\Contract\ObjectFindOptions
 * @uses \OCA\OpenRegister\Contract\BulkBatchDefaults
 * @uses \OCA\OpenRegister\Contract\BulkSaveOptions
 * @uses \OCA\OpenRegister\Contract\ObjectFindTarget
 * @uses \OCA\OpenRegister\Contract\ObjectSaveOptions
 * @uses \OCA\OpenRegister\Contract\ObjectSelection
 * @uses \OCA\OpenRegister\Contract\SaveActor
 * @uses \OCA\OpenRegister\Contract\SavePolicy
 * @uses \OCA\OpenRegister\Contract\SearchOptions
 */
class PartyServiceFindUnscopedTest extends TestCase {

	/**
	 * The object is read by uuid without RBAC, multitenancy, rendering or an audit entry.
	 *
	 * @return void
	 */
	public function testReadsWithoutRbacMultitenancyRenderOrAudit(): void {
		$object  = new ObjectEntity();
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->once())->method('find')
			->willReturnCallback(
				static function (int|string $id, ?ObjectFindOptions $options, bool $_rbac, bool $_multitenancy) use ($object): ObjectEntity {
					self::assertSame('party-1', $id);
					self::assertFalse($options?->render);
					self::assertFalse($options?->audit);
					self::assertFalse($_rbac);
					self::assertFalse($_multitenancy);
					return $object;
				}
			);

		$service = new PartyService($objects, $this->createMock(SchemaCatalogInterface::class));

		$this->assertSame($object, $service->findUnscoped(uuid: 'party-1'));
	}

	/**
	 * A blank uuid reads nothing.
	 *
	 * @return void
	 */
	public function testABlankUuidReadsNothing(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->never())->method('find');

		$service = new PartyService($objects, $this->createMock(SchemaCatalogInterface::class));

		$this->assertNull($service->findUnscoped(uuid: ''));
		$this->assertNull($service->findUnscoped(uuid: "  \t"));
	}

	/**
	 * A missing object, or any failure to read it, answers null.
	 *
	 * @return void
	 */
	public function testAFailedReadAnswersNull(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willReturnOnConsecutiveCalls(
			null,
			$this->throwException(new DoesNotExistException('gone')),
			$this->throwException(new \TypeError('broken'))
		);

		$service = new PartyService($objects, $this->createMock(SchemaCatalogInterface::class));

		$this->assertNull($service->findUnscoped(uuid: 'party-1'));
		$this->assertNull($service->findUnscoped(uuid: 'party-2'));
		$this->assertNull($service->findUnscoped(uuid: 'party-3'));
	}
}
