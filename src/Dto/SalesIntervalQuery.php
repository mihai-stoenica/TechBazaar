<?php

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class SalesIntervalQuery
{
    public function __construct(
        #[Assert\Date(message: 'Invalid start date. Expected YYYY-MM-DD.')]
        public ?string $from = null,

        #[Assert\Date(message: 'Invalid end date. Expected YYYY-MM-DD.')]
        public ?string $to = null,
    ) {
    }
}
