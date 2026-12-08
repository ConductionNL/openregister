<?php

/**
 * Direct tests for three public methods no unit test called by name: HardeningControl's JSON row,
 * SqlTypeMapper's type-name lookup and ConceptBranch's relations.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Hardening
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Hardening;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Types\Type;
use Doctrine\DBAL\Types\Types;
use OCA\OpenRegister\Service\Dbal\SqlTypeMapper;
use OCA\OpenRegister\Service\Hardening\HardeningControl;
use OCA\OpenRegister\Service\Hardening\HardeningControlLabel;
use OCA\OpenRegister\Service\Hardening\HardeningReading;
use OCA\OpenRegister\Service\Vocabulary\ConceptBranch;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class HardeningControlRowAndCarriersDirectTest extends TestCase {

	private function label(): HardeningControlLabel {
		return new HardeningControlLabel('pw-length', 'Password length', 'accounts', 'password_policy');
	}

	public function testAControlRowCarriesLabelReadingStateAndFloorVerdict(): void {
		$row = (new HardeningControl($this->label(), new HardeningReading(12, 10, 'atLeast', 'characters'), 'set by policy'))->jsonSerialize();

		$this->assertSame(
			[
				'id' => 'pw-length',
				'title' => 'Password length',
				'category' => 'accounts',
				'source' => 'password_policy',
				'unit' => 'characters',
				'value' => 12,
				'floor' => 10,
				'comparator' => 'atLeast',
				'state' => 'on',
				'meetsFloor' => true,
				'note' => 'set by policy',
			],
			$row
		);
	}

	public function testASwitchedOffControlBelowAnAtMostFloorAndNoNote(): void {
		$row = (new HardeningControl($this->label(), new HardeningReading(0, 0, 'atMost', 'switch')))->jsonSerialize();

		$this->assertSame('off', $row['state']);
		$this->assertTrue($row['meetsFloor']);
		$this->assertArrayNotHasKey('note', $row);

		$over = (new HardeningControl($this->label(), new HardeningReading(5, 3, 'atMost', 'minutes')))->jsonSerialize();
		$this->assertFalse($over['meetsFloor']);
	}

	public function testAnUnreadControlIsUnknownAndBelowItsFloor(): void {
		$row = (new HardeningControl($this->label(), new HardeningReading(null, 1, 'atLeast', 'switch')))->jsonSerialize();

		$this->assertSame('unknown', $row['state']);
		$this->assertFalse($row['meetsFloor']);
		$this->assertNull($row['value']);
	}

	public function testTypeNameIsTheRegisteredDbalName(): void {
		$mapper = new SqlTypeMapper(new NullLogger());

		$this->assertSame(Types::GUID, $mapper->typeName(new Column('id', Type::getType(Types::GUID))));
		$this->assertSame(Types::DATETIMETZ_IMMUTABLE, $mapper->typeName(new Column('at', Type::getType(Types::DATETIMETZ_IMMUTABLE))));
	}

	public function testABranchRelatesItsOwnConcepts(): void {
		$concepts  = [
			'urn:root' => ['uri' => 'urn:root', 'narrower' => ['urn:a']],
			'urn:a'    => ['uri' => 'urn:a'],
			'urn:b'    => ['uri' => 'urn:b', 'broader' => 'urn:root'],
		];
		$relations = (new ConceptBranch('urn:root', $concepts, 2))->relations();

		$this->assertSame($concepts['urn:a'], $relations->concept('urn:a'));
		$this->assertSame(['urn:a', 'urn:b'], $relations->narrowerOf('urn:root'));
		$this->assertSame([], (new ConceptBranch('urn:root', []))->relations()->narrowerOf('urn:root'));
	}
}
