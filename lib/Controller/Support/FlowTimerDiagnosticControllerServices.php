<?php

/**
 * OpenRegister FlowTimerDiagnosticController services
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

use DateTimeImmutable;
use OCA\OpenRegister\Exception\FlowTimerValidationException;
use OCA\OpenRegister\Service\DateTimeNormalizer;
use OCA\OpenRegister\Kernel\Contracts\Core\DateInputParserInterface;
use OCA\OpenRegister\Service\Flow\Timer\TermDiagnosticInterface;
use OCA\OpenRegister\Service\Flow\Timer\TermQuery;
use OCA\OpenRegister\Service\Flow\Timer\WorkingCalendarDefinitionsInterface;
use OCP\IGroupManager;
use OCP\IUserSession;
use Psr\Log\NullLogger;

/**
 * The collaborators of FlowTimerDiagnosticController, wired by DI autowiring.
 *
 * @spec openspec/specs/flow-business-timers/spec.md
 */
final class FlowTimerDiagnosticControllerServices {
	/**
	 * Bundle the services.
	 *
	 * @param IUserSession $userSession Who is asking.
	 * @param IGroupManager $groupManager Whether they are an administrator.
	 * @param TermDiagnosticInterface $diagnostic The engine, narrating.
	 * @param WorkingCalendarDefinitionsInterface $calendars Builds and validates the calendar definition.
	 * @param DateInputParserInterface $dates Reads the anchor moment.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md
	 */
	public function __construct(
		public readonly IUserSession $userSession,
		public readonly IGroupManager $groupManager,
		public readonly TermDiagnosticInterface $diagnostic,
		public readonly WorkingCalendarDefinitionsInterface $calendars,
		public readonly DateInputParserInterface $dates = new DateTimeNormalizer(logger: new NullLogger()),
	) {
	}//end __construct()

	/**
	 * Parse a request into the query the diagnostic walks; the anchor is read first.
	 *
	 * @param TermExplanationRequest $term The calendar, anchor, SLA and ladder as sent.
	 *
	 * @return TermQuery The parsed query.
	 *
	 * @throws FlowTimerValidationException When the anchor or the calendar cannot be read.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md
	 */
	public function termQuery(TermExplanationRequest $term): TermQuery {
		$anchor = $this->readAnchor(anchorAt: $term->anchorAt);

		return new TermQuery(
			calendar: $this->calendars->parse(definition: $term->calendar),
			anchor: $anchor,
			sla: $term->sla,
			ladder: $term->ladder
		);
	}//end termQuery()

	/**
	 * Read the anchor instant the term is explained from.
	 *
	 * A missing anchor is refused rather than defaulted to now. Both refusals
	 * are raised as the validation exception explain() already answers with
	 * a 422, so they reach the caller exactly as before.
	 *
	 * @param string $anchorAt The anchor as sent.
	 *
	 * @return DateTimeImmutable The anchor.
	 *
	 * @throws FlowTimerValidationException When the anchor is missing or unreadable.
	 */
	private function readAnchor(string $anchorAt): DateTimeImmutable {
		if ($anchorAt === '') {
			throw new FlowTimerValidationException(message: 'An anchor moment is required; the diagnostic explains a term from a date you choose.');
		}

		$anchor = $this->dates->normalize(value: $anchorAt);
		if ($anchor === null) {
			throw new FlowTimerValidationException(message: sprintf('The anchor "%s" could not be read as a moment.', $anchorAt));
		}

		return $anchor;
	}//end readAnchor()
}//end class
