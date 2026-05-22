<?php

namespace App\Service;

use App\Entity\LedgerTransaction;
use App\Repository\AccountRepository;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;
use Exception;

class TransferService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private AccountRepository $accountRepository
    ) {}

    public function executeTransfer(string $sourceId, string $targetId, int $amount, string $currency): LedgerTransaction
    {
        if ($sourceId === $targetId) {
            throw new InvalidArgumentException("Cannot transfer money to the same account.");
        }

        if ($amount <= 0) {
            throw new InvalidArgumentException("Transfer amount must be greater than zero.");
        }

        $this->entityManager->beginTransaction();

        try {
            $firstId = $sourceId < $targetId ? $sourceId : $targetId;
            $secondId = $sourceId < $targetId ? $targetId : $sourceId;

            $firstAccount = $this->accountRepository->findWithLock($firstId);
            $secondAccount = $this->accountRepository->findWithLock($secondId);

            if (!$firstAccount || !$secondAccount) {
                throw new InvalidArgumentException("One or both accounts do not exist.");
            }

            $sourceAccount = $firstAccount->getId() === $sourceId ? $firstAccount : $secondAccount;
            $targetAccount = $firstAccount->getId() === $targetId ? $firstAccount : $secondAccount;

            if ($sourceAccount->getCurrency() !== strtoupper($currency) || $targetAccount->getCurrency() !== strtoupper($currency)) {
                throw new InvalidArgumentException("Currency mismatch across accounts.");
            }

            $sourceAccount->debit($amount);
            $targetAccount->credit($amount);

            $ledgerEntry = new LedgerTransaction($sourceId, $targetId, $amount, $currency);
            $this->entityManager->persist($ledgerEntry);

            $this->entityManager->flush();
            $this->entityManager->commit();

            return $ledgerEntry;

        } catch (Exception $e) {
            if ($this->entityManager->getConnection()->isTransactionActive()) {
                $this->entityManager->rollback();
            }
            throw $e;
        }
    }
}
