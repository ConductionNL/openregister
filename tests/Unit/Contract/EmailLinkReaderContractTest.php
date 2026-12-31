<?php

/**
 * The published read contract for the emails linked to an object.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Contract
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/generic-integrations/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Contract;

use DateTime;
use OCA\OpenRegister\Contract\EmailLinkReaderInterface;
use OCA\OpenRegister\Db\EmailLink;
use OCA\OpenRegister\Db\EmailLinkMapper;
use OCA\OpenRegister\Service\EmailLinkService;
use OCA\OpenRegister\Service\Integration\IntegrationRegistrar;
use OCA\OpenRegister\Service\LinkServiceRuntime;
use OCA\OpenRegister\Tests\Unit\AppHost\RecordingRegistrationContext;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCP\App\IAppManager;
use OCP\IDBConnection;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * A consuming app reads an object's linked emails through the interface.
 */
class EmailLinkReaderContractTest extends TestCase {

	/**
	 * The link service is the published reader.
	 *
	 * @return void
	 */
	public function testTheLinkServiceIsTheReader(): void {
		$this->assertTrue(is_a(EmailLinkService::class, EmailLinkReaderInterface::class, true));
	}//end testTheLinkServiceIsTheReader()

	/**
	 * The container answers the interface with the link service, so an app
	 * can inject the interface.
	 *
	 * @return void
	 */
	public function testTheContainerBindsTheInterface(): void {
		$context = new RecordingRegistrationContext();
		IntegrationRegistrar::register(context: $context);

		$service   = $this->createMock(EmailLinkService::class);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(EmailLinkService::class)->willReturn($service);

		$this->assertArrayHasKey(EmailLinkReaderInterface::class, $context->factories);
		$this->assertSame($service, $context->factories[EmailLinkReaderInterface::class]($container));
	}//end testTheContainerBindsTheInterface()

	/**
	 * Read through the interface, the linked emails come in the documented shape.
	 *
	 * @return void
	 */
	public function testReadingThroughTheInterface(): void {
		$link = new EmailLink();
		$link->setId(4);
		$link->setObjectUuid('client-1');
		$link->setSubject('Subsidieformulier en de lijst met documenten');
		$link->setSender('fatma@zuiddrecht.nl');
		$link->setMailDate(new DateTime('2026-10-06T16:05:00+00:00'));

		$mapper = $this->getMockBuilder(EmailLinkMapper::class)
			->disableOriginalConstructor()
			->onlyMethods(['findByObject', 'countByObjectUuid'])
			->getMock();
		$mapper->method('findByObject')->with('client-1', new ListQuery(limit: 51, offset: 0))->willReturn([$link]);
		$mapper->method('countByObjectUuid')->willReturn(1);

		$reader = new EmailLinkService(
			$mapper,
			$this->createMock(IDBConnection::class),
			new LinkServiceRuntime(
				$this->createMock(IAppManager::class),
				$this->createMock(IUserSession::class),
				$this->createMock(LoggerInterface::class)
			)
		);

		$result = $this->readThrough(reader: $reader);

		$this->assertSame(1, $result['total']);
		$this->assertNull($result['nextCursor']);
		$this->assertSame('Subsidieformulier en de lijst met documenten', $result['items'][0]['subject']);
		$this->assertSame('fatma@zuiddrecht.nl', $result['items'][0]['sender']);
		$this->assertSame('2026-10-06T16:05:00+00:00', $result['items'][0]['mailDate']);
	}//end testReadingThroughTheInterface()

	/**
	 * Call the reader as a consumer does: typed on the interface only.
	 *
	 * @param EmailLinkReaderInterface $reader The reader.
	 *
	 * @return array The linked emails.
	 */
	private function readThrough(EmailLinkReaderInterface $reader): array {
		return $reader->getLinkedEmails(objectUuid: 'client-1');
	}//end readThrough()
}//end class
