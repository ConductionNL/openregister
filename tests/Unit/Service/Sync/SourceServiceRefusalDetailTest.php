<?php

/**
 * SourceService: which field and message a refused source write names.
 *
 * Pins the branches of the validation helpers that SourceServiceTest only reaches
 * through their outcome: the deepest schema error wins, an empty schema or
 * cap is not checked, and a blank title is refused like a missing one.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Sync
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sync;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\SourceMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\DecisionTableValidatorInterface;
use OCA\OpenRegister\Kernel\Contracts\OasRequestValidatorInterface;
use OCA\OpenRegister\Service\Sync\SourceFetcherInterface;
use OCA\OpenRegister\Service\Sync\SourceFetcherLookupInterface;
use OCA\OpenRegister\Service\Sync\SourceHarvestFlow;
use OCA\OpenRegister\Service\Sync\SourceRefused;
use OCA\OpenRegister\Service\Sync\SourceService;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Sync\SourceService::class)]
#[CoversClass(\OCA\OpenRegister\Service\Sync\SourceRefused::class)]
#[CoversClass(\OCA\OpenRegister\Service\Sync\SourceValidators::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sync\HarvestTombstonePass::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sync\HarvestPipelineService::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Sync\SourceWriteChecks::class)]
class SourceServiceRefusalDetailTest extends TestCase {

	/** @var SourceFetcherLookupInterface&MockObject */
	private SourceFetcherLookupInterface $fetchers;

	/** @var OasRequestValidatorInterface&MockObject */
	private OasRequestValidatorInterface $schemas;

	private SourceService $service;

	protected function setUp(): void {
		$this->fetchers = $this->createMock(SourceFetcherLookupInterface::class);
		$this->schemas  = $this->createMock(OasRequestValidatorInterface::class);

		$this->service = new SourceService(
			sources: $this->createMock(SourceMapperInterface::class),
			session: $this->createMock(IUserSession::class),
			flows: $this->getMockBuilder(SourceHarvestFlow::class)->disableOriginalConstructor()->getMock(),
			validators: new \OCA\OpenRegister\Service\Sync\SourceValidators(fetchers: $this->fetchers, users: $this->createMock(IUserManager::class), tables: $this->createMock(DecisionTableValidatorInterface::class), schemas: $this->schemas)
		);
	}

	private function fetcherWithSchema(array $schema): void {
		$fetcher = $this->createMock(SourceFetcherInterface::class);
		$fetcher->method('getConfigSchema')->willReturn($schema);
		$this->fetchers->method('get')->willReturn($fetcher);
	}

	private function refusal(array $fields): SourceRefused {
		try {
			$this->service->validate($fields);
		} catch (SourceRefused $refused) {
			return $refused;
		}

		$this->fail('Expected a refusal');
	}

	public function testTheDeepestSchemaErrorNamesTheFieldAndCarriesItsMessage(): void {
		$this->fetcherWithSchema(['type' => 'object']);
		$this->schemas->method('validate')->willReturn([
			['path' => '/auth', 'message' => 'a child failed'],
			['path' => '/auth/token/value', 'message' => 'must be a string'],
			['path' => '/auth/user', 'message' => 'too short'],
			['path' => '/auth/token/other', 'message' => 'same depth, later'],
		]);

		$refused = $this->refusal(['type' => 'app.proto', 'config' => ['auth' => []]]);

		$this->assertSame('config.auth.token.value', $refused->field);
		$this->assertSame('must be a string', $refused->getMessage());
	}

	public function testAnErrorWithoutPathOrMessageNamesTheConfigItself(): void {
		$this->fetcherWithSchema(['type' => 'object']);
		$this->schemas->method('validate')->willReturn([[]]);

		$refused = $this->refusal(['type' => 'app.proto', 'config' => []]);

		$this->assertSame('config', $refused->field);
		$this->assertSame('config does not match the type\'s schema', $refused->getMessage());
	}

	public function testAnEmptyFetcherSchemaIsNotChecked(): void {
		$this->fetcherWithSchema([]);
		$this->schemas->expects($this->never())->method('validate');

		$this->service->validate(['type' => 'app.proto', 'config' => ['anything' => true]]);
	}

	public function testAnEmptyOrAbsentCapIsNotChecked(): void {
		$this->service->validate(['maxItemsPerRun' => '']);
		$this->service->validate(['maxItemsPerRun' => null]);
		$this->service->validate(['maxItemsPerRun' => '1']);

		$this->assertSame('maxItemsPerRun', $this->refusal(['maxItemsPerRun' => 'many'])->field);
	}

	public function testAScheduleIsCheckedBeforeItsRunAs(): void {
		$refused = $this->refusal(['schedule' => 'every hour']);

		$this->assertSame('schedule', $refused->field);
	}

	public function testAWhitespaceOnlyTitleIsRefusedOnCreate(): void {
		try {
			$this->service->create(['title' => "\t ", 'type' => 'api']);
			$this->fail('Expected a refusal');
		} catch (SourceRefused $refused) {
			$this->assertSame('title', $refused->field);
			$this->assertSame('title is required', $refused->getMessage());
		}
	}

	public function testANonStringTypeIsRefusedOnCreate(): void {
		try {
			$this->service->create(['title' => 'Harvest', 'type' => 42]);
			$this->fail('Expected a refusal');
		} catch (SourceRefused $refused) {
			$this->assertSame('type', $refused->field);
		}
	}
}
