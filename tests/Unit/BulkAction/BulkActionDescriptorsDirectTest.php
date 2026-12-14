<?php

/**
 * Direct tests for the descriptors of the built-in bulk actions and BulkActionResult::failed.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\BulkAction
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BulkAction;

use OCA\OpenRegister\BulkAction\ApplyRuleAction;
use OCA\OpenRegister\BulkAction\BulkActionInterface;
use OCA\OpenRegister\BulkAction\BulkActionResult;
use OCA\OpenRegister\BulkAction\ExportSelectionAction;
use OCA\OpenRegister\BulkAction\ExportWholeSetAction;
use OCA\OpenRegister\BulkAction\RunActionAction;
use OCA\OpenRegister\BulkAction\TransitionAction;
use OCA\OpenRegister\Db\BulkJobMember;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Id, label, description, justification and guards of five bulk actions, as the bulk-action picker lists them.
 */
class BulkActionDescriptorsDirectTest extends TestCase
{
    /**
     * Each action's descriptor.
     *
     * @return array<string, array{class-string, string, string, string, bool, list<string>}>
     */
    public static function descriptors(): array
    {
        return [
            'apply rule' => [
                ApplyRuleAction::class,
                'openregister:apply-rule',
                'Apply a rule',
                'Runs one declared rule over objects that already exist and writes what it derives. '
                    .'Objects the rule already agrees with are skipped.',
                true,
                ['homogeneity'],
            ],
            'run action' => [
                RunActionAction::class,
                'openregister:run-action',
                'Run an action',
                'Runs one declared action on every selected object, each as if it was pressed on that object.',
                false,
                [],
            ],
            'export selection' => [
                ExportSelectionAction::class,
                'openregister:export-selection',
                'Export',
                'Writes the selected records to one CSV file in your Files, under Exports.',
                false,
                [],
            ],
            'export whole set' => [
                ExportWholeSetAction::class,
                'openregister:export-whole-set',
                'Export the whole set',
                'Writes every selected object to a file per schema, in the field order the profile declares.',
                false,
                [],
            ],
            'transition' => [
                TransitionAction::class,
                'openregister:transition',
                'Change status',
                'Moves every selected object through one lifecycle action, each as if it was moved on its own. Cannot be undone.',
                false,
                ['homogeneity'],
            ],
        ];
    }//end descriptors()

    /**
     * The descriptor methods answer without touching the action's collaborators.
     *
     * @param class-string  $class         Action class.
     * @param string        $id            Expected id.
     * @param string        $label         Expected label.
     * @param string        $description   Expected description.
     * @param bool          $justification Whether a justification is required.
     * @param list<string>  $guards        Expected guards.
     *
     * @return void
     */
    #[DataProvider('descriptors')]
    public function testDescriptor(string $class, string $id, string $label, string $description, bool $justification, array $guards): void
    {
        /** @var BulkActionInterface $action */
        $action = (new \ReflectionClass($class))->newInstanceWithoutConstructor();

        self::assertSame($id, $action->getId());
        self::assertSame($label, $action->getLabel());
        self::assertSame($description, $action->getDescription());
        self::assertSame($justification, $action->requiresJustification());
        self::assertSame($guards, $action->getGuards());
    }//end testDescriptor()

    /**
     * A failed result carries the failed outcome and its message, and is not applied.
     *
     * @return void
     */
    public function testFailedResult(): void
    {
        $result = BulkActionResult::failed('database gone');

        self::assertSame(BulkJobMember::OUTCOME_FAILED, $result->getOutcome());
        self::assertSame('database gone', $result->getReason());
        self::assertFalse($result->isApplied());
        self::assertNotSame(BulkActionResult::refused('x')->getOutcome(), $result->getOutcome());
    }//end testFailedResult()
}//end class
