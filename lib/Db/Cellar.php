<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Vinarium\Db;

use DateTime;
use JsonSerializable;
use OCP\AppFramework\Db\Entity;
use OCP\DB\Types;

/**
 * @method ?string getUuid()
 * @method void setUuid(?string $uuid)
 * @method string getOwnerUserId()
 * @method void setOwnerUserId(string $ownerUserId)
 * @method string getName()
 * @method void setName(string $name)
 * @method string getCurrency()
 * @method void setCurrency(string $currency)
 * @method ?string getLocation()
 * @method void setLocation(?string $location)
 * @method DateTime getCreatedAt()
 * @method void setCreatedAt(DateTime $createdAt)
 */
class Cellar extends Entity implements JsonSerializable {
	public const DEFAULT_CURRENCY = 'EUR';

	protected ?string $uuid = null;
	protected ?string $ownerUserId = null;
	protected ?string $name = null;
	protected string $currency = self::DEFAULT_CURRENCY;
	protected ?string $location = null;
	protected ?DateTime $createdAt = null;

	public function __construct() {
		$this->addType('ownerUserId', Types::STRING);
		$this->addType('name', Types::STRING);
		$this->addType('currency', Types::STRING);
		$this->addType('location', Types::STRING);
		$this->addType('createdAt', Types::DATETIME);
		$this->addType('uuid', Types::STRING);
	}

	public function jsonSerialize(): array {
		return [
			'id' => $this->getId(),
			'uuid' => $this->getUuid(),
			'ownerUserId' => $this->getOwnerUserId(),
			'name' => $this->getName(),
			'currency' => $this->getCurrency(),
			'location' => $this->getLocation(),
			'createdAt' => $this->getCreatedAt()?->format(DateTime::ATOM),
		];
	}
}
