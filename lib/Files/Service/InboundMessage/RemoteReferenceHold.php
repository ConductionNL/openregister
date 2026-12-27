<?php

/**
 * Holds the remote references of an inbound message's HTML until the reader allows them.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service\InboundMessage
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\InboundMessage;

use DOMAttr;
use DOMDocument;
use DOMElement;
use DOMXPath;

/**
 * Makes an inbound message's HTML safe to show and, unless allowed, free of remote references.
 *
 * Always removed: scripts, frames, objects, forms, `<base>`, `<link>`, `<meta>`, event
 * handler attributes and `javascript:` links. Held unless allowed: every `src`, `srcset`,
 * `background`, `poster` and `data` attribute and every CSS `url()` that points outside the
 * message (anything but `data:` and `cid:`), so a tracking pixel does not fire on opening.
 *
 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-content-does-not-leave-to-an-unverified-address-or-fetch-remote-references-unasked-req-ihc-004
 */
final class RemoteReferenceHold {

	/**
	 * Elements that are dropped with their content.
	 *
	 * @var list<string>
	 */
	private const DROPPED = [
		'script', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet',
		'form', 'base', 'link', 'meta', 'noscript', 'template',
	];

	/**
	 * Attributes that fetch what they name.
	 *
	 * @var list<string>
	 */
	private const FETCHING = ['src', 'srcset', 'background', 'poster', 'data', 'dynsrc', 'lowsrc', 'xlink:href'];

	/**
	 * Clean the HTML; hold its remote references unless `$allowRemote`.
	 *
	 * @param string $html        The message's `text/html` part.
	 * @param bool   $allowRemote Whether the reader allowed remote references for this message.
	 *
	 * @return array{html: string, held: int} The cleaned body markup and the number of references held.
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-content-does-not-leave-to-an-unverified-address-or-fetch-remote-references-unasked-req-ihc-004
	 */
	public function apply(string $html, bool $allowRemote): array {
		if (trim($html) === '') {
			return ['html' => '', 'held' => 0];
		}

		$document = new DOMDocument();
		$previous = libxml_use_internal_errors(true);
		$document->loadHTML('<?xml encoding="UTF-8"?>' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
		libxml_clear_errors();
		libxml_use_internal_errors($previous);

		$xpath = new DOMXPath($document);
		$this->dropElements(xpath: $xpath);

		$held = 0;
		foreach ($this->nodes(xpath: $xpath, query: '//*') as $element) {
			if ($element instanceof DOMElement) {
				$held += $this->cleanElement(element: $element, allowRemote: $allowRemote);
			}
		}

		return ['html' => $this->bodyMarkup(document: $document), 'held' => $held];
	}//end apply()

	/**
	 * Whether a reference leaves the message.
	 *
	 * @param string $value An attribute value or a CSS url.
	 *
	 * @return bool True for anything but an empty value, a fragment, `data:` and `cid:`.
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-content-does-not-leave-to-an-unverified-address-or-fetch-remote-references-unasked-req-ihc-004
	 */
	public static function isRemote(string $value): bool {
		$value = strtolower(trim($value, " \t\n\r\0\x0B'\""));
		if ($value === '' || str_starts_with($value, '#') === true) {
			return false;
		}

		return str_starts_with($value, 'data:') === false && str_starts_with($value, 'cid:') === false;
	}//end isRemote()

	/**
	 * Remove the elements that never render in the viewer.
	 *
	 * @param DOMXPath $xpath The document's xpath.
	 *
	 * @return void
	 */
	private function dropElements(DOMXPath $xpath): void {
		$query = '//' . implode(' | //', self::DROPPED);
		foreach ($this->nodes(xpath: $xpath, query: $query) as $node) {
			$node->parentNode?->removeChild($node);
		}
	}//end dropElements()

	/**
	 * The nodes a query finds, as a list that survives removing them.
	 *
	 * @param DOMXPath $xpath The document's xpath.
	 * @param string   $query The query.
	 *
	 * @return list<\DOMNode>
	 */
	private function nodes(DOMXPath $xpath, string $query): array {
		$found = $xpath->query($query);
		if ($found === false) {
			return [];
		}

		return array_values(iterator_to_array($found));
	}//end nodes()

	/**
	 * Strip one element's active attributes and hold its remote ones.
	 *
	 * @param DOMElement $element     The element.
	 * @param bool       $allowRemote Whether remote references stay.
	 *
	 * @return int The references held on this element.
	 */
	private function cleanElement(DOMElement $element, bool $allowRemote): int {
		$held = 0;
		foreach (iterator_to_array($element->attributes) as $attribute) {
			if ($attribute instanceof DOMAttr === true) {
				$held += $this->cleanAttribute(element: $element, attribute: $attribute, allowRemote: $allowRemote);
			}
		}

		if (strtolower($element->nodeName) === 'a' && $element->hasAttribute('href') === true) {
			$element->setAttribute('target', '_blank');
			$element->setAttribute('rel', 'noopener noreferrer');
		}

		if ($allowRemote === false && strtolower($element->nodeName) === 'style') {
			[$css, $count] = $this->holdCssUrls(css: (string) $element->textContent);
			$element->textContent = (preg_replace('/@import[^;]*;?/i', '', $css) ?? '');
			$held += $count;
		}

		return $held;
	}//end cleanElement()

	/**
	 * Strip an active attribute; hold a remote one unless allowed.
	 *
	 * @param DOMElement $element     The element.
	 * @param DOMAttr    $attribute   One of its attributes.
	 * @param bool       $allowRemote Whether remote references stay.
	 *
	 * @return int The references held by this attribute.
	 */
	private function cleanAttribute(DOMElement $element, DOMAttr $attribute, bool $allowRemote): int {
		$name  = strtolower($attribute->nodeName);
		$value = (string) $attribute->value;
		if ($this->isActive(name: $name, value: $value) === true) {
			$element->removeAttribute($attribute->nodeName);
			return 0;
		}

		if ($allowRemote === true) {
			return 0;
		}

		return $this->holdAttribute(element: $element, attribute: $attribute);
	}//end cleanAttribute()

	/**
	 * Whether an attribute runs script: an event handler, a ping or a script link.
	 *
	 * @param string $name  The attribute name, lower case.
	 * @param string $value Its value.
	 *
	 * @return bool
	 */
	private function isActive(string $name, string $value): bool {
		return str_starts_with($name, 'on') === true || $name === 'ping' || $this->isScriptLink(name: $name, value: $value) === true;
	}//end isActive()

	/**
	 * Hold a remote reference of an attribute: remove a remote fetch, rewrite the URLs of a style.
	 *
	 * @param DOMElement $element   The element.
	 * @param DOMAttr    $attribute One of its attributes.
	 *
	 * @return int The references held by this attribute.
	 */
	private function holdAttribute(DOMElement $element, DOMAttr $attribute): int {
		$name  = strtolower($attribute->nodeName);
		$value = (string) $attribute->value;
		if ($this->isFetching(element: $element, name: $name) === true && $this->fetchesRemote(name: $name, value: $value) === true) {
			$element->removeAttribute($attribute->nodeName);
			return 1;
		}

		if ($name !== 'style') {
			return 0;
		}

		[$style, $count] = $this->holdCssUrls(css: $value);
		$element->setAttribute('style', $style);
		return $count;
	}//end holdAttribute()

	/**
	 * Whether an attribute makes the element fetch what it names.
	 *
	 * @param DOMElement $element The element.
	 * @param string     $name    The attribute name, lower case.
	 *
	 * @return bool
	 */
	private function isFetching(DOMElement $element, string $name): bool {
		if (in_array($name, self::FETCHING, true) === true) {
			return true;
		}

		// SVG's image, use and feImage fetch their href.
		return $name === 'href' && in_array(strtolower($element->nodeName), ['image', 'use', 'feimage'], true) === true;
	}//end isFetching()

	/**
	 * Whether a link-like attribute runs script.
	 *
	 * @param string $name  The attribute name, lower case.
	 * @param string $value Its value.
	 *
	 * @return bool
	 */
	private function isScriptLink(string $name, string $value): bool {
		if (in_array($name, ['href', 'src', 'action', 'formaction', 'xlink:href'], true) === false) {
			return false;
		}

		$compact = strtolower(preg_replace('/[\s\x00-\x1F]+/', '', $value) ?? '');
		return str_starts_with($compact, 'javascript:') === true || str_starts_with($compact, 'vbscript:') === true;
	}//end isScriptLink()

	/**
	 * Whether a fetching attribute names a remote resource.
	 *
	 * @param string $name  The attribute name, lower case.
	 * @param string $value Its value.
	 *
	 * @return bool
	 */
	private function fetchesRemote(string $name, string $value): bool {
		if ($name !== 'srcset') {
			return self::isRemote(value: $value);
		}

		foreach (explode(',', $value) as $candidate) {
			$url = preg_split('/\s+/', trim($candidate))[0] ?? '';
			if (self::isRemote(value: $url) === true) {
				return true;
			}
		}

		return false;
	}//end fetchesRemote()

	/**
	 * Replace every remote CSS `url()` with an empty one.
	 *
	 * @param string $css The CSS.
	 *
	 * @return array{0: string, 1: int} The CSS and the number of urls held.
	 */
	private function holdCssUrls(string $css): array {
		$count  = 0;
		$result = preg_replace_callback(
			'/url\(\s*([^)]*)\)/i',
			static function (array $match) use (&$count): string {
				if (self::isRemote(value: $match[1]) === false) {
					return $match[0];
				}

				$count++;
				return 'url()';
			},
			$css
		);

		return [$result ?? '', $count];
	}//end holdCssUrls()

	/**
	 * The markup inside `<body>`, the `<style>` elements of `<head>` first.
	 *
	 * @param DOMDocument $document The cleaned document.
	 *
	 * @return string
	 */
	private function bodyMarkup(DOMDocument $document): string {
		$markup = '';
		foreach ($document->getElementsByTagName('style') as $style) {
			if ($style->parentNode !== null && strtolower($style->parentNode->nodeName) === 'head') {
				$markup .= $document->saveHTML($style);
			}
		}

		$body = $document->getElementsByTagName('body')->item(0);
		if ($body === null) {
			return $markup;
		}

		foreach ($body->childNodes as $child) {
			$markup .= $document->saveHTML($child);
		}

		return $markup;
	}//end bodyMarkup()
}//end class
