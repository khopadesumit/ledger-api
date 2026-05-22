<?php

namespace App\Entity;

use App\Repository\AccountRepository;
use Doctrine\ORM\Mapping as ORM;
use InvalidArgumentException;

#[ORM\Entity(repositoryClass: AccountRepository::class)]
#[ORM\Table(name: 'accounts')]
class Account
{
    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 36, unique: true)]
    private string $id;

    #[ORM\Column(type: 'bigint')]
    private int $balance = 0; // Stored in minor units (e.g., 10000 = $100.00)

    #[ORM\Column(type: 'string', length: 3)]
    private string $currency;

    public function __construct(string $id, string $currency, int $initialBalance = 0)
    {
        $this->id = $id;
        $this->currency = strtoupper($currency);
        
        if ($initialBalance < 0) {
            throw new InvalidArgumentException("Initial balance cannot be negative.");
        }

        $this->balance = $initialBalance;
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getBalance(): int
    {
        return $this->balance;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function debit(int $amount): void
    {
        if ($amount <= 0) {
            throw new InvalidArgumentException("Debit amount must be positive.");
        }
        if ($this->balance < $amount) {
            throw new InvalidArgumentException("Insufficient funds.");
        }
        $this->balance -= $amount;
    }

    public function credit(int $amount): void
    {
        if ($amount <= 0) {
            throw new InvalidArgumentException("Credit amount must be positive.");
        }
        $this->balance += $amount;
    }
}
