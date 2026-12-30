<?php

/**
 * A change in a check is matched against the objects the set declares earlier, in its own register and schema.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-set-may-change-an-object-it-did-not-create-and-undo-exactly-that-req-exs-011
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\Service\ExampleSet\ExampleSetPlannedTargets;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetValues;
use OCA\OpenRegister\Tests\Unit\Service\ExampleSet\Fake\FakeExampleSetStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPlannedTargets::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetStore::class)]
class ExampleSetPlannedTargetsTest extends TestCase {

	private function planned(string $register, string $schema, array $data): array {
		return ['register' => $register, 'schema' => $schema, 'row' => $data + ['id' => 'stand-in', 'uuid' => 'stand-in', ExampleSetValues::PLANNED => true]];
	}

	public function testOnlyStandInsOfTheChangesTableThatMatchItsWhereAreFoundWithoutMarkers(): void {
		$targets = new ExampleSetPlannedTargets(store: new FakeExampleSetStore());
		$planned = [
			$this->planned('pipelinq', 'campaignEvent', ['reference' => 'EVT-2026-0012', 'title' => 'Warmtenet']),
			$this->planned('pipelinq', 'campaignEvent', ['reference' => 'EVT-2026-0013']),
			$this->planned('pipelinq', 'campaign', ['reference' => 'EVT-2026-0012']),
			$this->planned('other', 'campaignEvent', ['reference' => 'EVT-2026-0012']),
		];

		$found = $targets->matching(change: ['register' => 'pipelinq', 'schema' => 'campaignEvent', 'where' => ['reference' => 'EVT-2026-0012']], planned: $planned);

		$this->assertSame([['reference' => 'EVT-2026-0012', 'title' => 'Warmtenet', 'id' => 'stand-in']], $found);
	}

	public function testAnEmptyOrMissingWhereFindsNothing(): void {
		$targets = new ExampleSetPlannedTargets(store: new FakeExampleSetStore());
		$planned = [$this->planned('pipelinq', 'campaignEvent', ['reference' => 'EVT-1'])];

		$this->assertSame([], $targets->matching(change: ['register' => 'pipelinq', 'schema' => 'campaignEvent', 'where' => []], planned: $planned));
		$this->assertSame([], $targets->matching(change: ['register' => 'pipelinq', 'schema' => 'campaignEvent'], planned: $planned));
	}
}
