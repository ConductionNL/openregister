<?php

/**
 * Direct tests for controller support classes whose public methods no test called (batch 2).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use DateTime;
use OCA\OpenRegister\Controller\Support\ConfigurationImport;
use OCA\OpenRegister\Controller\Support\ConversationFailure;
use OCA\OpenRegister\Controller\Support\EncodedJsonResponse;
use OCA\OpenRegister\Controller\Support\LinkedDataServices;
use OCA\OpenRegister\Controller\Support\ObjectReadList;
use OCA\OpenRegister\Controller\Support\ObjectsRouteScope;
use OCA\OpenRegister\Controller\Support\ObjectsTableRead;
use OCA\OpenRegister\Controller\Support\ProcessingLogPolicy;
use OCA\OpenRegister\Controller\Support\RelationUrlStamper;
use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Kernel\Contracts\Core\DeepLinkRegistryServiceInterface;
use OCP\IAppConfig;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Batch read refusals, table paging, conversation failures, the processing log policy, import counts,
 * encoded JSON responses and relation URL stamping.
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\ObjectReadList::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\ObjectsTableRead::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\ConversationFailure::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\ProcessingLogPolicy::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\ConfigurationImport::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\EncodedJsonResponse::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\RelationUrlStamper::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\LinkedDataServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectsRouteScope::class)]
#[UsesClass(\OCA\OpenRegister\Db\Configuration::class)]
class ControllerSupportReadsDirectTest extends TestCase {
	public function testAWellFormedBatchIsNotRefused(): void {
		$reads = [
			['register' => 'zaken', 'schema' => 'zaak', 'query' => '_limit=5'],
			['register' => 3, 'schema' => 7],
		];
		$this->assertNull((new ObjectReadList())->refusal($reads));
	}

	public function testABatchThatIsNotAListIsRefused(): void {
		$list = new ObjectReadList();
		foreach (['reads', ['a' => ['register' => 'r', 'schema' => 's']]] as $reads) {
			$refusal = $list->refusal($reads);
			$this->assertSame(400, $refusal->getStatus());
			$this->assertStringContainsString('must be a list', $refusal->getData()['error']);
		}
	}

	public function testABatchOverTheMaximumIsRefused(): void {
		$reads = array_fill(0, ObjectReadList::MAX_READS + 1, ['register' => 'r', 'schema' => 's']);
		$refusal = (new ObjectReadList())->refusal($reads);
		$this->assertSame(400, $refusal->getStatus());
		$this->assertSame('A batch carries at most 50 reads', $refusal->getData()['error']);

		$this->assertNull((new ObjectReadList())->refusal(array_slice($reads, 1)));
	}

	public function testAMalformedReadIsRefusedWithItsIndex(): void {
		$malformed = [
			'not an array',
			['schema' => 's'],
			['register' => '', 'schema' => 's'],
			['register' => 'r', 'schema' => 1.5],
			['register' => 'r', 'schema' => 's', 'query' => ['a' => 1]],
		];
		foreach ($malformed as $read) {
			$refusal = (new ObjectReadList())->refusal([['register' => 'r', 'schema' => 's'], $read]);
			$this->assertSame(400, $refusal->getStatus());
			$this->assertStringStartsWith('Malformed read at index 1:', $refusal->getData()['error']);
		}
	}

	public function testTheReadKeyIsTheRegisterSchemaAndQueryAsStrings(): void {
		$list = new ObjectReadList();
		$this->assertSame('["3","zaak","a=1"]', $list->key(['register' => 3, 'schema' => 'zaak', 'query' => 'a=1']));
		$this->assertSame('["3","zaak",""]', $list->key(['register' => '3', 'schema' => 'zaak']));
	}

	public function testTablePagingCountsPagesFromLimitAndOffset(): void {
		$read = new ObjectsTableRead(new ObjectsRouteScope([]), [], ['_limit' => 10, '_offset' => 25]);
		$this->assertSame(['total' => 41, 'pages' => 5, 'page' => 3, 'limit' => 10], $read->paging(41));

		$defaults = new ObjectsTableRead(new ObjectsRouteScope([]), []);
		$this->assertSame(['total' => 0, 'pages' => 0, 'page' => 1, 'limit' => 20], $defaults->paging(0));
	}

	public function testTablePagingWithoutALimitIsOnePage(): void {
		$read = new ObjectsTableRead(new ObjectsRouteScope([]), [], ['_limit' => 0, '_offset' => 40]);
		$this->assertSame(['total' => 99, 'pages' => 1, 'page' => 1, 'limit' => 0], $read->paging(99));
	}

	public function testATableReadWithAnotherQueryKeepsItsScopeAndResolution(): void {
		$scope = new ObjectsRouteScope(['register' => 'r', 'schema' => 's']);
		$read  = new ObjectsTableRead($scope, ['schema' => 7], ['_limit' => 5]);
		$copy  = $read->withQuery(['_limit' => 50]);

		$this->assertNotSame($read, $copy);
		$this->assertSame($scope, $copy->scope);
		$this->assertSame(['schema' => 7], $copy->resolved);
		$this->assertSame(['_limit' => 50], $copy->query);
		$this->assertSame(['_limit' => 5], $read->query);
	}

	public function testAConversationFailureLogsItsErrorUntilToldOtherwise(): void {
		$failure = new ConversationFailure('uuid-1', 'Not found');
		$this->assertSame('Not found', $failure->logMessage());

		$logged = $failure->loggedAs('Conversation uuid-1 is gone');
		$this->assertSame('Conversation uuid-1 is gone', $logged->logMessage());
		$this->assertSame('Not found', $logged->error);
		$this->assertSame('uuid-1', $logged->uuid);
		$this->assertSame('Not found', $failure->logMessage());
	}

	public function testTheProcessingLogGroupFallsBackOnABlankValue(): void {
		$this->assertSame('dpo', (new ProcessingLogPolicy($this->appConfig('dpo')))->fgGroup());
		$this->assertSame('privacy-officer', (new ProcessingLogPolicy($this->appConfig('')))->fgGroup());
	}

	public function testTheProcessingLogGroupIsReadWithItsDefault(): void {
		$config = $this->createMock(IAppConfig::class);
		$config->expects($this->once())->method('getValueString')
			->with('openregister', 'processing_log_fg_group', 'privacy-officer')
			->willReturn('privacy-officer');
		$this->assertSame('privacy-officer', (new ProcessingLogPolicy($config))->fgGroup());
	}

	public function testAnExtractRangeOverTheMaximumIsRefused(): void {
		$policy = new ProcessingLogPolicy($this->appConfig('dpo', 30));
		$from   = new DateTime('2026-01-01T00:00:00Z');

		$this->assertNull($policy->rangeRefusal($from, new DateTime('2026-01-31T00:00:00Z')));
		$this->assertNull($policy->rangeRefusal(null, new DateTime('2027-01-01T00:00:00Z')));
		$this->assertNull($policy->rangeRefusal($from, null));

		$refusal = $policy->rangeRefusal($from, new DateTime('2026-02-01T00:00:00Z'));
		$this->assertSame(422, $refusal->getStatus());
		$this->assertSame(30, $refusal->getData()['maxDays']);
	}

	public function testAnImportCountsWhatItBrought(): void {
		$import = new ConfigurationImport(
			new Configuration(),
			['registers' => ['a'], 'schemas' => ['a', 'b'], 'objects' => ['a', 'b', 'c']]
		);
		$this->assertSame(['registersCount' => 1, 'schemasCount' => 2, 'objectsCount' => 3], $import->counts());
	}

	public function testAnEncodedResponseEncodesOnceAndAgainAfterNewData(): void {
		$response = new EncodedJsonResponse(['tag' => '<b>']);
		$this->assertSame(json_encode(['tag' => '<b>'], JSON_HEX_TAG), $response->encoded());
		$this->assertStringNotContainsString('<', $response->encoded());
		$this->assertSame($response->encoded(), $response->render());

		$this->assertSame($response, $response->setData(['n' => 1]));
		$this->assertSame('{"n":1}', $response->render());
	}

	public function testRowsWithAnIdentityGetTheirDeepLinkOrRouteUrl(): void {
		$registry = $this->createMock(DeepLinkRegistryServiceInterface::class);
		$registry->method('resolveUrl')->willReturnCallback(
			static function (int $registerId, int $schemaId, array $objectData): ?string {
				if ($schemaId !== 2) {
					return null;
				}
				return 'https://app/'.$objectData['uuid'].'?r='.$registerId;
			}
		);
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('linkToRoute')->willReturnCallback(
			static fn (string $route, array $params): string => $route.'/'.$params['register'].'/'.$params['schema'].'/'.$params['id']
		);
		$stamper = new RelationUrlStamper(new LinkedDataServices(null, null, $registry, $urls), $this->createMock(LoggerInterface::class));

		$result = $stamper->stamped(
			[
				'results' => [
					['@self' => ['id' => 'u1', 'register' => '1', 'schema' => '2']],
					['id' => 'u2', '@self' => ['register' => 1, 'schema' => 3]],
					['@self' => ['id' => 'u3', 'register' => 'zaken', 'schema' => 2]],
					'scalar',
				],
				'total'   => 4,
			]
		);

		$this->assertSame('https://app/u1?r=1', $result['results'][0]['url']);
		$this->assertSame('openregister.objects.show/1/3/u2', $result['results'][1]['url']);
		$this->assertArrayNotHasKey('url', $result['results'][2]);
		$this->assertSame('scalar', $result['results'][3]);
		$this->assertSame(4, $result['total']);
	}

	public function testWithoutARegistryOrResultsNothingIsStamped(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$result = ['results' => [['@self' => ['id' => 'u1', 'register' => 1, 'schema' => 2]]]];
		$this->assertSame($result, (new RelationUrlStamper(new LinkedDataServices(), $logger))->stamped($result));

		$registry = $this->createMock(DeepLinkRegistryServiceInterface::class);
		$this->assertSame(['total' => 0], (new RelationUrlStamper(new LinkedDataServices(null, null, $registry), $logger))->stamped(['total' => 0]));
	}

	public function testAFailingResolutionIsLoggedAndTheRowKept(): void {
		$registry = $this->createMock(DeepLinkRegistryServiceInterface::class);
		$registry->method('resolveUrl')->willThrowException(new RuntimeException('boom'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('debug')->with('Relation URL resolution failed: boom');

		$row    = ['@self' => ['id' => 'u1', 'register' => 1, 'schema' => 2]];
		$result = (new RelationUrlStamper(new LinkedDataServices(null, null, $registry), $logger))->stamped(['results' => [$row]]);
		$this->assertSame([$row], $result['results']);
	}

	private function appConfig(string $group, int $maxDays = 366): IAppConfig {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn($group);
		$config->method('getValueInt')->willReturn($maxDays);
		return $config;
	}
}
