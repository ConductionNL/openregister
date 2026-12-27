<?php

/**
 * TimelineEntry entity: one timeline entry, as a record.
 *
 * A note is still a Nextcloud comment and the comment still carries the text.
 * This row is what makes the entry a RECORD rather than a line of prose: it
 * holds the stable uuid a link can point at, the object the entry hangs on,
 * the kind it was written as and the fields that kind declares, the author,
 * the internal or public flag `timeline-entry-visibility` introduced, the pin,
 * the follow-up state, the raw inbound source and the language it arrived in.
 *
 * The message is copied onto the row on purpose. The entry is its own indexed
 * item (D-1), so a search can say which entry on which case, and the
 * visibility filter can be a query condition instead of a filter applied to a
 * page that was already built. The comment stays the authority for the text;
 * every write that changes the comment rewrites this copy in the same call.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Db;

use DateTime;
use JsonSerializable;
use OCP\AppFramework\Db\Entity;
use stdClass;

/**
 * TimelineEntry.
 *
 * @method string|null getUuid()
 * @method void setUuid(?string $uuid)
 * @method string|null getObjectUuid()
 * @method void setObjectUuid(?string $objectUuid)
 * @method string|null getRegister()
 * @method void setRegister(?string $register)
 * @method string|null getSchema()
 * @method void setSchema(?string $schema)
 * @method integer|null getCommentId()
 * @method void setCommentId(?int $commentId)
 * @method string|null getKind()
 * @method void setKind(?string $kind)
 * @method string|null getAuthor()
 * @method void setAuthor(?string $author)
 * @method string getVisibility()
 * @method void setVisibility(string $visibility)
 * @method string|null getMessage()
 * @method void setMessage(?string $message)
 * @method array|null getFields()
 * @method void setFields(?array $fields)
 * @method string|null getFollowUp()
 * @method void setFollowUp(?string $followUp)
 * @method string|null getClosedBy()
 * @method void setClosedBy(?string $closedBy)
 * @method DateTime|null getClosedAt()
 * @method void setClosedAt(?DateTime $closedAt)
 * @method boolean|null getPinned()
 * @method void setPinned(?bool $pinned)
 * @method string|null getPinnedBy()
 * @method void setPinnedBy(?string $pinnedBy)
 * @method DateTime|null getPinnedAt()
 * @method void setPinnedAt(?DateTime $pinnedAt)
 * @method string|null getLanguage()
 * @method void setLanguage(?string $language)
 * @method string|null getAudienceGroups()
 * @method void setAudienceGroups(?string $audienceGroups)
 * @method string|null getRawSource()
 * @method void setRawSource(?string $rawSource)
 * @method array|null getRawHeaders()
 * @method void setRawHeaders(?array $rawHeaders)
 * @method string|null getWithdrawnBy()
 * @method void setWithdrawnBy(?string $withdrawnBy)
 * @method DateTime|null getWithdrawnAt()
 * @method void setWithdrawnAt(?DateTime $withdrawnAt)
 * @method string|null getWithdrawnReason()
 * @method void setWithdrawnReason(?string $withdrawnReason)
 * @method array|null getSiblings()
 * @method void setSiblings(?array $siblings)
 * @method DateTime|null getCreated()
 * @method void setCreated(?DateTime $created)
 * @method DateTime|null getUpdated()
 * @method void setUpdated(?DateTime $updated)
 *
 * @psalm-suppress PropertyNotSetInConstructor $id is set by Nextcloud's Entity base class
 *
 * @SuppressWarnings(PHPMD.TooManyFields) The fields ARE the record. Each one is
 * a column this change exists to add, and splitting them across entities would
 * mean a join per timeline row and a second place for the visibility flag to
 * disagree with the first.
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
class TimelineEntry extends Entity implements JsonSerializable {

	/**
	 * A follow-up that nobody has answered yet.
	 *
	 * @var string
	 */
	public const FOLLOW_UP_OPEN = 'open';

	/**
	 * A follow-up somebody closed, with their name and the time on the row.
	 *
	 * @var string
	 */
	public const FOLLOW_UP_DONE = 'done';

	/**
	 * The author prefix of an entry written by someone without an account (a colon never occurs in a user id).
	 *
	 * @var string
	 */
	public const EXTERNAL_AUTHOR_PREFIX = 'external:';

	/**
	 * The stable id of the entry, which is what a link points at.
	 *
	 * @var string|null
	 */
	protected ?string $uuid = null;

	/**
	 * The object the entry hangs on.
	 *
	 * @var string|null
	 */
	protected ?string $objectUuid = null;

	/**
	 * The register, as the caller addressed it.
	 *
	 * @var string|null
	 */
	protected ?string $register = null;

	/**
	 * The schema, as the caller addressed it.
	 *
	 * @var string|null
	 */
	protected ?string $schema = null;

	/**
	 * The Nextcloud comment carrying the text, when a note backs the entry.
	 *
	 * @var integer|null
	 */
	protected ?int $commentId = null;

	/**
	 * The declared kind, or null for a plain note.
	 *
	 * @var string|null
	 */
	protected ?string $kind = null;

	/**
	 * The uid that wrote the entry.
	 *
	 * @var string|null
	 */
	protected ?string $author = null;

	/**
	 * `internal` or `public`, never absent: a missing flag reads as internal.
	 *
	 * @var string
	 */
	protected string $visibility = 'internal';

	/**
	 * The entry text, copied for the index.
	 *
	 * @var string|null
	 */
	protected ?string $message = null;

	/**
	 * The values the kind's declared properties carry.
	 *
	 * @var array<string,mixed>|null
	 */
	protected ?array $fields = null;

	/**
	 * `open`, `done`, or null when the kind declares no follow-up.
	 *
	 * @var string|null
	 */
	protected ?string $followUp = null;

	/**
	 * Who closed the follow-up.
	 *
	 * @var string|null
	 */
	protected ?string $closedBy = null;

	/**
	 * When the follow-up was closed.
	 *
	 * @var DateTime|null
	 */
	protected ?DateTime $closedAt = null;

	/**
	 * Whether the entry sorts first on the timeline.
	 *
	 * @var boolean|null
	 */
	protected ?bool $pinned = false;

	/**
	 * Who pinned it. The pin is on the record, so the reader sees a name (D-4).
	 *
	 * @var string|null
	 */
	protected ?string $pinnedBy = null;

	/**
	 * When it was pinned.
	 *
	 * @var DateTime|null
	 */
	protected ?DateTime $pinnedAt = null;

	/**
	 * The language the entry was detected to be in.
	 *
	 * @var string|null
	 */
	protected ?string $language = null;

	/**
	 * The groups the entry is for, stored as `,group-a,group-b,` so a reader's
	 * group is matched in the statement on every database; null for an entry
	 * every reader of its visibility may read. Use audienceGroupList().
	 *
	 * @var string|null
	 */
	protected ?string $audienceGroups = null;

	/**
	 * Who withdrew the entry. A withdrawn entry leaves the working timeline and
	 * stays in the record (D-C29-4).
	 *
	 * @var string|null
	 */
	protected ?string $withdrawnBy = null;

	/**
	 * When it was withdrawn; null while the entry is in the working timeline.
	 *
	 * @var DateTime|null
	 */
	protected ?DateTime $withdrawnAt = null;

	/**
	 * Why it was withdrawn.
	 *
	 * @var string|null
	 */
	protected ?string $withdrawnReason = null;

	/**
	 * The raw inbound message, exactly as it arrived (D-5).
	 *
	 * @var string|null
	 */
	protected ?string $rawSource = null;

	/**
	 * The headers of the raw inbound message.
	 *
	 * @var array<string,mixed>|null
	 */
	protected ?array $rawHeaders = null;

	/**
	 * The entries a multi-object note wrote beside this one.
	 *
	 * @var array<int,mixed>|null
	 */
	protected ?array $siblings = null;

	/**
	 * When the entry was written.
	 *
	 * @var DateTime|null
	 */
	protected ?DateTime $created = null;

	/**
	 * When the record last changed.
	 *
	 * @var DateTime|null
	 */
	protected ?DateTime $updated = null;

	/**
	 * The column types, in the order the table declares them.
	 *
	 * @var array<string, string>
	 */
	private const FIELD_TYPES = [
		'uuid' => 'string',
		'objectUuid' => 'string',
		'register' => 'string',
		'schema' => 'string',
		'commentId' => 'integer',
		'kind' => 'string',
		'author' => 'string',
		'visibility' => 'string',
		'message' => 'string',
		'fields' => 'json',
		'followUp' => 'string',
		'closedBy' => 'string',
		'closedAt' => 'datetime',
		'pinned' => 'boolean',
		'pinnedBy' => 'string',
		'pinnedAt' => 'datetime',
		'language' => 'string',
		'audienceGroups' => 'string',
		'withdrawnBy' => 'string',
		'withdrawnAt' => 'datetime',
		'withdrawnReason' => 'string',
		'rawSource' => 'string',
		'rawHeaders' => 'json',
		'siblings' => 'json',
		'created' => 'datetime',
		'updated' => 'datetime',
	];

	/**
	 * Constructor.
	 */
	public function __construct() {
		foreach (self::FIELD_TYPES as $fieldName => $type) {
			$this->addType(fieldName: $fieldName, type: $type);
		}

	}//end __construct()

	/**
	 * The entry as the API returns it.
	 *
	 * The raw source is NOT here. It is large, it is asked for by the one
	 * reader who is settling a dispute, and putting it in every timeline page
	 * would send a mailbox down the wire to draw a list. It has its own
	 * endpoint, under the same access as the entry (D-5).
	 *
	 * @return array<string, mixed> The row as the API returns it.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	#[\Override]
	public function jsonSerialize(): array {
		return array_merge($this->identityJson(), $this->contentJson(), $this->externalAuthorJson(), $this->closedAndPinnedJson(), $this->stateJson());

	}//end jsonSerialize()

	/**
	 * Where the entry belongs: its ids and the object, register and schema it is on.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	private function identityJson(): array {
		return [
			'id' => $this->uuid,
			'rowId' => $this->id,
			'objectUuid' => $this->objectUuid,
			'register' => $this->register,
			'schema' => $this->schema,
			'commentId' => $this->commentId,
		];

	}//end identityJson()

	/**
	 * What the entry says: kind, author, audience and its message.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	private function contentJson(): array {
		return [
			'kind' => $this->kind,
			'author' => $this->author,
			'visibility' => $this->visibility,
			'message' => $this->message,
			'fields' => self::fieldsMap(fields: $this->fields),
			'followUp' => $this->followUp,
		];

	}//end contentJson()

	/**
	 * For an author without an account, the flag and the name a reader shows instead of an account lookup.
	 *
	 * @return array<string, mixed> `authorExternal` and `authorDisplayName`, or nothing for any other author.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-synced-note-is-on-the-timeline-under-its-sources-author-and-time-req-syn-014
	 */
	private function externalAuthorJson(): array {
		if ($this->author === null || str_starts_with($this->author, self::EXTERNAL_AUTHOR_PREFIX) === false) {
			return [];
		}

		return ['authorExternal' => true, 'authorDisplayName' => substr($this->author, strlen(self::EXTERNAL_AUTHOR_PREFIX))];

	}//end externalAuthorJson()

	/**
	 * Who closed and who pinned the entry, and when.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	private function closedAndPinnedJson(): array {
		return [
			'closedBy' => $this->closedBy,
			'closedAt' => $this->closedAt?->format(DateTime::ATOM),
			'pinned' => ($this->pinned === true),
			'pinnedBy' => $this->pinnedBy,
			'pinnedAt' => $this->pinnedAt?->format(DateTime::ATOM),
		];

	}//end closedAndPinnedJson()

	/**
	 * The entry's language, audience, source, siblings, withdrawal and timestamps.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	private function stateJson(): array {
		return [
			'language' => $this->language,
			'audienceGroups' => $this->audienceGroupList(),
			'hasSource' => ($this->rawSource !== null && $this->rawSource !== ''),
			'siblings' => ($this->siblings ?? []),
			'withdrawn' => $this->withdrawal(),
			'created' => $this->created?->format(DateTime::ATOM),
			'updated' => $this->updated?->format(DateTime::ATOM),
		];

	}//end stateJson()

	/**
	 * The groups the entry is for; empty when it names none.
	 *
	 * @return array<int, string> The group ids.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function audienceGroupList(): array {
		if ($this->audienceGroups === null || trim($this->audienceGroups, ',') === '') {
			return [];
		}

		return array_values(array_filter(explode(',', $this->audienceGroups), static fn (string $group): bool => $group !== ''));
	}//end audienceGroupList()

	/**
	 * Name the groups the entry is for; an empty list clears them.
	 *
	 * @param array<int, string> $groups The group ids, none containing a comma.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function setAudienceGroupList(array $groups): void {
		if ($groups === []) {
			$this->setAudienceGroups(null);
			return;
		}

		$this->setAudienceGroups(','.implode(',', $groups).',');
	}//end setAudienceGroupList()

	/**
	 * The entry's fields as a JSON object, `{}` when it holds none.
	 *
	 * `fields` is a map of field name to value. An empty PHP array encodes as
	 * `[]`, which a client reads as a list, so a plain note answered `[]` where
	 * every entry with fields answered an object.
	 *
	 * @param array|null $fields The stored fields.
	 *
	 * @return array|\stdClass The fields, or an empty object.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	private static function fieldsMap(?array $fields): array|\stdClass {
		if ($fields === null || $fields === []) {
			return new stdClass();
		}

		return $fields;
	}//end fieldsMap()

	/**
	 * The withdrawal as the API returns it: who, when and why, or null.
	 *
	 * @return array{by: string|null, at: string, reason: string|null}|null
	 *
	 * @spec openspec/changes/archive/2026-12-05-object-archive-state/specs/object-lifecycle/spec.md#requirement-a-record-closes-to-new-entries-and-an-entry-can-be-withdrawn-or-locked-req-oas-006
	 */
	public function withdrawal(): ?array {
		if ($this->withdrawnAt === null) {
			return null;
		}

		return [
			'by' => $this->withdrawnBy,
			'at' => $this->withdrawnAt->format(DateTime::ATOM),
			'reason' => $this->withdrawnReason,
		];
	}//end withdrawal()
}//end class
