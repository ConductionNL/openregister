<?php

/**
 * The URL rules of an inbound message's HTML: which references leave the message,
 * which link runs script, and how remote CSS urls are emptied.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\InboundMessage;

use OCA\OpenRegister\Files\Service\InboundMessage\RemoteUrls;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(RemoteUrls::class)]
final class RemoteUrlsTest extends TestCase {

	/**
	 * References and whether they leave the message.
	 *
	 * @return array<string, array{string, bool}>
	 */
	public static function references(): array {
		return [
			'https url'            => ['https://tracker.example/p.gif', true],
			'protocol-relative'    => ['//tracker.example/p.gif', true],
			'quoted, padded url'   => ["  'http://x.example/a.png' ", true],
			'empty'                => ['', false],
			'fragment'             => ['#section', false],
			'inline data'          => ['DATA:image/png;base64,AAAA', false],
			'attachment by cid'    => ['cid:part1@message', false],
		];
	}//end references()

	/**
	 * Only empty values, fragments, data: and cid: stay inside the message.
	 *
	 * @param string $value  The reference.
	 * @param bool   $remote Whether it is remote.
	 *
	 * @return void
	 */
	#[DataProvider('references')]
	public function testOnlyInlineReferencesStayInside(string $value, bool $remote): void {
		$this->assertSame($remote, (new RemoteUrls())->isRemote(value: $value));
	}//end testOnlyInlineReferencesStayInside()

	/**
	 * A javascript: or vbscript: link runs script, even split by whitespace or control bytes,
	 * but only on a link-like attribute.
	 *
	 * @return void
	 */
	public function testScriptLinksAreRecognisedOnLinkAttributesOnly(): void {
		$urls = new RemoteUrls();

		$this->assertTrue($urls->isScriptLink(name: 'href', value: 'javascript:alert(1)'));
		$this->assertTrue($urls->isScriptLink(name: 'formaction', value: " java\tscript:alert(1)"));
		$this->assertTrue($urls->isScriptLink(name: 'src', value: "VBScript\x01:msgbox"));
		$this->assertFalse($urls->isScriptLink(name: 'href', value: 'https://example.org/'));
		$this->assertFalse($urls->isScriptLink(name: 'title', value: 'javascript:alert(1)'));
	}//end testScriptLinksAreRecognisedOnLinkAttributesOnly()

	/**
	 * A srcset fetches remotely when any of its candidates does.
	 *
	 * @return void
	 */
	public function testASrcsetIsRemoteWhenAnyCandidateIs(): void {
		$urls = new RemoteUrls();

		$this->assertTrue($urls->fetchesRemote(name: 'srcset', value: 'cid:a 1x, https://x.example/b.png 2x'));
		$this->assertFalse($urls->fetchesRemote(name: 'srcset', value: 'cid:a 1x, #b 2x'));
		// A data: candidate holds a comma, so it splits the srcset and its tail counts as remote.
		$this->assertTrue($urls->fetchesRemote(name: 'srcset', value: 'data:image/png;base64,AA 1x'));
		$this->assertTrue($urls->fetchesRemote(name: 'src', value: 'https://x.example/b.png'));
		$this->assertFalse($urls->fetchesRemote(name: 'src', value: 'cid:a'));
	}//end testASrcsetIsRemoteWhenAnyCandidateIs()

	/**
	 * Remote CSS urls are emptied and counted; inline ones are kept.
	 *
	 * @return void
	 */
	public function testRemoteCssUrlsAreEmptiedAndCounted(): void {
		$css = 'a{background:url("https://x.example/a.png")} b{background:URL( cid:part )} c{background:url(//y.example/c.png)}';

		[$held, $count] = (new RemoteUrls())->holdCssUrls(css: $css);

		$this->assertSame('a{background:url()} b{background:URL( cid:part )} c{background:url()}', $held);
		$this->assertSame(2, $count);
	}//end testRemoteCssUrlsAreEmptiedAndCounted()
}//end class
