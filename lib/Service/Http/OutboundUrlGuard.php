<?php

/**
 * OpenRegister Outbound URL Guard
 *
 * The address rules every server-side request to a user-supplied URL passes:
 * webhook deliveries and harvest fetches. Moved out of WebhookService so both
 * apply one policy, with the same refusal messages.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Http
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-sync-harvesting/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Http;

use OCA\OpenRegister\Kernel\Contracts\OutboundAddressesInterface;
use OCA\OpenRegister\Service\Security\SafeFetchUrl;
use RuntimeException;

/**
 * Refuses an outbound URL whose scheme is not http(s) or whose host reaches an internal address.
 *
 * Rules:
 *  - Only http/https schemes are permitted, and a host is required.
 *  - Every A and AAAA record of the host is checked; a host that does not
 *    resolve is refused (the client resolves again when it connects).
 *  - IPv4: loopback, RFC-1918 and link-local (which holds the cloud metadata
 *    address) are refused with their own label.
 *  - IPv6: loopback, unspecified, unique-local, link-local, documentation and
 *    IPv4-mapped are refused with their own label.
 *  - Anything else {@see OutboundAddressesInterface::isInternal()} calls internal is
 *    refused as `reserved`.
 *
 * The caller checks every redirect hop through the same method.
 */
class OutboundUrlGuard {

	/**
	 * The IPv4 ranges an outbound request may not reach: the refusal label, the netmask and the network.
	 *
	 * @var array<int, array{0: string, 1: int, 2: int}>
	 */
	private const BLOCKED_IPV4_RANGES = [
		['loopback', 0xFF000000, 0x7F000000],
		['RFC-1918', 0xFF000000, 0x0A000000],
		['RFC-1918', 0xFFF00000, 0xAC100000],
		['RFC-1918', 0xFFFF0000, 0xC0A80000],
		['link-local/metadata', 0xFFFF0000, 0xA9FE0000],
	];

	/**
	 * The first twelve bytes of an IPv4-mapped IPv6 address (`::ffff:0:0/96`).
	 */
	private const IPV4_MAPPED_PREFIX = "\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\xff\xff";

	/**
	 * Single refused IPv6 addresses, packed, by label.
	 */
	private const IPV6_FIXED = [
		"\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x01" => 'loopback',
		"\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00" => 'unspecified',
	];

	/**
	 * Refused IPv6 ranges: the masked leading bytes, the mask and the label, checked in order.
	 */
	private const IPV6_PREFIXES = [
		["\xfc", "\xfe", 'unique-local'],
		["\xfe\x80", "\xff\xc0", 'link-local'],
		["\x20\x01\x0d\xb8", "\xff\xff\xff\xff", 'documentation'],
	];

	/**
	 * Resolves hosts and classifies addresses.
	 *
	 * @var OutboundAddressesInterface
	 */
	private readonly OutboundAddressesInterface $addresses;

	/**
	 * Constructor.
	 *
	 * @param OutboundAddressesInterface|null $addresses Resolves hosts and classifies addresses; the Kernel guard when null.
	 * @param string                          $label     How refusal messages name the URL ("Webhook target URL").
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) SafeFetchUrl hands out the Kernel address guard, so this class names only its contract.
	 */
	public function __construct(
		?OutboundAddressesInterface $addresses = null,
		private readonly string $label = 'Target URL',
	) {
		$this->addresses = $addresses ?? SafeFetchUrl::addressGuard();
	}//end __construct()

	/**
	 * Refuse a URI that breaks the rules above.
	 *
	 * @param string $uri          Full request URI.
	 * @param bool   $allowPrivate Skip the address checks (scheme and host stay enforced).
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the URI is refused.
	 *
	 * @spec openspec/specs/data-sync-harvesting/spec.md
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The flag is the per-hook allowPrivateTargets opt-in.
	 */
	public function assertSafe(string $uri, bool $allowPrivate = false): void {
		$this->checkedAddresses(uri: $uri, allowPrivate: $allowPrivate);
	}//end assertSafe()

	/**
	 * Refuse a URI that breaks the rules above, and return the addresses its host was checked at.
	 *
	 * The client resolves the host again when it connects, so a caller that
	 * must reach only the checked addresses pins the connection to these
	 * ({@see self::pinnedResolve()}).
	 *
	 * @param string $uri          Full request URI.
	 * @param bool   $allowPrivate Skip the address checks (scheme and host stay enforced).
	 *
	 * @return list<string> The checked addresses; empty when $allowPrivate skipped the check.
	 *
	 * @throws RuntimeException When the URI is refused.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The flag is the per-hook allowPrivateTargets opt-in.
	 */
	public function checkedAddresses(string $uri, bool $allowPrivate = false): array {
		$host = $this->checkedHost(uri: $uri);
		if ($allowPrivate === true) {
			return [];
		}

		return $this->checkedHostAddresses(host: $host);
	}//end checkedAddresses()

	/**
	 * The lower-cased host of a URI whose scheme is http(s) and that names a host.
	 *
	 * @param string $uri Full request URI.
	 *
	 * @return string The host.
	 *
	 * @throws RuntimeException When the URI is unparseable, not http(s) or has no host.
	 */
	private function checkedHost(string $uri): string {
		$parsed = parse_url($uri);
		if ($parsed === false) {
			throw new RuntimeException($this->label . ' is not parseable');
		}

		$this->assertHttpScheme(scheme: strtolower($parsed['scheme'] ?? ''));
		$host = strtolower($parsed['host'] ?? '');
		if ($host === '') {
			throw new RuntimeException($this->label . ' is missing a host');
		}

		return $host;
	}//end checkedHost()

	/**
	 * Refuse a scheme other than http or https.
	 *
	 * @param string $scheme The lower-cased URI scheme.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the scheme is neither http nor https.
	 */
	private function assertHttpScheme(string $scheme): void {
		if (in_array($scheme, ['http', 'https'], true) === false) {
			throw new RuntimeException(
				$this->label . ' must use http or https scheme; got "' . $scheme . '"'
			);
		}
	}//end assertHttpScheme()

	/**
	 * Every address of a host, once none of them is blocked.
	 *
	 * @param string $host The host.
	 *
	 * @return list<string> The addresses.
	 *
	 * @throws RuntimeException When the host does not resolve or reaches a blocked address.
	 */
	private function checkedHostAddresses(string $host): array {
		$addresses = $this->addresses->addressesOf(host: $host);
		if (empty($addresses) === true) {
			throw new RuntimeException($this->label . ' host could not be resolved');
		}

		foreach ($addresses as $address) {
			$reason = $this->blockedAddressReason(address: $address);
			if ($reason !== null) {
				throw new RuntimeException(
					$this->label . ' resolves to a blocked IP range (' . $reason . ')'
				);
			}
		}

		return array_values($addresses);
	}//end checkedHostAddresses()

	/**
	 * The curl `CURLOPT_RESOLVE` entries that pin a URI's host to the addresses it was checked at.
	 *
	 * An IP-literal host needs no pin, and no addresses (the check was skipped)
	 * pin nothing.
	 *
	 * @param string       $uri       The request URI.
	 * @param list<string> $addresses The checked addresses ({@see self::checkedAddresses()}).
	 *
	 * @return list<string> One `host:port:addr[,addr]` entry (IPv6 in brackets), or none.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function pinnedResolve(string $uri, array $addresses): array {
		$parsed = parse_url($uri);
		if ($parsed === false) {
			$parsed = [];
		}

		$host = strtolower((string)($parsed['host'] ?? ''));
		if (self::needsPin(host: $host, addresses: $addresses) === false) {
			return [];
		}

		return [$host . ':' . self::portOf(parsed: $parsed) . ':' . self::pinList(addresses: $addresses)];
	}//end pinnedResolve()

	/**
	 * Whether a host is pinned: it is named, was checked at some address and is no IP literal.
	 *
	 * @param string       $host      The lower-cased host.
	 * @param list<string> $addresses The checked addresses.
	 *
	 * @return bool
	 */
	private static function needsPin(string $host, array $addresses): bool {
		return $host !== '' && $addresses !== []
			&& filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) === false;
	}//end needsPin()

	/**
	 * The port of a parsed URI, or the default port of its scheme (443 for https, else 80).
	 *
	 * @param array<string, mixed> $parsed The parse_url() parts.
	 *
	 * @return int
	 */
	private static function portOf(array $parsed): int {
		$port = (int)($parsed['port'] ?? 0);
		if ($port !== 0) {
			return $port;
		}

		if (strtolower((string)($parsed['scheme'] ?? '')) === 'https') {
			return 443;
		}

		return 80;
	}//end portOf()

	/**
	 * The addresses of one pin, comma separated, an IPv6 address in brackets.
	 *
	 * @param list<string> $addresses The checked addresses.
	 *
	 * @return string
	 */
	private static function pinList(array $addresses): string {
		$pinned = [];
		foreach ($addresses as $address) {
			if (str_contains($address, ':') === true) {
				$address = '[' . $address . ']';
			}

			$pinned[] = $address;
		}

		return implode(',', $pinned);
	}//end pinList()

	/**
	 * Whether a host resolves to an internal address.
	 *
	 * @param string $host The host.
	 *
	 * @return bool True when any of its addresses is refused.
	 *
	 * @spec openspec/specs/data-sync-harvesting/spec.md
	 */
	public function isPrivateHost(string $host): bool {
		if ($host === '') {
			return false;
		}

		foreach ($this->addresses->addressesOf(host: $host) as $address) {
			if ($this->blockedAddressReason(address: $address) !== null) {
				return true;
			}
		}

		return false;
	}//end isPrivateHost()

	/**
	 * The refusal label for one resolved address, or null when it is allowed.
	 *
	 * @param string $address An IPv4 or IPv6 address.
	 *
	 * @return string|null The label, or null.
	 *
	 * @spec openspec/specs/data-sync-harvesting/spec.md
	 */
	public function blockedAddressReason(string $address): ?string {
		$reason = $this->blockedIpv4Reason(ip: $address);
		if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false) {
			$reason = $this->blockedIpv6Reason(ip: $address);
		}

		if ($reason === null && $this->addresses->isInternal(ipAddress: $address) === true) {
			$reason = 'reserved';
		}

		return $reason;
	}//end blockedAddressReason()

	/**
	 * The refusal label for an IPv6 address, or null when it is not in a listed range.
	 *
	 * @param string $ip IPv6 address (no brackets).
	 *
	 * @return string|null The label, or null.
	 *
	 * @spec openspec/specs/data-sync-harvesting/spec.md
	 * @SuppressWarnings(PHPMD.ErrorControlOperator) An invalid address answers false and is checked; @ silences its warning.
	 */
	public function blockedIpv6Reason(string $ip): ?string {
		$bin = @inet_pton($ip);
		if ($bin === false || strlen($bin) !== 16) {
			return null;
		}

		if (substr($bin, 0, 12) === self::IPV4_MAPPED_PREFIX) {
			return $this->mappedIpv4Reason(embedded: substr($bin, 12, 4));
		}

		return self::ipv6RangeLabel(bin: $bin);
	}//end blockedIpv6Reason()

	/**
	 * The label of the listed IPv6 range a packed address lies in, or null.
	 *
	 * @param string $bin The 16 bytes of an IPv6 address.
	 *
	 * @return string|null The label, or null.
	 */
	private static function ipv6RangeLabel(string $bin): ?string {
		if (isset(self::IPV6_FIXED[$bin]) === true) {
			return self::IPV6_FIXED[$bin];
		}

		foreach (self::IPV6_PREFIXES as [$prefix, $mask, $label]) {
			if ((substr($bin, 0, strlen($mask)) & $mask) === $prefix) {
				return $label;
			}
		}

		return null;
	}//end ipv6RangeLabel()

	/**
	 * The label for an IPv4-mapped IPv6 address: the mapped form is always refused.
	 *
	 * @param string $embedded The four bytes of the embedded IPv4 address.
	 *
	 * @return string The label.
	 */
	private function mappedIpv4Reason(string $embedded): string {
		$embeddedIpv4 = inet_ntop($embedded);
		$reason       = null;
		if ($embeddedIpv4 !== false) {
			$reason = $this->blockedIpv4Reason(ip: $embeddedIpv4);
		}

		$labels = [
			'loopback' => 'IPv4-mapped loopback',
			'RFC-1918' => 'IPv4-mapped RFC-1918',
			'link-local/metadata' => 'IPv4-mapped link-local/metadata',
		];

		return ($labels[$reason] ?? 'IPv4-mapped');
	}//end mappedIpv4Reason()

	/**
	 * The refusal label for an IPv4 address, or null when it is not in a listed range.
	 *
	 * @param string $ip IPv4 address.
	 *
	 * @return string|null `loopback`, `RFC-1918` or `link-local/metadata`, or null.
	 *
	 * @spec openspec/specs/data-sync-harvesting/spec.md
	 */
	public function blockedIpv4Reason(string $ip): ?string {
		$longIp = ip2long($ip);
		if ($longIp === false) {
			return null;
		}

		foreach (self::BLOCKED_IPV4_RANGES as [$label, $mask, $network]) {
			if (($longIp & $mask) === $network) {
				return $label;
			}
		}

		return null;
	}//end blockedIpv4Reason()
}//end class
