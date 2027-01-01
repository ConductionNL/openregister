<?php

/**
 * NoteProjectionTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Service\Timeline
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Timeline;

use OCA\OpenRegister\Notifications\Service\Timeline\NoteProjection;
use PHPUnit\Framework\TestCase;

/**
 * How a note is read as a timeline record: message, label, record data and labels.
 */
class NoteProjectionTest extends TestCase
{
    public function testMessageAndLabelComeFromTheNote(): void
    {
        $projection = new NoteProjection(note: ['id' => 12, 'message' => 'Called the client']);

        $this->assertSame('Called the client', $projection->message());
        $this->assertSame('12', $projection->label());
    }

    public function testAMissingMessageIsEmptyAndAMissingIdIsAQuestionMark(): void
    {
        $projection = new NoteProjection(note: []);

        $this->assertSame('', $projection->message());
        $this->assertSame('?', $projection->label());
    }

    public function testRecordDataCarriesTheNoteAndWhereItBelongs(): void
    {
        $projection = new NoteProjection(
            note: ['id' => 5, 'message' => 'Hi', 'visibility' => 'internal'],
            register: 'cases',
            schema: 'case',
        );

        $this->assertSame(
            [
                'message'    => 'Hi',
                'commentId'  => 5,
                'visibility' => 'internal',
                'register'   => 'cases',
                'schema'     => 'case',
            ],
            $projection->recordData()
        );
    }

    public function testAudienceGroupsAreAddedOnlyWhenTheNoteNamesGroups(): void
    {
        $withGroups = new NoteProjection(note: ['id' => 1, 'audienceGroups' => ['finance']]);
        $emptyList  = new NoteProjection(note: ['id' => 2, 'audienceGroups' => []]);

        $this->assertSame(['finance'], $withGroups->recordData()['audienceGroups']);
        $this->assertArrayNotHasKey('audienceGroups', $emptyList->recordData());
    }

    public function testMissingNoteFieldsAreNullAndLabelsReturnRegisterAndSchema(): void
    {
        $projection = new NoteProjection(note: [], register: 'r', schema: 's');
        $data       = $projection->recordData();

        $this->assertNull($data['commentId']);
        $this->assertNull($data['visibility']);
        $this->assertSame(['register' => 'r', 'schema' => 's'], $projection->labels());
        $this->assertSame(['register' => null, 'schema' => null], (new NoteProjection(note: []))->labels());
    }
}
