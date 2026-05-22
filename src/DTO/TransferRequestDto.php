<?php

namespace App\DTO;

use Symfony\Component\Validator\Constraints as Assert;

class TransferRequestDto
{
    #[Assert\NotBlank(message: "Source account ID is required.")]
    #[Assert\Uuid(message: "Source account ID must be a valid UUID.")]
    public string $sourceAccountId;

    #[Assert\NotBlank(message: "Target account ID is required.")]
    #[Assert\Uuid(message: "Target account ID must be a valid UUID.")]
    public string $targetAccountId;

    #[Assert\NotBlank(message: "Amount is required.")]
    #[Assert\GreaterThan(0, message: "The transfer amount must be greater than zero.")]
    public int $amount; // Cents

    #[Assert\NotBlank(message: "Currency is required.")]
    #[Assert\Length(min: 3, max: 3, exactMessage: "Currency must be a 3-letter ISO code.")]
    public string $currency;

    public function __construct(string $sourceAccountId, string $targetAccountId, int $amount, string $currency)
    {
        $this->sourceAccountId = $sourceAccountId;
        $this->targetAccountId = $targetAccountId;
        $this->amount = $amount;
        $this->currency = strtoupper($currency);
    }
}
