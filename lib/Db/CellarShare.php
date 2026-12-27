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
 * @method int getCellarId()
 * @method void setCellarId(int $cellarId)
 * @method string getSharedWithUserId()
 * @method void setSharedWithUserId(string $sharedWithUserId)
 * @method DateTime getCreatedAt()
 * @method void setCreatedAt(DateTime $createdAt)
 */
class CellarShare extends Entity implements JsonSerializable {
	protected ?int $cellarId = null;
	protected ?string $sharedWithUserId = null;
	protected ?DateTime $createdAt = null;

	public function __construct() {
		$this->addType('cellarId', Types::INTEGER);
		$this->addType('sharedWithUserId', Types::STRING);
		$this->addType('createdAt', Types::DATETIME);
	}

	public function jsonSerialize(): array {
		return [
			'id' => $this->getId(),
			'cellarId' => $this->getCellarId(),
			'sharedWithUserId' => $this->getSharedWithUserId(),
			'createdAt' => $this->getCreatedAt()?->format(DateTime::ATOM),
		];
	}
}
