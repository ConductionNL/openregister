<?php

/**
 * DeclaredDateCalendars — the platform calendars of declared object dates.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Calendar
 * @package  OCA\OpenRegister\Calendar
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/calendar-provider/spec.md#requirement-declared-object-dates-appear-as-platform-calendars-req-pcb-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Calendar;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Integrations\ObjectDateEventsSourceInterface;
use OCA\OpenRegister\Kernel\Contracts\Search\SavedView;
use OCA\OpenRegister\Service\Calendar\ObjectDateEvents;
use OCP\IUser;
use OCP\IUserManager;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Joins the subscribable feed to the platform calendar provider.
 *
 * A calendar-enabled schema that declares date kinds, and every saved view
 * the principal may see that is presented as a calendar, becomes a platform
 * calendar. Its events are asked of the feed's own generator, as the
 * principal, through the object access path: the same events, on the same
 * dates, with the same alarms and the term engine's working-day date, and no
 * second access rule. A schema that declares no date kinds is not touched
 * here and keeps the virtual calendar it has today.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 *
 * @spec openspec/specs/calendar-provider/spec.md#requirement-declared-object-dates-appear-as-platform-calendars-req-pcb-001
 */
class DeclaredDateCalendars {

	/**
	 * The colour of a calendar that configures none.
	 *
	 * @var string
	 */
	public const DEFAULT_COLOR = '#0082C9';

	/**
	 * The key prefix of a saved-view calendar.
	 *
	 * @var string
	 */
	public const VIEW_KEY_PREFIX = 'openregister-view-';

	/**
	 * The key prefix of a schema calendar, shared with the virtual calendar it replaces.
	 *
	 * @var string
	 */
	public const SCHEMA_KEY_PREFIX = 'openregister-schema-';

	/**
	 * Reads a generated VEVENT as a search result; stateless, so built here.
	 *
	 * @var VeventSearchShape
	 */
	private readonly VeventSearchShape $shape;

	/**
	 * Constructor.
	 *
	 * Nextcloud builds every calendar provider on every calendar listing
	 * (CalDAV sync, the Calendar app, dashboard calendar widgets), so nothing
	 * here takes the object service (~10 ms of construction): views are listed
	 * as the principal through the named-user scope, and the feed builds its
	 * object service on its first event search.
	 *
	 * @param ObjectDateEventsSourceInterface $feed        The one event generator, shared with the feed.
	 * @param PrincipalSavedViews             $views       Lists a principal's saved views as the principal.
	 * @param IUserManager                    $userManager The user a principal names.
	 * @param LoggerInterface                 $logger      Logs what could not be read.
	 *
	 * @spec openspec/specs/calendar-provider/spec.md#requirement-declared-object-dates-appear-as-platform-calendars-req-pcb-001
	 */
	public function __construct(
		private readonly ObjectDateEventsSourceInterface $feed,
		private readonly PrincipalSavedViews $views,
		private readonly IUserManager $userManager,
		private readonly LoggerInterface $logger,
	) {
		$this->shape = new VeventSearchShape();
	}//end __construct()

	/**
	 * Whether a calendar-enabled schema declares date kinds, and so renders through the feed's generator.
	 *
	 * A declaration that cannot be read is logged and answers false: the
	 * schema then keeps the virtual calendar it has today rather than losing
	 * its calendar.
	 *
	 * @param Schema               $schema The schema.
	 * @param array<string, mixed> $config Its calendar provider configuration.
	 *
	 * @return bool True when the schema declares at least one date kind.
	 *
	 * @spec openspec/specs/calendar-provider/spec.md#requirement-declared-object-dates-appear-as-platform-calendars-req-pcb-001
	 */
	public function declaresDates(Schema $schema, array $config): bool {
		try {
			return $this->feed->declaresDates(calendarConfig: $config);
		} catch (Throwable $unreadable) {
			$this->logger->warning(
				'[DeclaredDateCalendars] Schema ' . $schema->getId() . ' declares unreadable date kinds; keeping its virtual calendar: '
				. $unreadable->getMessage()
			);
			return false;
		}
	}//end declaresDates()

	/**
	 * The platform calendar of a schema that declares date kinds.
	 *
	 * @param CalendarDefinition $definition   The schema and its calendar provider configuration.
	 * @param string             $principalUri The principal.
	 *
	 * @return ObjectDateCalendar The calendar.
	 *
	 * @spec openspec/specs/calendar-provider/spec.md#requirement-declared-object-dates-appear-as-platform-calendars-req-pcb-001
	 */
	public function schemaCalendar(CalendarDefinition $definition, string $principalUri): ObjectDateCalendar {
		return new ObjectDateCalendar(
			scope: new ObjectDateCalendarScope(
				label: $this->schemaLabel(definition: $definition),
				listing: new ObjectDateCalendarListing(
					target: new ObjectDateCalendarTarget(scopeType: ObjectDateEventsSourceInterface::SCOPE_SCHEMA, scopeId: (string)$definition->schema->getId()),
					principalUri: $principalUri
				)
			),
			source: $this
		);
	}//end schemaCalendar()

	/**
	 * The name and colour of a schema's calendar: the configured ones, else the schema title and the default colour.
	 *
	 * @param CalendarDefinition $definition The schema and its calendar provider configuration.
	 *
	 * @return ObjectDateCalendarLabel The label.
	 */
	private function schemaLabel(CalendarDefinition $definition): ObjectDateCalendarLabel {
		$config = $definition->config;

		return new ObjectDateCalendarLabel(
			displayName: $this->nameOr(candidate: ($config['displayName'] ?? $definition->schema->getTitle())),
			color: $this->colorOr(candidate: ($config['color'] ?? null))
		);
	}//end schemaLabel()

	/**
	 * The calendars of the saved views the principal may see that are presented as a calendar.
	 *
	 * The views are listed as the principal, so the view store's own read
	 * and organisation checks decide; a failure is logged and answers none.
	 *
	 * @param string $principalUri The principal.
	 *
	 * @return array<int, ObjectDateCalendar> The calendars.
	 *
	 * @spec openspec/specs/calendar-provider/spec.md#requirement-declared-object-dates-appear-as-platform-calendars-req-pcb-001
	 */
	public function viewCalendars(string $principalUri): array {
		$user = $this->principalUser(principalUri: $principalUri);
		if ($user === null) {
			return [];
		}

		$calendars = [];
		foreach ($this->visibleViews(user: $user) as $view) {
			if ($view instanceof SavedView === false || $this->isCalendarView(view: $view) === false) {
				continue;
			}

			$calendars[] = $this->viewCalendar(view: $view, principalUri: $principalUri);
		}

		return $calendars;
	}//end viewCalendars()

	/**
	 * The search results of one calendar, generated for its principal.
	 *
	 * An unknown principal, a scope that no longer resolves and a refused
	 * read all answer no events, never somebody else's.
	 *
	 * @param ObjectDateCalendarScope $scope The calendar.
	 * @param CalendarSearchQuery     $query The pattern, timerange and paging.
	 *
	 * @return array<int, array<string, mixed>> The search results.
	 *
	 * @spec openspec/specs/calendar-provider/spec.md#requirement-the-platform-calendar-is-read-only-and-resolved-per-principal-req-pcb-002
	 */
	public function searchResults(ObjectDateCalendarScope $scope, CalendarSearchQuery $query): array {
		$user = $this->principalUser(principalUri: $scope->principalUri);
		if ($user === null) {
			return [];
		}

		$events = $this->feed->eventsFor(user: $user, scopeType: $scope->scopeType, scopeId: $scope->scopeId);
		if ($events === null) {
			return [];
		}

		$results = $this->matchingResults(search: ['events' => $events, 'key' => $scope->key], query: $query);

		return array_values(array_slice($results, (int)($query->offset ?? 0), $query->limit));
	}//end searchResults()

	/**
	 * The generated events as search results that match the pattern and the timerange.
	 *
	 * @param array<string, mixed> $search The generated events (`events`) and the calendar key (`key`).
	 * @param CalendarSearchQuery  $query  The search.
	 *
	 * @psalm-param array{events: ObjectDateEvents, key: string} $search
	 *
	 * @return array<int, array<string, mixed>> The results.
	 */
	private function matchingResults(array $search, CalendarSearchQuery $query): array {
		$filter  = new DeclaredDateSearchFilter(shape: $this->shape, events: $search['events']);
		$results = [];
		foreach ($search['events']->events as $event) {
			$result = $this->shape->toSearchResult(lines: $event['lines'], calendarKey: $search['key']);
			if ($result === null || $filter->matches(vevent: $result['objects'][0], query: $query) === false) {
				continue;
			}

			$results[] = $result;
		}

		return $results;
	}//end matchingResults()

	/**
	 * The views the principal may see, listed as the principal; none (logged) on a failure.
	 *
	 * @param IUser $user The principal.
	 *
	 * @return array<int, mixed> The views.
	 */
	private function visibleViews(IUser $user): array {
		try {
			$views = $this->views->ownedBy(user: $user);
		} catch (Throwable $failure) {
			return $this->noViews(failure: $failure);
		}

		if (is_array($views) === false) {
			return [];
		}

		return $views;
	}//end visibleViews()

	/**
	 * Log views that could not be listed, and list none.
	 *
	 * @param Throwable $failure Why they could not be listed.
	 *
	 * @return array<int, mixed> No views.
	 */
	private function noViews(Throwable $failure): array {
		$this->logger->warning(
			'[DeclaredDateCalendars] Could not list saved views: ' . $failure->getMessage(),
			['exception' => $failure]
		);
		return [];
	}//end noViews()

	/**
	 * Whether a saved view is presented as a calendar.
	 *
	 * @param SavedView $view The view.
	 *
	 * @return bool True for a calendar view.
	 */
	private function isCalendarView(SavedView $view): bool {
		$presentation = $view->presentation;

		return is_array($presentation) === true && ($presentation['viewType'] ?? null) === 'calendar';
	}//end isCalendarView()

	/**
	 * The platform calendar of one saved view.
	 *
	 * @param SavedView $view         The view.
	 * @param string    $principalUri The principal.
	 *
	 * @return ObjectDateCalendar The calendar.
	 */
	private function viewCalendar(SavedView $view, string $principalUri): ObjectDateCalendar {
		return new ObjectDateCalendar(
			scope: new ObjectDateCalendarScope(
				label: new ObjectDateCalendarLabel(
					displayName: $this->nameOr(candidate: $view->name),
					color: $this->colorOr(candidate: self::declaredColor(view: $view))
				),
				listing: new ObjectDateCalendarListing(
					target: new ObjectDateCalendarTarget(scopeType: ObjectDateEventsSourceInterface::SCOPE_VIEW, scopeId: (string)$view->id),
					principalUri: $principalUri
				)
			),
			source: $this
		);
	}//end viewCalendar()

	/**
	 * The colour a calendar view declares in its presentation, or null.
	 *
	 * @param SavedView $view The view.
	 *
	 * @return mixed The declared colour, unchecked.
	 */
	private static function declaredColor(SavedView $view): mixed {
		$calendar = (((array)$view->presentation)['calendar'] ?? []);
		if (is_array($calendar) === false) {
			return null;
		}

		return ($calendar['color'] ?? null);
	}//end declaredColor()

	/**
	 * The user a principal URI names, or null when it names no known user.
	 *
	 * @param string $principalUri The principal URI.
	 *
	 * @return IUser|null The user.
	 */
	private function principalUser(string $principalUri): ?IUser {
		if (preg_match('/^principals\/users\/(.+)$/', $principalUri, $matches) !== 1) {
			return null;
		}

		return $this->userManager->get($matches[1]);
	}//end principalUser()

	/**
	 * A display name, never blank.
	 *
	 * @param mixed $candidate The configured or stored name.
	 *
	 * @return string The name.
	 */
	private function nameOr(mixed $candidate): string {
		if (is_string($candidate) === true && trim($candidate) !== '') {
			return trim($candidate);
		}

		return 'OpenRegister';
	}//end nameOr()

	/**
	 * A configured colour, or the default.
	 *
	 * @param mixed $candidate The configured colour.
	 *
	 * @return string The colour.
	 */
	private function colorOr(mixed $candidate): string {
		if (is_string($candidate) === true && $candidate !== '') {
			return $candidate;
		}

		return self::DEFAULT_COLOR;
	}//end colorOr()
}//end class
