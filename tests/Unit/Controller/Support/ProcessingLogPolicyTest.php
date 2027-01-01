<?php

/**
 * ProcessingLogPolicy: the functional-admin group with its default, and the refusal of a too long extract range.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use DateTime;
use OCA\OpenRegister\Controller\Support\ProcessingLogPolicy;
use OCP\AppFramework\Http;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProcessingLogPolicy::class)]
final class ProcessingLogPolicyTest extends TestCase {

	/**
	 * A policy over a config that answers the group and the maximum range.
	 *
	 * @param string $group   The configured group.
	 * @param int    $maxDays The configured maximum range.
	 *
	 * @return ProcessingLogPolicy
	 */
	private function policy(string $group='', int $maxDays=366): ProcessingLogPolicy {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->with('openregister', 'processing_log_fg_group', 'privacy-officer')->willReturn($group);
		$config->method('getValueInt')->with('openregister', 'processing_export_max_range_days', 366)->willReturn($maxDays);
		return new ProcessingLogPolicy(appConfig: $config);
	}//end policy()

	/**
	 * The configured group is used; an empty value falls back to privacy-officer.
	 *
	 * @return void
	 */
	public function testTheGroupIsConfiguredWithPrivacyOfficerAsDefault(): void {
		self::assertSame('dpo', $this->policy(group: 'dpo')->fgGroup());
		self::assertSame('privacy-officer', $this->policy(group: '')->fgGroup());
	}//end testTheGroupIsConfiguredWithPrivacyOfficerAsDefault()

	/**
	 * An open range and a range up to the maximum are allowed.
	 *
	 * @return void
	 */
	public function testAnOpenOrShortEnoughRangeIsAllowed(): void {
		$policy = $this->policy(maxDays: 30);

		self::assertNull($policy->rangeRefusal(from: null, to: new DateTime('2026-12-01')));
		self::assertNull($policy->rangeRefusal(from: new DateTime('2026-01-01'), to: null));
		self::assertNull($policy->rangeRefusal(from: new DateTime('2026-11-01T00:00:00Z'), to: new DateTime('2026-12-01T23:59:59Z')));
	}//end testAnOpenOrShortEnoughRangeIsAllowed()

	/**
	 * A range longer than the maximum is refused with 422 and names the maximum.
	 *
	 * @return void
	 */
	public function testALongerRangeIsRefusedWithTheMaximum(): void {
		$refusal = $this->policy(maxDays: 30)->rangeRefusal(from: new DateTime('2026-11-01T00:00:00Z'), to: new DateTime('2026-12-02T00:00:00Z'));

		self::assertNotNull($refusal);
		self::assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $refusal->getStatus());
		self::assertSame(['error' => 'Requested period exceeds the maximum extract range', 'maxDays' => 30], $refusal->getData());
	}//end testALongerRangeIsRefusedWithTheMaximum()
}//end class
