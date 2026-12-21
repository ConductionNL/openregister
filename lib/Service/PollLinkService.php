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
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Direct SQL inserts into oc_polls_polls
 *   and oc_polls_options are required because Polls' PollService depends on its own
 *   UserSession which is not bootstrapped in OR controller context.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use DateTime;
use Exception;
use OCA\OpenRegister\Db\PollLink;
use OCA\OpenRegister\Db\PollLinkMapperInterface;
use OCP\App\IAppManager;
use OCP\DB\QueryBuilder\IQueryBuilder;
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
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Direct table writes
 *     for the create+link path inflate the count; the alternative
 *     (re-implementing Polls' UserSession) would be worse.
 */
class PollLinkService implements PollLinkServiceInterface {
	/**
	 * Constructor.
	 *
	 * @param PollLinkMapperInterface $pollLinkMapper Persistence for link rows.
	 * @param IDBConnection $db Database connection.
	 * @param LinkServiceRuntime $runtime Whether the app is enabled, the current user, and the logger.
	 */
	public function __construct(
		private readonly PollLinkMapperInterface $pollLinkMapper,
		private readonly IDBConnection $db,
		private readonly LinkServiceRuntime $runtime,
	) {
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
		$stats   = $this->liveStats(pollId: $pollId, pollRow: $pollRow);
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
		$pollRow = $this->fetchPollRow(pollId: $pollId);
		if ($pollRow === null || (string)($pollRow['owner'] ?? '') !== $uid) {
			throw new Exception('Poll not found', 404);
		}

		return $pollRow;
	}//end ownedPollRow()

	/**
	 * The live deadline, closed flag and tallies of a poll row.
	 *
	 * @param int                 $pollId  Poll id.
	 * @param array<string,mixed> $pollRow The `polls_polls` row.
	 *
	 * @return array{deadline:?DateTime,closed:bool,voterCount:int,optionCount:int}
	 */
	private function liveStats(int $pollId, array $pollRow): array {
		$deadline = $this->expireToDateTime(expire: (int)($pollRow['expire'] ?? 0));

		return [
			'deadline' => $deadline,
			'closed' => ($deadline !== null && $deadline->getTimestamp() <= time()),
			'voterCount' => $this->fetchVoterCount(pollId: $pollId),
			'optionCount' => $this->fetchOptionCount(pollId: $pollId),
		];
	}//end liveStats()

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
		$pollRow = $this->fetchPollRow(pollId: $pollId);
		if ($pollRow === null) {
			return $row;
		}

		$row['pollTitle'] = (string)($pollRow['title'] ?? $row['pollTitle']);
		$row['pollType']  = (string)($pollRow['type'] ?? $row['pollType']);
		$row = array_merge($row, self::statFields(stats: $this->liveStats(pollId: $pollId, pollRow: $pollRow)));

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
			$options = $this->liveOptionRows(pollId: $pollId);
			$votes   = $this->liveVoteRows(pollId: $pollId);
		} catch (Throwable $e) {
			$this->runtime->logger()->debug('optionTally failed: ' . $e->getMessage());
			return ['options' => [], 'totals' => ['yes' => 0, 'no' => 0, 'maybe' => 0]];
		}

		return self::tallyRows(options: $options, votes: $votes, uid: $uid);
	}//end optionTally()

	/**
	 * The non-deleted `polls_options` rows of a poll, in their display order.
	 *
	 * @param int $pollId Poll id.
	 *
	 * @return array<int,array<string,mixed>> Rows with id and poll_option_text.
	 */
	private function liveOptionRows(int $pollId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id', 'poll_option_text')->from('polls_options');
		$this->whereLiveRowsOf(qb: $qb, pollId: $pollId);
		$qb->orderBy('order', 'ASC');

		return $qb->executeQuery()->fetchAll();
	}//end liveOptionRows()

	/**
	 * The non-deleted `polls_votes` rows of a poll.
	 *
	 * @param int $pollId Poll id.
	 *
	 * @return array<int,array<string,mixed>> Rows with vote_option_text, vote_answer and user_id.
	 */
	private function liveVoteRows(int $pollId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('vote_option_text', 'vote_answer', 'user_id')->from('polls_votes');
		$this->whereLiveRowsOf(qb: $qb, pollId: $pollId);

		return $qb->executeQuery()->fetchAll();
	}//end liveVoteRows()

	/**
	 * Count answers per option text; an answer other than yes/no/maybe is ignored.
	 *
	 * @param array<int,array<string,mixed>> $options `polls_options` rows (id, poll_option_text).
	 * @param array<int,array<string,mixed>> $votes   `polls_votes` rows (vote_option_text, vote_answer, user_id).
	 * @param string                         $uid     The reader, whose own answer is marked.
	 *
	 * @return array{options:array<int,array<string,mixed>>,totals:array{yes:int,no:int,maybe:int}}
	 *
	 * @spec openspec/specs/integration-polls/spec.md#requirement-poll-lifecycle-display
	 */
	public static function tallyRows(array $options, array $votes, string $uid): array {
		return (new PollVoteTally(uid: $uid))->rows(options: $options, votes: $votes);
	}//end tallyRows()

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
		foreach ($this->ownedPollRows(uid: $user->getUID(), search: $search) as $row) {
			$out[] = $this->pickerRow(row: $row);
		}

		return $out;
	}//end getAvailablePolls()

	/**
	 * The user's non-deleted polls, newest first, or none when the query fails.
	 *
	 * @param string      $uid    Owner user id.
	 * @param string|null $search Optional title-substring filter.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function ownedPollRows(string $uid, ?string $search): array {
		try {
			return $this->ownedPollsQuery(uid: $uid, search: $search)->executeQuery()->fetchAll();
		} catch (Throwable $e) {
			$this->runtime->logger()->warning('PollLinkService::getAvailablePolls failed: ' . $e->getMessage());
			return [];
		}
	}//end ownedPollRows()

	/**
	 * The query for the user's non-deleted polls, newest first.
	 *
	 * @param string      $uid    Owner user id.
	 * @param string|null $search Optional title-substring filter.
	 *
	 * @return IQueryBuilder
	 */
	private function ownedPollsQuery(string $uid, ?string $search): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id', 'title', 'type', 'expire')
			->from('polls_polls')
			->where($qb->expr()->eq('owner', $qb->createNamedParameter($uid)))
			->andWhere($qb->expr()->eq('deleted', $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT)))
			->orderBy('id', 'DESC');

		if ($search !== null && $search !== '') {
			$qb->andWhere($qb->expr()->iLike('title', $qb->createNamedParameter('%' . $search . '%')));
		}

		return $qb;
	}//end ownedPollsQuery()

	/**
	 * A picker row for one `polls_polls` row, with live tallies.
	 *
	 * @param array<string,mixed> $row The poll row.
	 *
	 * @return array{id:int,title:string,type:string,deadline:?string,closed:bool,voterCount:int,optionCount:int}
	 */
	private function pickerRow(array $row): array {
		$pollId = (int)($row['id'] ?? 0);
		$stats  = $this->liveStats(pollId: $pollId, pollRow: $row);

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

		$pollId = (new PollRecordWriter(db: $this->db, runtime: $this->runtime))->insert(draft: $draft);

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

	/**
	 * Fetch a poll row from `oc_polls_polls`.
	 *
	 * @param int $pollId Poll id.
	 *
	 * @return array<string,mixed>|null
	 */
	private function fetchPollRow(int $pollId): ?array {
		try {
			$qb = $this->db->getQueryBuilder();
			$qb->select('id', 'title', 'type', 'expire', 'owner', 'deleted')->from('polls_polls');
			$this->whereLivePoll(qb: $qb, pollId: $pollId);
			$row = $qb->executeQuery()->fetch();
			if ($row === false) {
				return null;
			}

			return $row;
		} catch (Throwable $e) {
			$this->runtime->logger()->debug('fetchPollRow failed: ' . $e->getMessage());
			return null;
		}
	}//end fetchPollRow()

	/**
	 * Restrict a `polls_polls` query to one poll, when it is not deleted.
	 *
	 * @param IQueryBuilder $qb     The query being built.
	 * @param int           $pollId Poll id.
	 *
	 * @return void
	 */
	private function whereLivePoll(IQueryBuilder $qb, int $pollId): void {
		$qb->where($qb->expr()->eq('id', $qb->createNamedParameter($pollId, IQueryBuilder::PARAM_INT)));
		$this->andNotDeleted(qb: $qb);
	}//end whereLivePoll()

	/**
	 * Restrict a query on a poll's child table (`poll_id`) to the non-deleted rows of one poll.
	 *
	 * @param IQueryBuilder $qb     The query being built.
	 * @param int           $pollId Poll id.
	 *
	 * @return void
	 */
	private function whereLiveRowsOf(IQueryBuilder $qb, int $pollId): void {
		$qb->where($qb->expr()->eq('poll_id', $qb->createNamedParameter($pollId, IQueryBuilder::PARAM_INT)));
		$this->andNotDeleted(qb: $qb);
	}//end whereLiveRowsOf()

	/**
	 * Keep only rows that are not deleted.
	 *
	 * @param IQueryBuilder $qb The query being built.
	 *
	 * @return void
	 */
	private function andNotDeleted(IQueryBuilder $qb): void {
		$qb->andWhere($qb->expr()->eq('deleted', $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT)));
	}//end andNotDeleted()

	/**
	 * Distinct user count that has cast at least one non-deleted vote.
	 *
	 * @param int $pollId Poll id.
	 *
	 * @return int
	 */
	private function fetchVoterCount(int $pollId): int {
		try {
			$qb = $this->db->getQueryBuilder();
			$qb->selectDistinct('user_id')->from('polls_votes');
			$this->whereLiveRowsOf(qb: $qb, pollId: $pollId);
			return count($qb->executeQuery()->fetchAll());
		} catch (Throwable $e) {
			return 0;
		}
	}//end fetchVoterCount()

	/**
	 * Count of non-deleted options on a poll.
	 *
	 * @param int $pollId Poll id.
	 *
	 * @return int
	 */
	private function fetchOptionCount(int $pollId): int {
		try {
			$qb = $this->db->getQueryBuilder();
			$qb->select($qb->func()->count('*', 'cnt'))->from('polls_options');
			$this->whereLiveRowsOf(qb: $qb, pollId: $pollId);
			// A missing count (false or null) casts to 0.
			return (int)$qb->executeQuery()->fetchOne();
		} catch (Throwable $e) {
			return 0;
		}
	}//end fetchOptionCount()

	/**
	 * Convert a Polls `expire` epoch column to a DateTime.
	 *
	 * Polls treats 0 as "no deadline".
	 *
	 * @param int $expire Epoch seconds or zero.
	 *
	 * @return DateTime|null
	 */
	private function expireToDateTime(int $expire): ?DateTime {
		if ($expire <= 0) {
			return null;
		}

		try {
			return new DateTime('@' . $expire);
		} catch (Throwable $e) {
			return null;
		}
	}//end expireToDateTime()
}//end class
