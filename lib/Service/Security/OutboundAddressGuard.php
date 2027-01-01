<?php

/**
 * Decides whether an outbound address is internal, in any notation.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Security
 *
 * @author    Conduction.nl <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Security;

use OCA\OpenRegister\Kernel\Contracts\OutboundAddressesInterface;

/**
 * Resolves a host to every address it reaches and classifies those addresses.
 *
 * Every address is normalised before it is classified: an IPv4 address embedded
 * in IPv6 (mapped `::ffff:a.b.c.d`, compatible `::a.b.c.d`, NAT64 `64:ff9b::/96`
 * and 6to4 `2002::/16`) is checked as the IPv4 address it reaches.
 *
 * @spec exclude address classification shared by the outbound URL checks.
 */
class OutboundAddressGuard implements OutboundAddressesInterface {
	/**
	 * How often an empty lookup is asked again before the host counts as unresolved.
	 *
	 * @var int
	 */
	public const LOOKUP_RETRIES = 2;

	/**
	 * The wait before the first retry, in microseconds; the second waits twice as long.
	 *
	 * @var int
	 */
	private const LOOKUP_BACKOFF_MICROSECONDS = 100000;

	/**
	 * The first 12 bytes of the IPv6 forms whose last 4 bytes are an IPv4 address.
	 *
	 * @var array<string>
	 */
	private const EMBEDDED_IPV4_PREFIXES = [
		// IPv4-mapped, ::ffff:0:0/96.
		"\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\xff\xff",
		// IPv4-compatible, ::/96.
		"\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00",
		// NAT64, 64:ff9b::/96.
		"\x00\x64\xff\x9b\x00\x00\x00\x00\x00\x00\x00\x00",
	];

	/**
	 * Every address a host reaches: the host itself when it is a literal,
	 * otherwise all of its A and AAAA records.
	 *
	 * @param string $host The host, with or without IPv6 brackets.
	 *
	 * @return array<string> The addresses as resolved; empty when the host does not resolve.
	 *
	 * @spec exclude address classification shared by the outbound URL checks.
	 */
	#[\Override]
	public function addressesOf(string $host): array {
		$lookupHost = trim(string: strtolower(string: $host), characters: '[]');
		if (filter_var(value: $lookupHost, filter: FILTER_VALIDATE_IP) !== false) {
			return [$lookupHost];
		}

		// A lookup can fail for a moment (a busy resolver); an empty answer is asked again before it counts.
		$addresses = $this->resolve(host: $lookupHost);
		for ($retry = 1; $addresses === [] && $retry <= self::LOOKUP_RETRIES; $retry++) {
			$this->pause(retry: $retry);
			$addresses = $this->resolve(host: $lookupHost);
		}

		return $addresses;
	}//end addressesOf()


	/**
	 * Wait before a lookup is asked again: a little longer on each retry.
	 *
	 * @param int $retry The retry about to be made, from 1.
	 *
	 * @return void
	 *
	 * @spec exclude address classification shared by the outbound URL checks.
	 */
	protected function pause(int $retry): void {
		usleep(microseconds: (self::LOOKUP_BACKOFF_MICROSECONDS * $retry));
	}//end pause()


	/**
	 * Whether an address is not routable on the open internet.
	 *
	 * @param string $ipAddress The address to classify.
	 *
	 * @return boolean True for private, loopback, link-local, reserved and unparseable addresses.
	 *
	 * @spec exclude address classification shared by the outbound URL checks.
	 */
	#[\Override]
	public function isInternal(string $ipAddress): bool {
		$address = $this->normalise(ipAddress: $ipAddress);
		$isPublic = filter_var(
			value: $address,
			filter: FILTER_VALIDATE_IP,
			options: (FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)
		);
		if ($isPublic === false) {
			return true;
		}

		return $this->inAnyRange(ipAddress: $address, ranges: self::internalRanges());
	}//end isInternal()


	/**
	 * Rewrite an IPv6 address that embeds an IPv4 address to that IPv4 address.
	 *
	 * Covers IPv4-mapped (`::ffff:0:0/96`), IPv4-compatible (`::/96`), NAT64
	 * (`64:ff9b::/96`) and 6to4 (`2002::/16`). Other addresses come back in their
	 * canonical form; an unparseable value comes back unchanged.
	 *
	 * @param string $ipAddress The address to normalise.
	 *
	 * @return string The address to classify.
	 *
	 * @spec exclude address classification shared by the outbound URL checks.
	 */
	public function normalise(string $ipAddress): string {
		if (filter_var(value: $ipAddress, filter: FILTER_VALIDATE_IP, options: FILTER_FLAG_IPV6) === false) {
			return $ipAddress;
		}

		$packed = (string) inet_pton(ip: $ipAddress);
		$prefix = substr(string: $packed, offset: 0, length: 12);
		if (in_array(needle: $prefix, haystack: self::EMBEDDED_IPV4_PREFIXES, strict: true) === true) {
			return (string) inet_ntop(ip: substr(string: $packed, offset: 12));
		}

		if (str_starts_with(haystack: $packed, needle: "\x20\x02") === true) {
			return (string) inet_ntop(ip: substr(string: $packed, offset: 2, length: 4));
		}

		return (string) inet_ntop(ip: $packed);
	}//end normalise()


	/**
	 * Resolve a host name to all of its A and AAAA addresses.
	 *
	 * @param string $host The host name, without brackets.
	 *
	 * @return array<string> Every address found; empty when the name does not resolve.
	 *
	 * @spec exclude address classification shared by the outbound URL checks.
	 */
	protected function resolve(string $host): array {
		$addresses = gethostbynamel(hostname: $host);
		if ($addresses === false) {
			$addresses = [];
		}

		return array_merge($addresses, $this->ipv6Addresses(host: $host));
	}//end resolve()

	/**
	 * The AAAA addresses of a host name.
	 *
	 * @param string $host The host name, without brackets.
	 *
	 * @return array<string> Every IPv6 address found; empty when there is none.
	 */
	private function ipv6Addresses(string $host): array {
		// A failed AAAA lookup warns; that is not an error here.
		set_error_handler(callback: static fn (): bool => true);
		try {
			$records = dns_get_record(hostname: $host, type: DNS_AAAA);
		} finally {
			restore_error_handler();
		}

		$addresses = [];
		foreach (($records === false ? [] : $records) as $record) {
			if (isset($record['ipv6']) === true) {
				$addresses[] = (string) $record['ipv6'];
			}
		}

		return $addresses;
	}//end ipv6Addresses()


	/**
	 * Whether an address falls in any of the given CIDR ranges.
	 *
	 * @param string        $ipAddress A normalised, valid address.
	 * @param array<string> $ranges    CIDR ranges of either family.
	 *
	 * @return boolean True when one range contains the address.
	 */
	private function inAnyRange(string $ipAddress, array $ranges): bool {
		$packed = (string) inet_pton(ip: $ipAddress);
		foreach ($ranges as $range) {
			if ($this->inRange(packed: $packed, range: $range) === true) {
				return true;
			}
		}

		return false;
	}//end inAnyRange()


	/**
	 * Whether a packed address falls in one CIDR range of the same family.
	 *
	 * @param string $packed The address, as inet_pton gives it.
	 * @param string $range  A CIDR range of either family.
	 *
	 * @return boolean True when the range is of the address's family and contains it.
	 */
	private function inRange(string $packed, string $range): bool {
		[$subnet, $bits] = explode(separator: '/', string: $range);
		$subnetPacked    = (string) inet_pton(ip: $subnet);
		if (strlen(string: $subnetPacked) !== strlen(string: $packed)) {
			return false;
		}

		$mask = $this->prefixMask(bits: (int) $bits, length: strlen(string: $packed));

		return ($packed & $mask) === ($subnetPacked & $mask);
	}//end inRange()


	/**
	 * The byte mask of a prefix length.
	 *
	 * @param integer $bits   The prefix length in bits.
	 * @param integer $length The address length in bytes.
	 *
	 * @return string The mask: the first $bits bits set, the rest clear.
	 */
	private function prefixMask(int $bits, int $length): string {
		$mask = str_pad(
			string: str_repeat(string: "\xff", times: intdiv(num1: $bits, num2: 8)),
			length: $length,
			pad_string: "\x00"
		);
		if (($bits % 8) !== 0) {
			$mask[intdiv(num1: $bits, num2: 8)] = chr(codepoint: 0xff & (0xff << (8 - ($bits % 8))));
		}

		return $mask;
	}//end prefixMask()

	/**
	 * Ranges that are not routable on the open internet, read once per process
	 * from outbound-internal-ranges.json beside this class.
	 *
	 * The IPv4 documentation ranges (192.0.2.0/24, 198.51.100.0/24, 203.0.113.0/24)
	 * are not listed: nothing internal lives there.
	 *
	 * @return array<string> The ranges, in CIDR notation
	 */
	private static function internalRanges(): array {
		static $ranges = null;
		$ranges ??= json_decode((string) file_get_contents(__DIR__ . '/outbound-internal-ranges.json'), true, 2, JSON_THROW_ON_ERROR);

		return $ranges;
	}//end internalRanges()
}//end class
