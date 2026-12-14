<?php

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class CatalogFilterQuery
{
    public const SORT_DATE_DESC = 'date_desc';
    public const SORT_DATE_ASC = 'date_asc';
    public const SORT_PRICE_ASC = 'price_asc';
    public const SORT_PRICE_DESC = 'price_desc';

    public const AVAILABILITY_ALL = 'all';
    public const AVAILABILITY_IN_STOCK = 'in_stock';
    public const AVAILABILITY_OUT_OF_STOCK = 'out_of_stock';

    public function __construct(
        public ?string $q = null,

        #[Assert\Regex(pattern: '/^\d+$/', message: 'Category must be a valid positive ID.')]
        public ?string $category = null,

        #[Assert\Regex(pattern: '/^\d+(\.\d+)?$/', message: 'Minimum price must be a non-negative number.')]
        public ?string $min_price = null,

        #[Assert\Regex(pattern: '/^\d+(\.\d+)?$/', message: 'Maximum price must be a non-negative number.')]
        public ?string $max_price = null,

        #[Assert\Choice(
            choices: ['', self::AVAILABILITY_ALL, self::AVAILABILITY_IN_STOCK, self::AVAILABILITY_OUT_OF_STOCK],
            message: 'Invalid availability filter.'
        )]
        public ?string $availability = null,

        #[Assert\Choice(
            choices: ['', self::SORT_DATE_DESC, self::SORT_DATE_ASC, self::SORT_PRICE_ASC, self::SORT_PRICE_DESC],
            message: 'Invalid sort option.'
        )]
        public ?string $sort = null,

        #[Assert\Regex(pattern: '/^[1-9]\d*$/', message: 'Page must be a positive integer.')]
        public ?string $page = null,
    ) {
    }

    public function getSearchQuery(): string
    {
        return trim((string) $this->q);
    }

    public function getCategoryId(): ?int
    {
        return ($this->category !== null && $this->category !== '') ? (int) $this->category : null;
    }

    public function getMinPrice(): ?float
    {
        return ($this->min_price !== null && $this->min_price !== '') ? (float) $this->min_price : null;
    }

    public function getMaxPrice(): ?float
    {
        return ($this->max_price !== null && $this->max_price !== '') ? (float) $this->max_price : null;
    }

    public function getAvailability(): string
    {
        return in_array($this->availability, [self::AVAILABILITY_IN_STOCK, self::AVAILABILITY_OUT_OF_STOCK], true)
            ? $this->availability
            : self::AVAILABILITY_ALL;
    }

    public function getSort(): string
    {
        return in_array($this->sort, [self::SORT_DATE_DESC, self::SORT_DATE_ASC, self::SORT_PRICE_ASC, self::SORT_PRICE_DESC], true)
            ? $this->sort
            : self::SORT_DATE_DESC;
    }

    public function getPage(): int
    {
        return ($this->page !== null && $this->page !== '') ? max(1, (int) $this->page) : 1;
    }

    public function hasActiveFilters(): bool
    {
        return $this->getSearchQuery() !== ''
            || $this->getCategoryId() !== null
            || $this->getMinPrice() !== null
            || $this->getMaxPrice() !== null
            || $this->getAvailability() !== self::AVAILABILITY_ALL;
    }

    /**
     * @param array<string, int|float|string|null> $overrides
     * @return array<string, int|float|string>
     */
    public function toQueryParams(array $overrides = []): array
    {
        $raw = [
            'q' => $this->getSearchQuery() !== '' ? $this->getSearchQuery() : null,
            'category' => $this->getCategoryId(),
            'min_price' => $this->min_price !== null && $this->min_price !== '' ? $this->min_price : null,
            'max_price' => $this->max_price !== null && $this->max_price !== '' ? $this->max_price : null,
            'availability' => $this->getAvailability() !== self::AVAILABILITY_ALL ? $this->getAvailability() : null,
            'sort' => ($this->sort !== null && $this->sort !== '') ? $this->getSort() : null,
            'page' => $this->getPage() > 1 ? $this->getPage() : null,
        ];

        foreach ($overrides as $key => $value) {
            $raw[$key] = $value;
        }

        $clean = [];
        foreach ($raw as $key => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            if ($key === 'availability' && $value === self::AVAILABILITY_ALL) {
                continue;
            }
            if ($key === 'page' && (int) $value <= 1) {
                continue;
            }
            $clean[$key] = $value;
        }

        return $clean;
    }
}
