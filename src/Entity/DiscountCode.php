<?php

namespace App\Entity;

use App\Repository\DiscountCodeRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

#[ORM\Entity(repositoryClass: DiscountCodeRepository::class)]
#[UniqueEntity(fields: ['code'], message: 'A discount code with this code already exists.')]
class DiscountCode
{
    public const TYPE_PERCENTAGE = 'percentage';
    public const TYPE_FIXED = 'fixed';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 50, unique: true)]
    #[Assert\NotBlank(message: 'Discount code is required.')]
    #[Assert\Length(max: 50, maxMessage: 'Discount code cannot be longer than {{ limit }} characters.')]
    private ?string $code = null;

    #[ORM\Column(length: 20)]
    #[Assert\Choice(choices: [self::TYPE_PERCENTAGE, self::TYPE_FIXED], message: 'Choose a valid discount type.')]
    private string $type = self::TYPE_PERCENTAGE;

    #[ORM\Column]
    #[Assert\NotNull(message: 'Discount value is required.')]
    #[Assert\Positive(message: 'Discount value must be greater than zero.')]
    private ?float $value = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $expiresAt = null;

    #[ORM\Column(nullable: true)]
    #[Assert\Positive(message: 'Max uses must be greater than zero.')]
    private ?int $maxUses = null;

    #[ORM\Column]
    #[Assert\PositiveOrZero]
    private int $usedCount = 0;

    #[ORM\Column]
    private bool $isActive = true;

    #[Assert\Callback]
    public function validateValueForType(ExecutionContextInterface $context): void
    {
        if ($this->type === self::TYPE_PERCENTAGE && $this->value !== null && $this->value > 100) {
            $context->buildViolation('Percentage discount cannot exceed 100%.')
                ->atPath('value')
                ->addViolation();
        }
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCode(): ?string
    {
        return $this->code;
    }

    public function setCode(?string $code): static
    {
        $this->code = $code !== null ? strtoupper(trim($code)) : null;

        return $this;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function setType(string $type): static
    {
        $this->type = $type;

        return $this;
    }

    public function getValue(): ?float
    {
        return $this->value;
    }

    public function setValue(?float $value): static
    {
        $this->value = $value;

        return $this;
    }

    public function getExpiresAt(): ?\DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function setExpiresAt(?\DateTimeImmutable $expiresAt): static
    {
        $this->expiresAt = $expiresAt;

        return $this;
    }

    public function getMaxUses(): ?int
    {
        return $this->maxUses;
    }

    public function setMaxUses(?int $maxUses): static
    {
        $this->maxUses = $maxUses;

        return $this;
    }

    public function getUsedCount(): int
    {
        return $this->usedCount;
    }

    public function setUsedCount(int $usedCount): static
    {
        $this->usedCount = $usedCount;

        return $this;
    }

    public function incrementUsedCount(): static
    {
        ++$this->usedCount;

        return $this;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function setIsActive(bool $isActive): static
    {
        $this->isActive = $isActive;

        return $this;
    }

    public function isExpired(?\DateTimeImmutable $now = null): bool
    {
        if ($this->expiresAt === null) {
            return false;
        }

        return $this->expiresAt <= ($now ?? new \DateTimeImmutable());
    }

    public function hasRemainingUses(): bool
    {
        if ($this->maxUses === null) {
            return true;
        }

        return $this->usedCount < $this->maxUses;
    }

    public function isUsable(?\DateTimeImmutable $now = null): bool
    {
        return $this->isActive && !$this->isExpired($now) && $this->hasRemainingUses();
    }

    public function calculateDiscount(float $subtotal): float
    {
        if ($subtotal <= 0 || $this->value === null || $this->value <= 0) {
            return 0.0;
        }

        if ($this->type === self::TYPE_PERCENTAGE) {
            $discount = $subtotal * ($this->value / 100.0);
        } else {
            $discount = $this->value;
        }

        return round(min($subtotal, max(0.0, $discount)), 2);
    }

    public function getFormattedValue(): string
    {
        if ($this->value === null) {
            return '';
        }

        if ($this->type === self::TYPE_PERCENTAGE) {
            $formatted = fmod($this->value, 1.0) === 0.0
                ? number_format($this->value, 0, '.', '')
                : number_format($this->value, 2, '.', '');

            return $formatted . '%';
        }

        return number_format($this->value, 2, ',', ' ') . ' RON';
    }
}
