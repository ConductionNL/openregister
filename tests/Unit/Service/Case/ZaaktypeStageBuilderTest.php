<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct test of ZaaktypeStageBuilder::stageFor: keys numbered from the draft,
 * the slug of the status description (fallback, cut at 60), the task carrying
 * the draft's terms and role, and each stage entered on the previous milestone.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Case;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Case\ZaaktypeSkeletonDraft;
use OCA\OpenRegister\Service\Case\ZaaktypeStageBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Case\ZaaktypeStageBuilder::class)]
#[UsesClass(\OCA\OpenRegister\Service\Case\ZaaktypeSkeletonDraft::class)]
final class ZaaktypeStageBuilderTest extends TestCase {

	public function testFirstStageHasNoEntryAndCarriesTheTerms(): void {
		$draft = new ZaaktypeSkeletonDraft(settings: []);
		$draft->terms = ['doorlooptijd' => 'P8W', 'servicenorm' => 'P6W'];
		$draft->behandelaar = 'vergunningverlener';

		$this->assertSame(
			[
				'key' => 'fase-1-intake-ontvangen',
				'type' => 'stage',
				'name' => 'Intake ontvangen!',
				'required' => true,
				'entryCriteria' => [],
				'children' => [
					[
						'key' => 'behandel-1-intake-ontvangen',
						'type' => 'humanTask',
						'name' => 'Behandelen: Intake ontvangen!',
						'required' => true,
						'doorlooptijd' => 'P8W',
						'servicenorm' => 'P6W',
						'candidateRole' => 'vergunningverlener',
					],
					[
						'key' => 'status-1-intake-ontvangen',
						'type' => 'milestone',
						'name' => 'Intake ontvangen!',
						'required' => true,
						'entryCriteria' => [
							[
								'id' => 'status-1-intake-ontvangen:entry',
								'on' => ['event' => 'case.item.completed', 'item' => 'behandel-1-intake-ontvangen'],
							],
						],
					],
				],
			],
			(new ZaaktypeStageBuilder())->stageFor(['omschrijving' => 'Intake ontvangen!'], $draft)
		);
	}//end testFirstStageHasNoEntryAndCarriesTheTerms()

	public function testALaterStageIsEnteredOnThePreviousMilestone(): void {
		$builder = new ZaaktypeStageBuilder();
		$draft   = new ZaaktypeSkeletonDraft(settings: []);
		$draft->items[] = $builder->stageFor(['omschrijving' => 'Ontvangen'], $draft);

		$second = $builder->stageFor([], $draft);

		$this->assertSame('fase-2-status-2', $second['key']);
		$this->assertSame('status 2', $second['name']);
		$this->assertSame(
			[['id' => 'fase-2-status-2:entry', 'on' => ['event' => 'case.item.completed', 'item' => 'status-1-ontvangen']]],
			$second['entryCriteria']
		);
		$this->assertArrayNotHasKey('candidateRole', $second['children'][0]);
	}//end testALaterStageIsEnteredOnThePreviousMilestone()

	public function testSlugFallsBackAndIsCut(): void {
		$builder = new ZaaktypeStageBuilder();
		$draft   = new ZaaktypeSkeletonDraft(settings: []);

		$this->assertSame('fase-1-status', $builder->stageFor(['omschrijving' => '¿¡'], $draft)['key']);
		$this->assertSame('fase-1-' . str_repeat('a', 60), $builder->stageFor(['omschrijving' => str_repeat('A', 70)], $draft)['key']);
	}//end testSlugFallsBackAndIsCut()
}//end class
