<?php

/**
 * LinkableUrlTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification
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

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification;

use OCA\OpenRegister\Notifications\Service\Notification\LinkableUrl;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Only http, https and mailto addresses may become a notification link.
 */
class LinkableUrlTest extends TestCase
{
    /**
     * @return array<string, array{0: string}>
     */
    public static function acceptedProvider(): array
    {
        return [
            'http'         => ['http://example.com/a?b=1'],
            'https'        => ['https://example.com/path'],
            'upper scheme' => ['HTTPS://example.com/'],
            'mailto'       => ['mailto:someone@example.com'],
        ];
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function refusedProvider(): array
    {
        return [
            'javascript' => ['javascript:alert(1)'],
            'data'       => ['data:text/html;base64,PGI+'],
            'ftp'        => ['ftp://example.com/file'],
            'relative'   => ['/apps/openregister/objects/1'],
            'empty'      => [''],
            'no scheme'  => ['example.com'],
        ];
    }

    #[DataProvider('acceptedProvider')]
    public function testAcceptsLinkableSchemes(string $href): void
    {
        $this->assertTrue((new LinkableUrl())->accepts(href: $href));
    }

    #[DataProvider('refusedProvider')]
    public function testRefusesEverythingElse(string $href): void
    {
        $this->assertFalse((new LinkableUrl())->accepts(href: $href));
    }

    public function testOrNullKeepsAnAcceptedAddressUnchanged(): void
    {
        $this->assertSame('https://example.com/x', (new LinkableUrl())->orNull(href: 'https://example.com/x'));
    }

    public function testOrNullDropsARefusedAddress(): void
    {
        $this->assertNull((new LinkableUrl())->orNull(href: 'javascript:alert(1)'));
    }
}
