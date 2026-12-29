<?php

/**
 * OpenRegister rules request parameters
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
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

namespace OCA\OpenRegister\Controller\Support;

use DateTime;
use OCA\OpenRegister\Service\DateTimeNormalizer;
use OCA\OpenRegister\Kernel\Contracts\Core\DateInputParserInterface;
use OCP\IRequest;
use Psr\Log\NullLogger;

/**
 * Reads typed values out of the request the rules endpoints receive.
 *
 * @spec openspec/specs/flow-engine/spec.md
 */
final class RuleRequestParams {

	/**
	 * The request the parameters are read from.
	 *
	 * @var IRequest
	 */
	private readonly IRequest $request;

	/**
	 * Constructor.
	 *
	 * @param IRequest                    $request The request to read.
	 * @param DateInputParserInterface $dates   Reads the period bounds.
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		private readonly DateInputParserInterface $dates = new DateTimeNormalizer(logger: new NullLogger()),
	) {
		$this->request = $request;

	}//end __construct()

	/**
	 * One end of the run log's period: the named parameter as a moment, or null.
	 *
	 * A missing, blank or unreadable value leaves that end of the period open.
	 *
	 * @param string $name The query parameter, `since` or `until`.
	 *
	 * @return DateTime|null The moment, or null for an open end.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function periodBound(string $name): ?DateTime {
		$value = $this->request->getParam($name);
		if (is_string($value) === false) {
			return null;
		}

		$moment = $this->dates->normalize(value: $value);
		if ($moment === null) {
			return null;
		}

		return DateTime::createFromImmutable($moment);
	}//end periodBound()

	/**
	 * An array request parameter, or an empty array when it is absent or not an array.
	 *
	 * @param string $name The parameter name.
	 *
	 * @return array<mixed> The parameter, or [].
	 */
	public function arrayParam(string $name): array {
		return $this->optionalArrayParam(name: $name) ?? [];
	}//end arrayParam()

	/**
	 * An array request parameter, or null when it is absent or not an array.
	 *
	 * @param string $name The parameter name.
	 *
	 * @return array<mixed>|null The parameter, or null.
	 */
	public function optionalArrayParam(string $name): ?array {
		$value = $this->request->getParam($name);
		if (is_array($value) === true) {
			return $value;
		}

		return null;
	}//end optionalArrayParam()

	/**
	 * A string request parameter, or null when it is absent or not a string.
	 *
	 * @param string $name The parameter name.
	 *
	 * @return string|null The parameter, or null.
	 */
	public function stringParam(string $name): ?string {
		$value = $this->request->getParam($name);
		if (is_string($value) === true) {
			return $value;
		}

		return null;
	}//end stringParam()

	/**
	 * Whether a request value is a non-empty string.
	 *
	 * @param mixed $value The raw parameter.
	 *
	 * @return bool True for a non-empty string.
	 */
	public function isFilled(mixed $value): bool {
		return is_string($value) === true && $value !== '';
	}//end isFilled()
}//end class
