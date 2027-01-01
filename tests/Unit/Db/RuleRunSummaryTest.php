<?php

/**
 * RuleRunSummaryTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use DateTime;
use DateTimeZone;
use OCA\OpenRegister\Db\RuleRunSummary;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A rule's run summary serialises under the API's own keys, with dates as ATOM strings and nothing invented.
 */
#[CoversClass(\OCA\OpenRegister\Db\RuleRunSummary::class)]
class RuleRunSummaryTest extends TestCase {

	public function testAFreshSummaryIsAllNull(): void {
		$this->assertSame(
			[
				'ruleId' => null,
				'schema' => null,
				'lastRun' => null,
				'lastVerdict' => null,
				'lastError' => null,
				'lastErrorAt' => null,
			],
			(new RuleRunSummary())->jsonSerialize()
		);
	}//end testAFreshSummaryIsAllNull()

	public function testAFilledSummaryNamesTheSchemaAndFormatsItsDates(): void {
		$utc = new DateTimeZone('UTC');
		$summary = new RuleRunSummary();
		$summary->setRuleId('rule-7');
		$summary->setSchemaSlug('invoice');
		$summary->setLastRun(new DateTime('2026-12-29 10:15:00', $utc));
		$summary->setLastVerdict('fail');
		$summary->setLastError('amount missing');
		$summary->setLastErrorAt(new DateTime('2026-12-28 08:00:30', $utc));

		$this->assertSame(
			[
				'ruleId' => 'rule-7',
				'schema' => 'invoice',
				'lastRun' => '2026-12-29T10:15:00+00:00',
				'lastVerdict' => 'fail',
				'lastError' => 'amount missing',
				'lastErrorAt' => '2026-12-28T08:00:30+00:00',
			],
			$summary->jsonSerialize()
		);
	}//end testAFilledSummaryNamesTheSchemaAndFormatsItsDates()

	public function testASuccessfulRunKeepsTheLastErrorEmpty(): void {
		$summary = new RuleRunSummary();
		$summary->setRuleId('rule-8');
		$summary->setLastRun(new DateTime('2026-12-29 11:00:00', new DateTimeZone('+01:00')));
		$summary->setLastVerdict('pass');

		$json = $summary->jsonSerialize();

		$this->assertSame('2026-12-29T11:00:00+01:00', $json['lastRun']);
		$this->assertNull($json['lastError']);
		$this->assertNull($json['lastErrorAt']);
		$this->assertArrayNotHasKey('schemaSlug', $json);
	}//end testASuccessfulRunKeepsTheLastErrorEmpty()

	public function testSettersMarkTheirColumnsForTheNextUpdate(): void {
		$summary = new RuleRunSummary();
		$summary->setLastVerdict('pass');
		$summary->setLastRun(new DateTime('2026-12-29 12:00:00'));

		$this->assertSame(['lastVerdict' => true, 'lastRun' => true], $summary->getUpdatedFields());
		$this->assertInstanceOf(DateTime::class, $summary->getLastRun());
	}//end testSettersMarkTheirColumnsForTheNextUpdate()
}//end class
