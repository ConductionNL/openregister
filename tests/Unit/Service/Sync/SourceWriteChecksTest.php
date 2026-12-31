<?php

/**
 * Tests for the config and schedule checks on a source write.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Sync
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-sync-harvesting/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sync;

use OCA\OpenRegister\Service\Dmn\DecisionTableValidator;
use OCA\OpenRegister\Service\Oas\OasRequestValidator;
use OCA\OpenRegister\Service\Sync\SourceFetcherInterface;
use OCA\OpenRegister\Service\Sync\SourceFetcherLookupInterface;
use OCA\OpenRegister\Service\Sync\SourceRefused;
use OCA\OpenRegister\Service\Sync\SourceValidators;
use OCA\OpenRegister\Service\Sync\SourceWriteChecks;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Tests for SourceWriteChecks.
 */
#[CoversClass(\OCA\OpenRegister\Service\Sync\SourceWriteChecks::class)]
#[CoversClass(\OCA\OpenRegister\Service\Sync\SourceRefused::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sync\SourceValidators::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\OasRequestValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Dmn\DecisionTableValidator::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Oas\DynamicAnchorScan::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\ExactDecimalDraft06::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\ExactDecimalDraft07::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\ExactDecimalDraft201909::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\ExactDecimalDraft202012::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\ExactDecimalSchemaParser::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\ExactMultipleOfKeywordParser::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\ExactMultipleOfParsers::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\RefLoopGuardParser::class)]
class SourceWriteChecksTest extends TestCase {

	/**
	 * The fetcher lookup.
	 *
	 * @var SourceFetcherLookupInterface&MockObject
	 */
	private SourceFetcherLookupInterface&MockObject $fetchers;

	/**
	 * The user manager.
	 *
	 * @var IUserManager&MockObject
	 */
	private IUserManager&MockObject $users;

	/**
	 * The checks under test.
	 *
	 * @var SourceWriteChecks
	 */
	private SourceWriteChecks $checks;

	/**
	 * Build the checks over mocked fetchers and users and the real schema validator.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->fetchers = $this->createMock(type: SourceFetcherLookupInterface::class);
		$this->users    = $this->createMock(type: IUserManager::class);
		$this->checks   = new SourceWriteChecks(
			validators: new SourceValidators(
				fetchers: $this->fetchers,
				users: $this->users,
				tables: new DecisionTableValidator(),
				schemas: new OasRequestValidator()
			)
		);
	}//end setUp()

	/**
	 * The refusal the call throws.
	 *
	 * @param callable $call The check.
	 *
	 * @return SourceRefused The refusal.
	 */
	private function refusalOf(callable $call): SourceRefused {
		try {
			$call();
		} catch (SourceRefused $refused) {
			return $refused;
		}

		$this->fail(message: 'Expected a refusal');
	}//end refusalOf()

	/**
	 * A fetcher whose config needs a url of at least eight characters.
	 *
	 * @return void
	 */
	private function urlFetcher(): void {
		$fetcher = $this->createMock(type: SourceFetcherInterface::class);
		$fetcher->method('getConfigSchema')->willReturn(
			value: [
				'type' => 'object',
				'required' => ['url'],
				'properties' => ['url' => ['type' => 'string', 'minLength' => 8]],
			]
		);
		$this->fetchers->method('get')->willReturnMap(valueMap: [['rest-api', $fetcher], ['unknown', null]]);
	}//end urlFetcher()

	/**
	 * No config, a config for a type without a fetcher, and a config that passes the schema are all accepted.
	 *
	 * @return void
	 */
	public function testAConfigThatPassesOrCannotBeCheckedIsAccepted(): void {
		$this->urlFetcher();

		$this->checks->config(type: 'rest-api', config: null);
		$this->checks->config(type: 'unknown', config: ['anything' => 1]);
		$this->checks->config(type: 'rest-api', config: ['url' => 'https://example.org']);

		$this->addToAssertionCount(count: 3);
	}//end testAConfigThatPassesOrCannotBeCheckedIsAccepted()

	/**
	 * A config that is not an object is refused on `config`, before any schema is read.
	 *
	 * @return void
	 */
	public function testAConfigThatIsNotAnObjectIsRefused(): void {
		$this->fetchers->expects($this->never())->method('get');

		$refused = $this->refusalOf(call: fn () => $this->checks->config(type: 'rest-api', config: 'url=x'));

		$this->assertSame(expected: 'config', actual: $refused->field);
		$this->assertSame(expected: 'config must be an object', actual: $refused->getMessage());
	}//end testAConfigThatIsNotAnObjectIsRefused()

	/**
	 * A schema failure names the deepest config field it points at.
	 *
	 * @return void
	 */
	public function testASchemaFailureNamesTheConfigField(): void {
		$this->urlFetcher();

		$refused = $this->refusalOf(call: fn () => $this->checks->config(type: 'rest-api', config: ['url' => 'short']));

		$this->assertSame(expected: 'config.url', actual: $refused->field);
	}//end testASchemaFailureNamesTheConfigField()

	/**
	 * A schedule that is not a cron expression is refused on `schedule`.
	 *
	 * @return void
	 */
	public function testAScheduleThatIsNotCronIsRefused(): void {
		$refused = $this->refusalOf(call: fn () => $this->checks->schedule(schedule: 'every day', runAs: 'harvester'));

		$this->assertSame(expected: 'schedule', actual: $refused->field);
		$this->assertSame(expected: 'schedule must be a cron expression', actual: $refused->getMessage());
	}//end testAScheduleThatIsNotCronIsRefused()

	/**
	 * A schedule without a runAs is refused on `runAs`.
	 *
	 * @return void
	 */
	public function testAScheduleNeedsARunAs(): void {
		$refused = $this->refusalOf(call: fn () => $this->checks->schedule(schedule: '0 * * * *', runAs: '  '));

		$this->assertSame(expected: 'runAs', actual: $refused->field);
	}//end testAScheduleNeedsARunAs()

	/**
	 * A runAs must name an existing, enabled account; an enabled one passes.
	 *
	 * @return void
	 */
	public function testARunAsMustBeAnExistingEnabledAccount(): void {
		$enabled  = $this->createMock(type: IUser::class);
		$disabled = $this->createMock(type: IUser::class);
		$enabled->method('isEnabled')->willReturn(value: true);
		$disabled->method('isEnabled')->willReturn(value: false);
		$this->users->method('get')->willReturnMap(valueMap: [['harvester', $enabled], ['retired', $disabled], ['ghost', null]]);

		$this->checks->schedule(schedule: '0 * * * *', runAs: 'harvester');
		$this->checks->schedule(schedule: null, runAs: null);

		foreach (['retired', 'ghost'] as $runAs) {
			$refused = $this->refusalOf(call: fn () => $this->checks->schedule(schedule: '0 * * * *', runAs: $runAs));
			$this->assertSame(expected: 'runAs must name an existing, enabled account', actual: $refused->getMessage());
		}
	}//end testARunAsMustBeAnExistingEnabledAccount()
}//end class
