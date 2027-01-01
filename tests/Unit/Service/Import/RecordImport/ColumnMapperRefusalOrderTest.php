<?php

/**
 * ColumnMapper: which refusal wins when several decisions are wrong, and loose matching after exact matches.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Import\RecordImport
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/widget-record-import/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Import\RecordImport;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Import\RecordImport\ColumnMapper;
use OCA\OpenRegister\Service\Import\RecordImport\UnconfirmedMappingException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Import\RecordImport\ColumnMapper::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\RecordImport\UnconfirmedMappingException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\RecordImport\ConfirmedMapping::class)]
class ColumnMapperRefusalOrderTest extends TestCase {

	private const PROPERTIES = ['reference', 'streetName', 'city'];

	public function testTheFirstWrongColumnInFileOrderIsNamed(): void {
		$this->assertRefusal(
			['a' => 'city', 'b' => 'city', 'c' => 'nope'],
			'Two columns are mapped to "city".',
			['b']
		);
		$this->assertRefusal(
			['c' => 'nope', 'a' => 'city', 'b' => 'city'],
			'Column "c" is mapped to "nope", which the schema does not have.',
			['c']
		);
	}

	public function testAnIgnoredColumnBetweenTwoMappedOnesIsNoDuplicate(): void {
		$mapping = (new ColumnMapper())->confirm(['a', 'b', 'c'], self::PROPERTIES, ['a' => 'city', 'b' => null, 'c' => 'reference']);

		$this->assertSame(['a' => 'city', 'c' => 'reference'], $mapping->map);
		$this->assertSame(['b'], $mapping->ignored);
	}

	public function testABadDecisionIsRefusedBeforeAnUnmappedIdentifier(): void {
		$this->assertRefusal(['a' => 'nope'], 'Column "a" is mapped to "nope", which the schema does not have.', ['a'], 'city');
		$this->assertRefusal(['a' => 'reference'], 'The identifying property "city" is not mapped from any column.', [], 'city');
	}

	public function testAPropertyTakenExactlyIsNotProposedLooselyAgain(): void {
		$proposal = (new ColumnMapper())->propose(['CITY', 'city', 'street-name', 'Street Name'], self::PROPERTIES);

		$this->assertSame(['city' => 'city', 'street-name' => 'streetName'], $proposal['mapped']);
		$this->assertSame(['CITY', 'Street Name'], $proposal['unmatched']);
	}

	/**
	 * @param array<string, string|null> $decisions  Column => property.
	 * @param string                     $message    The expected refusal.
	 * @param list<string>               $columns    The columns the refusal names.
	 * @param string|null                $identifier The identifying property.
	 */
	private function assertRefusal(array $decisions, string $message, array $columns, ?string $identifier = null): void {
		try {
			(new ColumnMapper())->confirm(array_keys($decisions), self::PROPERTIES, $decisions, $identifier);
			$this->fail($message);
		} catch (UnconfirmedMappingException $e) {
			$this->assertSame($message, $e->getMessage());
			$this->assertSame($columns, $e->columns);
		}
	}
}
