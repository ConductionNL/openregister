<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for AnonymisationSettingsNormaliser. The review and
 * four-eyes flags are on only for a real true and stay absent when a save
 * does not name them; an unreadable original-retention duration falls back
 * to keep; per-backend statements are kept for the named backends only
 * (never regex, never an unknown backend), unreadable values read as
 * unknown, and an empty set is not stored; every save carries the capacity
 * policy and the register sources.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Settings;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Kernel\Contracts\BackendStatement;
use OCA\OpenRegister\Service\Settings\AnonymisationSettingsNormaliser;
use OCA\OpenRegister\Service\Settings\FileSettingsHandler;
use PHPUnit\Framework\TestCase;

class AnonymisationSettingsNormaliserTest extends TestCase
{
    public function testTheFlagsAreOnOnlyForARealTrue(): void
    {
        $on = AnonymisationSettingsNormaliser::normalised(
            [FileSettingsHandler::REQUIRE_REVIEW_KEY => true, FileSettingsHandler::FOUR_EYES_KEY => true]
        );
        $this->assertTrue($on[FileSettingsHandler::REQUIRE_REVIEW_KEY]);
        $this->assertTrue($on[FileSettingsHandler::FOUR_EYES_KEY]);

        $loose = AnonymisationSettingsNormaliser::normalised(
            [FileSettingsHandler::REQUIRE_REVIEW_KEY => 'true', FileSettingsHandler::FOUR_EYES_KEY => 1]
        );
        $this->assertFalse($loose[FileSettingsHandler::REQUIRE_REVIEW_KEY]);
        $this->assertFalse($loose[FileSettingsHandler::FOUR_EYES_KEY]);
    }

    public function testUnnamedFlagsAndRetentionStayAbsent(): void
    {
        $settings = AnonymisationSettingsNormaliser::normalised([]);

        $this->assertArrayNotHasKey(FileSettingsHandler::REQUIRE_REVIEW_KEY, $settings);
        $this->assertArrayNotHasKey(FileSettingsHandler::FOUR_EYES_KEY, $settings);
        $this->assertArrayNotHasKey(FileSettingsHandler::ORIGINAL_RETENTION_KEY, $settings);
    }

    public function testAnUnreadableRetentionFallsBackToKeep(): void
    {
        $kept = AnonymisationSettingsNormaliser::normalised([FileSettingsHandler::ORIGINAL_RETENTION_KEY => 'P30D']);
        $this->assertSame('P30D', $kept[FileSettingsHandler::ORIGINAL_RETENTION_KEY]);

        foreach (['30 days', 'P', 42, null] as $unreadable) {
            $settings = AnonymisationSettingsNormaliser::normalised([FileSettingsHandler::ORIGINAL_RETENTION_KEY => $unreadable]);
            $this->assertSame(FileSettingsHandler::ORIGINAL_RETENTION_KEEP, $settings[FileSettingsHandler::ORIGINAL_RETENTION_KEY]);
        }
    }

    public function testStatementsAreKeptForNamedBackendsOnly(): void
    {
        $stated = AnonymisationSettingsNormaliser::statedBackends(
            [
                'presidio' => ['trainingUse' => BackendStatement::TRAINING_EXCLUDED, 'retention' => 'none'],
                'llm'      => ['trainingUse' => 'sometimes', 'retention' => 'forever'],
                'regex'    => ['trainingUse' => BackendStatement::TRAINING_EXCLUDED, 'retention' => 'none'],
                'acme'     => ['trainingUse' => BackendStatement::TRAINING_EXCLUDED, 'retention' => 'none'],
            ]
        );

        $this->assertSame(
            [
                'presidio' => ['trainingUse' => BackendStatement::TRAINING_EXCLUDED, 'retention' => 'none'],
                'llm'      => ['trainingUse' => BackendStatement::UNKNOWN, 'retention' => BackendStatement::UNKNOWN],
            ],
            $stated
        );
        $this->assertSame([], AnonymisationSettingsNormaliser::statedBackends('presidio'));
        $this->assertSame([], AnonymisationSettingsNormaliser::statedBackends(null));
    }

    public function testAnEmptyStatementSetIsNotStored(): void
    {
        $none = AnonymisationSettingsNormaliser::normalised([BackendStatement::SETTINGS_KEY => ['regex' => []]]);
        $this->assertArrayNotHasKey(BackendStatement::SETTINGS_KEY, $none);

        $some = AnonymisationSettingsNormaliser::normalised([BackendStatement::SETTINGS_KEY => ['presidio' => []]]);
        $this->assertSame(
            ['presidio' => ['trainingUse' => BackendStatement::UNKNOWN, 'retention' => BackendStatement::UNKNOWN]],
            $some[BackendStatement::SETTINGS_KEY]
        );
    }

    public function testEverySaveCarriesTheCapacityPolicyAndRegisterSources(): void
    {
        $settings = AnonymisationSettingsNormaliser::normalised(['other' => 'kept']);

        $this->assertSame('kept', $settings['other']);
        foreach (['capacityPolicy', 'officialsSource', 'personRegister', 'personRegisterBoost', 'placeRegister'] as $key) {
            $this->assertArrayHasKey($key, $settings);
        }
    }
}
