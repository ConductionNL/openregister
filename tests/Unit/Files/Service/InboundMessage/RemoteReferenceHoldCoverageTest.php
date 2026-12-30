<?php

/**
 * RemoteReferenceHold: local references stay, and a message of only a head keeps its styles.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\InboundMessage
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\InboundMessage;

use OCA\OpenRegister\Files\Service\InboundMessage\RemoteReferenceHold;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Files\Service\InboundMessage\RemoteReferenceHold::class)]
class RemoteReferenceHoldCoverageTest extends TestCase {

	/**
	 * A srcset of only embedded images is not remote and stays.
	 *
	 * @return void
	 */
	public function testALocalSrcsetStays(): void {
		$held = (new RemoteReferenceHold())->apply(html: '<p><img srcset="cid:a 1x, cid:b 2x"></p>', allowRemote: false);

		$this->assertSame(0, $held['held']);
		$this->assertStringContainsString('srcset="cid:a 1x, cid:b 2x"', $held['html']);
	}//end testALocalSrcsetStays()

	/**
	 * A head-only message has no body: its head styles are kept, local urls untouched and remote ones held.
	 *
	 * @return void
	 */
	public function testAHeadOnlyMessageKeepsItsStyles(): void {
		$html = '<html><head><style>p{background:url(cid:x)} a{background:url(https://t.example/a.png)}</style></head></html>';

		$held = (new RemoteReferenceHold())->apply(html: $html, allowRemote: false);

		$this->assertSame(1, $held['held']);
		$this->assertSame('<style>p{background:url(cid:x)} a{background:url()}</style>', $held['html']);
	}//end testAHeadOnlyMessageKeepsItsStyles()

	/**
	 * A local url in an inline style stays while a remote one is held.
	 *
	 * @return void
	 */
	public function testInlineStyleKeepsLocalUrls(): void {
		$html = '<div style="background:url(cid:logo); border-image:url(https://t.example/b.png)">x</div>';

		$held = (new RemoteReferenceHold())->apply(html: $html, allowRemote: false);

		$this->assertSame(1, $held['held']);
		$this->assertStringContainsString('url(cid:logo)', $held['html']);
		$this->assertStringNotContainsString('t.example', $held['html']);
	}//end testInlineStyleKeepsLocalUrls()
}//end class
