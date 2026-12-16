<?php

/**
 * EmailLinkMapper answers the email link parent port.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\EmailLink;
use OCA\OpenRegister\Db\EmailLinkMapper;
use OCA\OpenRegister\Kernel\Contracts\Integrations\EmailLinkParentInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The parent of an email link is the link's object uuid and register id, as stored.
 */
#[CoversClass(EmailLinkMapper::class)]
#[UsesClass(EmailLink::class)]
class EmailLinkParentTest extends TestCase {

	public function testTheParentIsTheLinksObjectAndRegister(): void {
		$link = new EmailLink();
		$link->setObjectUuid('parent-uuid');
		$link->setRegisterId(5);
		$mapper = $this->getMockBuilder(EmailLinkMapper::class)->disableOriginalConstructor()->onlyMethods(['find'])->getMock();
		$mapper->expects($this->once())->method('find')->with(7)->willReturn($link);

		$this->assertInstanceOf(EmailLinkParentInterface::class, $mapper);
		$this->assertSame(['objectUuid' => 'parent-uuid', 'registerId' => 5], $mapper->parentOf(7));
	}

	public function testALinkWithoutParentGivesNulls(): void {
		$mapper = $this->getMockBuilder(EmailLinkMapper::class)->disableOriginalConstructor()->onlyMethods(['find'])->getMock();
		$mapper->method('find')->willReturn(new EmailLink());

		$this->assertSame(['objectUuid' => null, 'registerId' => null], $mapper->parentOf(7));
	}

	public function testAnUnknownIdThrows(): void {
		$mapper = $this->getMockBuilder(EmailLinkMapper::class)->disableOriginalConstructor()->onlyMethods(['find'])->getMock();
		$mapper->method('find')->willThrowException(new DoesNotExistException('x'));

		$this->expectException(DoesNotExistException::class);
		$mapper->parentOf(7);
	}
}
