<?php
/**
 * SPDX-FileCopyrightText: 2024 Conduction b.v. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A column double with the surface of the server's own NC 35+ column.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Support
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl
 * @link     https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Support;

use Closure;
use Doctrine\DBAL\Types\Type as DBALType;
use OCP\DB\Schema\ColumnType;
use OCP\DB\Schema\IColumn;

/**
 * Records every write; shaped like `OC\DB\Schema\Column` on NC 35+.
 *
 * `IColumn` declares `setType(string|ColumnType)` and no `setComment`, but the
 * server's column widens `setType` to take a Doctrine `Type` as well and
 * forwards undeclared calls such as `setComment` to the wrapped Doctrine column.
 * Older migrations rely on both, so a double built from the interface alone
 * refuses calls the real server accepts. Load only where `IColumn` exists.
 */
class ServerShapedColumn implements IColumn {
	/**
	 * Build the double.
	 *
	 * @param string   $typeName The column's current type name.
	 * @param int|null $length   The column's current length.
	 * @param Closure  $record   Receives (property, value) for every write.
	 */
	public function __construct(
		private readonly string $typeName,
		private readonly ?int $length,
		private readonly Closure $record,
	) {
	}//end __construct()

	/**
	 * Record the type by name, as the server accepts a name, an enum case or a Doctrine type.
	 *
	 * @param string|DBALType|ColumnType $type The new type.
	 *
	 * @return self
	 */
	public function setType(string|DBALType|ColumnType $type): self {
		$name = $type;
		if ($type instanceof ColumnType) {
			$name = $type->value;
		}

		if ($type instanceof DBALType) {
			$name = DBALType::lookupName($type);
		}

		($this->record)('type', $name);
		return $this;
	}//end setType()

	/**
	 * Record the length.
	 *
	 * @param int|null $length The new length.
	 *
	 * @return self
	 */
	public function setLength(?int $length): self {
		($this->record)('length', $length);
		return $this;
	}//end setLength()

	/**
	 * Record the precision.
	 *
	 * @param int $precision The new precision.
	 *
	 * @return self
	 */
	public function setPrecision(int $precision): self {
		($this->record)('precision', $precision);
		return $this;
	}//end setPrecision()

	/**
	 * Record the scale.
	 *
	 * @param int $scale The new scale.
	 *
	 * @return self
	 */
	public function setScale(int $scale): self {
		($this->record)('scale', $scale);
		return $this;
	}//end setScale()

	/**
	 * Record unsigned.
	 *
	 * @param bool $unsigned The new flag.
	 *
	 * @return self
	 */
	public function setUnsigned(bool $unsigned): self {
		($this->record)('unsigned', $unsigned);
		return $this;
	}//end setUnsigned()

	/**
	 * Record fixed.
	 *
	 * @param bool $fixed The new flag.
	 *
	 * @return self
	 */
	public function setFixed(bool $fixed): self {
		($this->record)('fixed', $fixed);
		return $this;
	}//end setFixed()

	/**
	 * Record not-null.
	 *
	 * @param bool $notnull The new flag.
	 *
	 * @return self
	 */
	public function setNotnull(bool $notnull): self {
		($this->record)('notnull', $notnull);
		return $this;
	}//end setNotnull()

	/**
	 * Record the default.
	 *
	 * @param mixed $default The new default.
	 *
	 * @return self
	 */
	public function setDefault(mixed $default): self {
		($this->record)('default', $default);
		return $this;
	}//end setDefault()

	/**
	 * The column name (unused by the tests).
	 *
	 * @return string
	 */
	public function getName(): string {
		return 'column';
	}//end getName()

	/**
	 * The current type.
	 *
	 * @return ColumnType
	 */
	public function getType(): ColumnType {
		return ColumnType::from($this->typeName);
	}//end getType()

	/**
	 * The current length.
	 *
	 * @return int|null
	 */
	public function getLength(): ?int {
		return $this->length;
	}//end getLength()

	/**
	 * Precision (unused).
	 *
	 * @return int
	 */
	public function getPrecision(): int {
		return 10;
	}//end getPrecision()

	/**
	 * Scale (unused).
	 *
	 * @return int
	 */
	public function getScale(): int {
		return 0;
	}//end getScale()

	/**
	 * Unsigned (unused).
	 *
	 * @return bool
	 */
	public function getUnsigned(): bool {
		return false;
	}//end getUnsigned()

	/**
	 * Fixed (unused).
	 *
	 * @return bool
	 */
	public function getFixed(): bool {
		return false;
	}//end getFixed()

	/**
	 * Not-null (unused).
	 *
	 * @return bool
	 */
	public function getNotnull(): bool {
		return true;
	}//end getNotnull()

	/**
	 * Default (unused).
	 *
	 * @return mixed
	 */
	public function getDefault(): mixed {
		return null;
	}//end getDefault()

	/**
	 * Autoincrement (unused).
	 *
	 * @return bool
	 */
	public function getAutoincrement(): bool {
		return false;
	}//end getAutoincrement()

	/**
	 * The server forwards undeclared calls to Doctrine; a `setX` call is recorded as `x`.
	 *
	 * @param string            $name      The method.
	 * @param array<int, mixed> $arguments Its arguments.
	 *
	 * @return mixed
	 */
	public function __call(string $name, array $arguments): mixed {
		if (str_starts_with($name, 'set') === false) {
			throw new \BadMethodCallException($name);
		}

		($this->record)(lcfirst(substr($name, 3)), $arguments[0] ?? null);
		return $this;
	}//end __call()
}//end class
