<?php

/**
 * Unit tests for ReportDifference.
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/report-difference-section/specs/rapportage-bi-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportDifference;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The `difference` declaration: sources, key fields and the members of a row.
 *
 * @spec openspec/changes/report-difference-section/specs/rapportage-bi-export/spec.md
 */
class ReportDifferenceTest extends TestCase {

	/**
	 * Requests with an audience, against receipts per user and version.
	 *
	 * @return ReportDifference
	 */
	private static function difference(): ReportDifference {
		return new ReportDifference([
			'from'     => ['schema' => 'request', 'expand' => 'audience'],
			'subtract' => ['schema' => 'receipt', 'register' => 'receipts'],
			'on'       => [['from' => 'audience', 'subtract' => 'user'], 'version'],
		]);
	}//end difference()

	/**
	 * An expanded list field gives one member per distinct value.
	 *
	 * @return void
	 */
	public function testAnExpandedListFieldGivesOneMemberPerDistinctValue(): void {
		$keys = self::difference()->memberKeys(['audience' => ['u1', 'u2', 'u1'], 'version' => 'v1']);

		$this->assertSame(['["u1","v1"]', '["u2","v1"]'], $keys);
		$this->assertSame([], self::difference()->memberKeys(['audience' => [], 'version' => 'v1']), 'An empty audience has no members');
	}//end testAnExpandedListFieldGivesOneMemberPerDistinctValue()

	/**
	 * A member with an empty or unexpanded key matches nothing.
	 *
	 * @return void
	 */
	public function testAMemberWithAnEmptyOrUnexpandedKeyMatchesNothing(): void {
		$this->assertSame([null], self::difference()->memberKeys(['audience' => ['u1'], 'version' => null]));
		$this->assertSame([null], self::difference()->memberKeys(['audience' => ['u1'], 'version' => ['v1', 'v2']]));
	}//end testAMemberWithAnEmptyOrUnexpandedKeyMatchesNothing()

	/**
	 * Subtract keys match member keys and read relations.
	 *
	 * @return void
	 */
	public function testSubtractKeysMatchMemberKeysAndReadRelations(): void {
		$difference = self::difference();

		$this->assertSame(['["u1","v1"]'], $difference->subtractKeys(['user' => 'u1', 'version' => ['id' => 'v1']]));
		$this->assertSame(['["u1","v1"]', '["u2","v1"]'], $difference->subtractKeys(['user' => ['u1', 'u2'], 'version' => 'v1']));
		$this->assertSame([], $difference->subtractKeys(['user' => 'u1', 'version' => '']));
	}//end testSubtractKeysMatchMemberKeysAndReadRelations()

	/**
	 * Key values stay separate.
	 *
	 * @return void
	 */
	public function testKeyValuesStaySeparate(): void {
		$difference = new ReportDifference(['from' => 'a', 'subtract' => 'b', 'on' => ['x', 'y']]);

		$this->assertNotSame($difference->memberKeys(['x' => 'p|q', 'y' => 'r']), $difference->memberKeys(['x' => 'p', 'y' => 'q|r']));
		$this->assertSame(['["1","true"]'], $difference->memberKeys(['x' => 1, 'y' => true]));
	}//end testKeyValuesStaySeparate()

	/**
	 * Fields and subtract source.
	 *
	 * @return void
	 */
	public function testFieldsAndSubtractSource(): void {
		$difference = self::difference();

		$this->assertSame(['audience', 'version'], $difference->fromFields());
		$this->assertSame(['user', 'version'], $difference->subtractFields());
		$this->assertSame(['schema' => 'receipt', 'register' => 'receipts'], $difference->subtractSource());
		$this->assertSame(['schema' => 'b', 'register' => ''], (new ReportDifference(['from' => 'a', 'subtract' => 'b', 'on' => ['x']]))->subtractSource());
	}//end testFieldsAndSubtractSource()

	/**
	 * The section reads from.
	 *
	 * @return void
	 */
	public function testTheSectionReadsFrom(): void {
		$from    = ['schema' => 'request', 'register' => 'requests'];
		$section = ['key' => 'pending', 'register' => 'old', 'difference' => ['from' => $from, 'subtract' => 'receipt', 'on' => ['x']]];
		$read    = (new ReportDifference($section['difference']))->readFrom($section);

		$this->assertSame(['request', 'requests'], [$read['schema'], $read['register']]);
		$plain = ['difference' => ['from' => 'request', 'subtract' => 'receipt', 'on' => ['x']], 'register' => 'old'];
		$this->assertSame('old', (new ReportDifference($plain['difference']))->readFrom($plain)['register']);
		$this->assertSame('request', (new ReportDifference($plain['difference']))->readFrom($plain)['schema']);
	}//end testTheSectionReadsFrom()

	/**
	 * Declarations that are refused.
	 *
	 * @return array
	 */
	public static function malformed(): array {
		return [
			'not an object'     => ['nope'],
			'no from'           => [['subtract' => 'b', 'on' => ['x']]],
			'no subtract'       => [['from' => 'a', 'on' => ['x']]],
			'empty schema'      => [['from' => ['schema' => ' '], 'subtract' => 'b', 'on' => ['x']]],
			'no on'             => [['from' => 'a', 'subtract' => 'b']],
			'empty on'          => [['from' => 'a', 'subtract' => 'b', 'on' => []]],
			'half a pair'       => [['from' => 'a', 'subtract' => 'b', 'on' => [['from' => 'x']]]],
			'expand not a key'  => [['from' => ['schema' => 'a', 'expand' => 'z'], 'subtract' => 'b', 'on' => ['x']]],
		];
	}//end malformed()

	/**
	 * A malformed declaration is refused.
	 *
	 * @param mixed $declaration The declaration.	 *
	 * @return void
	 */
	#[DataProvider('malformed')]
	public function testAMalformedDeclarationIsRefused(mixed $declaration): void {
		$this->expectException(InvalidArgumentException::class);

		new ReportDifference($declaration);
	}//end testAMalformedDeclarationIsRefused()
}//end class
