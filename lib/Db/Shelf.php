<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Vinarium\Db;

use JsonSerializable;
use OCP\AppFramework\Db\Entity;
use OCP\DB\Types;

/**
 * @method ?string getUuid()
 * @method void setUuid(?string $uuid)
 * @method int getCellarId()
 * @method void setCellarId(int $cellarId)
 * @method string getName()
 * @method void setName(string $name)
 * @method int getSortOrder()
 * @method void setSortOrder(int $sortOrder)
 * @method string getKind()
 * @method void setKind(string $kind)
 */
class Shelf extends Entity implements JsonSerializable {
	public const KIND_FRIDGE = 'fridge';
	public const KIND_SHELF = 'shelf';
	public const KIND_OTHER = 'other';
	public const KINDS = [self::KIND_FRIDGE, self::KIND_SHELF, self::KIND_OTHER];
	public const DEFAULT_KIND = self::KIND_SHELF;

	protected ?string $uuid = null;
	protected ?int $cellarId = null;
	protected ?string $name = null;
	protected ?int $sortOrder = null;
	protected string $kind = self::DEFAULT_KIND;

	public function __construct() {
		$this->addType('cellarId', Types::INTEGER);
		$this->addType('name', Types::STRING);
		$this->addType('sortOrder', Types::INTEGER);
		$this->addType('uuid', Types::STRING);
		$this->addType('kind', Types::STRING);
	}

	public function jsonSerialize(): array {
		return [
			'id' => $this->getId(),
			'uuid' => $this->getUuid(),
			'cellarId' => $this->getCellarId(),
			'name' => $this->getName(),
			'sortOrder' => $this->getSortOrder(),
			'kind' => $this->getKind(),
		];
	}
}
