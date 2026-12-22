<?php

/**
 * OpenRegister WebhookVerificationProfile
 *
 * How a webhook trigger checks a caller's HMAC signature, read from the trigger's config.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/credential-broker-webhook-verification/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-trigger-verifies-a-signature-by-a-profile
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\Integrations\HmacScheme;
use OCA\OpenRegister\Kernel\Contracts\Integrations\HmacSignature;
use OCA\OpenRegister\Service\Flow\Nodes\WebhookTriggerOptions;

/**
 * A signature scheme as data: which credential, algorithm, header, prefix and encoding,
 * which parts of the call are signed, an optional timestamp window, and how the key is
 * picked out of the stored secret.
 *
 * Config shape (under `verification` on the trigger node):
 *
 *     {
 *       "credentialRef": "<credential uuid>",
 *       "algorithm": "sha256",
 *       "header": "X-Hub-Signature-256",
 *       "prefix": "sha256=",
 *       "encoding": "hex",
 *       "signedContent": ["body", "header:X-Timestamp"],
 *       "separator": "",
 *       "timestampHeader": "X-Timestamp",
 *       "toleranceSeconds": 300,
 *       "secretSelector": "plain"
 *     }
 *
 * @spec openspec/changes/credential-broker-webhook-verification/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-trigger-verifies-a-signature-by-a-profile
 */
final class WebhookVerificationProfile {

	/**
	 * The trigger config key the profile sits under.
	 */
	public const KEY = 'verification';

	/**
	 * The members restricted to a fixed list, with their allowed values and default.
	 */
	private const CHOICES = [
		'algorithm' => [HmacSignature::ALGORITHMS, 'sha256'],
		'encoding' => [HmacSignature::ENCODINGS, 'hex'],
	];

	/**
	 * The signed-content part that stands for the raw body.
	 */
	public const PART_BODY = 'body';

	/**
	 * The signed-content prefix that stands for one request header.
	 */
	public const PART_HEADER = 'header:';

	/**
	 * Constructor; use {@see fromConfig()}.
	 *
	 * @param string            $credentialRef The credential holding the shared secret.
	 * @param HmacSignatureRule $rule          The algorithm, encoding, header, prefix and secret selector.
	 * @param list<string>      $signedContent The signed parts, in order.
	 * @param array{separator: string, timestampHeader: string, toleranceSeconds: int} $window The part separator and the timestamp window.
	 */
	private function __construct(
		public readonly string $credentialRef,
		public readonly HmacSignatureRule $rule,
		public readonly array $signedContent,
		public readonly array $window,
	) {
	}//end __construct()

	/**
	 * The profile a trigger's config declares.
	 *
	 * @param array<string, mixed> $config The trigger node's config.
	 *
	 * @return self
	 *
	 * @throws InvalidArgumentException When the profile is missing or malformed.
	 *
	 * @spec openspec/changes/credential-broker-webhook-verification/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-trigger-verifies-a-signature-by-a-profile
	 */
	public static function fromConfig(array $config): self {
		$profile = WebhookTriggerOptions::objectOf(config: $config, key: self::KEY);
		if ($profile === null) {
			throw new InvalidArgumentException('A webhook trigger that verifies by profile must carry a "verification" object.');
		}

		return new self(
			credentialRef: self::requiredText(profile: $profile, key: 'credentialRef'),
			rule: self::ruleOf(profile: $profile),
			signedContent: self::signedContent(profile: $profile),
			window: self::window(profile: $profile)
		);
	}//end fromConfig()

	/**
	 * The scheme, header and prefix a profile declares.
	 *
	 * @param array<string, mixed> $profile The profile.
	 *
	 * @return HmacSignatureRule
	 *
	 * @throws InvalidArgumentException When a member is missing or not allowed.
	 */
	private static function ruleOf(array $profile): HmacSignatureRule {
		$scheme = new HmacScheme(
			algorithm: self::oneOf(profile: $profile, key: 'algorithm'),
			encoding: self::oneOf(profile: $profile, key: 'encoding'),
			secretSelector: self::selector(profile: $profile)
		);

		return new HmacSignatureRule(
			scheme: $scheme,
			header: self::requiredText(profile: $profile, key: 'header'),
			prefix: (string)($profile['prefix'] ?? '')
		);
	}//end ruleOf()

	/**
	 * The signed message: the parts joined by the separator, or null when a signed header is missing.
	 *
	 * @param string                $raw     The raw body.
	 * @param array<string, string> $headers The request headers, names lower-cased.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/credential-broker-webhook-verification/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-trigger-verifies-a-signature-by-a-profile
	 */
	public function messageOf(string $raw, array $headers): ?string {
		$parts = [];
		foreach ($this->signedContent as $part) {
			if ($part === self::PART_BODY) {
				$parts[] = $raw;
				continue;
			}

			$value = self::headerOf(headers: $headers, name: substr($part, strlen(self::PART_HEADER)));
			if ($value === '') {
				return null;
			}

			$parts[] = $value;
		}

		return implode($this->window['separator'], $parts);
	}//end messageOf()

	/**
	 * Whether the call's timestamp lies within the tolerance; true when the profile sets no window.
	 *
	 * A numeric timestamp above 10^11 is read as milliseconds, any other number as seconds,
	 * and anything else as a date string.
	 *
	 * @param array<string, string> $headers The request headers, names lower-cased.
	 * @param int                   $now     The current Unix time.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/credential-broker-webhook-verification/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-trigger-verifies-a-signature-by-a-profile
	 */
	public function isFresh(array $headers, int $now): bool {
		if ($this->window['timestampHeader'] === '' || $this->window['toleranceSeconds'] === 0) {
			return true;
		}

		$at = self::unixTimeOf(stamp: self::headerOf(headers: $headers, name: $this->window['timestampHeader']));

		return $at !== false && abs($now - $at) <= $this->window['toleranceSeconds'];
	}//end isFresh()

	/**
	 * A timestamp as Unix seconds: milliseconds above 10^11, seconds for any other number, else a date string.
	 *
	 * @param string $stamp The header value.
	 *
	 * @return int|false False when it is empty or not a time.
	 */
	private static function unixTimeOf(string $stamp): int|false {
		return match (true) {
			$stamp === '' => false,
			is_numeric($stamp) === true && (float)$stamp > 1.0E11 => intdiv((int)$stamp, 1000),
			is_numeric($stamp) === true => (int)$stamp,
			default => strtotime($stamp),
		};
	}//end unixTimeOf()

	/**
	 * The signature the call claims, without the profile's prefix; empty when absent or wrongly prefixed.
	 *
	 * @param array<string, string> $headers The request headers, names lower-cased.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/credential-broker-webhook-verification/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-trigger-verifies-a-signature-by-a-profile
	 */
	public function givenOf(array $headers): string {
		$given  = self::headerOf(headers: $headers, name: $this->rule->header);
		$prefix = $this->rule->prefix;
		if ($prefix === '') {
			return $given;
		}

		if (strncasecmp($given, $prefix, strlen($prefix)) !== 0) {
			return '';
		}

		return substr($given, strlen($prefix));
	}//end givenOf()

	/**
	 * One header's trimmed value, empty when absent.
	 *
	 * @param array<string, string> $headers The request headers, names lower-cased.
	 * @param string                $name    The header name, any case.
	 *
	 * @return string
	 */
	private static function headerOf(array $headers, string $name): string {
		return trim((string)($headers[strtolower(trim($name))] ?? ''));
	}//end headerOf()

	/**
	 * A required, non-empty string member.
	 *
	 * @param array<string, mixed> $profile The profile.
	 * @param string               $key     The member.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException When it is missing or empty.
	 */
	private static function requiredText(array $profile, string $key): string {
		$value = ($profile[$key] ?? null);
		if (is_string($value) === false || trim($value) === '') {
			throw new InvalidArgumentException(sprintf('The webhook verification profile needs a non-empty "%s".', $key));
		}

		return trim($value);
	}//end requiredText()

	/**
	 * A member that must be one of a fixed list, lower-cased; the default when absent.
	 *
	 * @param array<string, mixed> $profile The profile.
	 * @param string               $key     A member listed in CHOICES.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException When it is not one of the allowed values.
	 */
	private static function oneOf(array $profile, string $key): string {
		[$allowed, $default] = self::CHOICES[$key];
		$value = strtolower(trim((string)($profile[$key] ?? $default)));
		if (in_array($value, $allowed, true) === false) {
			throw new InvalidArgumentException(
				sprintf('The webhook verification profile\'s "%s" must be one of %s.', $key, implode(', ', $allowed))
			);
		}

		return $value;
	}//end oneOf()

	/**
	 * The secret selector, `plain` when absent.
	 *
	 * @param array<string, mixed> $profile The profile.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException When the selector is unknown.
	 */
	private static function selector(array $profile): string {
		$selector = trim((string)($profile['secretSelector'] ?? HmacSignature::SELECT_PLAIN));
		if (HmacSignature::isKnownSelector(selector: $selector) === false) {
			throw new InvalidArgumentException(
				'The webhook verification profile\'s "secretSelector" must be "plain", "anyJsonValue" or "jsonMember:<name>".'
			);
		}

		return $selector;
	}//end selector()

	/**
	 * The signed parts, `["body"]` when absent.
	 *
	 * @param array<string, mixed> $profile The profile.
	 *
	 * @return list<string>
	 *
	 * @throws InvalidArgumentException When a part is neither `body` nor `header:<name>`.
	 */
	private static function signedContent(array $profile): array {
		$parts = ($profile['signedContent'] ?? [self::PART_BODY]);
		if (is_array($parts) === false || $parts === []) {
			throw new InvalidArgumentException('The webhook verification profile\'s "signedContent" must be a non-empty list.');
		}

		return array_map(static fn (mixed $part): string => self::partOf(part: $part), array_values($parts));
	}//end signedContent()

	/**
	 * One signed part, checked.
	 *
	 * @param mixed $part The part.
	 *
	 * @return string `body` or `header:<name>`.
	 *
	 * @throws InvalidArgumentException When it is neither.
	 */
	private static function partOf(mixed $part): string {
		$isHeader = is_string($part) === true && str_starts_with($part, self::PART_HEADER) === true
			&& trim(substr($part, strlen(self::PART_HEADER))) !== '';
		if ($part !== self::PART_BODY && $isHeader === false) {
			throw new InvalidArgumentException('Each part of "signedContent" is "body" or "header:<name>".');
		}

		return (string)$part;
	}//end partOf()

	/**
	 * The separator between signed parts and the timestamp window.
	 *
	 * @param array<string, mixed> $profile The profile.
	 *
	 * @return array{separator: string, timestampHeader: string, toleranceSeconds: int}
	 *
	 * @throws InvalidArgumentException When the tolerance is not a whole number of seconds of zero or more.
	 */
	private static function window(array $profile): array {
		$tolerance = ($profile['toleranceSeconds'] ?? 0);
		if (is_int($tolerance) === false || $tolerance < 0) {
			throw new InvalidArgumentException('The webhook verification profile\'s "toleranceSeconds" must be a whole number of 0 or more.');
		}

		return [
			'separator'        => (string)($profile['separator'] ?? ''),
			'timestampHeader'  => trim((string)($profile['timestampHeader'] ?? '')),
			'toleranceSeconds' => $tolerance,
		];
	}//end window()
}//end class
