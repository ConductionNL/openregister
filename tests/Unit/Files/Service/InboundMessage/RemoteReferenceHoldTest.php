<?php

/**
 * RemoteReferenceHold: an inbound message's HTML is cleaned and its remote references held.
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
use OCA\OpenRegister\Files\Service\InboundMessage\RemoteUrls;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Files\Service\InboundMessage\RemoteReferenceHold
 */
class RemoteReferenceHoldTest extends TestCase {

	/**
	 * A tracking pixel is not in what the viewer renders until the reader allows it.
	 *
	 * @return void
	 */
	public function testATrackingPixelIsHeld(): void {
		$html = '<html><body><p>Hallo</p><img src="https://tracker.example/p.gif?u=1" width="1"></body></html>';

		$held = (new RemoteReferenceHold())->apply(html: $html, allowRemote: false);

		$this->assertSame(1, $held['held']);
		$this->assertStringNotContainsString('tracker.example', $held['html']);
		$this->assertStringContainsString('<p>Hallo</p>', $held['html']);
	}//end testATrackingPixelIsHeld()

	/**
	 * Once allowed, the remote image stays, still without script.
	 *
	 * @return void
	 */
	public function testAnAllowedMessageKeepsItsRemoteImages(): void {
		$html = '<img src="https://cdn.example/logo.png" onerror="alert(1)"><script>alert(2)</script>';

		$shown = (new RemoteReferenceHold())->apply(html: $html, allowRemote: true);

		$this->assertSame(0, $shown['held']);
		$this->assertStringContainsString('https://cdn.example/logo.png', $shown['html']);
		$this->assertStringNotContainsString('onerror', $shown['html']);
		$this->assertStringNotContainsString('alert(2)', $shown['html']);
	}//end testAnAllowedMessageKeepsItsRemoteImages()

	/**
	 * Inline and embedded images are part of the message and are not held.
	 *
	 * @return void
	 */
	public function testInlineImagesAreNotHeld(): void {
		$html = '<img src="cid:logo@x"><img src="data:image/png;base64,AAAA">';

		$shown = (new RemoteReferenceHold())->apply(html: $html, allowRemote: false);

		$this->assertSame(0, $shown['held']);
		$this->assertStringContainsString('cid:logo@x', $shown['html']);
		$this->assertStringContainsString('data:image/png;base64,AAAA', $shown['html']);
	}//end testInlineImagesAreNotHeld()

	/**
	 * CSS backgrounds, srcset, SVG images and stylesheet imports are held as well.
	 *
	 * @return void
	 */
	public function testEveryFetchingReferenceIsHeld(): void {
		$html = '<html><head><style>@import url("https://a.example/x.css"); body{background:url(https://a.example/bg.png)}</style></head>'
			. '<body><div style="background-image: url(\'//b.example/bg.png\')">x</div>'
			. '<img srcset="https://c.example/1.png 1x, data:image/png;base64,AA 2x">'
			. '<table background="http://d.example/t.png"><tr><td>y</td></tr></table>'
			. '<svg><image href="https://e.example/s.png"/></svg></body></html>';

		$shown = (new RemoteReferenceHold())->apply(html: $html, allowRemote: false);

		foreach (['a.example', 'b.example', 'c.example', 'd.example', 'e.example'] as $host) {
			$this->assertStringNotContainsString($host, $shown['html'], $host . ' is still referenced');
		}

		$this->assertGreaterThanOrEqual(5, $shown['held']);
	}//end testEveryFetchingReferenceIsHeld()

	/**
	 * Script, frames, forms and javascript links never render, allowed or not.
	 *
	 * @return void
	 */
	public function testActiveContentIsAlwaysRemoved(): void {
		$html = '<a href="javascript:steal()">a</a><a href="https://example.org/x" ping="https://p.example">b</a>'
			. '<iframe src="https://f.example"></iframe><form action="https://g.example"><input></form>'
			. '<link rel="stylesheet" href="https://h.example/s.css"><meta http-equiv="refresh" content="0;url=https://i.example">'
			. '<div onclick="x()">c</div>';

		$shown = (new RemoteReferenceHold())->apply(html: $html, allowRemote: true);

		foreach (['javascript:', 'p.example', 'f.example', 'g.example', 'h.example', 'i.example', 'onclick'] as $needle) {
			$this->assertStringNotContainsString($needle, $shown['html'], $needle . ' survived');
		}

		$this->assertStringContainsString('href="https://example.org/x"', $shown['html']);
		$this->assertStringContainsString('target="_blank"', $shown['html']);
		$this->assertStringContainsString('rel="noopener noreferrer"', $shown['html']);
	}//end testActiveContentIsAlwaysRemoved()

	/**
	 * An empty body answers nothing held.
	 *
	 * @return void
	 */
	public function testAnEmptyBodyHoldsNothing(): void {
		$this->assertSame(['html' => '', 'held' => 0], (new RemoteReferenceHold())->apply(html: '  ', allowRemote: false));
	}//end testAnEmptyBodyHoldsNothing()

	/**
	 * Only references outside the message count as remote.
	 *
	 * @return void
	 */
	public function testWhatCountsAsRemote(): void {
		$this->assertTrue((new RemoteUrls())->isRemote(value: 'https://x.example/a.png'));
		$this->assertTrue((new RemoteUrls())->isRemote(value: '//x.example/a.png'));
		$this->assertTrue((new RemoteUrls())->isRemote(value: '"http://x.example"'));
		$this->assertFalse((new RemoteUrls())->isRemote(value: 'cid:a@b'));
		$this->assertFalse((new RemoteUrls())->isRemote(value: 'DATA:image/gif;base64,R0'));
		$this->assertFalse((new RemoteUrls())->isRemote(value: '#top'));
		$this->assertFalse((new RemoteUrls())->isRemote(value: ''));
	}//end testWhatCountsAsRemote()
}//end class
