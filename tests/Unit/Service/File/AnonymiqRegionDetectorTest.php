<?php

/**
 * AnonymiqRegionDetector: anonymiq's image regions through the seam.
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
use OCA\OpenRegister\Service\File\AnonymiqRegionDetector;
use OCA\OpenRegister\Service\File\ExAppJsonRequester;
use OCA\OpenRegister\Kernel\Contracts\Core\FileSettingsReaderInterface;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\App\IAppManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\File\AnonymiqRegionDetector::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\ImageRegion::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\OcrWords::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class AnonymiqRegionDetectorTest extends TestCase {

	private IAppManager&MockObject $apps;

	private ExAppJsonRequester&MockObject $requester;

	protected function setUp(): void {
		$this->apps = $this->createMock(IAppManager::class);
		$this->requester = $this->createMock(ExAppJsonRequester::class);
	}//end setUp()

	private function detector(): AnonymiqRegionDetector {
		return new AnonymiqRegionDetector($this->apps, $this->requester);
	}//end detector()

	private static function recorded(): array {
		return json_decode((string)file_get_contents(__DIR__ . '/../../../fixtures/anonymiq/image-regions-response.json'), true);
	}//end recorded()

	public function testRegionsFromTheExAppBecomeEntityRelations(): void {
		$this->requester->expects($this->once())
			->method('request')
			->with('anonymiq', '/api/v1/image/regions', ['image' => base64_encode('PNGBYTES'), 'page' => 2])
			->willReturn(self::recorded());

		$answer = $this->detector()->detect('PNGBYTES', 2);

		$this->assertSame(['name' => 'anonymiq', 'version' => '0.4.1'], $answer['detector']);
		$this->assertSame(
			[['page' => 2, 'box' => ['x' => 0.62, 'y' => 0.81, 'w' => 0.25, 'h' => 0.07], 'entityType' => 'SIGNATURE', 'confidence' => 0.93, 'source' => 'anonymiq 0.4.1', 'relationId' => null]],
			$answer['regions']
		);
	}//end testRegionsFromTheExAppBecomeEntityRelations()

	/**
	 * @return array<string, array{0: array, 1: string}>
	 */
	public static function malformed(): array {
		$detector = ['name' => 'anonymiq', 'version' => '1'];
		return [
			'no detector' => [['regions' => []], 'anonymiq answered without detector.name and detector.version.'],
			'version not a string' => [['regions' => [], 'detector' => ['name' => 'anonymiq', 'version' => 1]], 'anonymiq answered without detector.name and detector.version.'],
			'no regions' => [['detector' => $detector], 'anonymiq answered without a regions list.'],
			'regions an object' => [['detector' => $detector, 'regions' => ['a' => []]], 'anonymiq answered without a regions list.'],
			'classes not a list' => [['detector' => $detector + ['classes' => 'SIGNATURE'], 'regions' => []], 'anonymiq answered detector.classes that is not a list of class names.'],
			'classes not names' => [['detector' => $detector + ['classes' => ['SIGNATURE', 3]], 'regions' => []], 'anonymiq answered detector.classes that is not a list of class names.'],
			'box outside' => [['detector' => $detector, 'regions' => [['box' => ['x' => 0.9, 'y' => 0, 'w' => 0.5, 'h' => 0.1], 'entityType' => 'FACE', 'confidence' => 0.5]]], 'anonymiq region 0 is malformed: region.box reaches outside the image.'],
		];
	}//end malformed()

	#[DataProvider('malformed')]
	public function testAMalformedResponseIsRecordedAsFailed(array $answer, string $message): void {
		$this->requester->method('request')->willReturn($answer);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage($message);

		$this->detector()->detect('x', null);
	}//end testAMalformedResponseIsRecordedAsFailed()

	public function testTheClassesAnonymiqOfferedArePassedOn(): void {
		$this->requester->method('request')->willReturn(
			['regions' => [], 'detector' => ['name' => 'anonymiq-image-regions', 'version' => '0.1.0', 'classes' => ['SIGNATURE']]]
		);

		$answer = $this->detector()->detect('x', 1);

		$this->assertSame(['name' => 'anonymiq-image-regions', 'version' => '0.1.0', 'classes' => ['SIGNATURE']], $answer['detector']);
	}//end testTheClassesAnonymiqOfferedArePassedOn()

	public function testItIsInstalledOnlyWithAppApiAndAnonymiqEnabled(): void {
		$enabled = ['app_api' => true, 'anonymiq' => false];
		$this->apps->method('isEnabledForUser')->willReturnCallback(static fn (string $app): bool => $enabled[$app]);

		$this->assertFalse($this->detector()->isInstalled());
		$this->assertSame('anonymiq', $this->detector()->name());
	}//end testItIsInstalledOnlyWithAppApiAndAnonymiqEnabled()

	public function testWithBothEnabledItIsInstalled(): void {
		$this->apps->expects($this->exactly(2))->method('isEnabledForUser')->willReturn(true);

		$this->assertTrue($this->detector()->isInstalled());
	}//end testWithBothEnabledItIsInstalled()
	/**
	 * A detector with file settings and an HTTP client double.
	 *
	 * @param array<string, mixed> $settings The file settings.
	 * @param IClient              $client   The client.
	 */
	private function externalDetector(array $settings, IClient $client): AnonymiqRegionDetector {
		$fileSettings = $this->createMock(FileSettingsReaderInterface::class);
		$fileSettings->method('getFileSettingsOnly')->willReturn($settings);
		$fileSettings->method('getOpenAnonymiserPassword')->willReturn('secret');
		$http = $this->createMock(IClientService::class);
		$http->method('newClient')->willReturn($client);
		return new AnonymiqRegionDetector($this->apps, $this->requester, $fileSettings, $http);
	}//end externalDetector()

	private function response(int $status, string $body): IResponse {
		$response = $this->createMock(IResponse::class);
		$response->method('getStatusCode')->willReturn($status);
		$response->method('getBody')->willReturn($body);
		return $response;
	}//end response()

	public function testAnExternalEndpointIsCalledWithBasicAuthWhenChosen(): void {
		$this->apps->method('isEnabledForUser')->willReturn(true);
		$this->requester->expects($this->never())->method('request');
		$client = $this->createMock(IClient::class);
		$client->expects($this->once())->method('post')->with(
			'https://anonymiq.example/api/v1/image/regions',
			$this->callback(function (array $options): bool {
				$this->assertSame('Basic '.base64_encode('or:secret'), $options['headers']['Authorization']);
				$this->assertSame(['image' => base64_encode('PNG'), 'page' => 2], json_decode($options['body'], true));
				return true;
			})
		)->willReturn($this->response(200, (string)json_encode(['regions' => [], 'detector' => ['name' => 'anonymiq-image-regions', 'version' => '0.1.0', 'classes' => ['SIGNATURE']]])));

		$detector = $this->externalDetector(
			['openAnonymiserSource' => 'external', 'openAnonymiserApiEndpoint' => 'https://anonymiq.example/', 'openAnonymiserUsername' => 'or'],
			$client
		);

		$this->assertTrue($detector->isInstalled());
		$this->assertSame(['SIGNATURE'], $detector->detect('PNG', 2)['detector']['classes']);
	}//end testAnExternalEndpointIsCalledWithBasicAuthWhenChosen()

	public function testWithoutTheExAppAConfiguredEndpointIsUsed(): void {
		$this->apps->method('isEnabledForUser')->willReturn(false);
		$client = $this->createMock(IClient::class);
		$client->expects($this->once())->method('post')->willReturn($this->response(200, '{"regions": [], "detector": {"name": "a", "version": "1"}}'));

		$detector = $this->externalDetector(['openAnonymiserSource' => 'internal', 'openAnonymiserApiEndpoint' => 'http://anonymiq:8080'], $client);

		$this->assertTrue($detector->isInstalled());
		$this->assertSame([], $detector->detect('PNG', null)['regions']);
	}//end testWithoutTheExAppAConfiguredEndpointIsUsed()

	public function testWithTheExAppEnabledAndInternalChosenTheExAppIsUsed(): void {
		$this->apps->method('isEnabledForUser')->willReturn(true);
		$client = $this->createMock(IClient::class);
		$client->expects($this->never())->method('post');
		$this->requester->expects($this->once())->method('request')->willReturn(['regions' => [], 'detector' => ['name' => 'a', 'version' => '1']]);

		$detector = $this->externalDetector(['openAnonymiserSource' => 'internal', 'openAnonymiserApiEndpoint' => 'http://anonymiq:8080'], $client);
		$detector->detect('PNG', 1);
	}//end testWithTheExAppEnabledAndInternalChosenTheExAppIsUsed()

	public function testNoExAppAndNoEndpointIsNotInstalled(): void {
		$this->apps->method('isEnabledForUser')->willReturn(false);

		$detector = $this->externalDetector(['openAnonymiserSource' => 'external', 'openAnonymiserApiEndpoint' => ''], $this->createMock(IClient::class));

		$this->assertFalse($detector->isInstalled());
	}//end testNoExAppAndNoEndpointIsNotInstalled()

	public function testAnExternalErrorIsAFailedRun(): void {
		$this->apps->method('isEnabledForUser')->willReturn(false);
		$client = $this->createMock(IClient::class);
		$client->method('post')->willReturn($this->response(503, '{"detail": "No image-region class is available."}'));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('anonymiq answered HTTP 503.');

		$this->externalDetector(['openAnonymiserApiEndpoint' => 'http://anonymiq:8080'], $client)->detect('PNG', 1);
	}//end testAnExternalErrorIsAFailedRun()
}//end class
