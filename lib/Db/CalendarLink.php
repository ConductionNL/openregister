<?php

/**
 * CalendarLink entity for linking CalDAV VEVENTs to OpenRegister objects.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use DateTime;
use JsonSerializable;
use OCP\AppFramework\Db\Entity;

/**
 * Class CalendarLink
 *
 * @method string getObjectUuid()
 * @method void setObjectUuid(string $objectUuid)
 * @method int getRegisterId()
 * @method void setRegisterId(int $registerId)
 * @method int getSchemaId()
 * @method void setSchemaId(int $schemaId)
 * @method string getCalendarUri()
 * @method void setCalendarUri(string $calendarUri)
 * @method int|null getCalendarId()
 * @method void setCalendarId(?int $calendarId)
 * @method string getEventUid()
 * @method void setEventUid(string $eventUid)
 * @method string getEventUri()
 * @method void setEventUri(string $eventUri)
 * @method string|null getSummary()
 * @method void setSummary(?string $summary)
 * @method DateTime|null getDtstart()
 * @method void setDtstart(?DateTime $dtstart)
 * @method DateTime|null getDtend()
 * @method void setDtend(?DateTime $dtend)
 * @method string|null getLocation()
 * @method void setLocation(?string $location)
 * @method string|null getPublicSummary()
 * @method void setPublicSummary(?string $publicSummary)
 * @method string|null getPublicLocation()
 * @method void setPublicLocation(?string $publicLocation)
 * @method string getLinkedBy()
 * @method void setLinkedBy(string $linkedBy)
 * @method DateTime getLinkedAt()
 * @method void setLinkedAt(DateTime $linkedAt)
 * @method bool getTaggedWithXor()
 * @method void setTaggedWithXor(bool $taggedWithXor)
 *
 * @psalm-suppress PropertyNotSetInConstructor $id is set by Nextcloud's Entity base class
 */
class CalendarLink extends Entity implements JsonSerializable {

	/**
	 * The object uuid.
	 *
	 * @var string|null
	 */
	protected ?string $objectUuid = null;

	/**
	 * The register id.
	 *
	 * @var integer|null
	 */
	protected ?int $registerId = null;

	/**
	 * The schema id.
	 *
	 * @var integer|null
	 */
	protected ?int $schemaId = null;

	/**
	 * The calendar uri.
	 *
	 * @var string|null
	 */
	protected ?string $calendarUri = null;

	/**
	 * The calendar id (denormalised for fast joins).
	 *
	 * @var integer|null
	 */
	protected ?int $calendarId = null;

	/**
	 * The event uid.
	 *
	 * @var string|null
	 */
	protected ?string $eventUid = null;

	/**
	 * The event uri (DAV uri).
	 *
	 * @var string|null
	 */
	protected ?string $eventUri = null;

	/**
	 * Event summary (cached at link-time).
	 *
	 * @var string|null
	 */
	protected ?string $summary = null;

	/**
	 * Event dtstart.
	 *
	 * @var DateTime|null
	 */
	protected ?DateTime $dtstart = null;

	/**
	 * Event dtend.
	 *
	 * @var DateTime|null
	 */
	protected ?DateTime $dtend = null;

	/**
	 * Event location.
	 *
	 * @var string|null
	 */
	protected ?string $location = null;

	/**
	 * What the event is called for the person the object is about; null keeps the event internal.
	 *
	 * @var string|null
	 */
	protected ?string $publicSummary = null;

	/**
	 * Where the event is, in words for the person the object is about.
	 *
	 * @var string|null
	 */
	protected ?string $publicLocation = null;

	/**
	 * The user who created the link.
	 *
	 * @var string|null
	 */
	protected ?string $linkedBy = null;

	/**
	 * When the link was created.
	 *
	 * @var DateTime|null
	 */
	protected ?DateTime $linkedAt = null;

	/**
	 * Whether the VEVENT also carries X-OPENREGISTER-* properties.
	 *
	 * @var boolean|null
	 */
	protected ?bool $taggedWithXor = false;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->addKeyTypes();
		$this->addDetailTypes();
	}//end __construct()

	/**
	 * Register the types of the columns that say what links to which event.
	 *
	 * @return void
	 */
	private function addKeyTypes(): void {
		$this->addType(fieldName: 'objectUuid', type: 'string');
		$this->addType(fieldName: 'registerId', type: 'integer');
		$this->addType(fieldName: 'schemaId', type: 'integer');
		$this->addType(fieldName: 'calendarUri', type: 'string');
		$this->addType(fieldName: 'calendarId', type: 'integer');
		$this->addType(fieldName: 'eventUid', type: 'string');
		$this->addType(fieldName: 'eventUri', type: 'string');
	}//end addKeyTypes()

	/**
	 * Register the types of the cached event details and link provenance.
	 *
	 * @return void
	 */
	private function addDetailTypes(): void {
		$this->addType(fieldName: 'summary', type: 'string');
		$this->addType(fieldName: 'dtstart', type: 'datetime');
		$this->addType(fieldName: 'dtend', type: 'datetime');
		$this->addType(fieldName: 'location', type: 'string');
		$this->addType(fieldName: 'publicSummary', type: 'string');
		$this->addType(fieldName: 'publicLocation', type: 'string');
		$this->addType(fieldName: 'linkedBy', type: 'string');
		$this->addType(fieldName: 'linkedAt', type: 'datetime');
		$this->addType(fieldName: 'taggedWithXor', type: 'boolean');
	}//end addDetailTypes()

	/**
	 * JSON serialization in CnCalendarTab-consumer shape.
	 *
	 * Mirrors CalendarEventService::veventToArray() so the UNION read
	 * path in CalendarLinkService can return a homogeneous array of
	 * rows regardless of source.
	 *
	 * @return array<string,mixed>
	 */
	#[\Override]
	public function jsonSerialize(): array {
		return array_merge($this->eventJson(), $this->linkJson());
	}//end jsonSerialize()

	/**
	 * The event half of the serialisation, in veventToArray() shape.
	 *
	 * @return array<string,mixed>
	 */
	private function eventJson(): array {
		return [
			'id' => $this->eventUri,
			'uid' => $this->eventUid,
			'calendarId' => $this->calendarIdString(),
			'calendarUri' => $this->calendarUri,
			'summary' => $this->summary ?? '',
			'dtstart' => $this->dtstart?->format(DateTime::ATOM),
			'dtend' => $this->dtend?->format(DateTime::ATOM),
			'location' => $this->location,
			'description' => '',
			'attendees' => [],
			'status' => null,
		];
	}//end eventJson()

	/**
	 * The link half of the serialisation: the object and who linked it.
	 *
	 * @return array<string,mixed>
	 */
	private function linkJson(): array {
		return [
			'objectUuid' => $this->objectUuid,
			'registerId' => $this->registerId,
			'schemaId' => $this->schemaId,
			'linkedBy' => $this->linkedBy,
			'linkedAt' => $this->linkedAt?->format(DateTime::ATOM),
			'taggedWithXor' => (bool)$this->taggedWithXor,
		];
	}//end linkJson()

	/**
	 * The calendar id as a string, as the calendar tab expects, or null.
	 *
	 * @return string|null The id.
	 */
	private function calendarIdString(): ?string {
		if ($this->calendarId === null) {
			return null;
		}

		return (string)$this->calendarId;
	}//end calendarIdString()
}//end class
