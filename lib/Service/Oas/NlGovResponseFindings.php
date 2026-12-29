<?php

/**
 * OpenRegister NLGov response findings
 *
 * What the NLGov response probe finds wrong in one response it read: the
 * version header, the mandatory security headers and date-time values
 * without a time zone offset. Pure judgement over a response already
 * received; it sends nothing.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Oas
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Oas;

use OCP\Http\Client\IResponse;

/**
 * Judges one response against the NLGov rules a document cannot show.
 *
 * @spec openspec/specs/oas-validation/spec.md
 */
class NlGovResponseFindings {

	/**
	 * Whether a version header value is a full semantic version.
	 *
	 * @param string $value The header value.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/oas-validation/spec.md
	 */
	public function isFullVersion(string $value): bool {
		return preg_match('/^\d+\.\d+\.\d+(?:-[0-9A-Za-z.-]+)?(?:\+[0-9A-Za-z.-]+)?$/', trim($value)) === 1;
	}//end isFullVersion()

	/**
	 * What is wrong with the version header.
	 *
	 * @param IResponse $response The response.
	 * @param string    $path     The path read.
	 *
	 * @return list<array{path: string, message: string}>
	 *
	 * @spec openspec/specs/oas-validation/spec.md
	 */
	public function version(IResponse $response, string $path): array {
		$value = $response->getHeader('API-Version');
		if ($value === '') {
			return [['path' => $path, 'message' => 'The response carries no API-Version header.']];
		}

		if ($this->isFullVersion(value: $value) === false) {
			return [['path' => $path, 'message' => sprintf('API-Version is "%s", not a full major.minor.patch version.', $value)]];
		}

		return [];
	}//end version()

	/**
	 * Which mandatory security headers are missing or wrong.
	 *
	 * @param IResponse $response The response.
	 * @param string    $path     The path read.
	 *
	 * @return list<array{path: string, message: string}>
	 *
	 * @spec openspec/specs/oas-validation/spec.md
	 */
	public function security(IResponse $response, string $path): array {
		$findings = [];
		foreach (array_keys(NlGovResponseProbe::SECURITY_HEADERS) as $name) {
			$message = self::securityMessage(response: $response, name: $name);
			if ($message !== null) {
				$findings[] = ['path' => $path, 'message' => $message];
			}
		}

		return $findings;
	}//end security()

	/**
	 * Which date-time values in a JSON body carry no time zone offset.
	 *
	 * @param string $body The response body.
	 * @param string $path The path read.
	 *
	 * @return list<array{path: string, message: string}>
	 *
	 * @spec openspec/specs/oas-validation/spec.md
	 */
	public function timezone(string $body, string $path): array {
		$decoded = json_decode($body, true);
		if (is_array($decoded) === false) {
			return [];
		}

		$naked = self::nakedDateTimes(decoded: $decoded);
		if ($naked === []) {
			return [];
		}

		$message = sprintf('%d date-time values carry no time zone offset, for example "%s".', count($naked), $naked[0]);
		return [['path' => $path, 'message' => $message]];
	}//end timezone()

	/**
	 * What is wrong with one mandatory security header, or null when it is present and as expected.
	 *
	 * @param IResponse $response The response.
	 * @param string    $name     The header, a key of NlGovResponseProbe::SECURITY_HEADERS.
	 *
	 * @return string|null
	 */
	private static function securityMessage(IResponse $response, string $name): ?string {
		$value    = $response->getHeader($name);
		$expected = NlGovResponseProbe::SECURITY_HEADERS[$name];
		if ($value === '') {
			return sprintf('The response carries no %s header.', $name);
		}

		if ($expected !== null && stripos($value, $expected) === false) {
			return sprintf('%s is "%s", expected "%s".', $name, $value, $expected);
		}

		return null;
	}//end securityMessage()

	/**
	 * The date-time strings anywhere in a decoded body that carry no time zone offset, in document order.
	 *
	 * @param array<array-key, mixed> $decoded The decoded body.
	 *
	 * @return list<string>
	 */
	private static function nakedDateTimes(array $decoded): array {
		$naked = [];
		array_walk_recursive(
			$decoded,
			static function (mixed $value) use (&$naked): void {
				if (is_string($value) === true && preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(?::\d{2}(?:\.\d+)?)?$/', $value) === 1) {
					$naked[] = $value;
				}
			}
		);

		return $naked;
	}//end nakedDateTimes()
}//end class
