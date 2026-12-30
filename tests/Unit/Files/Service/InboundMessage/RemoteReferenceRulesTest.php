<?php

/**
 * Tests for the rules that decide whether an inbound message's reference is remote, fetches or runs script.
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
 *
 * @spec openspec/specs/instance-hardening/spec.md#requirement-content-does-not-leave-to-an-unverified-address-or-fetch-remote-references-unasked-req-ihc-004
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\InboundMessage;

use DOMDocument;
use DOMElement;
use OCA\OpenRegister\Files\Service\InboundMessage\RemoteReferenceRules;
use PHPUnit\Framework\TestCase;

/**
 * Tests for RemoteReferenceRules.
 */
class RemoteReferenceRulesTest extends TestCase {

	/**
	 * The rules under test.
	 *
	 * @var RemoteReferenceRules
	 */
	private RemoteReferenceRules $rules;

	/**
	 * Build the rules.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->rules = new RemoteReferenceRules();
	}//end setUp()

	/**
	 * An element with this name.
	 *
	 * @param string $name The element name.
	 *
	 * @return DOMElement The element.
	 */
	private function element(string $name): DOMElement {
		return (new DOMDocument())->createElement($name);
	}//end element()

	/**
	 * Anything but an empty value, a fragment, `data:` and `cid:` is remote, quoted or not.
	 *
	 * @return void
	 */
	public function testOnlyDataCidAndFragmentsStayInsideTheMessage(): void {
		$this->assertTrue(condition: $this->rules->isRemote(value: 'https://x.example/a.png'));
		$this->assertTrue(condition: $this->rules->isRemote(value: " '//x.example/a.png' "));
		$this->assertFalse(condition: $this->rules->isRemote(value: 'CID:part1@mail'));
		$this->assertFalse(condition: $this->rules->isRemote(value: 'data:image/png;base64,AA'));
		$this->assertFalse(condition: $this->rules->isRemote(value: '#section'));
		$this->assertFalse(condition: $this->rules->isRemote(value: '""'));
	}//end testOnlyDataCidAndFragmentsStayInsideTheMessage()

	/**
	 * The fetching attributes fetch on any element; `href` fetches only on SVG's image, use and feImage.
	 *
	 * @return void
	 */
	public function testHrefFetchesOnlyOnSvgImageUseAndFeImage(): void {
		$this->assertTrue(condition: $this->rules->isFetching(element: $this->element(name: 'img'), name: 'src'));
		$this->assertTrue(condition: $this->rules->isFetching(element: $this->element(name: 'video'), name: 'poster'));
		$this->assertTrue(condition: $this->rules->isFetching(element: $this->element(name: 'image'), name: 'href'));
		$this->assertTrue(condition: $this->rules->isFetching(element: $this->element(name: 'feImage'), name: 'href'));
		$this->assertFalse(condition: $this->rules->isFetching(element: $this->element(name: 'a'), name: 'href'));
		$this->assertFalse(condition: $this->rules->isFetching(element: $this->element(name: 'img'), name: 'alt'));
	}//end testHrefFetchesOnlyOnSvgImageUseAndFeImage()

	/**
	 * A `javascript:` or `vbscript:` value is a script link on link-like attributes only, even when obfuscated.
	 *
	 * @return void
	 */
	public function testScriptLinksAreFoundThroughWhitespaceAndCase(): void {
		$this->assertTrue(condition: $this->rules->isScriptLink(name: 'href', value: "Java\tScript:alert(1)"));
		$this->assertTrue(condition: $this->rules->isScriptLink(name: 'formaction', value: 'vbscript:x'));
		$this->assertTrue(condition: $this->rules->isScriptLink(name: 'xlink:href', value: " javascript:\x01x"));
		$this->assertFalse(condition: $this->rules->isScriptLink(name: 'title', value: 'javascript:x'));
		$this->assertFalse(condition: $this->rules->isScriptLink(name: 'href', value: 'https://x.example/'));
	}//end testScriptLinksAreFoundThroughWhitespaceAndCase()

	/**
	 * A `srcset` is remote when any of its candidates is; other attributes are judged as one value.
	 *
	 * @return void
	 */
	public function testASrcsetIsRemoteWhenAnyCandidateIs(): void {
		$this->assertTrue(condition: $this->rules->fetchesRemote(name: 'srcset', value: 'cid:a 1x, https://x.example/b.png 2x'));
		$this->assertFalse(condition: $this->rules->fetchesRemote(name: 'srcset', value: 'cid:a 1x, #frag 2x'));
		$this->assertTrue(condition: $this->rules->fetchesRemote(name: 'src', value: 'http://x.example/c.png'));
		$this->assertFalse(condition: $this->rules->fetchesRemote(name: 'src', value: 'cid:c'));
	}//end testASrcsetIsRemoteWhenAnyCandidateIs()

	/**
	 * Remote CSS urls become `url()` and are counted; local ones stay as they are.
	 *
	 * @return void
	 */
	public function testRemoteCssUrlsAreEmptiedAndCounted(): void {
		[$css, $count] = $this->rules->holdCssUrls(
			css: 'a{background:url("https://x.example/p.gif")} b{background:URL( cid:logo )} c{background:url(//t.example/q)}'
		);

		$this->assertSame(expected: 'a{background:url()} b{background:URL( cid:logo )} c{background:url()}', actual: $css);
		$this->assertSame(expected: 2, actual: $count);
	}//end testRemoteCssUrlsAreEmptiedAndCounted()
}//end class
