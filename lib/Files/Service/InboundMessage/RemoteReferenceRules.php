<?php

/**
 * The rules that decide whether an inbound message's reference is remote, fetches or runs script.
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

use DOMElement;

/**
 * Pure checks over one attribute or one piece of CSS, used by RemoteReferenceHold.
 *
 * A reference is remote when it is anything but empty, a fragment, `data:` or `cid:`. A fetching
 * attribute is one that makes the element load what it names, and a script link is a
 * `javascript:` or `vbscript:` value on a link-like attribute.
 *
 * @spec openspec/specs/instance-hardening/spec.md#requirement-content-does-not-leave-to-an-unverified-address-or-fetch-remote-references-unasked-req-ihc-004
 */
final class RemoteReferenceRules {

	/**
	 * Attributes that fetch what they name.
	 *
	 * @var list<string>
	 */
	private const FETCHING = ['src', 'srcset', 'background', 'poster', 'data', 'dynsrc', 'lowsrc', 'xlink:href'];

	/**
	 * Whether a reference leaves the message.
	 *
	 * @param string $value An attribute value or a CSS url.
	 *
	 * @return bool True for anything but an empty value, a fragment, `data:` and `cid:`.
	 *
	 * @spec openspec/specs/instance-hardening/spec.md#requirement-content-does-not-leave-to-an-unverified-address-or-fetch-remote-references-unasked-req-ihc-004
	 */
	public function isRemote(string $value): bool {
		$value = strtolower(trim($value, " \t\n\r\0\x0B'\""));
		if ($value === '' || str_starts_with($value, '#') === true) {
			return false;
		}

		return str_starts_with($value, 'data:') === false && str_starts_with($value, 'cid:') === false;
	}//end isRemote()

	/**
	 * Whether an attribute makes the element fetch what it names.
	 *
	 * @param DOMElement $element The element.
	 * @param string     $name    The attribute name, lower case.
	 *
	 * @spec openspec/specs/instance-hardening/spec.md#requirement-content-does-not-leave-to-an-unverified-address-or-fetch-remote-references-unasked-req-ihc-004
	 *
	 * @return bool
	 */
	public function isFetching(DOMElement $element, string $name): bool {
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
	 * @spec openspec/specs/instance-hardening/spec.md#requirement-content-does-not-leave-to-an-unverified-address-or-fetch-remote-references-unasked-req-ihc-004
	 *
	 * @return bool
	 */
	public function isScriptLink(string $name, string $value): bool {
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
	 * @spec openspec/specs/instance-hardening/spec.md#requirement-content-does-not-leave-to-an-unverified-address-or-fetch-remote-references-unasked-req-ihc-004
	 *
	 * @return bool
	 */
	public function fetchesRemote(string $name, string $value): bool {
		if ($name !== 'srcset') {
			return $this->isRemote(value: $value);
		}

		foreach (explode(',', $value) as $candidate) {
			$url = preg_split('/\s+/', trim($candidate))[0] ?? '';
			if ($this->isRemote(value: $url) === true) {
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
	 * @spec openspec/specs/instance-hardening/spec.md#requirement-content-does-not-leave-to-an-unverified-address-or-fetch-remote-references-unasked-req-ihc-004
	 *
	 * @return array{0: string, 1: int} The CSS and the number of urls held.
	 */
	public function holdCssUrls(string $css): array {
		$count  = 0;
		$result = preg_replace_callback(
			'/url\(\s*([^)]*)\)/i',
			function (array $match) use (&$count): string {
				if ($this->isRemote(value: $match[1]) === false) {
					return $match[0];
				}

				$count++;
				return 'url()';
			},
			$css
		);

		return [$result ?? '', $count];
	}//end holdCssUrls()
}//end class
