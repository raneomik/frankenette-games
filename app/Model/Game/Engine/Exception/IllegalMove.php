<?php

declare(strict_types=1);

namespace App\Model\Game\Engine\Exception;

/**
 * a move refused by the rules; the presenter shows the translated key to the player
 */
final class IllegalMove extends \DomainException
{
    public function __construct(
        public readonly string $translationKey,
    ) {
        parent::__construct($translationKey);
    }
}
