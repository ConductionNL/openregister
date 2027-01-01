<?php

/**
 * AnonymiqRegionDetector: the external endpoint's failure paths.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
use OCA\OpenRegister\Kernel\Contracts\Core\FileSettingsReaderInterface;
use OCA\OpenRegister\Service\File\AnonymiqRegionDetector;
use OCA\OpenRegister\Service\File\ExAppJsonRequester;
use OCP\App\IAppManager;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\File\AnonymiqRegionDetector::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class AnonymiqRegionDetectorTailW12Test extends TestCase {

	private IAppManager&MockObject $apps;

	private ExAppJsonRequester&MockObject $requester;

	protected function setUp(): void {
		$this->apps = $this->createMock(IAppManager::class);
		$this->requester = $this->createMock(ExAppJsonRequester::class);
	}//end setUp()

	private function externalDetector(IClient $client): AnonymiqRegionDetector {
		$fileSettings = $this->createMock(FileSettingsReaderInterface::class);
		$fileSettings->method('getFileSettingsOnly')->willReturn(['openAnonymiserSource' => 'external', 'openAnonymiserApiEndpoint' => 'http://anonymiq:8080']);
		$http = $this->createMock(IClientService::class);
		$http->method('newClient')->willReturn($client);
		return new AnonymiqRegionDetector($this->apps, $this->requester, $fileSettings, $http);
	}//end externalDetector()

	public function testUnreadableSettingsFallBackToTheExApp(): void {
		$fileSettings = $this->createMock(FileSettingsReaderInterface::class);
		$fileSettings->expects($this->atLeastOnce())->method('getFileSettingsOnly')->willThrowException(new \RuntimeException('config down'));
		$http = $this->createMock(IClientService::class);
		$http->expects($this->never())->method('newClient');

		$this->apps->method('isEnabledForUser')->willReturn(false);
		$detector = new AnonymiqRegionDetector($this->apps, $this->requester, $fileSettings, $http);
		$this->assertFalse($detector->isInstalled());

		$this->requester->expects($this->once())->method('request')->willReturn(['regions' => [], 'detector' => ['name' => 'a', 'version' => '1']]);
		$this->assertSame([], $detector->detect('PNG', null)['regions']);
	}//end testUnreadableSettingsFallBackToTheExApp()

	public function testAnUnreachableEndpointIsAFailedRunThatKeepsTheCause(): void {
		$cause = new \RuntimeException('connection refused');
		$client = $this->createMock(IClient::class);
		$client->method('post')->willThrowException($cause);

		try {
			$this->externalDetector($client)->detect('PNG', 1);
			$this->fail('Expected a RuntimeException.');
		} catch (RuntimeException $e) {
			$this->assertSame('anonymiq could not be reached: connection refused', $e->getMessage());
			$this->assertSame($cause, $e->getPrevious());
		}
	}//end testAnUnreachableEndpointIsAFailedRunThatKeepsTheCause()

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function notAnObject(): array {
		return [
			'not json' => ['<html>oops</html>'],
			'a list' => ['[1, 2]'],
			'a scalar' => ['42'],
		];
	}//end notAnObject()

	#[DataProvider('notAnObject')]
	public function testAnAnswerThatIsNoJsonObjectIsAFailedRun(string $body): void {
		$response = $this->createMock(IResponse::class);
		$response->method('getStatusCode')->willReturn(200);
		$response->method('getBody')->willReturn($body);
		$client = $this->createMock(IClient::class);
		$client->method('post')->willReturn($response);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('anonymiq answered no JSON object.');

		$this->externalDetector($client)->detect('PNG', 1);
	}//end testAnAnswerThatIsNoJsonObjectIsAFailedRun()
}//end class
