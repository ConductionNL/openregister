<?php

/**
 * The connector on this instance gets the SIP package in process, not over HTTP (#1262).
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Edepot
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Edepot;

use GuzzleHttp\Client;
use OCA\OpenRegister\Service\Edepot\EdepotSipHandoverEvent;
use OCA\OpenRegister\Service\Edepot\Transport\OpenConnectorTransport;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * In-process handover through EdepotSipHandoverEvent.
 */
class OpenConnectorTransportInProcessTest extends TestCase {
	private string $sip;

	private Client $httpClient;

	protected function setUp(): void {
		$this->sip = (string)tempnam(sys_get_temp_dir(), 'sip');
		file_put_contents($this->sip, 'zip');
		$this->httpClient = $this->createMock(Client::class);
		$this->httpClient->expects($this->never())->method('post');
		$this->httpClient->expects($this->never())->method('get');
	}

	protected function tearDown(): void {
		@unlink($this->sip);
	}

	public function testAcceptedHandoverIsTheTransferAndMakesNoHttpCall(): void {
		$seen = null;
		$transport = $this->transport(function (EdepotSipHandoverEvent $event) use (&$seen): void {
			$seen = $event;
			$event->accept('call-log-9');
		});

		$result = $transport->send($this->sip, ['sourceId' => 's-1']);

		$this->assertTrue($result->isSuccess());
		$this->assertSame('call-log-9', $result->getTransferReference());
		$this->assertSame('s-1', $seen->getSourceId());
		$this->assertSame('sip_package', $seen->getPayload()['type']);
		$this->assertSame($this->sip, $seen->getPayload()['filePath']);
		$this->assertFalse($seen->isProbe());
	}

	public function testRefusedHandoverFailsWithTheConnectorsReason(): void {
		$transport = $this->transport(static function (EdepotSipHandoverEvent $event): void {
			$event->refuse('source s-1 is disabled');
		});

		$result = $transport->send($this->sip, ['sourceId' => 's-1']);

		$this->assertFalse($result->isSuccess());
		$this->assertStringContainsString('source s-1 is disabled', (string)$result->getErrorMessage());
	}

	public function testNoConnectorOnThisInstanceFailsAndNamesTheWayOut(): void {
		$transport = $this->transport(static function (EdepotSipHandoverEvent $event): void {
		});

		$result = $transport->send($this->sip, ['sourceId' => 's-1']);

		$this->assertFalse($result->isSuccess());
		$this->assertStringContainsString('baseUrl', (string)$result->getErrorMessage());
	}

	public function testFirstAnswerWins(): void {
		$transport = $this->transport(static function (EdepotSipHandoverEvent $event): void {
			$event->accept('first');
			$event->refuse('second');
			$event->accept('third');
		});

		$this->assertSame('first', $transport->send($this->sip, ['sourceId' => 's-1'])->getTransferReference());
	}

	public function testConnectionTestProbesInProcess(): void {
		$probes = [];
		$transport = $this->transport(static function (EdepotSipHandoverEvent $event) use (&$probes): void {
			$probes[] = $event->isProbe();
			if ($event->getSourceId() === 's-1') {
				$event->accept('');
			}
		});

		$this->assertTrue($transport->testConnection(['sourceId' => 's-1']));
		$this->assertFalse($transport->testConnection(['sourceId' => 'unknown']));
		$this->assertSame([true, true], $probes);
	}

	/**
	 * A transport whose dispatcher runs one listener.
	 *
	 * @param callable(EdepotSipHandoverEvent): void $listener The connector's listener.
	 *
	 * @return OpenConnectorTransport The transport.
	 */
	private function transport(callable $listener): OpenConnectorTransport {
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(static function ($event) use ($listener): void {
			if ($event instanceof EdepotSipHandoverEvent) {
				$listener($event);
			}
		});

		return new OpenConnectorTransport($this->httpClient, $this->createMock(LoggerInterface::class), $dispatcher);
	}
}
