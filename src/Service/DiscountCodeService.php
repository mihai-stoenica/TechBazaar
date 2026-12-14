<?php

namespace App\Service;

use App\Entity\DiscountCode;
use App\Entity\Order;
use App\Repository\DiscountCodeRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

class DiscountCodeService
{
    public function __construct(
        private readonly DiscountCodeRepository $discountCodeRepository,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function validateCode(string $rawCode): DiscountCode
    {
        $normalized = strtoupper(trim($rawCode));
        if ($normalized === '') {
            throw new \DomainException('Please enter a discount code.');
        }

        $discountCode = $this->discountCodeRepository->findOneByCode($normalized);
        if ($discountCode === null) {
            throw new \DomainException('Discount code not found.');
        }

        $this->assertUsable($discountCode);

        return $discountCode;
    }

    public function assertUsable(DiscountCode $discountCode): void
    {
        if (!$discountCode->isActive()) {
            throw new \DomainException('This discount code is no longer active.');
        }

        if ($discountCode->isExpired()) {
            throw new \DomainException('This discount code has expired.');
        }

        if (!$discountCode->hasRemainingUses()) {
            throw new \DomainException('This discount code has reached its maximum number of uses.');
        }
    }

    public function findValidById(mixed $id): ?DiscountCode
    {
        if (!is_numeric($id)) {
            return null;
        }

        $discountCode = $this->discountCodeRepository->find((int) $id);
        if ($discountCode === null || !$discountCode->isUsable()) {
            return null;
        }

        return $discountCode;
    }

    public function incrementUsageForOrder(Order $order): void
    {
        $discountCodeId = $order->getDiscountCode()?->getId();
        if ($discountCodeId === null) {
            return;
        }

        $discountCode = $this->entityManager->find(DiscountCode::class, $discountCodeId, LockMode::PESSIMISTIC_WRITE);
        if ($discountCode === null) {
            return;
        }

        $discountCode->incrementUsedCount();
    }
}
