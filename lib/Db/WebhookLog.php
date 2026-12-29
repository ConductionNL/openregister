<?php

/**
 * OpenRegister Webhook Log Entity
 *
 * Entity for logging webhook delivery attempts and results.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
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
use OCA\OpenRegister\Db\WebhookLog\WebhookLogFieldTypes;
use OCP\AppFramework\Db\Entity;

/**
 * WebhookLog entity
 *
 * Stores logs of webhook delivery attempts, including success/failure status,
 * response data, and retry information.
 *
 * @method int getId()
 * @method void setId(int $id)
 * @method int getWebhook()
 * @method void setWebhook(int $webhook)
 * @method string getEventClass()
 * @method void setEventClass(string $eventClass)
 * @method string|null getPayload()
 * @method void setPayload(?string $payload)
 * @method string getUrl()
 * @method void setUrl(string $url)
 * @method string getMethod()
 * @method void setMethod(string $method)
 * @method bool getSuccess()
 * @method void setSuccess(bool $success)
 * @method int|null getStatusCode()
 * @method void setStatusCode(?int $statusCode)
 * @method string|null getRequestBody()
 * @method void setRequestBody(?string $requestBody)
 * @method string|null getResponseBody()
 * @method void setResponseBody(?string $responseBody)
 * @method string|null getErrorMessage()
 * @method void setErrorMessage(?string $errorMessage)
 * @method int getAttempt()
 * @method void setAttempt(int $attempt)
 * @method int|null getNextRetryAt()
 * @method void setNextRetryAt(?DateTime $nextRetryAt)
 * @method DateTime getCreated()
 * @method void setCreated(DateTime $created)
 * @method int|null getDurationMs()
 * @method void setDurationMs(?int $durationMs)
 *
 * @psalm-suppress PropertyNotSetInConstructor $id is set by Nextcloud's Entity base class
 */
class WebhookLog extends Entity implements JsonSerializable {
	use TypedFieldsJsonTrait;

	/**
	 * Webhook (ID of the webhook this log belongs to)
	 *
	 * @var integer
	 */
	protected int $webhook = 0;

	/**
	 * Event class name
	 *
	 * @var string
	 */
	protected string $eventClass = '';

	/**
	 * Payload data (JSON)
	 *
	 * @var string|null
	 */
	protected ?string $payload = null;

	/**
	 * Target URL
	 *
	 * @var string
	 */
	protected string $url = '';

	/**
	 * HTTP method
	 *
	 * @var string
	 */
	protected string $method = 'POST';

	/**
	 * Success status
	 *
	 * @var boolean
	 */
	protected bool $success = false;

	/**
	 * HTTP status code
	 *
	 * @var integer|null
	 */
	protected ?int $statusCode = null;

	/**
	 * Request body (stored only on failure)
	 *
	 * @var string|null
	 */
	protected ?string $requestBody = null;

	/**
	 * Response body
	 *
	 * @var string|null
	 */
	protected ?string $responseBody = null;

	/**
	 * Error message
	 *
	 * @var string|null
	 */
	protected ?string $errorMessage = null;

	/**
	 * Attempt number
	 *
	 * @var integer
	 */
	protected int $attempt = 1;

	/**
	 * Next retry timestamp
	 *
	 * @var DateTime|null
	 */
	protected ?DateTime $nextRetryAt = null;

	/**
	 * Created timestamp
	 *
	 * @var DateTime
	 */
	protected DateTime $created;

	/**
	 * How long the delivery request took, in milliseconds; null for rows written before it was recorded
	 *
	 * @var integer|null
	 */
	protected ?int $durationMs = null;

	/**
	 * Constructor
	 *
	 * @return void
	 */
	public function __construct() {
		foreach (WebhookLogFieldTypes::types() as $fieldName => $type) {
			$this->addType(fieldName: $fieldName, type: $type);
		}

		$this->created = new DateTime();
	}//end __construct()

	/**
	 * Get payload as array
	 *
	 * @return array
	 */
	public function getPayloadArray(): array {
		if ($this->payload === null) {
			return [];
		}

		return json_decode($this->payload, true) ?? [];
	}//end getPayloadArray()

	/**
	 * Set payload from array
	 *
	 * @param array|null $payload Payload array
	 *
	 * @return void
	 */
	public function setPayloadArray(?array $payload): void {
		// phpcs:disable CustomSniffs.Functions.NamedParameters -- Entity __call breaks with named args.
		if ($payload === null) {
			$this->setPayload(null);
			return;
		}

		$this->setPayload(json_encode($payload));
		// phpcs:enable CustomSniffs.Functions.NamedParameters
	}//end setPayloadArray()

	/**
	 * The serialised values that differ from the stored ones, by field name.
	 *
	 * @return array<string, mixed>
	 */
	protected function jsonOverrides(): array {
		return [
			'payload' => $this->getPayloadArray(),
			'created' => $this->created->format('c'),
		];
	}//end jsonOverrides()
}//end class
