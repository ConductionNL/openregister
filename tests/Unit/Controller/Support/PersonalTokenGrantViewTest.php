<?php

/**
 * PersonalTokenGrantViewTest
 *
 * How a stored personal-token grant is described to its owner: the label, the actor id,
 * whether the grant is readable, and who issued it when.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\Support\PersonalTokenGrantView;
use OCA\OpenRegister\Service\Rbac\PersonalTokenActor;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Controller\Support\PersonalTokenGrantView::class)]
class PersonalTokenGrantViewTest extends TestCase
{
    public function testALabelIsTrimmed(): void
    {
        $this->assertSame('CI deploy key', (new PersonalTokenGrantView())->labelOf('  CI deploy key  '));
    }

    public function testALabelIsCutAtTwoHundredCharacters(): void
    {
        $label = str_repeat('é', 250);

        $this->assertSame(str_repeat('é', 200), (new PersonalTokenGrantView())->labelOf($label));
    }

    public function testABlankOrNonStringLabelIsNoLabel(): void
    {
        $view = new PersonalTokenGrantView();

        $this->assertNull($view->labelOf(''));
        $this->assertNull($view->labelOf('   '));
        $this->assertNull($view->labelOf(null));
        $this->assertNull($view->labelOf(42));
        $this->assertNull($view->labelOf(['label']));
    }

    public function testDescribeShowsAFullRecord(): void
    {
        $grant  = ['scopes' => ['objects:read'], 'registers' => [3]];
        $record = [
            'label'    => ' Reporting ',
            'grant'    => $grant,
            'issuedBy' => 'admin',
            'issuedAt' => '2026-12-01T10:00:00+00:00',
            'renewals' => ['2026-12-15T10:00:00+00:00'],
        ];

        $this->assertSame(
            [
                'tokenId'  => '17',
                'label'    => 'Reporting',
                'actorVia' => PersonalTokenActor::idOf(tokenId: '17'),
                'grant'    => $grant,
                'readable' => true,
                'issuedBy' => 'admin',
                'issuedAt' => '2026-12-01T10:00:00+00:00',
                'renewals' => ['2026-12-15T10:00:00+00:00'],
            ],
            (new PersonalTokenGrantView())->describe('17', $record)
        );
    }

    public function testAnEmptyRecordIsDescribedAsUnreadable(): void
    {
        $described = (new PersonalTokenGrantView())->describe('9', []);

        $this->assertSame('9', $described['tokenId']);
        $this->assertNull($described['label']);
        $this->assertNull($described['grant']);
        $this->assertFalse($described['readable']);
        $this->assertNull($described['issuedBy']);
        $this->assertNull($described['issuedAt']);
        $this->assertSame([], $described['renewals']);
    }

    public function testAGrantThatIsNotAnArrayIsUnreadable(): void
    {
        $described = (new PersonalTokenGrantView())->describe('9', ['grant' => '{"scopes":[]}']);

        $this->assertNull($described['grant']);
        $this->assertFalse($described['readable']);
    }

    public function testTheActorIdFollowsTheTokenId(): void
    {
        $view = new PersonalTokenGrantView();

        $this->assertNotSame($view->describe('1', [])['actorVia'], $view->describe('2', [])['actorVia']);
        $this->assertStringEndsWith('2', $view->describe('2', [])['actorVia']);
    }
}
