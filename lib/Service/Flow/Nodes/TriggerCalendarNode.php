<?php

/**
 * An entry point: this flow starts at a moment derived from a date on a record.
 *
 * The calendar sibling of {@see TriggerScheduleNode}: a contract's end date
 * minus thirty days, a permit's expiry, an appointment plus a week. The node
 * names the register, the schema, the date property and the offset; the
 * due-moment index, the background job that queues the runs, and counting the
 * offset in a working calendar follow in the same change. This class is the
 * declaration and the config check that refuses a trigger which could never
 * fire as written.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use DateInterval;
use InvalidArgumentException;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigForm;
use OCP\IUserManager;
use Throwable;

/**
 * Starts the flow at a record's date plus an offset.
 *
 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers
 */
class TriggerCalendarNode extends TriggerNodeBase implements TriggerCalendarNodeInterface, IFlowNodeConfigForm {
	use FormFieldsTrait;

	/**
	 * The schema formats a date property may have.
	 */
	public const DATE_FORMATS = ['date', 'date-time'];

	/**
	 * Constructor.
	 *
	 * @param FlowNodePresentation  $presentation The translator and URL generator.
	 * @param IUserManager          $userManager  Resolves the acting identity.
	 * @param SchemaMapperInterface $schemaMapper Resolves the schema the date lives on.
	 */
	public function __construct(
		FlowNodePresentation $presentation,
		private readonly IUserManager $userManager,
		private readonly SchemaMapperInterface $schemaMapper,
	) {
		parent::__construct(l10n: $presentation->l10n, urls: $presentation->urls);
	}//end __construct()

	/**
	 * The node type id.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers
	 */
	#[\Override]
	public function getId(): string {
		return 'openregister.trigger-calendar';
	}//end getId()

	/**
	 * The name in the palette.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers
	 */
	#[\Override]
	public function getDisplayName(): string {
		return $this->l10n->t('At a date on a record');
	}//end getDisplayName()

	/**
	 * What the node does.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers
	 */
	#[\Override]
	public function getDescription(): string {
		return $this->l10n->t(
			'Start the flow at a date on each record plus an offset, such as thirty days before a contract ends. '
				. 'The record is the run\'s subject.'
		);
	}//end getDescription()

	/**
	 * The palette icon.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers
	 */
	#[\Override]
	public function getIcon(): string {
		return $this->urls->imagePath('core', 'places/calendar.svg');
	}//end getIcon()

	/**
	 * The config keys this node reads.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers
	 */
	#[\Override]
	public function configKeys(): array {
		return ['register', 'schema', 'dateProperty', 'offset', 'workingCalendar', 'runAs'];
	}//end configKeys()

	/**
	 * The config form.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers
	 */
	#[\Override]
	public function configForm(): array {
		return [
			['key' => 'register', 'label' => $this->l10n->t('Register'), 'type' => 'text', 'required' => true],
			['key' => 'schema', 'label' => $this->l10n->t('Schema'), 'type' => 'text', 'required' => true],
			$this->datePropertyField(),
			$this->offsetField(),
			$this->workingCalendarField(),
			$this->runAsField(),
		];
	}//end configForm()

	/**
	 * The required date-property field.
	 *
	 * @return array<string, mixed>
	 */
	private function datePropertyField(): array {
		return $this->requiredField(
			field: new NodeFormField(
				key: 'dateProperty',
				label: $this->l10n->t('Date property'),
				type: 'text',
				help: $this->l10n->t('A property of the schema with the format date or date-time.')
			)
		);
	}//end datePropertyField()

	/**
	 * The required offset field.
	 *
	 * @return array<string, mixed>
	 */
	private function offsetField(): array {
		return $this->requiredField(
			field: new NodeFormField(
				key: 'offset',
				label: $this->l10n->t('Offset'),
				type: 'text',
				help: $this->l10n->t('An ISO 8601 duration from the date: "-P30D" is thirty days before, "P1W" a week after, "P0D" the date itself.')
			)
		);
	}//end offsetField()

	/**
	 * The optional working-calendar field.
	 *
	 * @return array<string, mixed>
	 */
	private function workingCalendarField(): array {
		return $this->field(
			field: new NodeFormField(
				key: 'workingCalendar',
				label: $this->l10n->t('Working calendar'),
				type: 'text',
				help: $this->l10n->t('Optional: count the offset in this calendar\'s working time.')
			)
		);
	}//end workingCalendarField()

	/**
	 * The required acting-identity field.
	 *
	 * @return array<string, mixed>
	 */
	private function runAsField(): array {
		return $this->requiredField(
			field: new NodeFormField(
				key: 'runAs',
				label: $this->l10n->t('Run as user'),
				type: 'text',
				help: $this->l10n->t(
					'The account the runs act as. Nobody is present when a date comes due, '
						. 'and the flow\'s author is never used in its place.'
				)
			)
		);
	}//end runAsField()

	/**
	 * Refuse a config that could never fire as written.
	 *
	 * @param array<string, mixed> $config The node's config.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException With a message naming what is wrong.
	 *
	 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/specs/flow-engine/spec.md
	 */
	#[\Override]
	public function validateConfig(array $config): void {
		$schema = self::assertTarget(config: $config);
		$this->assertDateProperty(schema: $schema, property: self::textOf(config: $config, key: 'dateProperty'));
		self::assertOffset(offset: self::textOf(config: $config, key: 'offset'));
		self::assertWorkingCalendar(calendar: ($config['workingCalendar'] ?? null));
		$this->assertActingIdentity(runAs: self::textOf(config: $config, key: 'runAs'));
	}//end validateConfig()

	/**
	 * A config value as trimmed text, '' when it is absent.
	 *
	 * @param array<string, mixed> $config The node's config.
	 * @param string               $key    The config key.
	 *
	 * @return string
	 */
	private static function textOf(array $config, string $key): string {
		return trim((string)($config[$key] ?? ''));
	}//end textOf()

	/**
	 * Refuse a config that names no register or no schema.
	 *
	 * @param array<string, mixed> $config The node's config.
	 *
	 * @return string The schema it names.
	 *
	 * @throws InvalidArgumentException When either is missing.
	 */
	private static function assertTarget(array $config): string {
		$schema = self::textOf(config: $config, key: 'schema');
		if (self::textOf(config: $config, key: 'register') === '' || $schema === '') {
			throw new InvalidArgumentException('A calendar trigger must name the "register" and the "schema" whose records carry the date.');
		}

		return $schema;
	}//end assertTarget()

	/**
	 * Refuse a working calendar that is not named by its slug.
	 *
	 * @param mixed $calendar The configured calendar, null when none is.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When it is set and not text.
	 */
	private static function assertWorkingCalendar(mixed $calendar): void {
		if ($calendar !== null && is_string($calendar) === false) {
			throw new InvalidArgumentException('A calendar trigger\'s "workingCalendar" names a calendar by its slug, as text.');
		}
	}//end assertWorkingCalendar()

	/**
	 * Refuse a date property that the schema does not declare as a date.
	 *
	 * @param string $schema   The schema id or slug.
	 * @param string $property The property name.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When it is missing or not a date.
	 */
	private function assertDateProperty(string $schema, string $property): void {
		if ($property === '') {
			throw new InvalidArgumentException('A calendar trigger must name the "dateProperty" whose value the moment is counted from.');
		}

		$definition = $this->propertyDefinition(schema: $schema, property: $property);
		if (in_array(($definition['format'] ?? null), self::DATE_FORMATS, true) === false) {
			throw new InvalidArgumentException(
				sprintf(
					'The calendar trigger\'s "dateProperty" names "%s", which is not a date. It accepts a property with the format %s.',
					$property,
					implode(' or ', self::DATE_FORMATS)
				)
			);
		}
	}//end assertDateProperty()

	/**
	 * The schema's definition of one property.
	 *
	 * @param string $schema   The schema id or slug.
	 * @param string $property The property name.
	 *
	 * @return array<string, mixed> The definition.
	 *
	 * @throws InvalidArgumentException When the schema or the property is missing.
	 */
	private function propertyDefinition(string $schema, string $property): array {
		try {
			$properties = (array)$this->schemaMapper->find(id: $schema)->getProperties();
		} catch (Throwable $e) {
			throw new InvalidArgumentException(sprintf('The calendar trigger\'s schema "%s" cannot be found.', $schema));
		}

		$definition = ($properties[$property] ?? null);
		if (is_array($definition) === false) {
			throw new InvalidArgumentException(sprintf('The schema "%s" has no property "%s".', $schema, $property));
		}

		return $definition;
	}//end propertyDefinition()

	/**
	 * Refuse an offset that is not an ISO 8601 duration, optionally negative.
	 *
	 * @param string $offset The offset.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When it does not parse.
	 */
	private static function assertOffset(string $offset): void {
		$duration = $offset;
		if (str_starts_with($duration, '-') === true) {
			$duration = substr($duration, 1);
		}

		if (self::isDuration(duration: $duration) === false) {
			throw new InvalidArgumentException(
				sprintf('The calendar trigger\'s "offset" must be an ISO 8601 duration such as "-P30D" or "P1W"; "%s" is not.', $offset)
			);
		}
	}//end assertOffset()

	/**
	 * Whether a non-empty text parses as an ISO 8601 duration.
	 *
	 * @param string $duration The duration, without a leading minus.
	 *
	 * @return bool
	 */
	private static function isDuration(string $duration): bool {
		try {
			new DateInterval($duration);
			return ($duration !== '');
		} catch (Throwable $e) {
			return false;
		}
	}//end isDuration()

	/**
	 * Refuse a missing or unknown acting identity.
	 *
	 * @param string $runAs The user id.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When there is none or it does not exist.
	 */
	private function assertActingIdentity(string $runAs): void {
		if ($runAs === '') {
			throw new InvalidArgumentException(
				'A calendar trigger must carry a "runAs" naming the user its runs act as. Nobody is present when a date comes due, '
				. 'and the flow\'s owner is not used as a fallback.'
			);
		}

		if ($this->userManager->get($runAs) === null) {
			throw new InvalidArgumentException(
				sprintf('The calendar trigger\'s "runAs" names "%s", which is not an existing user account.', $runAs)
			);
		}
	}//end assertActingIdentity()
}//end class
