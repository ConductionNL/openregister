<?php

/**
 * PollLinkService — Tier-2 polls integration service.
 *
 * Composes the {@see PollLinkMapper} with direct queries into NC Polls'
 * own tables (`oc_polls_polls`, `oc_polls_options`, `oc_polls_votes`)
 * to provide the picker + inline-create UX surface area:
 *
 *   - linkPoll(uuid, registerId, schemaId, pollId)          — link existing poll
 *   - createAndLinkPoll(target, draft)                       — create + link new
 *   - unlinkPoll(uuid, pollId)
 *   - getLinkedPolls(uuid)                                  — list, enriched
 *   - getAvailablePolls(search?)                            — picker source
 *
 * Polls' own `PollService::list` requires Polls' UserSession to be
 * populated (which it isn't when OR serves the sub-resource), so this
 * service uses the same DB-direct pattern as Phase B-3 PollsProvider:
 * raw queries against `oc_polls_*` tables. When Polls is unavailable,
 * `getLinkedPolls` still returns the persisted link row so historical
 * references survive even after Polls is uninstalled.
 *
 * The `createAndLinkPoll` path INSERTs directly into `oc_polls_polls` +
 * `oc_polls_options` because Polls' `PollService::add` also depends on
 * Polls' UserSession + `requestAccessControl`, and the create flow runs
 * inside an OR controller where that session isn't bootstrapped.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)   Composes PollLinkMapper, IDBConnection,
 *   IAppManager, IUserSession, and LoggerInterface; each is a distinct orchestration
 *   concern for direct-DB poll creation and user-session handling.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use DateTime;
use Exception;
use OCA\OpenRegister\Db\PollLink;
use OCA\OpenRegister\Db\PollLinkMapperInterface;
use OCP\App\IAppManager;
use OCP\IDBConnection;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * PollLinkService.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)   Composes mapper + DB
 *     + IAppManager + IUserSession + logger. Each dependency is
 *     required.
 */
class PollLinkService implements PollLinkServiceInterface {

	/**
	 * Reads polls, options and votes from the NC Polls tables.
	 *
	 * @var PollRowReader
	 */
	private readonly PollRowReader $rows;

	/**
	 * Writes a created poll and its options into the NC Polls tables.
	 *
	 * @var PollRecordWriter
	 */
	private readonly PollRecordWriter $records;
	/**
	 * Constructor.
	 *
	 * @param PollLinkMapperInterface $pollLinkMapper Persistence for link rows.
	 * @param IDBConnection $db Database connection.
	 * @param LinkServiceRuntimeInterface $runtime Whether the app is enabled, the current user, and the logger.
	 */
	public function __construct(
		private readonly PollLinkMapperInterface $pollLinkMapper,
		IDBConnection $db,
		private readonly LinkServiceRuntimeInterface $runtime,
	) {
		$this->rows    = new PollRowReader(db: $db, runtime: $runtime);
		$this->records = new PollRecordWriter(db: $db, runtime: $runtime);
	}//end __construct()

	/**
	 * Whether NC Polls is installed + enabled for the current user.
	 *
	 * @return bool
	 */
	#[\Override]
	public function isPollsAvailable(): bool {
		return $this->runtime->appManager()->isEnabledForUser('polls');
	}//end isPollsAvailable()

	/**
	 * Link an existing Polls poll to an OR object.
	 *
	 * Idempotent: a duplicate link raises a 409 Exception (callers
	 * should surface as HTTP 409 to the UI).
	 *
	 * @param LinkTarget $target The object to link to.
	 * @param int $pollId Polls poll id.
	 *
	 * @return PollLink The persisted link row.
	 *
	 * @throws Exception On missing user, missing poll (404), duplicate (409).
	 *
	 * @spec openspec/specs/generic-integrations/spec.md
	 */
	#[\Override]
	public function linkPoll(LinkTarget $target, int $pollId): PollLink {
		$user = $this->runtime->userSession()->getUser() ?? throw new Exception('No user logged in');
		$this->assertLinkable(objectUuid: $target->objectUuid, pollId: $pollId);

		$pollRow = $this->ownedPollRow(pollId: $pollId, uid: $user->getUID());
		$stats   = $this->rows->liveStats(pollId: $pollId, pollRow: $pollRow);
		$poll    = new PollIdentity(id: $pollId, title: (string)($pollRow['title'] ?? ''), type: (string)($pollRow['type'] ?? ''));
		$link    = $this->newPollLink(poll: $poll, stats: $stats);
		$target->stamp(link: $link, linkedBy: $user->getUID());

		return $this->pollLinkMapper->insert($link);
	}//end linkPoll()

	/**
	 * Refuse a link that already exists (409) or a link while Polls is unavailable (503).
	 *
	 * @param string $objectUuid Parent OR object uuid.
	 * @param int    $pollId     Polls poll id.
	 *
	 * @return void
	 *
	 * @throws Exception On a duplicate link (409) or when Polls is not available (503).
	 */
	private function assertLinkable(string $objectUuid, int $pollId): void {
		if ($this->pollLinkMapper->findByObjectAndPoll($objectUuid, $pollId) !== null) {
			throw new Exception('Poll already linked to this object', 409);
		}

		if ($this->isPollsAvailable() === false) {
			throw new Exception('Polls is not available', 503);
		}
	}//end assertLinkable()

	/**
	 * The `polls_polls` row of a poll the caller owns.
	 *
	 * Only a poll the caller owns, as the picker lists them; another user's poll
	 * answers the same 404 as a poll that does not exist.
	 *
	 * @param int    $pollId Polls poll id.
	 * @param string $uid    The caller.
	 *
	 * @return array<string,mixed> The poll row.
	 *
	 * @throws Exception When the poll is missing or owned by someone else (404).
	 */
	private function ownedPollRow(int $pollId, string $uid): array {
		$pollRow = $this->rows->fetchPollRow(pollId: $pollId);
		if ($pollRow === null || (string)($pollRow['owner'] ?? '') !== $uid) {
			throw new Exception('Poll not found', 404);
		}

		return $pollRow;
	}//end ownedPollRow()

	/**
	 * Assemble an unsaved PollLink entity; the caller sets the object.
	 *
	 * @param PollIdentity        $poll  Polls poll id, title and type.
	 * @param array<string,mixed> $stats `{ deadline, closed, voterCount, optionCount }`.
	 *
	 * @return PollLink The unsaved entity.
	 */
	private function newPollLink(PollIdentity $poll, array $stats): PollLink {
		$link = new PollLink();
		$link->setPollId($poll->id);
		$link->setPollTitle($poll->title);
		$link->setPollType($poll->type);
		$link->setDeadline($stats['deadline']);
		$link->setVoterCount($stats['voterCount']);
		$link->setOptionCount($stats['optionCount']);
		$link->setClosed($stats['closed']);

		return $link;
	}//end newPollLink()

	/**
	 * Unlink a poll from an object.
	 *
	 * @param string $objectUuid Parent OR object uuid.
	 * @param int $pollId Polls poll id.
	 *
	 * @return void
	 *
	 * @throws Exception When no matching link is found (404).
	 *
	 * @spec openspec/specs/generic-integrations/spec.md
	 */
	#[\Override]
	public function unlinkPoll(string $objectUuid, int $pollId): void {
		$deleted = $this->pollLinkMapper->deleteByObjectAndPoll($objectUuid, $pollId);
		if ($deleted === 0) {
			throw new Exception('Poll link not found', 404);
		}
	}//end unlinkPoll()

	/**
	 * Return the linked polls for an object, with the tally counts and
	 * `closed` flag refreshed from `oc_polls_polls` on every call.
	 *
	 * Session-workaround pattern (Phase B-3 commit 73b49f3ad): Polls'
	 * own PollService can't run inside an OR controller because Polls'
	 * UserSession isn't populated, so we read directly from
	 * `oc_polls_polls` / `oc_polls_votes`. When Polls is unavailable
	 * the cached link-row values are returned unchanged.
	 *
	 * @param string $objectUuid Parent OR object uuid.
	 *
	 * @return array<int,array<string,mixed>>
	 *
	 * @spec openspec/specs/generic-integrations/spec.md
	 */
	#[\Override]
	public function getLinkedPolls(string $objectUuid): array {
		$links     = $this->pollLinkMapper->findByObjectUuid($objectUuid);
		$available = $this->isPollsAvailable();

		$results = [];
		foreach ($links as $link) {
			$row = $link->jsonSerialize();
			if ($available === true) {
				$row = $this->withLiveStats(row: $row, pollId: (int)$link->getPollId());
			}

			// NC Polls routes votes at /apps/polls/vote/{id}; the legacy
			// /index.php prefix breaks under the SPA's <base href> (the path
			// doubled to /apps/polls/index.php/apps/polls/vote/… on navigation).
			$row['url'] = '/apps/polls/vote/' . ($row['pollId'] ?? '');
			$results[] = $row;
		}

		return $results;
	}//end getLinkedPolls()

	/**
	 * A serialised link row with title, type, deadline, tallies and closed flag
	 * refreshed from `oc_polls_polls`; unchanged when the poll is gone.
	 *
	 * @param array<string,mixed> $row    The serialised link row.
	 * @param int                 $pollId Poll id.
	 *
	 * @return array<string,mixed>
	 */
	private function withLiveStats(array $row, int $pollId): array {
		$pollRow = $this->rows->fetchPollRow(pollId: $pollId);
		if ($pollRow === null) {
			return $row;
		}

		$row['pollTitle'] = (string)($pollRow['title'] ?? $row['pollTitle']);
		$row['pollType']  = (string)($pollRow['type'] ?? $row['pollType']);
		$row = array_merge($row, self::statFields(stats: $this->rows->liveStats(pollId: $pollId, pollRow: $pollRow)));

		$tally          = $this->optionTally(pollId: $pollId);
		$row['options'] = $tally['options'];
		$row['tally']   = $tally['totals'];

		return $row;
	}//end withLiveStats()

	/**
	 * The serialised form of live stats: deadline as ATOM, tallies and closed flag.
	 *
	 * @param array{deadline:?DateTime,closed:bool,voterCount:int,optionCount:int} $stats The live stats.
	 *
	 * @return array{deadline:?string,voterCount:int,optionCount:int,closed:bool}
	 */
	private static function statFields(array $stats): array {
		return [
			'deadline' => $stats['deadline']?->format(DateTime::ATOM),
			'voterCount' => $stats['voterCount'],
			'optionCount' => $stats['optionCount'],
			'closed' => $stats['closed'],
		];
	}//end statFields()

	/**
	 * Per-option answers and the reader's own answer, from `oc_polls_options`
	 * and `oc_polls_votes` (only the non-deleted rows).
	 *
	 * Each option carries `votes` (its yes answers, what the tab's bar shows),
	 * `yes`, `no`, `maybe` and `ownAnswer` ('' when the reader did not answer).
	 * `totals` sums the answers over all options. A failed read gives no options.
	 *
	 * @param int $pollId Poll id.
	 *
	 * @return array{options:array<int,array<string,mixed>>,totals:array{yes:int,no:int,maybe:int}}
	 *
	 * @spec openspec/specs/integration-polls/spec.md#requirement-poll-lifecycle-display
	 */
	private function optionTally(int $pollId): array {
		$uid = (string)($this->runtime->userSession()->getUser()?->getUID() ?? '');
		try {
			$options = $this->rows->liveOptionRows(pollId: $pollId);
			$votes   = $this->rows->liveVoteRows(pollId: $pollId);
		} catch (Throwable $e) {
			$this->runtime->logger()->debug('optionTally failed: ' . $e->getMessage());
			return ['options' => [], 'totals' => ['yes' => 0, 'no' => 0, 'maybe' => 0]];
		}

		return self::tallyRows(rows: ['options' => $options, 'votes' => $votes], uid: $uid);
	}//end optionTally()

	/**
	 * Count answers per option text; an answer other than yes/no/maybe is ignored.
	 *
	 * @param array{options:array<int,array<string,mixed>>,votes:array<int,array<string,mixed>>} $rows The
	 *        `polls_options` rows (id, poll_option_text) and the `polls_votes` rows (vote_option_text, vote_answer, user_id).
	 * @param string $uid The reader, whose own answer is marked.
	 *
	 * @return array{options:array<int,array<string,mixed>>,totals:array{yes:int,no:int,maybe:int}}
	 *
	 * @spec openspec/specs/integration-polls/spec.md#requirement-poll-lifecycle-display
	 */
	public static function tallyRows(array $rows, string $uid): array {
		['options' => $options, 'votes' => $votes] = $rows;
		$byText = self::emptyOptionRows(options: $options);
		$totals = ['yes' => 0, 'no' => 0, 'maybe' => 0];
		foreach ($votes as $vote) {
			$read            = self::readVote(vote: $vote, uid: $uid);
			[$text, $answer] = $read;
			if (isset($byText[$text]) === true && isset($totals[$answer]) === true) {
				$byText[$text] = self::countVote(row: $byText[$text], read: $read);
				$totals[$answer]++;
			}
		}

		return ['options' => self::withYesVotes(rows: $byText), 'totals' => $totals];
	}//end tallyRows()

	/**
	 * One zero-count tally row per option, keyed by option text.
	 *
	 * @param array<int,array<string,mixed>> $options `polls_options` rows (id, poll_option_text).
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private static function emptyOptionRows(array $options): array {
		$byText = [];
		foreach ($options as $option) {
			$text          = (string)($option['poll_option_text'] ?? '');
			$byText[$text] = ['id' => (int)($option['id'] ?? 0), 'text' => $text, 'votes' => 0, 'yes' => 0, 'no' => 0, 'maybe' => 0, 'ownAnswer' => ''];
		}

		return $byText;
	}//end emptyOptionRows()

	/**
	 * A vote as [option text, answer, whether it is the reader's own].
	 *
	 * @param array<string,mixed> $vote A `polls_votes` row.
	 * @param string              $uid  The reader; '' marks no vote as own.
	 *
	 * @return array{0:string,1:string,2:bool}
	 */
	private static function readVote(array $vote, string $uid): array {
		$own = ($uid !== '' && (string)($vote['user_id'] ?? '') === $uid);

		return [(string)($vote['vote_option_text'] ?? ''), (string)($vote['vote_answer'] ?? ''), $own];
	}//end readVote()

	/**
	 * A tally row with one more answer counted, marked as own when it is.
	 *
	 * @param array<string,mixed>          $row  The option's tally row.
	 * @param array{0:string,1:string,2:bool} $read The vote, as readVote() gives it.
	 *
	 * @return array<string,mixed>
	 */
	private static function countVote(array $row, array $read): array {
		[, $answer, $own] = $read;
		$row[$answer]++;
		if ($own === true) {
			$row['ownAnswer'] = $answer;
		}

		return $row;
	}//end countVote()

	/**
	 * The tally rows as a list, each with `votes` set to its yes answers.
	 *
	 * @param array<string,array<string,mixed>> $rows Tally rows keyed by option text.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private static function withYesVotes(array $rows): array {
		$list = [];
		foreach ($rows as $row) {
			$row['votes'] = $row['yes'];
			$list[]       = $row;
		}

		return $list;
	}//end withYesVotes()

	/**
	 * Return polls visible to the current user (picker source).
	 *
	 * Filters out polls already deleted in Polls. Optional substring
	 * search against the poll title.
	 *
	 * @param string|null $search Optional title-substring filter.
	 *
	 * @return array<int,array{id:int,title:string,type:string,deadline:?string,closed:bool,voterCount:int,optionCount:int}>
	 *
	 * @spec openspec/specs/generic-integrations/spec.md
	 */
	#[\Override]
	public function getAvailablePolls(?string $search = null): array {
		if ($this->isPollsAvailable() === false) {
			return [];
		}

		$user = $this->runtime->userSession()->getUser();
		if ($user === null) {
			return [];
		}

		$out = [];
		foreach ($this->rows->ownedPollRows(uid: $user->getUID(), search: $search) as $row) {
			$out[] = $this->pickerRow(row: $row);
		}

		return $out;
	}//end getAvailablePolls()

	/**
	 * A picker row for one `polls_polls` row, with live tallies.
	 *
	 * @param array<string,mixed> $row The poll row.
	 *
	 * @return array{id:int,title:string,type:string,deadline:?string,closed:bool,voterCount:int,optionCount:int}
	 */
	private function pickerRow(array $row): array {
		$pollId = (int)($row['id'] ?? 0);
		$stats  = $this->rows->liveStats(pollId: $pollId, pollRow: $row);

		return [
			'id' => $pollId,
			'title' => (string)($row['title'] ?? ''),
			'type' => (string)($row['type'] ?? ''),
			'deadline' => $stats['deadline']?->format(DateTime::ATOM),
			'closed' => $stats['closed'],
			'voterCount' => $stats['voterCount'],
			'optionCount' => $stats['optionCount'],
		];
	}//end pickerRow()

	/**
	 * Create a new Polls poll and link it to an OR object in one operation.
	 *
	 * Direct INSERT into `oc_polls_polls` + `oc_polls_options` (session
	 * workaround, see class docblock). The new poll is owned by the
	 * current user and uses the default access setting.
	 *
	 * @param LinkTarget $target The object to link to.
	 * @param PollDraft  $draft  Title (required), description, type, options and deadline.
	 *
	 * @return PollLink The persisted link row.
	 *
	 * @throws Exception On missing user, Polls unavailable, or create failure.
	 *
	 * @spec openspec/specs/generic-integrations/spec.md
	 */
	#[\Override]
	public function createAndLinkPoll(LinkTarget $target, PollDraft $draft): PollLink {
		$user = $this->runtime->userSession()->getUser() ?? throw new Exception('No user logged in');

		if ($this->isPollsAvailable() === false) {
			throw new Exception('Polls is not available', 503);
		}

		if (trim($draft->title) === '') {
			throw new Exception('Title is required', 400);
		}

		$draft = $draft->ownedBy(owner: $user->getUID(), created: time());

		$pollId = $this->records->insertPollRecord(draft: $draft);

		$link = $this->buildPollLink(draft: $draft, pollId: $pollId);
		$target->stamp(link: $link, linkedBy: $draft->owner());

		return $this->pollLinkMapper->insert($link);
	}//end createAndLinkPoll()

	/**
	 * Assemble an unsaved PollLink entity for a created poll; the caller sets the object.
	 *
	 * @param PollDraft $draft  The poll, with owner.
	 * @param int       $pollId Newly created Polls poll id.
	 *
	 * @return PollLink The unsaved entity.
	 */
	private function buildPollLink(PollDraft $draft, int $pollId): PollLink {
		$stats = ['deadline' => $draft->deadlineDateTime(), 'closed' => false, 'voterCount' => 0, 'optionCount' => count($draft->options())];

		return $this->newPollLink(poll: new PollIdentity(id: $pollId, title: $draft->storedTitle(), type: $draft->pollType()), stats: $stats);
	}//end buildPollLink()
}//end class
