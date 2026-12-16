<?php

/**
 * Generates a subscribable iCalendar feed of the dates on objects.
 *
 * Nothing is written into anybody's calendar. The feed is generated from the
 * objects on every read, so a term that has been suspended, extended or
 * recalculated is right at the next refresh and no stale event survives, and
 * an object that has been archived or deleted simply stops appearing. A
 * written event would need every mover to remember to rewrite it, and the one
 * that forgets is the one that misses a statutory deadline.
 *
 * Access is the object's access. The feed runs as the principal the token
 * names, through the same search path the object list uses, with RBAC on. No
 * second access rule is written for the calendar, because a second access
 * rule is how a leak happens.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Calendar
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/calendar-provider/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Calendar;

use DateTimeZone;
use OCA\OpenRegister\Db\CalendarFeedToken;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Contract\SearchOptions;
use OCA\OpenRegister\Kernel\Contracts\Integrations\ObjectDateEventsSourceInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCP\IDateTimeZone;
use OCP\IUser;
use OCP\IUserManager;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The read-only calendar feed over object dates.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 *
 * @spec openspec/specs/calendar-provider/spec.md#requirement-schema-calendar-configuration
 */
class ObjectCalendarFeedService implements ObjectDateEventsSourceInterface {

	/**
	 * The most objects one feed read walks. A calendar client that needs more
	 * than this wants a narrower saved view, not a longer feed.
	 *
	 * @var int
	 */
	public const MAX_OBJECTS = 1000;

	/**
	 * Declarations already read, keyed by schema id.
	 *
	 * @var array<string, array<int, ObjectDateDeclaration>>
	 */
	private array $declarationCache = [];

	/**
	 * Constructor.
	 *
	 * @param ObjectCalendarFeedSources   $sources   The stores the object calendar feed reads from.
	 * @param ObjectCalendarFeedRendering $rendering The collaborators that turn object dates into an iCalendar body.
	 * @param LoggerInterface             $logger    PSR logger.
	 */
	public function __construct(
		private readonly ObjectCalendarFeedSources $sources,
		private readonly ObjectCalendarFeedRendering $rendering,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Render the feed a token addresses, or null when it cannot be rendered.
	 *
	 * Null means 404. It never means a smaller calendar: a partial calendar
	 * looks like an empty day, and an empty day is believed.
	 *
	 * @param CalendarFeedToken $token The live token.
	 *
	 * @return string|null The iCalendar body, or null.
	 *
	 * @spec openspec/specs/calendar-provider/spec.md
	 */
	public function render(CalendarFeedToken $token): ?string {
		$user = $this->sources->userManager->get((string)$token->getUserId());

		if ($user === null) {
			// An unresolvable principal answers nothing, never the register.
			$this->logger->warning(
				'[ObjectCalendarFeedService] Feed token names an unknown principal; answering nothing.'
			);
			return null;
		}

		return $this->renderAs(user: $user, token: $token);
	}//end render()

	/**
	 * Render a feed as the principal its token names; a failure is logged and answers nothing.
	 *
	 * @param IUser             $user  The principal the token names.
	 * @param CalendarFeedToken $token The token.
	 *
	 * @return string|null The calendar, or null.
	 */
	private function renderAs(IUser $user, CalendarFeedToken $token): ?string {
		return $this->asUserOrNull(
			user: $user,
			work: fn (): ?string => $this->renderAsCurrentUser(token: $token),
			what: 'Feed render'
		);
	}//end renderAs()

	/**
	 * Run work as a user; a failure is logged and answers null.
	 *
	 * @param IUser         $user The user to run as.
	 * @param callable(): T $work The work.
	 * @param string        $what What the work is, for the log line.
	 *
	 * @return T|null The work's result, or null when it failed.
	 *
	 * @template T
	 */
	private function asUserOrNull(IUser $user, callable $work, string $what): mixed {
		try {
			return $this->sources->objects()->runAs($user, $work);
		} catch (Throwable $failure) {
			$this->logger->warning(
				'[ObjectCalendarFeedService] ' . $what . ' failed: ' . $failure->getMessage(),
				['exception' => $failure]
			);
			return null;
		}
	}//end asUserOrNull()

	/**
	 * Render the feed as whoever the session currently is.
	 *
	 * @param CalendarFeedToken $token The token naming the scope.
	 *
	 * @return string|null The iCalendar body, or null when the scope is gone.
	 *
	 * @spec openspec/specs/calendar-provider/spec.md
	 */
	private function renderAsCurrentUser(CalendarFeedToken $token): ?string {
		$events = $this->eventsAsCurrentUser(scopeType: (string)$token->getScopeType(), scopeId: (string)$token->getScopeId());
		if ($events === null) {
			return null;
		}

		// The current year is always covered, so an empty feed still carries a usable VTIMEZONE.
		$years = array_merge([(int)date('Y')], $events->years());

		return $this->rendering->writer->calendar(
			contents: new CalendarContents(
				calendarName: $events->name,
				timeZone: $events->timeZone,
				componentLines: $events->lines(),
				years: new CalendarYearSpan(fromYear: min($years), toYear: max($years))
			)
		);
	}//end renderAsCurrentUser()

	/**
	 * The events of one scope as a principal, through the object access path.
	 *
	 * This is the one event generator: the subscribable feed and the platform
	 * calendar both read it, so the two surfaces cannot show different dates
	 * for the same object. A failure, a scope that no longer resolves or an
	 * access refusal answers null, never a partial set of events.
	 *
	 * @param IUser  $user      The principal the events are listed for.
	 * @param string $scopeType CalendarFeedToken::SCOPE_SCHEMA or CalendarFeedToken::SCOPE_VIEW.
	 * @param string $scopeId   The schema or view.
	 *
	 * @return ObjectDateEvents|null The events, or null.
	 *
	 * @spec openspec/specs/calendar-provider/spec.md#requirement-declared-object-dates-appear-as-platform-calendars-req-pcb-001
	 */
	#[\Override]
	public function eventsFor(IUser $user, string $scopeType, string $scopeId): ?ObjectDateEvents {
		return $this->asUserOrNull(
			user: $user,
			work: fn (): ?ObjectDateEvents => $this->eventsAsCurrentUser(scopeType: $scopeType, scopeId: $scopeId),
			what: 'Event generation'
		);
	}//end eventsFor()

	/**
	 * The events of one scope as whoever the session currently is.
	 *
	 * @param string $scopeType The scope type.
	 * @param string $scopeId   The schema or view.
	 *
	 * @return ObjectDateEvents|null The events, or null when the scope is gone.
	 */
	private function eventsAsCurrentUser(string $scopeType, string $scopeId): ?ObjectDateEvents {
		$scope = $this->resolveScope(scopeType: $scopeType, scopeId: $scopeId);
		if ($scope === null) {
			return null;
		}

		$timeZone = $this->tenantTimeZone();
		$objects = $this->listObjects(scope: $scope);

		return new ObjectDateEvents(
			name: $scope['name'],
			timeZone: $timeZone,
			events: $this->collectEvents(objects: $objects, timeZone: $timeZone)
		);
	}//end eventsAsCurrentUser()

	/**
	 * The events of every publishable object.
	 *
	 * @param array<int, mixed> $objects The objects the scope lists.
	 * @param DateTimeZone $timeZone The tenant zone.
	 *
	 * @return array<int, array{lines: array<int, string>, years: array<int, int>}> One entry per event.
	 */
	private function collectEvents(array $objects, DateTimeZone $timeZone): array {
		$events = [];

		foreach ($objects as $object) {
			if ($object instanceof ObjectEntity === false || $this->isPublishable(object: $object) === false) {
				continue;
			}

			$events = array_merge($events, $this->objectEvents(object: $object, timeZone: $timeZone));
		}

		return $events;
	}//end collectEvents()

	/**
	 * The events of every date one object declares; a date that publishes nothing adds nothing.
	 *
	 * @param ObjectEntity $object The publishable object.
	 * @param DateTimeZone $timeZone The tenant zone.
	 *
	 * @return array<int, array{lines: array<int, string>, years: array<int, int>}> The object's events.
	 */
	private function objectEvents(ObjectEntity $object, DateTimeZone $timeZone): array {
		$events = [];
		foreach ($this->declarationsFor(object: $object) as $declaration) {
			$event = $this->rendering->eventBuilder()->build(
				occurrence: self::occurrenceOf(object: $object, declaration: $declaration, timeZone: $timeZone)
			);
			if ($event !== null) {
				$events[] = $event;
			}
		}

		return $events;
	}//end objectEvents()

	/**
	 * One declared date of an object, in the feed's time zone.
	 *
	 * @param ObjectEntity          $object      The object.
	 * @param ObjectDateDeclaration $declaration The date declaration.
	 * @param DateTimeZone          $timeZone    The feed's time zone.
	 *
	 * @return ObjectDateOccurrence The occurrence.
	 */
	private static function occurrenceOf(ObjectEntity $object, ObjectDateDeclaration $declaration, DateTimeZone $timeZone): ObjectDateOccurrence {
		return new ObjectDateOccurrence(
			object: $object,
			schemaId: (string)$object->getSchema(),
			declaration: $declaration,
			timeZone: $timeZone
		);
	}//end occurrenceOf()

	/**
	 * Resolve what a token covers: one schema, or one saved view.
	 *
	 * @param string $scopeType The scope type.
	 * @param string $scopeId   The schema or view.
	 *
	 * @return array{name: string, schemaId: string|null, viewId: string|null}|null
	 *         The scope, or null when it no longer exists.
	 */
	private function resolveScope(string $scopeType, string $scopeId): ?array {
		try {
			if ($scopeType === CalendarFeedToken::SCOPE_VIEW) {
				return $this->viewScope(viewId: $scopeId);
			}

			return $this->schemaScope(schemaId: $scopeId);
		} catch (Throwable $missing) {
			$this->logger->warning(
				'[ObjectCalendarFeedService] Feed scope no longer resolves: ' . $missing->getMessage()
			);
			return null;
		}
	}//end resolveScope()

	/**
	 * The scope of a feed over a saved view.
	 *
	 * @param string $viewId The view.
	 *
	 * @return array{name: string, schemaId: null, viewId: string} The scope.
	 */
	private function viewScope(string $viewId): array {
		$view = $this->sources->views->find(viewId: $viewId);

		return [
			'name' => $this->displayName(candidate: (string)$view->name),
			'schemaId' => null,
			'viewId' => $viewId,
		];
	}//end viewScope()

	/**
	 * The scope of a feed over a schema.
	 *
	 * @param string $schemaId The schema.
	 *
	 * @return array{name: string, schemaId: string, viewId: null} The scope.
	 */
	private function schemaScope(string $schemaId): array {
		$schema = $this->sources->schemas->find($schemaId);

		return [
			'name' => $this->displayName(candidate: (string)$schema->getTitle()),
			'schemaId' => (string)$schema->getId(),
			'viewId' => null,
		];
	}//end schemaScope()

	/**
	 * The name a client shows for the feed, never an empty string.
	 *
	 * @param string $candidate The scope's own name.
	 *
	 * @return string The display name.
	 */
	private function displayName(string $candidate): string {
		$trimmed = trim($candidate);
		if ($trimmed === '') {
			return 'OpenRegister';
		}

		return $trimmed;
	}//end displayName()

	/**
	 * List the objects the current principal may read within the scope.
	 *
	 * The RBAC and multi-tenancy flags are explicit and true. They are the
	 * whole access story of this feed: there is no second rule below them.
	 *
	 * @param array{name: string, schemaId: string|null, viewId: string|null} $scope The scope.
	 *
	 * @return array<int, mixed> The objects.
	 *
	 * @spec openspec/specs/calendar-provider/spec.md
	 */
	private function listObjects(array $scope): array {
		$views = self::viewsOf(scope: $scope);

		// The paginated search: a schema without its register resolves no
		// single magic table, while a one-item schema list is a multi-schema
		// search that finds the owning register(s) itself.
		$page = $this->sources->objects()->searchObjectsPaginated(
			query: self::feedQuery(scope: $scope, views: $views),
			_rbac: true,
			_multitenancy: true,
			options: new SearchOptions(views: $views)
		);

		$results = ($page['results'] ?? []);
		if (is_array($results) === false) {
			return [];
		}

		return array_values($results);
	}//end listObjects()

	/**
	 * The search query of a feed: capped, and narrowed to the schema when no view scopes it.
	 *
	 * @param array{name: string, schemaId: string|null, viewId: string|null} $scope The scope.
	 * @param array<int, string>|null                                         $views The view ids, or null.
	 *
	 * @return array<string, mixed> The query.
	 */
	private static function feedQuery(array $scope, ?array $views): array {
		$query = ['_limit' => self::MAX_OBJECTS];
		if ($views === null) {
			$query['@self'] = ['schema' => [$scope['schemaId']]];
		}

		return $query;
	}//end feedQuery()

	/**
	 * The views a feed's scope names: its one view, or null when it is scoped to a schema.
	 *
	 * @param array{name: string, schemaId: string|null, viewId: string|null} $scope The scope.
	 *
	 * @return array<int, string>|null The view ids.
	 */
	private static function viewsOf(array $scope): ?array {
		if ($scope['viewId'] === null) {
			return null;
		}

		return [$scope['viewId']];
	}//end viewsOf()

	/**
	 * Whether an object may appear in a feed at all.
	 *
	 * A deleted or archived object leaves the feed at the next refresh, which
	 * is the whole point of generating on read.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return bool True when the object publishes.
	 */
	private function isPublishable(ObjectEntity $object): bool {
		$deleted = $object->getDeleted();

		return (is_array($deleted) === false || $deleted === []);
	}//end isPublishable()

	/**
	 * The date declarations of the schema an object belongs to.
	 *
	 * Memoised per schema for the life of the request: a feed of a thousand
	 * objects over four schemas should read four schemas.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return array<int, ObjectDateDeclaration> The declarations, possibly empty.
	 *
	 * @spec openspec/specs/calendar-provider/spec.md
	 */
	private function declarationsFor(ObjectEntity $object): array {
		$schemaId = (string)$object->getSchema();

		if (array_key_exists($schemaId, $this->declarationCache) === true) {
			return $this->declarationCache[$schemaId];
		}

		$this->declarationCache[$schemaId] = [];
		$this->declarationCache[$schemaId] = $this->readDeclarations(schemaId: $schemaId);

		return $this->declarationCache[$schemaId];
	}//end declarationsFor()

	/**
	 * The date declarations of a schema, read from it; none (logged) when it cannot be read.
	 *
	 * @param string $schemaId The schema.
	 *
	 * @return array<int, ObjectDateDeclaration> The declarations.
	 */
	private function readDeclarations(string $schemaId): array {
		try {
			$schema = $this->sources->schemas->find($schemaId);
			return $this->declarationsOn(schema: $schema);
		} catch (Throwable $failure) {
			$this->logger->warning(
				'[ObjectCalendarFeedService] Could not read date declarations for schema '
				. $schemaId . ': ' . $failure->getMessage()
			);
			return [];
		}
	}//end readDeclarations()

	/**
	 * The declarations a schema carries, or none when it is not calendar-enabled.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return array<int, ObjectDateDeclaration> The declarations.
	 *
	 * @spec openspec/specs/calendar-provider/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ObjectDateDeclaration::allFromConfig
	 * is a named constructor; a factory for one parse would add a class to hide a
	 * static.
	 */
	private function declarationsOn(Schema $schema): array {
		$config = $schema->getCalendarProviderConfig();

		if ($config === null) {
			return [];
		}

		return ObjectDateDeclaration::allFromConfig(calendarConfig: $config);
	}//end declarationsOn()

	/**
	 * Whether a schema's calendar configuration declares date kinds.
	 *
	 * The platform calendar asks this before it renders a schema through this
	 * generator; an unreadable declaration throws, as it does for the feed.
	 *
	 * @param array<string, mixed> $calendarConfig The schema's calendar provider configuration.
	 *
	 * @return boolean True when at least one date kind is declared.
	 *
	 * @throws Throwable When the declaration cannot be read.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ObjectDateDeclaration::allFromConfig is the declaration's named constructor.
	 *
	 * @spec openspec/specs/calendar-provider/spec.md#requirement-a-date-property-declares-what-kind-of-date-it-is-req-odf-002
	 */
	#[\Override]
	public function declaresDates(array $calendarConfig): bool {
		return ObjectDateDeclaration::allFromConfig(calendarConfig: $calendarConfig) !== [];
	}//end declaresDates()

	/**
	 * The time zone a timed event publishes in.
	 *
	 * @return DateTimeZone The tenant zone, falling back to UTC.
	 *
	 * @spec openspec/specs/calendar-provider/spec.md
	 */
	private function tenantTimeZone(): DateTimeZone {
		try {
			return $this->rendering->dateTimeZone->getTimeZone();
		} catch (Throwable $failure) {
			unset($failure);
			return new DateTimeZone('UTC');
		}
	}//end tenantTimeZone()
}//end class
