<?php

/**
 * TaskForm: the two form kinds, the no-form declaration and the stored record shape.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

use OCA\OpenRegister\Service\Task\TaskForm;
use OCA\OpenRegister\Service\Task\TaskFormFields;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/flow-task-forms/spec.md#requirement-a-task-form-is-a-declaration-of-existing-fields-not-a-new-form-definition
 */
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskFormFields::class)]
#[CoversClass(\OCA\OpenRegister\Service\Task\TaskForm::class)]
final class TaskFormTest extends TestCase
{
    /**
     * There are exactly two kinds, the native one first.
     *
     * @return void
     */
    public function testKindsAreFieldsAndExternalOnly(): void
    {
        $this->assertSame(['fields', 'external'], TaskForm::KINDS);
        $this->assertSame('fields', TaskForm::KIND_FIELDS);
        $this->assertSame('external', TaskForm::KIND_EXTERNAL);
    }//end testKindsAreFieldsAndExternalOnly()

    /**
     * A step without a form declares nothing: no kind, no schema, no fields.
     *
     * @return void
     */
    public function testNoKindMeansNoForm(): void
    {
        $form = new TaskForm(kind: null);

        $this->assertFalse($form->hasForm());
        $this->assertFalse($form->isNative());
        $this->assertFalse($form->isExternal());
        $this->assertSame('', $form->schema);
        $this->assertNull($form->action);
        $this->assertSame([], $form->fields);
        $this->assertNull($form->formId);
        $this->assertFalse($form->requireChecklist);
    }//end testNoKindMeansNoForm()

    /**
     * The native kind carries the subject schema, its action and the field list from TaskFormFields.
     *
     * @return void
     */
    public function testNativeKindCopiesTheFieldDeclaration(): void
    {
        $fields = [
            ['field' => 'title', 'required' => true],
            ['field' => 'summary', 'required' => false],
        ];
        $form   = new TaskForm(
            kind: TaskForm::KIND_FIELDS,
            native: new TaskFormFields(schema: 'case', action: 'approve', fields: $fields),
            requireChecklist: true
        );

        $this->assertTrue($form->hasForm());
        $this->assertTrue($form->isNative());
        $this->assertFalse($form->isExternal());
        $this->assertSame('case', $form->schema);
        $this->assertSame('approve', $form->action);
        $this->assertSame($fields, $form->fields);
        $this->assertTrue($form->requireChecklist);
    }//end testNativeKindCopiesTheFieldDeclaration()

    /**
     * The external kind is a bound Nextcloud Forms form and carries no field list.
     *
     * @return void
     */
    public function testExternalKindCarriesTheFormId(): void
    {
        $form = new TaskForm(kind: TaskForm::KIND_EXTERNAL, formId: 42);

        $this->assertTrue($form->hasForm());
        $this->assertTrue($form->isExternal());
        $this->assertFalse($form->isNative());
        $this->assertSame(42, $form->formId);
        $this->assertSame([], $form->fields);
    }//end testExternalKindCarriesTheFormId()

    /**
     * An unknown kind is still a declared form, but neither of the two known ones.
     *
     * @return void
     */
    public function testUnknownKindIsNeitherNativeNorExternal(): void
    {
        $form = new TaskForm(kind: 'survey');

        $this->assertTrue($form->hasForm());
        $this->assertFalse($form->isNative());
        $this->assertFalse($form->isExternal());
    }//end testUnknownKindIsNeitherNativeNorExternal()

    /**
     * The record shape is what a run-less task stores under metadata.form, with every key present.
     *
     * @spec openspec/specs/flow-task-forms/spec.md#requirement-the-form-a-task-presents-is-the-one-its-flow-version-declared
     *
     * @return void
     */
    public function testToArrayIsTheStoredRecordShape(): void
    {
        $fields = [['field' => 'title', 'required' => true]];
        $native = new TaskForm(
            kind: TaskForm::KIND_FIELDS,
            native: new TaskFormFields(schema: '12', action: null, fields: $fields)
        );

        $this->assertSame(
            [
                'kind'             => 'fields',
                'schema'           => '12',
                'action'           => null,
                'fields'           => $fields,
                'formId'           => null,
                'requireChecklist' => false,
            ],
            $native->toArray()
        );

        $external = new TaskForm(kind: TaskForm::KIND_EXTERNAL, formId: 7, requireChecklist: true);
        $this->assertSame(
            [
                'kind'             => 'external',
                'schema'           => '',
                'action'           => null,
                'fields'           => [],
                'formId'           => 7,
                'requireChecklist' => true,
            ],
            $external->toArray()
        );
    }//end testToArrayIsTheStoredRecordShape()
}//end class
